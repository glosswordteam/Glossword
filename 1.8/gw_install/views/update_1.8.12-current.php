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

    if (!session_start(['use_strict_mode' => 1, 'cookie_httponly' => 1, 'cookie_samesite' => 'Strict'])) {
        $fail('Could not open the updater session.');
    }
    $token = $_SESSION['gw_upgrade_token'] ??= bin2hex(random_bytes(32));
    session_write_close();
    if ($post && (!is_string($_POST['upgrade_token'] ?? null) || !hash_equals($token, $_POST['upgrade_token']))) {
        $fail('Invalid update request. Reopen the updater and try again.');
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
    $require_innodb = static function ($name) use ($query, $db, $fail) {
        $row = $query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$db->dbprefix($name)])->row_array();
        if (($row['ENGINE'] ?? null) !== 'InnoDB') {
            $fail("The $name table must use InnoDB for a resumable upgrade.");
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
        $require_innodb('settings');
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
    if ($row && ($source === $target || ($progress['source'] ?? null) !== $source
        || ($progress['target'] ?? null) !== $target || ($progress['theme_files'] ?? null) !== $theme_files
        || !is_int($progress['next'] ?? null)
        || $progress['next'] < 0 || $progress['next'] > count($themes) + 2)) {
        $fail('Saved upgrade progress does not match this database and release. Restore the matching files or a backup.');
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

    $complete = $source === $target;
    $message = $complete ? $this->oTkit->_(20016) : '';
    if ($post && !$complete) {
        if ($progress === null) {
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
            $require_innodb('theme');
            $require_innodb('theme_settings');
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
                // statuses table
                $ddl->query("CREATE TABLE IF NOT EXISTS " . $table('statuses') . " (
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

                // status_history table
                $ddl->query("CREATE TABLE IF NOT EXISTS " . $table('status_history') . " (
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

                // Default statuses if empty
                $cnt = $ddl->query("SELECT COUNT(*) AS c FROM " . $table('statuses'))->row_array();
                if ((int)($cnt['c'] ?? 0) === 0) {
                    $ddl->query("INSERT INTO " . $table('statuses') . " (`id_status`, `status_code`, `is_public`, `is_system`, `int_sort`, `color`) VALUES
                        (1, 'published', 1, 1, 10, '#28a745'),
                        (2, 'draft', 0, 1, 20, '#ffc107'),
                        (3, 'archived', 0, 1, 30, '#6c757d')");
                }

                // Add id_status to history_terms if missing
                $col = $ddl->query("SHOW COLUMNS FROM " . $table('history_terms') . " LIKE 'id_status'")->row_array();
                if (empty($col)) {
                    $ddl->query("ALTER TABLE " . $table('history_terms') . " ADD `id_status` tinyint(3) unsigned NOT NULL DEFAULT '1' AFTER `is_complete`");
                    $ddl->query("UPDATE " . $table('history_terms') . " SET id_status = CASE is_active WHEN 1 THEN 1 WHEN 0 THEN 2 WHEN 3 THEN 3 ELSE 1 END");
                }

                // Add id_status to every dictionary term table
                $dicts = $ddl->query("SELECT tablename FROM " . $table('dict'))->result_array();
                foreach ($dicts as $d) {
                    $tn = $d['tablename'];
                    if ($tn === '') continue;
                    $full = '`' . str_replace('`', '``', $tn) . '`';
                    $col = $ddl->query("SHOW COLUMNS FROM $full LIKE 'id_status'")->row_array();
                    if (empty($col)) {
                        $ddl->query("ALTER TABLE $full ADD `id_status` tinyint(3) unsigned NOT NULL DEFAULT '1' AFTER `is_complete`");
                        // Map old is_active: 1=published, 0=draft, 3=archived
                        $ddl->query("UPDATE $full SET id_status = CASE is_active WHEN 1 THEN 1 WHEN 0 THEN 2 WHEN 3 THEN 3 ELSE 1 END");
                    }
                }
            } finally {
                $ddl->close();
            }
            $progress['next']++;
            $message = 'Status tables and id_status columns added.';
        } else {
            // This reviewed transition does not change the dictionary data format.
            // Future conversions must finish and verify all batches before this commit.
            if ($password_column($db) < 255) {
                $fail('The users password column did not pass final verification.');
            }
            if (!$has_abbr_flag_column($db)) {
                $fail('The abbr flag_code column did not pass final verification.');
            }
            $require_innodb('abbr');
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
    } else {
        $show_form = true;
    }
} catch (Throwable $error) {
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
    $this->oTpl->addVal(
        'v:text_before',
        '<form accept-charset="utf-8" action="' . $escape($this->g('file_index'))
        . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
    );
    $content .= '<input type="hidden" name="arg[target]" value="update">'
        . '<input type="hidden" name="arg[action]" value="1.8.12-current">'
        . '<input type="hidden" name="arg[il]" value="' . $escape($this->gv['il']) . '">'
        . '<input type="hidden" name="upgrade_token" value="' . $escape($token) . '">';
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
