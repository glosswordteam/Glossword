<?php
/**
 * Glossword - glossary compiler (http://glossword.biz/)
 * © 2008-2026 Glossword.biz team <team at glossword dot biz>
 * © 2002-2008 Dmitry N. Shilnikov
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 * (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
 */
if (!defined('IN_GW')) {
    die();
}

// Only approve the next patch after the last reviewed source. Bumping the file
// version alone must never approve a transition with unknown data changes.
$sources = ['1.8.12', '1.8.13', '1.8.14', '1.8.15'];
$last_source = explode('.', end($sources));
$last_source[2] = (int) $last_source[2] + 1;
$target = $this->g('version');
$progress_key = 'upgrade_progress';
$escape = static fn ($value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
// Errors that a retry cannot resolve (for example, a fresh database without
// tables) must not tell the user to resume from saved progress.
$resumable = true;
$fail = static function ($message, $is_resumable = true) use (&$resumable) {
    $resumable = $is_resumable;
    throw new RuntimeException($message);
};

$this->oTpl->tmp['d']['if:install'] = true;
$this->oTpl->addVal('v:favicon', 'favicon_update.ico');
$this->oTpl->addVal('v:current_status', $this->oTkit->_(20003, reset($sources), $target));
$this->oHtml->append_html_title($this->oTkit->_(20003, reset($sources), $target));
header('Cache-Control: no-store');

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$in_transaction = false;
$show_form = false;
$progress = null;
$themes = [];
$source = '';
$message = '';
$form_open = '<form accept-charset="utf-8" action="' . $escape($this->g('file_index'))
    . '" id="form-install" method="post">';
$form_route = '<input type="hidden" name="arg[target]" value="update">'
    . '<input type="hidden" name="arg[action]" value="1.8.12-current">'
    . '<input type="hidden" name="arg[il]" value="' . $escape($this->gv['il']) . '">';
$token_field = static fn ($value) => '<input type="hidden" name="upgrade_token" value="' . $escape($value) . '">';

try {
    if ($target !== implode('.', $last_source)) {
        $fail('No reviewed database upgrade is available for this release.');
    }

    $file_config = __DIR__ . '/../../db_config.php';
    if (!is_readable($file_config)) {
        $fail('Existing installation configuration was not found.');
    }
    include $file_config;
    if (!defined('GW_DB_HOST') || !defined('GW_DB_USER') || !defined('GW_DB_DATABASE')
        || !defined('GW_DB_PASSWORD') || !isset($sys['tbl_prefix'], $sys['db_type'])) {
        $fail('Existing installation configuration is incomplete.');
    }
    $params = [
        'db_host' => GW_DB_HOST,
        'db_user' => GW_DB_USER,
        'db_name' => str_replace('`', '', GW_DB_DATABASE),
        'db_pass' => GW_DB_PASSWORD,
        'db_prefix' => $sys['tbl_prefix'],
        'db_type' => str_replace('410', '', $sys['db_type']),
    ];

    session_name('GWUPGRADE');
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_secure' => gw_get_protocol() === 'https://',
        'cookie_httponly' => 1,
        'cookie_samesite' => 'Strict',
    ])) {
        $fail('Could not open the updater session.');
    }
    $token = $_SESSION['gw_upgrade_token'] ??= bin2hex(random_bytes(32));
    if ($post && (!is_string($_POST['upgrade_token'] ?? null) || !hash_equals($token, $_POST['upgrade_token']))) {
        session_write_close();
        http_response_code(403);
        $this->oTpl->addVal('v:text_inside', '<p>Invalid update request. Reopen the updater and try again.</p>');
        return;
    }

    $db = $this->oDb = $this->_init_db($params);
    $db->db_debug_q = false;
    $table = static fn ($name) => '`' . str_replace('`', '``', $db->dbprefix($name)) . '`';
    $query = static function ($sql, $binds = false, $return_object = true) use ($db, $fail) {
        $result = $db->query($sql, $binds, $return_object);
        if ($result === false) {
            error_log('Glossword updater: database error ' . $db->_error_number() . ': ' . $db->_error_message());
            $fail('Database operation failed. See the server log and retry.');
        }
        return $result;
    };

    // The main login is unavailable during maintenance. Recheck the account on every upgrade request.
    $account_query = 'SELECT id_user, password, user_perm FROM ' . $table('users') . ' WHERE is_active = 1 AND id_user > 1';
    $is_admin = static function (array $user): bool {
        $permissions = @unserialize($user['user_perm'], ['allowed_classes' => false]);
        if (!is_array($permissions)) {
            return false;
        }
        $permissions = array_change_key_case($permissions, CASE_UPPER);
        return !empty($permissions['IS-SYS-SETTINGS']) && !empty($permissions['IS-SYS-MNT']);
    };
    $authorization = $_SESSION['gw_upgrade_admin'] ?? [];
    $authorized = false;
    if (isset($authorization['id_user'], $authorization['expires'], $authorization['password_key'])
        && $authorization['expires'] >= time()) {
        $user = $query($account_query . ' AND id_user = ?', [$authorization['id_user']])->row_array();
        $authorized = $user && $is_admin($user)
            && hash_equals($authorization['password_key'], hash('sha256', $user['password']));
    }
    $auth_attempt = $post && isset($_POST['upgrade_login']);
    if (!$authorized) {
        unset($_SESSION['gw_upgrade_admin']);
        if ($auth_attempt) {
            $login = $_POST['upgrade_username'] ?? '';
            $password = $_POST['upgrade_password'] ?? '';
            if (is_string($login) && $login !== '' && strlen($login) <= 128
                && is_string($password) && $password !== '' && strlen($password) <= 4096) {
                require_once __DIR__ . '/../../inc/func.sql.inc.php';
                require_once __DIR__ . '/../../lib/class.session-1.9.php';
                // The user editor stores escaped names; the installer writes them as entered.
                $stored_login = strtr($login, gw_db_legacy_chars());
                $user = $query(
                    $account_query . ' AND login IN (?, ?) ORDER BY (login = ?) DESC, id_user LIMIT 1',
                    [$stored_login, $login, $stored_login]
                )->row_array();
                $verifier = new gw_session_1_9();
                if ($user && $verifier->user_password_verify($password, $user['password']) && $is_admin($user)) {
                    if (!session_regenerate_id(true)) {
                        $fail('Could not renew the updater session.');
                    }
                    $_SESSION['gw_upgrade_admin'] = [
                        'id_user' => (int) $user['id_user'],
                        'expires' => time() + 3600,
                        'password_key' => hash('sha256', $user['password']),
                    ];
                    $token = $_SESSION['gw_upgrade_token'] = bin2hex(random_bytes(32));
                    $authorized = true;
                }
            }
        }
    }
    session_write_close();
    if (!$authorized) {
        if ($post) {
            http_response_code(403);
        }
        $this->oTpl->addVal('v:text_before', $form_open);
        $this->oTpl->addVal('v:text_inside', $form_route . $token_field($token)
            . ($post ? '<p>Administrator authorization was not verified.</p>' : '')
            . '<p><label>' . $escape($this->oTkit->_(20057))
            . ' <input name="upgrade_username" autocomplete="username" required></label></p>'
            . '<p><label>' . $escape($this->oTkit->_(20058))
            . ' <input type="password" name="upgrade_password" autocomplete="current-password" required></label></p>');
        $this->oTpl->addVal('v:text_after', '<div class="center"><button type="submit" class="submitok"'
            . ' name="upgrade_login" value="1">' . $escape($this->oTkit->_(20085)) . '</button></div></form>');
        return;
    }
    // Signing in and confirming migration are separate steps.
    $post = $post && !$auth_attempt;

    // DDL commits implicitly. Convert on a separate connection so the settings lock is kept.
    $ensure_innodb = function ($name) use ($params, $db, $table, $fail) {
        $bare = $db->dbprefix($name);
        $ddl = $this->_init_db($params);
        try {
            $engine = static function ($connection) use ($bare) {
                $result = $connection->query(
                    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$bare]
                );
                if ($result === false || $result === true) {
                    return null;
                }
                return $result->row_array()['ENGINE'] ?? null;
            };
            $current = $engine($ddl);
            if (strcasecmp((string) $current, 'InnoDB') === 0) {
                return;
            }
            if ($current === null) {
                $fail("The $name table was not found.");
            }
            $converted = $ddl->query('ALTER TABLE ' . $table($name) . ' ENGINE=InnoDB', false, false);
            if ($converted === false || strcasecmp((string) $engine($ddl), 'InnoDB') !== 0) {
                $fail("The $name table could not be converted to InnoDB.");
            }
        } finally {
            $ddl->close();
        }
    };

    // The updater migrates an existing installation. A freshly created database
    // has no Glossword tables: report that clearly instead of failing on the
    // first query against the settings table.
    $installed = $query(
        'SELECT COUNT(*) AS table_count FROM information_schema.TABLES'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$db->dbprefix('settings')]
    )->row_array();
    if ((int) ($installed['table_count'] ?? 0) === 0) {
        $fail($this->oTkit->_(20091, $db->dbprefix('settings')), false);
    }

    if ($post) {
        $ensure_innodb('settings');
        $ensure_innodb('theme_settings');
        $query('SET SESSION innodb_lock_wait_timeout = 2');
        $query('START TRANSACTION', false, false);
        $in_transaction = true;
    }
    // The existing version row is unique. Lock it before reading progress or writing data.
    $row = $query('SELECT settings_val FROM ' . $table('settings') . ' WHERE settings_key = ?'
        . ($post ? ' FOR UPDATE' : ''), ['version'])->row_array();
    $source = trim($row['settings_val'] ?? '');
    if (!in_array($source, $sources, true) && $source !== $target) {
        $fail('The installed database version is missing or is not supported by this updater.');
    }

    $row = $query('SELECT settings_val FROM ' . $table('settings') . ' WHERE settings_key = ?', [$progress_key])->row_array();
    $progress = isset($row['settings_val']) ? json_decode($row['settings_val'], true) : null;
    $themes = [];
    if (version_compare($source, '1.8.13', '<')) {
        $themes = glob(__DIR__ . '/../xml/visual-themes_*.xml') ?: [];
        if (!$themes) {
            $fail('The release archive is missing the visual theme files.');
        }
    }
    $theme_files = array_map('basename', $themes);
    // Steps are idempotent. Progress from another release is discarded and the update starts again.
    $progress_matches = is_array($progress)
        && ($progress['source'] ?? null) === $source
        && ($progress['target'] ?? null) === $target
        && ($progress['theme_files'] ?? null) === $theme_files
        && is_int($progress['next'] ?? null)
        && $progress['next'] >= 0
        && $progress['next'] <= count($themes) + 2;
    if (!$progress_matches) {
        $progress = null;
    }

    $password_column = static function ($connection) use ($table, $fail) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $table('users') . " LIKE 'password'");
        $row = $result ? $result->row_array() : [];
        if (!preg_match('/\A(?:var)?char\((\d+)\)\z/i', $row['Type'] ?? '', $matches)) {
            $fail('Could not verify the users password column.');
        }
        return (int) $matches[1];
    };
    $has_abbr_flag_column = static function ($connection) use ($table) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $table('abbr') . " LIKE 'flag_code'");
        $row = $result ? $result->row_array() : [];
        return ($row['Field'] ?? '') === 'flag_code';
    };
    $column_exists = static function ($connection, $quoted_table, $column) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $quoted_table . " LIKE '" . $column . "'");
        if ($result === false || $result === true) {
            return false;
        }
        $row = $result->row_array();
        return ($row['Field'] ?? '') === $column;
    };
    $quoted_table_name = static function ($name) use ($fail) {
        $name = str_replace('\\_', '_', $name);
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            $fail('A dictionary table name is not valid.');
        }
        return '`' . str_replace('`', '``', $name) . '`';
    };
    $apply_status_schema = static function ($connection) use ($table, $fail, $column_exists, $quoted_table_name) {
        $run = static function ($sql, $binds = false) use ($connection, $fail) {
            $result = $connection->query($sql, $binds);
            if ($result === false) {
                $fail('Database operation failed. See the server log and retry.');
            }
            return $result;
        };
        $rename = static function ($quoted) use ($run, $column_exists, $connection) {
            $has_active = $column_exists($connection, $quoted, 'is_active');
            $has_status = $column_exists($connection, $quoted, 'id_status');
            if ($has_active && $has_status) {
                $run('ALTER TABLE ' . $quoted . ' DROP COLUMN `id_status`');
            }
            if ($has_active) {
                $run(
                    'ALTER TABLE ' . $quoted
                    . ' CHANGE `is_active` `id_status` tinyint(3) unsigned NOT NULL DEFAULT 1'
                );
            }
            if ($column_exists($connection, $quoted, 'is_complete')) {
                if ($column_exists($connection, $quoted, 'id_status')) {
                    // is_active 0/1/3 stay draft/published/deleted. 3 is reserved and is not reassigned.
                    // is_complete = 0 becomes in_review, except deleted rows. Approved (4) has no legacy source.
                    $run(
                        'UPDATE ' . $quoted
                        . ' SET `id_status` = 2 WHERE `is_complete` = 0 AND `id_status` <> 3'
                    );
                }
                $run('ALTER TABLE ' . $quoted . ' DROP COLUMN `is_complete`');
            }
        };
        $run("CREATE TABLE IF NOT EXISTS " . $table('statuses') . " (
            `id_status` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
            `status_code` varchar(32) NOT NULL,
            `is_public` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `is_system` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `int_sort` smallint(5) unsigned NOT NULL DEFAULT '10',
            `color` varchar(7) DEFAULT NULL,
            PRIMARY KEY (`id_status`),
            UNIQUE KEY `status_code` (`status_code`),
            KEY `is_public` (`is_public`,`int_sort`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $run("CREATE TABLE IF NOT EXISTS " . $table('status_history') . " (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_dict` smallint(5) unsigned NOT NULL DEFAULT '0',
            `id_term` int(10) unsigned NOT NULL DEFAULT '0',
            `id_status` tinyint(3) unsigned NOT NULL DEFAULT '0',
            `id_user` int(10) unsigned NOT NULL DEFAULT '0',
            `date_changed` int(10) unsigned NOT NULL DEFAULT '0',
            `comment` text,
            PRIMARY KEY (`id`),
            KEY `term` (`id_dict`,`id_term`,`date_changed`),
            KEY `status` (`id_status`,`date_changed`),
            KEY `user` (`id_user`,`date_changed`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $run("SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, ',NO_AUTO_VALUE_ON_ZERO')");
        $run('DELETE FROM ' . $table('statuses'));
        $run("INSERT INTO " . $table('statuses') . " (`id_status`, `status_code`, `is_public`, `is_system`, `int_sort`, `color`) VALUES
            (0, 'draft', 0, 1, 10, '#6c757d'),
            (2, 'in_review', 0, 1, 20, '#ffc107'),
            (4, 'approved', 0, 1, 30, '#17a2b8'),
            (1, 'published', 1, 1, 40, '#28a745'),
            (3, 'removed', 0, 1, 90, '#dc3545')");
        $rename($table('history_terms'));
        $dicts = $run('SELECT tablename FROM ' . $table('dict'))->result_array();
        foreach ($dicts as $d) {
            $tn = (string) ($d['tablename'] ?? '');
            if ($tn === '') {
                continue;
            }
            $rename($quoted_table_name($tn));
        }
    };
    $status_schema_ready = static function ($connection) use ($table, $column_exists, $db) {
        $tables = $connection->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?)',
            [$db->dbprefix('statuses'), $db->dbprefix('status_history')]
        );
        if ($tables === false || $tables === true) {
            return false;
        }
        $found_tables = [];
        foreach ($tables->result_array() as $row) {
            $found_tables[$row['TABLE_NAME']] = true;
        }
        if (!isset($found_tables[$db->dbprefix('statuses')], $found_tables[$db->dbprefix('status_history')])) {
            return false;
        }
        if (
            !$column_exists($connection, $table('history_terms'), 'id_status')
            || $column_exists($connection, $table('history_terms'), 'is_active')
            || $column_exists($connection, $table('history_terms'), 'is_complete')
        ) {
            return false;
        }
        $codes = $connection->query(
            'SELECT id_status, status_code FROM ' . $table('statuses')
            . " WHERE status_code IN ('draft', 'in_review', 'approved', 'published', 'removed')"
        );
        if ($codes === false || $codes === true) {
            return false;
        }
        $found_codes = [];
        foreach ($codes->result_array() as $row) {
            $found_codes[$row['status_code']] = (int) $row['id_status'];
        }
        if (
            ($found_codes['draft'] ?? -1) !== 0
            || ($found_codes['in_review'] ?? -1) !== 2
            || ($found_codes['approved'] ?? -1) !== 4
            || ($found_codes['published'] ?? -1) !== 1
            || ($found_codes['removed'] ?? -1) !== 3
        ) {
            return false;
        }
        $dicts = $connection->query('SELECT tablename FROM ' . $table('dict'));
        if ($dicts === false || $dicts === true) {
            return false;
        }
        foreach ($dicts->result_array() as $d) {
            $tn = str_replace('\\_', '_', (string) ($d['tablename'] ?? ''));
            if ($tn === '' || !preg_match('/\A[A-Za-z0-9_]+\z/', $tn)) {
                continue;
            }
            $quoted = '`' . str_replace('`', '``', $tn) . '`';
            if (
                !$column_exists($connection, $quoted, 'id_status')
                || $column_exists($connection, $quoted, 'is_active')
                || $column_exists($connection, $quoted, 'is_complete')
            ) {
                return false;
            }
        }
        return true;
    };

    $status_ready = $status_schema_ready($db);
    $complete = $source === $target && $status_ready && $this->refresh_gw_admin_search_theme();
    $refresh_admin_search_theme = function () use ($fail): void {
        if (!$this->refresh_gw_admin_search_theme(true)) {
            $fail('Bundled admin search templates and assets could not be refreshed.');
        }
    };
    $message = $complete ? $this->oTkit->_(20016) : '';
    if (!$complete && $source === $target) {
        $message = 'The database version is current, but the upgrade still needs to finish.';
    }
    if ($post && !$complete) {
        if ($source === $target) {
            if (!$status_ready) {
                $ddl = $this->_init_db($params);
                try {
                    $apply_status_schema($ddl);
                    if (!$status_schema_ready($ddl)) {
                        $fail('Term status tables were not created.');
                    }
                } finally {
                    $ddl->close();
                }
            }
            $refresh_admin_search_theme();
            $query('DELETE FROM ' . $table('settings') . ' WHERE settings_key = ?', [$progress_key]);
            $complete = true;
        } elseif ($progress === null) {
            $progress = ['source' => $source, 'target' => $target, 'theme_files' => $theme_files, 'next' => 0];
            $message = $this->oTkit->_(20087);
        } elseif ($progress['next'] === 0) {
            // MySQL DDL commits implicitly. Keep the settings lock on a separate connection.
            $ddl = $this->_init_db($params);
            try {
                if ($password_column($ddl) < 255) {
                    $ddl->forge->modify_column('users', [
                        'password' => ['name' => 'password', 'type' => 'varchar', 'constraint' => 255, 'null' => false],
                    ]);
                    if ($password_column($ddl) < 255) {
                        $fail('The users password column could not be widened.');
                    }
                }
                if (!$has_abbr_flag_column($ddl)) {
                    $ddl->query(
                        'ALTER TABLE ' . $table('abbr') . " ADD COLUMN `flag_code` varchar(16) NOT NULL DEFAULT ''",
                        false,
                        false
                    );
                    if (!$has_abbr_flag_column($ddl)) {
                        $fail('The abbr flag_code column could not be added.');
                    }
                }
            } finally {
                $ddl->close();
            }
            $progress['next']++;
            $message = $this->oTkit->_(20089);
        } elseif ($progress['next'] <= count($themes)) {
            $ensure_innodb('theme');
            if (!$this->import_visual_themes_file($themes[$progress['next'] - 1])) {
                $fail('Visual theme import failed. Fix the problem and retry the same step.');
            }
            $message = $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20011)
                . ' (' . $progress['next'] . '/' . count($themes) . ').';
            $progress['next']++;
        } elseif ($progress['next'] == count($themes) + 1) {
            // Create status tables and add id_status column to term storage.
            $ddl = $this->_init_db($params);
            try {
                $apply_status_schema($ddl);
                if (!$status_schema_ready($ddl)) {
                    $fail('Term status tables were not created.');
                }
            } finally {
                $ddl->close();
            }
            $progress['next']++;
            $message = 'Status tables and id_status columns added.';
        } elseif (!$status_ready) {
            // A previous run can sit past this step with the status schema still missing.
            $progress['next'] = count($themes) + 1;
            $message = 'Term storage still needs the status migration.';
        } else {
            // This reviewed transition does not change the dictionary data format.
            // Future conversions must finish and verify all batches before this commit.
            if ($password_column($db) < 255) {
                $fail('The users password column did not pass final verification.');
            }
            if (!$has_abbr_flag_column($db)) {
                $fail('The abbr flag_code column did not pass final verification.');
            }
            $refresh_admin_search_theme();
            $ensure_innodb('abbr');
            include_once __DIR__ . '/../../inc/func.flags.inc.php';
            foreach (gw_get_default_lang_flags() as $id_abbr => $flag_code) {
                $query(
                    'UPDATE ' . $table('abbr')
                    . " SET `flag_code` = ? WHERE `id_abbr` = ? AND `id_group` = 4 AND `flag_code` = ''",
                    [$flag_code, $id_abbr],
                    false
                );
            }
            $query('DELETE FROM ' . $table('settings') . ' WHERE settings_key = ?', [$progress_key]);
            $query('UPDATE ' . $table('settings') . ' SET settings_val = ? WHERE settings_key = ?', [$target, 'version']);
            if ($db->affected_rows() !== 1) {
                $fail('Could not record the new database version.');
            }
            $complete = true;
        }
        if (!$complete) {
            $state = json_encode($progress, JSON_THROW_ON_ERROR);
            $query('INSERT INTO ' . $table('settings') . ' (settings_key, settings_val) VALUES (?, ?)'
                . ' ON DUPLICATE KEY UPDATE settings_val = ?', [$progress_key, $state, $state]);
        }
    }

    if ($in_transaction) {
        $query('COMMIT', false, false);
        $in_transaction = false;
    }
    if ($post && $complete) {
        // A retry after a failed lock-file write only closes the installer; it does not rerun work.
        if (!is_file($this->g('file_lock')) && !@touch($this->g('file_lock'))) {
            $fail('The database is updated, but the installer could not be locked. Check directory permissions and retry.');
        }
        $message = $this->oTkit->_(20016);
    } elseif ($complete && is_file($this->g('file_lock'))) {
        $show_form = false;
    } else {
        $show_form = true;
    }
} catch (Throwable $error) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if ($in_transaction) {
        $db->close(); // Disconnecting rolls back any uncommitted database changes.
    }
    if ($error instanceof mysqli_sql_exception || get_class($error) !== RuntimeException::class) {
        error_log('Glossword updater: ' . $error->getMessage());
        $message = 'Update failed. See the server log, fix the problem and retry.';
    } else {
        $message = $error->getMessage();
    }
    if ($resumable) {
        $message .= ' Reopen the updater to resume from saved progress.';
    }
    http_response_code(503);
}

$content = $message !== '' ? '<p>' . $escape($message) . '</p>' : '';
if ($show_form) {
    $label = $complete
        ? $this->oTkit->_(20086)
        : ($progress === null ? $this->oTkit->_(20084) : $this->oTkit->_(20085));
    $this->oTpl->addVal('v:text_before', $form_open);
    $content .= $form_route . $token_field($token);
    if (!$complete && $progress === null) {
        $versions = '<strong>' . implode('</strong>, <strong>', $sources) . '</strong>';
        $content .= '<p>' . $this->oTkit->_(20009, $versions) . '</p>';
        $content .= '<p>' . $this->oTkit->_(20008) . '</p>';
    }
    if (!$complete && version_compare($source, '1.8.13', '<')
        && ($progress === null || $progress['next'] <= count($themes))) {
        $theme_titles = array_map(
            static fn ($filename) => '<strong>'
                . htmlspecialchars(preg_replace('/^visual-themes_(.+?)_\d{4}-.*$/', '$1', basename($filename)), ENT_QUOTES, 'UTF-8')
                . '</strong>',
            $themes
        );
        $content .= '<p class="state-warning">' . $this->oTkit->_(20083, implode(', ', $theme_titles)) . '</p>';
    }
    $this->oTpl->addVal('v:text_inside', $content);
    $this->oTpl->addVal(
        'v:text_after',
        '<div class="center">'
        . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(20007) . '</a>'
        . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $escape($label) . '</a>'
        . '</div></form>'
    );
} else {
    if ($post && !isset($error) && $complete) {
        $content .= '<p><a href="../">Glossword</a> | <a href="../gw_login.php">' . $this->oTkit->_(20088) . '</a></p>';
    }
    $this->oTpl->addVal('v:text_inside', $content);
}
