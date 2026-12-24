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
$sources = ['1.8.9', '1.8.10', '1.8.11', '1.8.12', '1.8.13', '1.8.14', '1.8.15', '1.8.16', '1.8.17'];
$last_source = explode('.', end($sources));
$last_source[2] = (int) $last_source[2] + 1;
$target = $this->g('version');
$progress_key = 'upgrade_progress';
$completion_key = 'upgrade_completed_version';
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
$t = $this->oTkit;
$message = '';
$form_open = '<form accept-charset="utf-8" action="' . $escape($this->g('file_index'))
    . '" id="form-install" class="upgrade-form" method="post">';
$form_route = '<input type="hidden" name="arg[target]" value="update">'
    . '<input type="hidden" name="arg[action]" value="1.8.9-current">'
    . '<input type="hidden" name="arg[il]" value="' . $escape($this->gv['il']) . '">';
$token_field = static fn ($value) => '<input type="hidden" name="upgrade_token" value="' . $escape($value) . '">';

try {
    if ($target !== implode('.', $last_source)) {
        $fail($t->_(20092));
    }

    $file_config = __DIR__ . '/../../db_config.php';
    if (!is_readable($file_config)) {
        $fail($t->_(20093));
    }
    include $file_config;
    if (!defined('GW_DB_HOST') || !defined('GW_DB_USER') || !defined('GW_DB_DATABASE')
        || !defined('GW_DB_PASSWORD') || !isset($sys['tbl_prefix'], $sys['db_type'])) {
        $fail($t->_(20094));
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
        $fail($t->_(20095));
    }
    $token = $_SESSION['gw_upgrade_token'] ??= bin2hex(random_bytes(32));
    if ($post && (!is_string($_POST['upgrade_token'] ?? null) || !hash_equals($token, $_POST['upgrade_token']))) {
        session_write_close();
        http_response_code(403);
        $this->oTpl->addVal('v:text_inside', '<p>' . $escape($t->_(20096)) . '</p>');
        return;
    }

    $db = $this->oDb = $this->_init_db($params);
    $db->db_debug_q = false;
    $table = static fn ($name) => '`' . str_replace('`', '``', $db->dbprefix($name)) . '`';
    $run_query = static function ($connection, $sql, $binds = false, $return_object = true) use ($fail, $t) {
        $result = $connection->query($sql, $binds, $return_object);
        if ($result === false) {
            error_log('Glossword updater: database error ' . $connection->_error_number() . ': ' . $connection->_error_message());
            $fail($t->_(20097));
        }
        return $result;
    };
    $query = static fn ($sql, $binds = false, $return_object = true) => $run_query($db, $sql, $binds, $return_object);

    // The updater migrates an existing installation. A freshly created database
    // has no Glossword tables: report that clearly before querying users or settings.
    foreach (['settings', 'users'] as $required_table) {
        $installed = $query(
            'SELECT COUNT(*) AS table_count FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$db->dbprefix($required_table)]
        )->row_array();
        if ((int) ($installed['table_count'] ?? 0) === 0) {
            $fail($this->oTkit->_(20091, $db->dbprefix($required_table)), false);
        }
    }

    require_once __DIR__ . '/../includes/user-settings-migration.php';
    // The main login is unavailable during maintenance. Recheck the account on every upgrade request.
    $account_query = 'SELECT id_user, password, CAST(user_perm AS BINARY) AS user_perm FROM '
        . $table('users') . ' WHERE is_active = 1 AND id_user > 1';
    $is_admin = static function (array $user): bool {
        $permissions = gw_install_user_permissions_decode($user['user_perm']);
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
                        $fail($t->_(20098));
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
        $show_password = $escape($t->_(20076));
        $hide_password = $escape($t->_(20077));
        $required = '&#160;<strong class="state-warning">*</strong>';
        $this->oTpl->addVal('v:text_inside', $form_route . $token_field($token)
            . ($post ? '<p class="state-warning" role="alert">' . $escape($t->_(20099)) . '</p>' : '')
            . '<fieldset><legend>' . $escape($t->_(20068)) . '</legend>'
            . '<label for="upgrade-username"><em>' . $escape($t->_(20057)) . $required . '</em>'
            . '<input id="upgrade-username" class="inp w50" name="upgrade_username" autocomplete="username" required></label>'
            . '<label for="upgrade-password"><em>' . $escape($t->_(20058)) . $required . '</em>'
            . '<span class="password-field w50">'
            . '<input id="upgrade-password" type="password" class="inp" name="upgrade_password" autocomplete="current-password" required>'
            . '<button class="password-toggle" type="button" onclick="INSTALL_toggle_password(this)"'
            . ' title="' . $show_password . '" aria-label="' . $show_password . '" aria-pressed="false"'
            . ' data-input-id="upgrade-password" data-label-show="' . $show_password . '" data-label-hide="' . $hide_password . '">'
            . self::PASSWORD_TOGGLE_ICON . '</button></span></label></fieldset>');
        $this->oTpl->addVal('v:text_after', '<div class="center"><button type="submit" class="submitok"'
            . ' name="upgrade_login" value="1">' . $escape($this->oTkit->_(20085)) . '</button></div></form>');
        return;
    }
    // Signing in and confirming migration are separate steps.
    $post = $post && !$auth_attempt;
    require_once __DIR__ . '/../includes/user-schema-migration.php';

    // DDL commits implicitly. Convert on a separate connection so the settings lock is kept.
    $ensure_innodb = static function ($ddl, $name, $prefixed = false) use ($db, $table, $fail, $t) {
        $bare = $prefixed ? $name : $db->dbprefix($name);
        $quoted = $prefixed ? '`' . str_replace('`', '``', $name) . '`' : $table($name);
        $engine = static function () use ($ddl, $bare) {
            $result = $ddl->query(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$bare]
            );
            return $result ? ($result->row_array()['ENGINE'] ?? null) : null;
        };
        $current = $engine();
        if (strcasecmp((string) $current, 'InnoDB') === 0) {
            return;
        }
        if ($current === null) {
            $fail($t->_(20100, $name));
        }
        $converted = $ddl->query('ALTER TABLE ' . $quoted . ' ENGINE=InnoDB', false, false);
        if ($converted === false || strcasecmp((string) $engine(), 'InnoDB') !== 0) {
            $fail($t->_(20101, $name));
        }
    };

    $column_exists = static function ($connection, $quoted_table, $column) use ($run_query) {
        $result = $run_query($connection, 'SHOW COLUMNS FROM ' . $quoted_table . ' WHERE Field = ?', [$column]);
        $row = $result->row_array();
        return ($row['Field'] ?? '') === $column;
    };
    // 1.8.10: topic and dictionary counters. The 1.8.9 to 1.8.10 update checked
    // int_terms instead of int_terms_total, so int_terms_total can still be missing.
    $counter_columns = [['topics', 'int_items', 'int_sort'], ['dict', 'int_terms_total', 'int_terms']];
    $apply_counter_columns = static function ($ddl) use ($counter_columns, $table, $column_exists, $fail, $t) {
        foreach ($counter_columns as [$name, $column, $after]) {
            if (!$column_exists($ddl, $table($name), $column)) {
                $ddl->query(
                    'ALTER TABLE ' . $table($name) . ' ADD COLUMN `' . $column
                    . "` int(10) unsigned NOT NULL DEFAULT '0' AFTER `" . $after . '`',
                    false,
                    false
                );
                if (!$column_exists($ddl, $table($name), $column)) {
                    $fail($t->_(20125, $name . '.' . $column));
                }
            }
        }
    };

    $read_setting = static function ($key, $lock = false) use ($query, $table) {
        $row = $query('SELECT settings_val FROM ' . $table('settings') . ' WHERE settings_key = ?'
            . ($lock ? ' FOR UPDATE' : ''), [$key])->row_array();
        return $row['settings_val'] ?? null;
    };
    $read_version = static function ($lock = false) use ($read_setting, $sources, $target, $fail, $t) {
        $version = trim($read_setting('version', $lock) ?? '');
        if (!in_array($version, $sources, true) && $version !== $target) {
            $fail($t->_(20102), false);
        }
        return $version;
    };
    $source = $read_version(); // No writes, including the legacy engine conversion, before validation.
    $schema = $db;
    if ($post) {
        $schema = $this->_init_db($params);
        $ensure_innodb($schema, 'settings');
        $ensure_innodb($schema, 'users');
        $query('SET SESSION innodb_lock_wait_timeout = 2', false, false);
        // DDL on the schema connection may change a table before its first use here.
        $query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED', false, false);
        $query('START TRANSACTION', false, false);
        $in_transaction = true;
        $source = $read_version(true); // Serialize upgrade steps on the unique version row.
    }
    $progress = json_decode($read_setting($progress_key) ?? 'null', true);
    $themes = [];
    if (version_compare($source, '1.8.13', '<')) {
        $themes = glob(__DIR__ . '/../xml/visual-themes_*.xml') ?: [];
        if (!$themes) {
            $fail($t->_(20103));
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
        && $progress['next'] <= count($themes) + 3
        && (!isset($progress['search_cursor'])
            || (is_int($progress['search_cursor']) && $progress['search_cursor'] >= 0));
    if (!$progress_matches) {
        $progress = null;
    }

    $password_column = static function ($connection) use ($table, $fail, $t) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $table('users') . " LIKE 'password'");
        $row = $result ? $result->row_array() : [];
        if (!preg_match('/\A(?:var)?char\((\d+)\)\z/i', $row['Type'] ?? '', $matches)) {
            $fail($t->_(20104));
        }
        return (int) $matches[1];
    };
    $has_abbr_flag_column = static function ($connection) use ($table) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $table('abbr') . " LIKE 'flag_code'");
        $row = $result ? $result->row_array() : [];
        return ($row['Field'] ?? '') === 'flag_code';
    };
    $has_captcha_token_column = static function ($connection) use ($table) {
        $result = $connection->query('SHOW COLUMNS FROM ' . $table('captcha') . " LIKE 'token'");
        $row = $result ? $result->row_array() : [];
        return ($row['Field'] ?? '') === 'token';
    };
    // A CAPTCHA code is accepted only together with the token of its image.
    $apply_captcha_schema = static function ($connection) use ($table, $has_captcha_token_column, $fail, $t) {
        if ($has_captcha_token_column($connection)) {
            return;
        }
        // Old codes receive an empty token and can no longer be accepted.
        $connection->query(
            'ALTER TABLE ' . $table('captcha') . " ADD COLUMN `token` char(32) NOT NULL DEFAULT '', ADD KEY `token` (`token`)",
            false,
            false
        );
        if (!$has_captcha_token_column($connection)) {
            $fail($t->_(20122));
        }
    };
    // 1.8.12: a flag for the virtual keyboard shown on the index page.
    // Existing keyboards stay off the index page until an administrator selects one.
    $apply_vkbd_schema = static function ($connection) use ($table, $column_exists, $fail, $t) {
        $vkbd_table = $table('virtual_keyboard');
        if ($column_exists($connection, $vkbd_table, 'is_index_page')) {
            return;
        }
        $connection->query(
            'ALTER TABLE ' . $vkbd_table
            . " ADD COLUMN `is_index_page` tinyint(1) unsigned NOT NULL DEFAULT '0' AFTER `is_active`",
            false,
            false
        );
        if (!$column_exists($connection, $vkbd_table, 'is_index_page')) {
            $fail($t->_(20124));
        }
    };
    $pages_schema_ready = static function ($connection) use ($table, $column_exists) {
        $pages_table = $table('pages');
        return $column_exists($connection, $pages_table, 'page_handler')
            && !$column_exists($connection, $pages_table, 'page_php_1')
            && !$column_exists($connection, $pages_table, 'page_php_2');
    };
    // 1.8.17: replace custom page PHP columns with a fixed allowlist handler identifier.
    $apply_pages_schema = static function ($connection) use (
        $table,
        $column_exists,
        $pages_schema_ready,
        $ensure_innodb,
        $run_query,
        $fail,
        $t
    ) {
        $pages_table = $table('pages');
        $archive_table = $table('pages_legacy_php');
        $run = static fn ($sql, $binds = false, $return_object = true) => $run_query($connection, $sql, $binds, $return_object);
        $run('CREATE TABLE IF NOT EXISTS ' . $archive_table . ' (
            `id_page` int(10) unsigned NOT NULL,
            `page_php_1` blob NOT NULL,
            `page_php_2` blob NOT NULL,
            PRIMARY KEY (`id_page`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8', false, false);
        if ($pages_schema_ready($connection)) {
            return;
        }
        // Reuse the application-side legacy snippet mapping so updater and
        // XML import produce identical handlers.
        require_once __DIR__ . '/../../inc/func.browse.inc.php';
        require_once __DIR__ . '/../../inc/func.sql.inc.php';
        if (!$column_exists($connection, $pages_table, 'page_handler')) {
            $run(
                'ALTER TABLE ' . $pages_table . " ADD COLUMN `page_handler` varchar(32) NOT NULL DEFAULT '' AFTER `page_uri`",
                false,
                false
            );
        }
        $legacy_columns = array_filter(
            ['page_php_1', 'page_php_2'],
            static fn ($column) => $column_exists($connection, $pages_table, $column)
        );
        if ($legacy_columns) {
            $ensure_innodb($connection, 'pages');
            $ensure_innodb($connection, 'pages_legacy_php');
            $run('START TRANSACTION', false, false);
            foreach ($legacy_columns as $column) {
                $first = $column === 'page_php_1' ? 'p.`page_php_1`' : "''";
                $second = $column === 'page_php_2' ? 'p.`page_php_2`' : "''";
                $run('INSERT INTO ' . $archive_table . ' (`id_page`, `page_php_1`, `page_php_2`)'
                    . ' SELECT p.`id_page`, ' . $first . ', ' . $second . ' FROM ' . $pages_table . ' AS p'
                    . ' WHERE OCTET_LENGTH(p.`' . $column . '`) > 0'
                    . ' ON DUPLICATE KEY UPDATE `' . $column . '` = p.`' . $column . '`', false, false);
                if ($run('SELECT p.`id_page` FROM ' . $pages_table . ' AS p LEFT JOIN ' . $archive_table . ' AS a'
                    . ' ON a.`id_page` = p.`id_page` WHERE OCTET_LENGTH(p.`' . $column . '`) > 0'
                    . ' AND NOT (a.`' . $column . '` <=> p.`' . $column . '`) LIMIT 1')->row_array()) {
                    $fail($t->_(20123));
                }
            }
            if (in_array('page_php_1', $legacy_columns, true)) {
                $rows = $run('SELECT `id_page`, `page_php_1` FROM ' . $pages_table . " WHERE `page_handler` = ''");
                foreach ($rows->result_array() as $page_row) {
                    // Snippets saved through the admin form carry legacy escaping.
                    $legacy_php = trim(gw_db_legacy_decode($page_row['page_php_1']));
                    $handler = gw_custom_page_infer_handler_from_legacy_php($legacy_php);
                    if ($handler !== '') {
                        $run(
                            'UPDATE ' . $pages_table . ' SET `page_handler` = ? WHERE `id_page` = ?',
                            [$handler, (int) $page_row['id_page']],
                            false
                        );
                    }
                }
            }
            // Commit the verified archive before attempting any destructive DDL.
            $run('COMMIT', false, false);
            $drops = array_map(static fn ($column) => 'DROP COLUMN `' . $column . '`', $legacy_columns);
            $run('ALTER TABLE ' . $pages_table . ' ' . implode(', ', $drops), false, false);
        }
        if (!$pages_schema_ready($connection)) {
            $fail($t->_(20123));
        }
    };
    $quoted_table_name = static function ($name) use ($fail, $t) {
        $name = str_replace('\\_', '_', $name);
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            $fail($t->_(20105));
        }
        return '`' . str_replace('`', '``', $name) . '`';
    };
    $apply_status_schema = static function ($connection) use ($table, $column_exists, $quoted_table_name, $ensure_innodb, $run_query) {
        $run = static fn ($sql, $binds = false, $return_object = true) => $run_query($connection, $sql, $binds, $return_object);
        $rename = static function ($quoted) use ($run, $column_exists, $connection, $ensure_innodb) {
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
                    $ensure_innodb($connection, substr($quoted, 1, -1), true);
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
        $run("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'NO_AUTO_VALUE_ON_ZERO')", false, false);
        $ensure_innodb($connection, 'statuses');
        $run("INSERT INTO " . $table('statuses') . " (`id_status`, `status_code`, `is_public`, `is_system`, `int_sort`, `color`) VALUES
            (0, 'draft', 0, 1, 10, '#6c757d'),
            (2, 'in_review', 0, 1, 20, '#ffc107'),
            (4, 'approved', 0, 1, 30, '#17a2b8'),
            (1, 'published', 1, 1, 40, '#28a745'),
            (3, 'removed', 0, 1, 90, '#dc3545')
            ON DUPLICATE KEY UPDATE `id_status` = `id_status`");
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

    $status_ready = $status_schema_ready($schema);
    $has_intelligence = static fn ($connection): bool => (bool) $run_query($connection,
        'SELECT id_theme FROM ' . $table('theme') . ' WHERE id_theme = ?',
        ['intelligence']
    )->row_array();
    $orphan_abbr = '`id_dict` <> 0 AND `id_dict` NOT IN (SELECT `id` FROM ' . $table('dict') . ')';
    $has_orphan_abbr = static fn ($connection): bool => (bool) $run_query($connection,
        'SELECT `id_abbr` FROM ' . $table('abbr') . ' WHERE ' . $orphan_abbr . ' LIMIT 1'
    )->row_array();
    $basic_schema_ready = static function ($connection) use (
        $table,
        $column_exists,
        $password_column,
        $has_abbr_flag_column,
        $has_captcha_token_column,
        $pages_schema_ready,
        $counter_columns,
        $db,
        $run_query
    ): bool {
        if ($password_column($connection) < 255 || !$has_abbr_flag_column($connection)
            || !$has_captcha_token_column($connection) || !$pages_schema_ready($connection)
            || !$column_exists($connection, $table('virtual_keyboard'), 'is_index_page')) {
            return false;
        }
        foreach ($counter_columns as [$name, $column]) {
            if (!$column_exists($connection, $table($name), $column)) {
                return false;
            }
        }
        return (bool) $run_query($connection,
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$db->dbprefix('pages_legacy_php')]
        )->row_array();
    };
    $apply_basic_schema = static function ($connection) use (
        $password_column,
        $has_abbr_flag_column,
        $table,
        $apply_counter_columns,
        $apply_captcha_schema,
        $apply_pages_schema,
        $apply_vkbd_schema,
        $fail,
        $t
    ) {
        if ($password_column($connection) < 255) {
            $connection->forge->modify_column('users', [
                'password' => ['name' => 'password', 'type' => 'varchar', 'constraint' => 255, 'null' => false],
            ]);
            if ($password_column($connection) < 255) {
                $fail($t->_(20109));
            }
        }
        if (!$has_abbr_flag_column($connection)) {
            $connection->query('ALTER TABLE ' . $table('abbr') . " ADD COLUMN `flag_code` varchar(16) NOT NULL DEFAULT ''", false, false);
            if (!$has_abbr_flag_column($connection)) {
                $fail($t->_(20110));
            }
        }
        $apply_counter_columns($connection);
        $apply_captcha_schema($connection);
        $apply_pages_schema($connection);
        $apply_vkbd_schema($connection);
    };
    $tvs_menu_ready = static function () use ($query, $table): bool {
        $row = $query(
            'SELECT 1 FROM ' . $table('component') . ' AS c'
            . ' JOIN ' . $table('component_map') . ' AS cm ON cm.id_component = c.id_component'
            . ' JOIN ' . $table('component_actions') . ' AS ca ON ca.id_action = cm.id_action'
            . ' WHERE c.id_component_name = ? AND ca.aname_sys = ? AND cm.is_active_map = 1'
            . ' AND cm.req_permission_map = ? LIMIT 1',
            ['tvs', 'browse', ':is-tvs:']
        )->row_array();
        return !empty($row);
    };
    $apply_tvs_menu = static function () use ($query, $table): void {
        $component = $query(
            'SELECT id_component FROM ' . $table('component') . ' WHERE id_component_name = ? LIMIT 1',
            ['tvs']
        )->row_array();
        if (!$component) {
            $query(
                'INSERT INTO ' . $table('component')
                . ' (id_component_name, is_active, int_sort, vv1, vv2, vv3, cname) VALUES (?, 1, 115, 1, 8, 10, ?)',
                ['tvs', 'tvs_phrases'],
                false
            );
            $component = $query(
                'SELECT id_component FROM ' . $table('component') . ' WHERE id_component_name = ? LIMIT 1',
                ['tvs']
            )->row_array();
        }
        $old_actions = $component ? $query(
            'SELECT DISTINCT id_action FROM ' . $table('component_map') . ' WHERE id_component = ?',
            [(int) $component['id_component']]
        )->result_array() : [];
        $action = $query(
            'SELECT id_action FROM ' . $table('component_actions') . ' WHERE aname_sys = ? LIMIT 1',
            ['browse']
        )->row_array();
        if (!$component || !$action) {
            return;
        }
        $query(
            'UPDATE ' . $table('component_map')
            . ' SET id_action = ?, is_active_map = 1, is_in_menu = 1, int_sort = 10, req_permission_map = ?'
            . ' WHERE id_component = ?',
            [(int) $action['id_action'], ':is-tvs:', (int) $component['id_component']],
            false
        );
        $mapping = $query(
            'SELECT id FROM ' . $table('component_map') . ' WHERE id_component = ? AND id_action = ? LIMIT 1',
            [(int) $component['id_component'], (int) $action['id_action']]
        )->row_array();
        if (!$mapping) {
            $query(
                'INSERT INTO ' . $table('component_map')
                . ' (id_component, id_action, is_active_map, is_in_menu, int_sort, req_permission_map)'
                . ' VALUES (?, ?, 1, 1, 10, ?)',
                [(int) $component['id_component'], (int) $action['id_action'], ':is-tvs:'],
                false
            );
        }
        foreach ($old_actions as $old_action) {
            $old_id = (int) $old_action['id_action'];
            if ($old_id === (int) $action['id_action']) {
                continue;
            }
            $query(
                'DELETE ca FROM ' . $table('component_actions') . ' AS ca'
                . ' LEFT JOIN ' . $table('component_map') . ' AS cm ON cm.id_action = ca.id_action'
                . ' WHERE ca.id_action = ? AND cm.id IS NULL',
                [$old_id],
                false
            );
        }
    };
    $admin_tvs_ready = static function () use ($query, $table): bool {
        $rows = $query(
            'SELECT user_perm FROM ' . $table('users') . ' WHERE is_active = 1 AND id_user > 1'
        )->result_array();
        $has_admin = false;
        foreach ($rows as $row) {
            $permissions = gw_user_permissions_decode($row['user_perm']);
            if (empty($permissions['IS-SYS-SETTINGS']) || empty($permissions['IS-SYS-MNT'])) {
                continue;
            }
            $has_admin = true;
            if (empty($permissions['IS-TVS'])) {
                return false;
            }
        }

        return $has_admin;
    };
    $grant_admin_tvs = static function () use ($query, $table): void {
        $rows = $query(
            'SELECT id_user, user_perm FROM ' . $table('users') . ' WHERE is_active = 1 AND id_user > 1'
        )->result_array();
        foreach ($rows as $row) {
            $permissions = gw_user_permissions_decode($row['user_perm']);
            if (empty($permissions['IS-SYS-SETTINGS']) || empty($permissions['IS-SYS-MNT'])
                || !empty($permissions['IS-TVS'])) {
                continue;
            }
            $permissions['IS-TVS'] = 1;
            $query(
                'UPDATE ' . $table('users') . ' SET user_perm = ? WHERE id_user = ?',
                [gw_user_settings_encode($permissions), (int) $row['id_user']],
                false
            );
        }
    };
    $schema_query = static fn ($sql, $binds = false, $return_object = true) => $run_query($schema, $sql, $binds, $return_object);
    $user_schema_ready = static function () use ($schema_query, $table): bool {
        foreach (['user_settings', 'user_perm'] as $column) {
            if (!gw_user_settings_has_json_column($schema_query, $table('users'), $column)
                || $schema_query('SELECT 1' . gw_user_settings_migration_source($table('users'), $column) . ' LIMIT 1')->row_array()) {
                return false;
            }
        }
        return gw_pending_user_columns($schema_query, $table) === [];
    };
    $marked_complete = $source === $target && $read_setting($completion_key) === $target;
    $complete = $marked_complete && $status_ready && $basic_schema_ready($schema)
        && $has_intelligence($schema) && !$has_orphan_abbr($schema) && $tvs_menu_ready()
        && $user_schema_ready() && $admin_tvs_ready() && gw_guest_credentials_disabled($query, $table);
    // 1.8.17: pages are served as HTML5. Convert the XHTML document prologue of a template:
    // drop the XML declaration, use the HTML5 DOCTYPE, and use `lang` in the root element.
    // A template without an XHTML DOCTYPE keeps its prologue.
    $xhtml_to_html5 = static function (string $html): string {
        $doctype = '/<!DOCTYPE\s+html\s+PUBLIC\s+"-\/\/W3C\/\/DTD XHTML[^>]*>/i';
        if (preg_match($doctype, $html)) {
            $html = preg_replace('/^\s*<\?xml\b[^>]*\?>\s*/i', '', $html, 1);
            $html = preg_replace($doctype, '<!doctype html>', $html, 1);
            $html = preg_replace_callback('/<html\b[^>]*>/i', static function (array $m): string {
                $tag = preg_replace('/\s+xmlns\s*=\s*"http:\/\/www\.w3\.org\/1999\/xhtml"/i', '', $m[0]);
                // Keep an existing `lang` attribute; otherwise rename `xml:lang` to `lang`.
                return preg_match('/\slang\s*=/i', $tag)
                    ? preg_replace('/\s+xml:lang\s*=\s*"[^"]*"/i', '', $tag)
                    : preg_replace('/\sxml:lang(\s*=)/i', ' lang$1', $tag);
            }, $html, 1);
        }
        // Footer link of the bundled themes: the validator checks HTML now. Keys may be stored legacy-encoded.
        return preg_replace(
            '/(\{href:valid\\\\?_xhtml\}\x27\);return false">)XHTML(<\/a>)/',
            '$1HTML$2',
            $html
        );
    };
    $convert_theme_templates = static function (int $now) use ($query, $table, $xhtml_to_html5): void {
        $rows = $query(
            'SELECT id, settings_value FROM ' . $table('theme_settings')
            . ' WHERE settings_value LIKE ? OR settings_value LIKE ?',
            ['%DTD XHTML%', '%>XHTML</a>%']
        )->result_array();
        foreach ($rows as $row) {
            $value = $xhtml_to_html5((string) $row['settings_value']);
            if ($value === $row['settings_value']) {
                continue;
            }
            // Reset the compiled code so the template is compiled again.
            $query(
                'UPDATE ' . $table('theme_settings') . ' SET settings_value = ?, date_modified = ?,'
                . ' date_compiled = 0, code = ?, code_i = ? WHERE id = ?',
                [$value, $now, '', '', (int) $row['id']],
                false
            );
        }
    };
    $finalize_statuses_and_themes = function (bool $import_intelligence) use (
        $query,
        $table,
        $quoted_table_name,
        $convert_theme_templates,
        $fail,
        $t
    ): void {
        // Match the maintenance recount: scheduled terms do not count before their publication date.
        $now = $this->g('time_gmt');
        $cutoff = $now - $now % 60;
        $dicts = $query('SELECT id, tablename FROM ' . $table('dict'))->result_array();
        foreach ($dicts as $dict) {
            if ($dict['tablename'] === '') {
                continue;
            }
            // int_terms_total counts every term except removed ones, as the dictionary editor does.
            $terms_table = $quoted_table_name($dict['tablename']);
            $query(
                'UPDATE ' . $table('dict') . ' SET int_terms = (SELECT COUNT(*) FROM '
                . $terms_table . ' WHERE id_status = 1 AND date_created <= ?),'
                . ' int_terms_total = (SELECT COUNT(*) FROM '
                . $terms_table . ' WHERE id_status <> 3 AND date_created <= ?) WHERE id = ?',
                [$cutoff, $cutoff, (int) $dict['id']],
                false
            );
        }

        // Repairing an already-current installation preserves its existing theme.
        if ($import_intelligence && !$this->import_visual_themes_file(__DIR__ . '/../xml/visual-themes_intelligence_2026-12[Dec]-15.xml')) {
            $fail($t->_(20111));
        }
        if (!$this->refresh_gw_admin_search_theme(true)) {
            $fail($t->_(20106));
        }
        $convert_theme_templates($now);
        // 1.8.17: the XHTML Content-Type option was removed. Keys may be stored legacy-encoded.
        $query(
            'DELETE FROM ' . $table('settings') . ' WHERE settings_key IN (?, ?)',
            ['is_use_xhtml', 'is\\_use\\_xhtml'],
            false
        );
        // 1.8.17: the e-mail subject prefix carries its own separator and mail code no longer adds a space.
        // Store the space in a prefix that has none, so existing subjects keep it. Keys may be stored legacy-encoded.
        $query(
            'UPDATE ' . $table('settings') . " SET settings_val = CONCAT(settings_val, ' ')"
            . " WHERE settings_key IN (?, ?) AND settings_val <> '' AND settings_val NOT LIKE '% '",
            ['mail_subject_prefix', 'mail\\_subject\\_prefix'],
            false
        );
    };
    $reindex_search_index = static function (int $cursor) use ($query, $table): array {
        require_once __DIR__ . '/../../lib/class.case.php';
        require_once __DIR__ . '/../../inc/func.text.inc.php';
        if (!isset($GLOBALS['oCase']) || !is_object($GLOBALS['oCase'])) {
            $GLOBALS['oCase'] = new gwv_casemap([1, 2, 3, 4, 5, 6, 7, 8], [1, 2, 3, 4, 5]);
            $GLOBALS['oCase']->set_replace_sp(['--' => ' ', '-' => ' ', '[' => '[', ']' => ']']);
            $GLOBALS['oCase']->encoding = 'UTF-8';
        }
        $wordlist = $table('wordlist');
        $wordmap = $table('wordmap');
        $batch_size = 1000;
        $started = microtime(true);
        $done = false;
        while (true) {
            $rows = $query(
                'SELECT `word_id`, `word_text` FROM ' . $wordlist
                . ' WHERE `word_id` > ? ORDER BY `word_id` LIMIT ' . $batch_size,
                [$cursor]
            )->result_array();
            if (empty($rows)) {
                $done = true;
                break;
            }
            foreach ($rows as $row) {
                $word_id = (int) $row['word_id'];
                $cursor = max($cursor, $word_id);
                $old_text = (string) $row['word_text'];
                $new_text = text_normalize($old_text);
                if (!is_string($new_text) || $new_text === $old_text) {
                    continue;
                }
                if ($new_text === '') {
                    $query('DELETE FROM ' . $wordmap . ' WHERE `word_id` = ?', [$word_id], false);
                    $query('DELETE FROM ' . $wordlist . ' WHERE `word_id` = ?', [$word_id], false);
                    continue;
                }
                $target = $query(
                    'SELECT `word_id` FROM ' . $wordlist
                    . ' WHERE `word_text` = ? AND `word_id` <> ? LIMIT 1',
                    [$new_text, $word_id]
                )->row_array();
                if (!empty($target['word_id'])) {
                    $target_id = (int) $target['word_id'];
                    $query(
                        'UPDATE ' . $wordmap . ' SET `word_id` = ? WHERE `word_id` = ?',
                        [$target_id, $word_id],
                        false
                    );
                    $query('DELETE FROM ' . $wordlist . ' WHERE `word_id` = ?', [$word_id], false);
                } else {
                    $query(
                        'UPDATE ' . $wordlist . ' SET `word_text` = ? WHERE `word_id` = ?',
                        [$new_text, $word_id],
                        false
                    );
                }
            }
            if (count($rows) < $batch_size) {
                $done = true;
                break;
            }
            if ((microtime(true) - $started) >= 2.0) {
                break;
            }
        }
        if ($done) {
            $query('DELETE FROM ' . $table('search_results'), false, false);
        }
        return [$cursor, $done];
    };
    $message = $complete ? $this->oTkit->_(20016) : '';
    if (!$complete && $source === $target) {
        $message = $t->_(20107);
    }
    if ($post && !$complete) {
        if ($progress === null) {
            $progress = ['source' => $source, 'target' => $target, 'theme_files' => $theme_files, 'next' => 0, 'search_cursor' => 0];
            $message = $this->oTkit->_(20087);
        } elseif ($progress['next'] === 0) {
            $apply_basic_schema($schema);
            $progress['next']++;
            $message = $this->oTkit->_(20089);
        } elseif ($progress['next'] <= count($themes)) {
            $ensure_innodb($schema, 'theme');
            $ensure_innodb($schema, 'theme_settings');
            if (!$this->import_visual_themes_file($themes[$progress['next'] - 1])) {
                $fail($t->_(20111));
            }
            $message = $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20011)
                . ' (' . $progress['next'] . '/' . count($themes) . ').';
            $progress['next']++;
        } elseif ($progress['next'] == count($themes) + 1) {
            if (!$status_ready) {
                $apply_status_schema($schema);
                if (!$status_schema_ready($schema)) {
                    $fail($t->_(20108));
                }
            }
            $progress['next']++;
            $message = $t->_(20112);
        } elseif (!$status_ready) {
            // A previous run can sit past this step with the status schema still missing.
            $progress['next'] = count($themes) + 1;
            $message = $t->_(20113);
        } elseif ($progress['next'] == count($themes) + 2) {
            foreach (['wordlist', 'wordmap', 'search_results'] as $name) {
                $ensure_innodb($schema, $name);
            }
            $cursor = isset($progress['search_cursor']) ? (int) $progress['search_cursor'] : 0;
            [$cursor, $reindex_done] = $reindex_search_index($cursor);
            $progress['search_cursor'] = $cursor;
            if ($reindex_done) {
                $progress['next']++;
                $message = $t->_(20121);
            } else {
                $message = $t->_(20120);
            }
        } else {
            // Finish the user DDL before the transaction connection touches these tables.
            gw_upgrade_user_settings_storage($schema_query, $table('users'));
            gw_upgrade_user_settings_storage($schema_query, $table('users'), 'user_perm');
            gw_upgrade_user_columns($schema_query, $table);
            if (!$user_schema_ready()) {
                $fail($t->_(20117));
            }
            // Older checkpoints may have skipped some of the required schema checks.
            if (!$basic_schema_ready($schema)) {
                $apply_basic_schema($schema);
                if (!$basic_schema_ready($schema)) {
                    $fail($t->_(20117));
                }
            }
            foreach (['dict', 'theme', 'theme_settings', 'abbr'] as $name) {
                $ensure_innodb($schema, $name);
            }
            $finalize_statuses_and_themes($source !== $target || !$has_intelligence($schema));
            $apply_tvs_menu();
            if (!$tvs_menu_ready()) {
                $fail($t->_(20117));
            }
            $grant_admin_tvs();
            gw_disable_guest_credentials($query, $table);
            if (!$admin_tvs_ready() || !gw_guest_credentials_disabled($query, $table)) {
                $fail($t->_(20117));
            }
            include_once __DIR__ . '/../../inc/func.flags.inc.php';
            foreach (gw_get_default_lang_flags() as $id_abbr => $flag_code) {
                $query(
                    'UPDATE ' . $table('abbr')
                    . " SET `flag_code` = ? WHERE `id_abbr` = ? AND `id_group` = 4 AND `flag_code` = ''",
                    [$flag_code, $id_abbr],
                    false
                );
            }
            // 1.8.18: an abbreviation bound to a dictionary that no longer exists becomes common.
            $query(
                'UPDATE ' . $table('abbr') . ' SET `id_dict` = 0 WHERE ' . $orphan_abbr,
                false,
                false
            );
            if (!$has_intelligence($db) || $has_orphan_abbr($db)) {
                $fail($t->_(20117));
            }
            if ($source !== $target) {
                $query('UPDATE ' . $table('settings') . ' SET settings_val = ? WHERE settings_key = ?', [$target, 'version']);
                if ($db->affected_rows() !== 1) {
                    $fail($t->_(20090));
                }
            }
            $query('INSERT INTO ' . $table('settings') . ' (settings_key, settings_val) VALUES (?, ?)'
                . ' ON DUPLICATE KEY UPDATE settings_val = ?', [$completion_key, $target, $target]);
            $query('DELETE FROM ' . $table('settings') . ' WHERE settings_key = ?', [$progress_key]);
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
        $lock_file = $this->g('file_lock');
        if (!is_file($lock_file) && (!@touch($lock_file) || !is_file($lock_file))) {
            $fail($t->_(20116));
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
        $message = $t->_(20117);
    } else {
        $message = $error->getMessage();
    }
    if ($resumable) {
        $message .= ' ' . $t->_(20118);
    }
    http_response_code(503);
} finally {
    if (isset($schema) && $schema !== $db) {
        $schema->close();
    }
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
        $content .= '<p class="state-warning">' . $escape($t->_(20126)) . '</p>';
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
        . ' <button type="submit" class="submitok">' . $escape($label) . '</button>'
        . '</div></form>'
    );
} else {
    if ($post && !isset($error) && $complete) {
        $content .= '<p><a href="../">Glossword</a> | <a href="../gw_login.php">' . $this->oTkit->_(20088) . '</a></p>';
    }
    $this->oTpl->addVal('v:text_inside', $content);
}
