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
$sources = ['1.8.9', '1.8.10', '1.8.11', '1.8.12', '1.8.13', '1.8.14', '1.8.15', '1.8.16', '1.8.17', '1.8.18'];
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
                // Older installers could store the login as entered, without the legacy encoding.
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
    require_once __DIR__ . '/../includes/tvs-migration.php';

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
    // Every update reimports all bundled themes, so a theme fix reaches existing sites.
    $themes = $this->get_visual_theme_files();
    if (!$themes) {
        $fail($t->_(20103));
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
    // Databases created by 1.8.12 and earlier keep a tinyint abbreviation ID. New rows need a wider key.
    $abbr_id_ready = static function ($connection) use ($db, $run_query): bool {
        $row = $run_query(
            $connection,
            'SELECT DATA_TYPE AS data_type FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$db->dbprefix('abbr'), 'id_abbr']
        )->row_array();
        return in_array(strtolower((string) ($row['data_type'] ?? '')), ['int', 'bigint'], true);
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
    // 1.8.18: the interface language registry replaces locale codes in abbr_phrase.id_lang.
    $languages_schema_ready = static function ($connection) use ($db, $run_query): bool {
        $columns = ['id_lang', 'locale_code', 'lang_name', 'lang_native', 'region', 'direction', 'is_active'];
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $row = $run_query(
            $connection,
            'SELECT COUNT(*) AS n FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (' . $placeholders . ')',
            array_merge([$db->dbprefix('languages')], $columns)
        )->row_array();
        return (int) ($row['n'] ?? 0) === count($columns);
    };
    $apply_languages_schema = static function ($connection) use (
        $db,
        $table,
        $languages_schema_ready,
        $run_query,
        $column_exists,
        $fail,
        $t
    ): void {
        $languages_table = $table('languages');
        if (!$languages_schema_ready($connection)) {
            $run_query(
                $connection,
                'CREATE TABLE IF NOT EXISTS ' . $languages_table . ' ('
                . '`id_lang` int(10) unsigned NOT NULL AUTO_INCREMENT,'
                . '`locale_code` varchar(35) NOT NULL,'
                . '`lang_name` varchar(128) NOT NULL,'
                . '`lang_native` varchar(128) DEFAULT NULL,'
                . '`region` char(3) DEFAULT NULL,'
                . "`direction` enum('ltr','rtl') NOT NULL DEFAULT 'ltr',"
                . '`is_active` tinyint(1) unsigned NOT NULL DEFAULT 1,'
                . '`is_default` tinyint(1) unsigned NOT NULL DEFAULT 0,'
                . 'PRIMARY KEY (`id_lang`),'
                . 'UNIQUE KEY `uq_languages_locale_code` (`locale_code`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
                false,
                false
            );
            if (!$languages_schema_ready($connection)) {
                $fail($t->_(20117));
            }
        }
        if (!$column_exists($connection, $languages_table, 'is_default')) {
            $run_query(
                $connection,
                'ALTER TABLE ' . $languages_table
                . ' ADD COLUMN `is_default` tinyint(1) unsigned NOT NULL DEFAULT 0',
                false,
                false
            );
        }

        /* Locales shipped with the application. */
        $shipped = [
            'en-utf8' => ['English', 'American', 'US', 'ltr'],
            'es-utf8' => ['Spanish', 'Español', 'ES', 'ltr'],
            'ka-utf8' => ['Georgian', 'ქართული', 'GE', 'ltr'],
            'lt-utf8' => ['Lithuanian', 'Lietuvių', 'LT', 'ltr'],
            'ru-utf8' => ['Russian', 'Русский', 'RU', 'ltr'],
        ];
        $codes = [];
        // Languages added by the site owner were available on the site, so they stay active.
        $installed = [];
        foreach (array_keys($shipped) as $code) {
            $codes[$code] = true;
        }
        foreach (glob(__DIR__ . '/../../gw_locale/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $code = basename($dir);
            if (preg_match('/\A[a-z0-9_\-]{1,35}\z/i', $code)) {
                $codes[$code] = true;
                $installed[$code] = is_file($dir . '/global.php');
            }
        }
        $default_locale = '';
        $default_row = $run_query(
            $connection,
            'SELECT settings_val FROM ' . $table('settings') . ' WHERE settings_key IN (?, ?)',
            // Settings keys are usually stored with the legacy encoding.
            ['locale\\_name', 'locale_name']
        )->row_array();
        if (!empty($default_row['settings_val'])) {
            $default_locale = trim((string) $default_row['settings_val']);
            $codes[$default_locale] = true;
        }
        /* Locale codes stored by the phrase tables before the migration. */
        foreach (['abbr_phrase', 'topics_phrase', 'pages_phrase'] as $name) {
            $quoted = $table($name);
            $exists = $run_query(
                $connection,
                'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$db->dbprefix($name)]
            )->row_array();
            if (!$exists) {
                continue;
            }
            $type = strtolower((string) ($run_query(
                $connection,
                'SHOW COLUMNS FROM ' . $quoted . ' WHERE Field = ?',
                ['id_lang']
            )->row_array()['Type'] ?? ''));
            if (!str_contains($type, 'char') && !str_contains($type, 'text')) {
                continue;
            }
            $rows = $run_query($connection, 'SELECT DISTINCT `id_lang` FROM ' . $quoted)->result_array();
            foreach ($rows as $row) {
                $code = trim((string) ($row['id_lang'] ?? ''));
                if ($code !== '') {
                    $codes[$code] = true;
                }
            }
        }
        foreach (array_keys($codes) as $code) {
            $exists = $run_query(
                $connection,
                'SELECT id_lang FROM ' . $languages_table . ' WHERE locale_code = ? LIMIT 1',
                [$code]
            )->row_array();
            if ($exists) {
                continue;
            }
            $meta = $shipped[$code] ?? [$code, null, null, 'ltr'];
            $run_query(
                $connection,
                'INSERT INTO ' . $languages_table
                . ' (locale_code, lang_name, lang_native, region, direction, is_active, is_default)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $code,
                    $meta[0],
                    $meta[1],
                    $meta[2],
                    $meta[3],
                    isset($shipped[$code]) || !empty($installed[$code]) ? 1 : 0,
                    $code === $default_locale ? 1 : 0,
                ],
                false
            );
        }
        if ($default_locale !== '') {
            $run_query(
                $connection,
                'UPDATE ' . $languages_table . ' SET is_active = 1, is_default = 1 WHERE locale_code = ?',
                [$default_locale],
                false
            );
        }
    };
    $abbr_phrase_lang_ready = static function ($connection) use ($db, $table, $run_query): bool {
        $row = $run_query(
            $connection,
            'SHOW COLUMNS FROM ' . $table('abbr_phrase') . ' WHERE Field = ?',
            ['id_lang']
        )->row_array();
        $type = strtolower((string) ($row['Type'] ?? ''));
        if ($type === '' || str_contains($type, 'char') || str_contains($type, 'text')) {
            return false;
        }
        return (bool) $run_query(
            $connection,
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_SCHEMA = DATABASE()'
            . ' AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ? LIMIT 1',
            [$db->dbprefix('abbr_phrase'), 'id_lang', $db->dbprefix('languages'), 'id_lang']
        )->row_array();
    };
    $apply_abbr_phrase_lang_schema = static function ($connection) use (
        $db,
        $table,
        $column_exists,
        $languages_schema_ready,
        $abbr_phrase_lang_ready,
        $apply_languages_schema,
        $ensure_innodb,
        $run_query,
        $fail,
        $t
    ): void {
        if ($abbr_phrase_lang_ready($connection)) {
            if (!$column_exists($connection, $table('languages'), 'is_default')) {
                $apply_languages_schema($connection);
            }
            return;
        }
        $apply_languages_schema($connection);
        if (!$languages_schema_ready($connection)) {
            $fail($t->_(20117));
        }
        $ensure_innodb($connection, 'languages');
        $ensure_innodb($connection, 'abbr_phrase');
        $abbr_phrase = $table('abbr_phrase');
        $row = $run_query(
            $connection,
            'SHOW COLUMNS FROM ' . $abbr_phrase . ' WHERE Field = ?',
            ['id_lang']
        )->row_array();
        $type = strtolower((string) ($row['Type'] ?? ''));
        if ($type === '' || str_contains($type, 'char') || str_contains($type, 'text')) {
            if (!$column_exists($connection, $abbr_phrase, 'id_lang_new')) {
                $run_query(
                    $connection,
                    'ALTER TABLE ' . $abbr_phrase
                    . ' ADD COLUMN `id_lang_new` int(10) unsigned DEFAULT NULL AFTER `id_abbr`',
                    false,
                    false
                );
            }
            $run_query(
                $connection,
                'UPDATE ' . $abbr_phrase . ' AS b JOIN ' . $table('languages') . ' AS l ON l.locale_code = b.id_lang'
                . ' SET b.id_lang_new = l.id_lang WHERE b.id_lang_new IS NULL',
                false,
                false
            );
            $unmapped = $run_query(
                $connection,
                'SELECT COUNT(*) AS n FROM ' . $abbr_phrase . ' WHERE id_lang_new IS NULL'
            )->row_array();
            if ((int) ($unmapped['n'] ?? 0) > 0) {
                $fail($t->_(20117));
            }
            $run_query(
                $connection,
                'ALTER TABLE ' . $abbr_phrase
                . ' DROP COLUMN `id_lang`,'
                . ' CHANGE COLUMN `id_lang_new` `id_lang` int(10) unsigned NOT NULL',
                false,
                false
            );
        }
        // Index names are table-local; the foreign key name must also fit with a legacy 46-character prefix.
        $has_index = (bool) $run_query(
            $connection,
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ? AND COLUMN_NAME = ? AND SEQ_IN_INDEX = 1 LIMIT 1',
            [$db->dbprefix('abbr_phrase'), 'id_lang']
        )->row_array();
        $fk_name = 'fk_' . str_replace('`', '``', $db->dbprefix('abbr_lang'));
        $run_query(
            $connection,
            'ALTER TABLE ' . $abbr_phrase . ($has_index ? ' ' : ' ADD KEY `idx_abbr_phrase_lang` (`id_lang`), ')
            . 'ADD CONSTRAINT `' . $fk_name . '` FOREIGN KEY (`id_lang`) REFERENCES ' . $table('languages') . ' (`id_lang`)',
            false,
            false
        );
        if (!$abbr_phrase_lang_ready($connection)) {
            $fail($t->_(20117));
        }
    };
    $abbr_phrase_text_ready = static function ($connection) use ($db, $run_query): bool {
        $rows = $run_query(
            $connection,
            'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (?, ?)',
            [$db->dbprefix('abbr_phrase'), 'abbr_short', 'abbr_long']
        )->result_array();
        $types = [];
        foreach ($rows as $row) {
            $types[(string) ($row['COLUMN_NAME'] ?? '')] = strtolower((string) ($row['DATA_TYPE'] ?? ''));
        }
        $text_types = ['tinytext', 'text', 'mediumtext', 'longtext'];
        return in_array($types['abbr_short'] ?? '', $text_types, true)
            && in_array($types['abbr_long'] ?? '', $text_types, true);
    };
    // 1.8.18: abbreviation text columns are stored as text instead of binary blobs.
    $apply_abbr_phrase_text_schema = static function ($connection) use (
        $abbr_phrase_text_ready,
        $ensure_innodb,
        $table,
        $run_query,
        $fail,
        $t
    ): void {
        if ($abbr_phrase_text_ready($connection)) {
            return;
        }
        $ensure_innodb($connection, 'abbr_phrase');
        $run_query(
            $connection,
            'ALTER TABLE ' . $table('abbr_phrase')
            . ' MODIFY `abbr_short` tinytext NOT NULL, MODIFY `abbr_long` tinytext NOT NULL',
            false,
            false
        );
        if (!$abbr_phrase_text_ready($connection)) {
            $fail($t->_(20117));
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
    $dict_table_name_ready = static function ($connection) use ($db, $run_query): bool {
        $row = $run_query(
            $connection,
            'SELECT CHARACTER_MAXIMUM_LENGTH AS max_length FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$db->dbprefix('dict'), 'tablename']
        )->row_array();
        return (int) ($row['max_length'] ?? 0) >= 64;
    };
    $basic_schema_ready = static function ($connection) use (
        $table,
        $column_exists,
        $password_column,
        $has_abbr_flag_column,
        $abbr_id_ready,
        $has_captcha_token_column,
        $pages_schema_ready,
        $counter_columns,
        $db,
        $run_query,
        $languages_schema_ready,
        $abbr_phrase_lang_ready,
        $abbr_phrase_text_ready,
        $dict_table_name_ready
    ): bool {
        if ($password_column($connection) < 255 || !$has_abbr_flag_column($connection)
            || !$abbr_id_ready($connection)
            || !$has_captcha_token_column($connection) || !$pages_schema_ready($connection)
            || !$column_exists($connection, $table('virtual_keyboard'), 'is_index_page')
            || !$languages_schema_ready($connection) || !$column_exists($connection, $table('languages'), 'is_default')
            || !$abbr_phrase_lang_ready($connection) || !$abbr_phrase_text_ready($connection)
            || !$dict_table_name_ready($connection)) {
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
        $abbr_id_ready,
        $table,
        $apply_counter_columns,
        $apply_captcha_schema,
        $apply_pages_schema,
        $apply_vkbd_schema,
        $apply_abbr_phrase_lang_schema,
        $apply_abbr_phrase_text_schema,
        $dict_table_name_ready,
        $run_query,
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
        if (!$abbr_id_ready($connection)) {
            $run_query(
                $connection,
                'ALTER TABLE ' . $table('abbr') . ' MODIFY COLUMN `id_abbr` int(10) unsigned NOT NULL AUTO_INCREMENT',
                false,
                false
            );
            if (!$abbr_id_ready($connection)) {
                $fail($t->_(20117));
            }
        }
        $apply_counter_columns($connection);
        $apply_captcha_schema($connection);
        $apply_pages_schema($connection);
        $apply_vkbd_schema($connection);
        $apply_abbr_phrase_lang_schema($connection);
        $apply_abbr_phrase_text_schema($connection);
        if (!$dict_table_name_ready($connection)) {
            $run_query(
                $connection,
                'ALTER TABLE ' . $table('dict') . " MODIFY COLUMN `tablename` varchar(64) NOT NULL DEFAULT ''",
                false,
                false
            );
        }
    };
    $tvs_schema_ready = static function ($connection) use ($db, $run_query, $column_exists, $table): bool {
        $row = $run_query(
            $connection,
            'SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . " AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN (?, ?, ?)",
            array_map([$db, 'dbprefix'], ['pid', 'pid_meta', 'tvs'])
        )->row_array();
        return (int) $row['n'] === 3 && $column_exists($connection, $table('tvs'), 'is_custom');
    };
    $languages_menu_ready = static function () use ($query, $table): bool {
        $row = $query(
            'SELECT COUNT(DISTINCT a.aname_sys) AS n FROM ' . $table('component') . ' AS c'
            . ' JOIN ' . $table('component_map') . ' AS m ON m.id_component = c.id_component'
            . ' JOIN ' . $table('component_actions') . ' AS a ON a.id_action = m.id_action'
            . " WHERE c.id_component_name = 'languages' AND a.aname_sys IN ('browse', 'add', 'edit', 'remove')"
        )->row_array();
        return (int) $row['n'] === 4;
    };
    $apply_languages_menu = static function () use ($query, $table): void {
        $component = $table('component');
        $map = $table('component_map');
        $query(
            'INSERT INTO ' . $component . ' (id_component_name, is_active, int_sort, vv1, vv2, vv3, cname)'
            . " SELECT 'languages', 1, 116, 1, 8, 18, 'interface_languages'"
            . " WHERE NOT EXISTS (SELECT 1 FROM " . $component . " WHERE id_component_name = 'languages')",
            false,
            false
        );
        $query(
            'INSERT INTO ' . $map . ' (id_component, id_action, is_active_map, is_in_menu, int_sort, req_permission_map)'
            . " SELECT c.id_component, a.id_action, 1, a.aname_sys IN ('browse', 'add'),"
            . " CASE a.aname_sys WHEN 'browse' THEN 10 WHEN 'add' THEN 20 WHEN 'edit' THEN 30 ELSE 40 END, ':is-tvs:'"
            . ' FROM ' . $component . ' AS c CROSS JOIN ' . $table('component_actions') . ' AS a'
            . ' LEFT JOIN ' . $map . ' AS m ON m.id_component = c.id_component AND m.id_action = a.id_action'
            . " WHERE c.id_component_name = 'languages' AND a.aname_sys IN ('browse', 'add', 'edit', 'remove') AND m.id IS NULL",
            false,
            false
        );
    };
    $tvs_menu_ready = static function () use ($query, $table): bool {
        $row = $query(
            'SELECT COUNT(DISTINCT ca.aname_sys) AS n FROM ' . $table('component') . ' AS c'
            . ' JOIN ' . $table('component_map') . ' AS cm ON cm.id_component = c.id_component'
            . ' JOIN ' . $table('component_actions') . ' AS ca ON ca.id_action = cm.id_action'
            . " WHERE c.id_component_name = 'tvs' AND ca.aname_sys IN ('browse', 'import', 'export')"
            . " AND cm.is_active_map = 1 AND cm.req_permission_map = ':is-tvs:'"
        )->row_array();
        return (int) $row['n'] === 3;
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
            . ' WHERE id_component = ? AND id_action NOT IN (SELECT id_action FROM ' . $table('component_actions')
            . " WHERE aname_sys IN ('import', 'export'))",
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
        $query(
            'INSERT INTO ' . $table('component_map')
            . ' (id_component, id_action, is_active_map, is_in_menu, int_sort, req_permission_map)'
            . " SELECT ?, a.id_action, 1, 1, CASE a.aname_sys WHEN 'import' THEN 20 ELSE 30 END, ':is-tvs:'"
            . ' FROM ' . $table('component_actions') . ' AS a'
            . ' LEFT JOIN ' . $table('component_map') . ' AS m ON m.id_component = ? AND m.id_action = a.id_action'
            . " WHERE a.aname_sys IN ('import', 'export') AND m.id IS NULL",
            [(int) $component['id_component'], (int) $component['id_component']],
            false
        );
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
    // 1.8.18: parts of speech with labels in the languages shipped with the application.
    $parts_of_speech = [
        'adv.' => [
            'en-utf8' => ['adv.', 'adverb'],
            'ru-utf8' => ['нареч.', 'наречие'],
            'es-utf8' => ['adv.', 'adverbio'],
            'ka-utf8' => ['ზმნიზ.', 'ზმნიზედა'],
            'lt-utf8' => ['prv.', 'prieveiksmis'],
        ],
        'adj.' => [
            'en-utf8' => ['adj.', 'adjective'],
            'ru-utf8' => ['прил.', 'имя прилагательное'],
            'es-utf8' => ['adj.', 'adjetivo'],
            'ka-utf8' => ['ზედს.', 'ზედსართავი სახელი'],
            'lt-utf8' => ['bdv.', 'būdvardis'],
        ],
        'conj.' => [
            'en-utf8' => ['conj.', 'conjunction'],
            'ru-utf8' => ['союз', 'союз (часть речи)'],
            'es-utf8' => ['conj.', 'conjunción'],
            'ka-utf8' => ['კავშ.', 'კავშირი'],
            'lt-utf8' => ['jng.', 'jungtukas'],
        ],
        'suff.' => [
            'en-utf8' => ['suff.', 'suffix'],
            'ru-utf8' => ['суф.', 'суффикс'],
            'es-utf8' => ['suf.', 'sufijo'],
            'ka-utf8' => ['ბოლოს.', 'ბოლოსართი'],
            'lt-utf8' => ['pries.', 'priesaga'],
        ],
        'n.' => [
            'en-utf8' => ['n.', 'noun'],
            'ru-utf8' => ['сущ.', 'имя существительное'],
            'es-utf8' => ['n.', 'nombre'],
            'ka-utf8' => ['არს.', 'არსებითი სახელი'],
            'lt-utf8' => ['dkt.', 'daiktavardis'],
        ],
        'num.' => [
            'en-utf8' => ['num.', 'numeral'],
            'ru-utf8' => ['числ.', 'числительное'],
            'es-utf8' => ['num.', 'numeral'],
            'ka-utf8' => ['რიცხვ.', 'რიცხვითი სახელი'],
            'lt-utf8' => ['sktv.', 'skaitvardis'],
        ],
        'v.refl.' => [
            'en-utf8' => ['v.refl.', 'reflexive verb'],
            'ru-utf8' => ['возвр.', 'возвратный глагол'],
            'es-utf8' => ['v.refl.', 'verbo reflexivo'],
            'ka-utf8' => ['უკუქც. ზმნ.', 'უკუქცევითი ზმნა'],
            'lt-utf8' => ['sangr. vksm.', 'sangrąžinis veiksmažodis'],
        ],
        'v.tr.' => [
            'en-utf8' => ['v.tr.', 'transitive verb'],
            'ru-utf8' => ['перех.', 'переходный глагол'],
            'es-utf8' => ['v.tr.', 'verbo transitivo'],
            'ka-utf8' => ['გარდამ. ზმნ.', 'გარდამავალი ზმნა'],
            'lt-utf8' => ['per. vksm.', 'pereinamasis veiksmažodis'],
        ],
        'v.aux.' => [
            'en-utf8' => ['v.aux.', 'auxiliary verb'],
            'ru-utf8' => ['вспом.', 'вспомогательный глагол'],
            'es-utf8' => ['v.aux.', 'verbo auxiliar'],
            'ka-utf8' => ['დამხმ. ზმნ.', 'დამხმარე ზმნა'],
            'lt-utf8' => ['pagalb. vksm.', 'pagalbinis veiksmažodis'],
        ],
        'infin.' => [
            'en-utf8' => ['infin.', 'infinitive'],
            'ru-utf8' => ['инф.', 'инфинитив, неопределенная форма глагола'],
            'es-utf8' => ['inf.', 'infinitivo'],
            'ka-utf8' => ['ინფ.', 'ინფინიტივი'],
            'lt-utf8' => ['bendr.', 'bendratis'],
        ],
        'part.' => [
            'en-utf8' => ['part.', 'participle'],
            'ru-utf8' => ['прич.', 'причастие; деепричастие'],
            'es-utf8' => ['part.', 'participio'],
            'ka-utf8' => ['მიმღეობ.', 'მიმღეობითი'],
            'lt-utf8' => ['dalyv.', 'dalyvis'],
        ],
        'interj.' => [
            'en-utf8' => ['interj.', 'interjection'],
            'ru-utf8' => ['межд.', 'междометие'],
            'es-utf8' => ['interj.', 'interjección'],
            'ka-utf8' => ['შორისდ.', 'შორისდებული'],
            'lt-utf8' => ['jaust.', 'jaustukas'],
        ],
        'prep.' => [
            'en-utf8' => ['prep.', 'preposition'],
            'ru-utf8' => ['предл.', 'предлог'],
            'es-utf8' => ['prep.', 'preposición'],
            'ka-utf8' => ['წინდ.', 'წინდებული'],
            'lt-utf8' => ['prl.', 'prielinksnis'],
        ],
        'pref.' => [
            'en-utf8' => ['pref.', 'prefix'],
            'ru-utf8' => ['прист.', 'приставка'],
            'es-utf8' => ['pref.', 'prefijo'],
            'ka-utf8' => ['თავს.', 'თავსართი'],
            'lt-utf8' => ['priešd.', 'priešdėlis'],
        ],
        'rel.pron.' => [
            'en-utf8' => ['rel.pron.', 'relative pronoun'],
            'ru-utf8' => ['относит.', 'относительное местоимение, относительное наречие'],
            'es-utf8' => ['pron.rel.', 'pronombre relativo'],
            'ka-utf8' => ['მიმართ. ნაცვ.', 'მიმართებითი ნაცვალსახელი'],
            'lt-utf8' => ['sant. įv.', 'santykinis įvardis'],
        ],
        'pron.' => [
            'en-utf8' => ['pron.', 'pronoun'],
            'ru-utf8' => ['мест.', 'местоимение'],
            'es-utf8' => ['pron.', 'pronombre'],
            'ka-utf8' => ['ნაცვ.', 'ნაცვალსახელი'],
            'lt-utf8' => ['įv.', 'įvardis'],
        ],
        'v.' => [
            'en-utf8' => ['v.', 'verb'],
            'ru-utf8' => ['гл.', 'глагол'],
            'es-utf8' => ['v.', 'verbo'],
            'ka-utf8' => ['ზმნ.', 'ზმნა'],
            'lt-utf8' => ['vksm.', 'veiksmažodis'],
        ],
        'v.intr.' => [
            'en-utf8' => ['v.intr.', 'intransitive verb'],
            'ru-utf8' => ['неперех.', 'непереходный глагол'],
            'es-utf8' => ['v.intr.', 'verbo intransitivo'],
            'ka-utf8' => ['გარდაუვ. ზმნ.', 'გარდაუვალი ზმნა'],
            'lt-utf8' => ['neper. vksm.', 'nepereinamasis veiksmažodis'],
        ],
        'v.impers.' => [
            'en-utf8' => ['v.impers.', 'impersonal verb'],
            'ru-utf8' => ['безл.', 'безличный глагол'],
            'es-utf8' => ['v.impers.', 'verbo impersonal'],
            'ka-utf8' => ['უპირო ზმნ.', 'უპირო ზმნა'],
            'lt-utf8' => ['beasm. vksm.', 'beasmenis veiksmažodis'],
        ],
        'art.' => [
            'en-utf8' => ['art.', 'article'],
            'ru-utf8' => ['арт.', 'артикль'],
            'es-utf8' => ['art.', 'artículo'],
            'ka-utf8' => ['არტ.', 'არტიკლი'],
            'lt-utf8' => ['art.', 'artikelis'],
        ],
        'm.' => [
            'en-utf8' => ['m.', 'masculine'],
            'ru-utf8' => ['муж.', 'мужской род'],
            'es-utf8' => ['m.', 'masculino'],
            'ka-utf8' => ['მამრ.', 'მამრობითი'],
            'lt-utf8' => ['vyr. g.', 'vyriškoji giminė'],
        ],
        'f.' => [
            'en-utf8' => ['f.', 'feminine'],
            'ru-utf8' => ['жен.', 'женский род'],
            'es-utf8' => ['f.', 'femenino'],
            'ka-utf8' => ['მდედრ.', 'მდედრობითი'],
            'lt-utf8' => ['mot. g.', 'moteriškoji giminė'],
        ],
        'neut.' => [
            'en-utf8' => ['neut.', 'neuter'],
            'ru-utf8' => ['ср.', 'средний род'],
            'es-utf8' => ['neut.', 'neutro'],
            'ka-utf8' => ['საშ.', 'საშუალო'],
            'lt-utf8' => ['bev. g.', 'bevardė giminė'],
        ],
        'sing.' => [
            'en-utf8' => ['sing.', 'singular'],
            'ru-utf8' => ['ед.', 'единственное число'],
            'es-utf8' => ['sing.', 'singular'],
            'ka-utf8' => ['მხოლ.', 'მხოლოობითი'],
            'lt-utf8' => ['vns.', 'vienaskaita'],
        ],
        'pl.' => [
            'en-utf8' => ['pl.', 'plural'],
            'ru-utf8' => ['мн.', 'множественное число'],
            'es-utf8' => ['pl.', 'plural'],
            'ka-utf8' => ['მრავლ.', 'მრავლობითი'],
            'lt-utf8' => ['dgs.', 'daugiskaita'],
        ],
        'imper.' => [
            'en-utf8' => ['imper.', 'imperative'],
            'ru-utf8' => ['повел.', 'повелительное наклонение'],
            'es-utf8' => ['imper.', 'imperativo'],
            'ka-utf8' => ['ბრძან.', 'ბრძანებითი'],
            'lt-utf8' => ['liep. nuos.', 'liepiamoji nuosaka'],
        ],
        'ger.' => [
            'en-utf8' => ['ger.', 'gerund'],
            'ru-utf8' => ['гер.', 'герундий'],
            'es-utf8' => ['ger.', 'gerundio'],
            'ka-utf8' => ['გერუნდ.', 'გერუნდი'],
            'lt-utf8' => ['gerund.', 'gerundijus'],
        ],
        'comp.' => [
            'en-utf8' => ['comp.', 'comparative'],
            'ru-utf8' => ['сравн.', 'сравнительная степень'],
            'es-utf8' => ['comp.', 'comparativo'],
            'ka-utf8' => ['შედარ.', 'შედარებითი'],
            'lt-utf8' => ['aukšt. l.', 'aukštesnysis laipsnis'],
        ],
        'superl.' => [
            'en-utf8' => ['superl.', 'superlative'],
            'ru-utf8' => ['прев.', 'превосходная степень'],
            'es-utf8' => ['superl.', 'superlativo'],
            'ka-utf8' => ['აღმატ.', 'აღმატებითი'],
            'lt-utf8' => ['aukšč. l.', 'aukščiausiasis laipsnis'],
        ],
        'abbr.' => [
            'en-utf8' => ['abbr.', 'abbreviation'],
            'ru-utf8' => ['сокр.', 'сокращение'],
            'es-utf8' => ['abbr.', 'abreviatura'],
            'ka-utf8' => ['აბრევ.', 'აბრევიატურა'],
            'lt-utf8' => ['santr.', 'santrumpa'],
        ],
        'dim.' => [
            'en-utf8' => ['dim.', 'diminutive'],
            'ru-utf8' => ['уменьш.', 'уменьшительная форма'],
            'es-utf8' => ['dim.', 'diminutivo'],
            'ka-utf8' => ['კნინ.', 'კნინობითი'],
            'lt-utf8' => ['mal.', 'malybinis žodis'],
        ],
        'indecl.' => [
            'en-utf8' => ['indecl.', 'indeclinable'],
            'ru-utf8' => ['нескл.', 'несклоняемое'],
            'es-utf8' => ['indecl.', 'indeclinable'],
            'ka-utf8' => ['უცვლ.', 'უცვლელი'],
            'lt-utf8' => ['nekait.', 'nekaitomas'],
        ],
        'poss.' => [
            'en-utf8' => ['poss.', 'possessive'],
            'ru-utf8' => ['притяж.', 'притяжательное местоимение'],
            'es-utf8' => ['poss.', 'posesivo'],
            'ka-utf8' => ['კუთვნ. ნაცვ.', 'კუთვნილებითი ნაცვალსახელი'],
            'lt-utf8' => ['sav. įv.', 'savybinis įvardis'],
        ],
        'subj.' => [
            'en-utf8' => ['subj.', 'subjunctive'],
            'ru-utf8' => ['сослаг.', 'сослагательное наклонение'],
            'es-utf8' => ['subj.', 'subjuntivo'],
            'ka-utf8' => ['ქვემდებ. კილო', 'ქვემდებარებითი კილო'],
            'lt-utf8' => ['tar. nuos.', 'tariamoji nuosaka'],
        ],
    ];
    $parts_of_speech_state = static function () use ($query, $table): array {
        $languages = [];
        foreach (['en-utf8', 'ru-utf8', 'es-utf8', 'ka-utf8', 'lt-utf8'] as $locale_code) {
            $row = $query(
                'SELECT id_lang FROM ' . $table('languages') . ' WHERE locale_code = ? LIMIT 1',
                [$locale_code]
            )->row_array();
            if (!empty($row['id_lang'])) {
                $languages[$locale_code] = (int) $row['id_lang'];
            }
        }
        $by_english = [];
        $has = [];
        if (!empty($languages['en-utf8'])) {
            foreach ($query(
                'SELECT a.id_abbr, b.id_lang, LOWER(TRIM(b.abbr_short)) AS abbr_short'
                . ' FROM ' . $table('abbr') . ' AS a'
                . ' JOIN ' . $table('abbr_phrase') . ' AS b ON b.id_abbr = a.id_abbr'
                . ' WHERE a.id_group = 1'
            )->result_array() as $row) {
                $id_abbr = (int) $row['id_abbr'];
                $has[$id_abbr][(int) $row['id_lang']] = true;
                if ((int) $row['id_lang'] === $languages['en-utf8']) {
                    $by_english[strtolower(trim((string) $row['abbr_short']))] = $id_abbr;
                }
            }
        }
        return [$languages, $by_english, $has];
    };
    $parts_of_speech_ready = static function () use ($parts_of_speech, $parts_of_speech_state): bool {
        [$languages, $by_english, $has] = $parts_of_speech_state();
        if (empty($languages['en-utf8'])) {
            return false;
        }
        foreach (array_keys($parts_of_speech) as $english_short) {
            $id_abbr = $by_english[strtolower($english_short)] ?? 0;
            if ($id_abbr < 1) {
                return false;
            }
            foreach ($languages as $locale_code => $id_lang) {
                if (!isset($has[$id_abbr][$id_lang])) {
                    return false;
                }
            }
        }
        return true;
    };
    $apply_parts_of_speech = static function () use (
        $query,
        $table,
        $db,
        $parts_of_speech,
        $parts_of_speech_state,
        $parts_of_speech_ready,
        $fail,
        $t
    ): void {
        if ($parts_of_speech_ready()) {
            return;
        }
        [$languages, $by_english, $has] = $parts_of_speech_state();
        if (empty($languages['en-utf8'])) {
            $fail($t->_(20117));
        }
        foreach ($parts_of_speech as $english_short => $translations) {
            $key = strtolower($english_short);
            $id_abbr = $by_english[$key] ?? 0;
            if ($id_abbr < 1) {
                $query(
                    'INSERT INTO ' . $table('abbr')
                    . " (`is_active`, `id_dict`, `id_group`, `flag_code`) VALUES (1, 0, 1, '')",
                    false,
                    false
                );
                $id_abbr = (int) $db->insert_id();
                if ($id_abbr < 1) {
                    $fail($t->_(20117));
                }
                $by_english[$key] = $id_abbr;
                $has[$id_abbr] = [];
            }
            foreach ($languages as $locale_code => $id_lang) {
                if (isset($has[$id_abbr][$id_lang])) {
                    continue;
                }
                $pair = $translations[$locale_code] ?? null;
                if (!is_array($pair)) {
                    continue;
                }
                $query(
                    'INSERT INTO ' . $table('abbr_phrase')
                    . ' (`id_abbr`, `id_lang`, `abbr_short`, `abbr_long`) VALUES (?, ?, ?, ?)',
                    [$id_abbr, $id_lang, $pair[0], $pair[1]],
                    false
                );
                $has[$id_abbr][$id_lang] = true;
            }
        }
        if (!$parts_of_speech_ready()) {
            $fail($t->_(20117));
        }
    };
    // 1.8.18: Lithuanian and Georgian labels for the bundled abbreviations.
    $abbreviation_translations = [
        2 => [
            'lt-utf8' => ['anat.', 'anatomija'],
            'ka-utf8' => ['ანატ.', 'ანატომია'],
        ],
        3 => [
            'lt-utf8' => ['archit.', 'architektūra'],
            'ka-utf8' => ['არქიტ.', 'არქიტექტურა'],
        ],
        4 => [
            'lt-utf8' => ['archeol.', 'archeologija'],
            'ka-utf8' => ['არქეოლ.', 'არქეოლოგია'],
        ],
        5 => [
            'lt-utf8' => ['astron.', 'astronomija'],
            'ka-utf8' => ['ასტრონ.', 'ასტრონომია'],
        ],
        6 => [
            'lt-utf8' => ['bot.', 'botanika'],
            'ka-utf8' => ['ბოტ.', 'ბოტანიკა'],
        ],
        8 => [
            'lt-utf8' => ['paž.', 'pažodžiui'],
            'ka-utf8' => ['სიტყვ.', 'სიტყვასიტყვით'],
        ],
        10 => [
            'lt-utf8' => ['kar.', 'kariuomenė'],
            'ka-utf8' => ['სამხ.', 'სამხედრო საქმე'],
        ],
        11 => [
            'lt-utf8' => ['geogr.', 'geografija'],
            'ka-utf8' => ['გეოგრ.', 'გეოგრაფია'],
        ],
        14 => [
            'lt-utf8' => ['vns.', 'vienaskaita'],
            'ka-utf8' => ['მხოლ.', 'მხოლოობითი'],
        ],
        15 => [
            'lt-utf8' => ['mot. g.', 'moteriškoji giminė'],
            'ka-utf8' => ['მდედრ.', 'მდედრობითი'],
        ],
        17 => [
            'lt-utf8' => ['zool.', 'zoologija'],
            'ka-utf8' => ['ზოოლ.', 'ზოოლოგია'],
        ],
        20 => [
            'lt-utf8' => ['istor.', 'istorija'],
            'ka-utf8' => ['ისტ.', 'ისტორია'],
        ],
        22 => [
            'lt-utf8' => ['lingv.', 'kalbotyra'],
            'ka-utf8' => ['ენათმ.', 'ენათმეცნიერება'],
        ],
        25 => [
            'lt-utf8' => ['vyr. g.', 'vyriškoji giminė'],
            'ka-utf8' => ['მამრ.', 'მამრობითი'],
        ],
        26 => [
            'lt-utf8' => ['mat.', 'matematika'],
            'ka-utf8' => ['მათემ.', 'მათემატიკა'],
        ],
        27 => [
            'lt-utf8' => ['med.', 'medicina'],
            'ka-utf8' => ['მედ.', 'მედიცინა'],
        ],
        29 => [
            'lt-utf8' => ['dgs.', 'daugiskaita'],
            'ka-utf8' => ['მრავლ.', 'მრავლობითი'],
        ],
        31 => [
            'lt-utf8' => ['muz.', 'muzika'],
            'ka-utf8' => ['მუს.', 'მუსიკა'],
        ],
        33 => [
            'lt-utf8' => ['liaud.', 'liaudies, ne techninis'],
            'ka-utf8' => ['ხალხ.', 'ხალხური, არატექნიკური'],
        ],
        35 => [
            'lt-utf8' => ['prk.', 'perkeltine prasme'],
            'ka-utf8' => ['გადატ.', 'გადატანითი მნიშვნელობით'],
        ],
        40 => [
            'lt-utf8' => ['šnek.', 'šnekamasis žodis arba posakis'],
            'ka-utf8' => ['სასაუბ.', 'სასაუბრო სიტყვა ან გამოთქმა'],
        ],
        41 => [
            'lt-utf8' => ['plat.', 'paplitusi, netiksli reikšmė'],
            'ka-utf8' => ['გავრც.', 'გავრცელებული, არაზუსტი მნიშვნელობით'],
        ],
        42 => [
            'lt-utf8' => ['ret.', 'retai vartojamas žodis ar terminas'],
            'ka-utf8' => ['იშვ.', 'იშვიათად ხმარებული სიტყვა ან ტერმინი'],
        ],
        43 => [
            'lt-utf8' => ['relig.', 'religija'],
            'ka-utf8' => ['რელიგ.', 'რელიგია'],
        ],
        44 => [
            'lt-utf8' => ['santr.', 'santrumpa'],
            'ka-utf8' => ['აბრევ.', 'აბრევიატურა'],
        ],
        46 => [
            'lt-utf8' => ['sport.', 'sportas'],
            'ka-utf8' => ['სპორტ.', 'სპორტი'],
        ],
        49 => [
            'lt-utf8' => ['tech.', 'technika'],
            'ka-utf8' => ['ტექ.', 'ტექნიკური'],
        ],
        50 => [
            'lt-utf8' => ['arch.', 'archaiškas žodis arba posakis'],
            'ka-utf8' => ['მოძვ.', 'მოძველებული სიტყვა ან გამოთქმა'],
        ],
        51 => [
            'lt-utf8' => ['fiz.', 'fizika'],
            'ka-utf8' => ['ფიზ.', 'ფიზიკა'],
        ],
        52 => [
            'lt-utf8' => ['fiziol.', 'fiziologija'],
            'ka-utf8' => ['ფიზიოლ.', 'ფიზიოლოგია'],
        ],
        54 => [
            'lt-utf8' => ['chem.', 'chemija'],
            'ka-utf8' => ['ქიმ.', 'ქიმია'],
        ],
        55 => [
            'lt-utf8' => ['bažn.', 'bažnytinis'],
            'ka-utf8' => ['ეკლ.', 'საეკლესიო'],
        ],
        58 => [
            'lt-utf8' => ['jur.', 'teisinis'],
            'ka-utf8' => ['იურ.', 'იურიდიული'],
        ],
        59 => [
            'lt-utf8' => ['antrop.', 'antropologija'],
            'ka-utf8' => ['ანთროპ.', 'ანთროპოლოგია'],
        ],
        60 => [
            'lt-utf8' => ['aeron.', 'aeronautika'],
            'ka-utf8' => ['აერონ.', 'აერონავტიკა'],
        ],
        61 => [
            'lt-utf8' => ['asir.', 'asirų'],
            'ka-utf8' => ['ასირ.', 'ასირიული'],
        ],
        62 => [
            'lt-utf8' => ['astrol.', 'astrologija'],
            'ka-utf8' => ['ასტროლ.', 'ასტროლოგია'],
        ],
        63 => [
            'lt-utf8' => ['kosm.', 'kosmonautika'],
            'ka-utf8' => ['კოსმ.', 'კოსმონავტიკა'],
        ],
        64 => [
            'lt-utf8' => ['bibliogr.', 'bibliografija'],
            'ka-utf8' => ['ბიბლიოგრ.', 'ბიბლიოგრაფია'],
        ],
        65 => [
            'lt-utf8' => ['biochem.', 'biochemija'],
            'ka-utf8' => ['ბიოქიმ.', 'ბიოქიმია'],
        ],
        66 => [
            'lt-utf8' => ['biol.', 'biologija'],
            'ka-utf8' => ['ბიოლ.', 'ბიოლოგია'],
        ],
        67 => [
            'lt-utf8' => ['kin.', 'kinematografija'],
            'ka-utf8' => ['კინემ.', 'კინემატოგრაფია'],
        ],
        68 => [
            'lt-utf8' => ['kriminol.', 'kriminologija'],
            'ka-utf8' => ['კრიმინოლ.', 'კრიმინოლოგია'],
        ],
        70 => [
            'lt-utf8' => ['demogr.', 'demografija'],
            'ka-utf8' => ['დემოგრ.', 'დემოგრაფია'],
        ],
        71 => [
            'lt-utf8' => ['ekol.', 'ekologija'],
            'ka-utf8' => ['ეკოლ.', 'ეკოლოგია'],
        ],
        72 => [
            'lt-utf8' => ['ekon.', 'ekonomika'],
            'ka-utf8' => ['ეკონ.', 'ეკონომიკა'],
        ],
        73 => [
            'lt-utf8' => ['entomol.', 'entomologija'],
            'ka-utf8' => ['ენტომოლ.', 'ენტომოლოგია'],
        ],
        74 => [
            'lt-utf8' => ['geol.', 'geologija'],
            'ka-utf8' => ['გეოლ.', 'გეოლოგია'],
        ],
        75 => [
            'lt-utf8' => ['geom.', 'geometrija'],
            'ka-utf8' => ['გეომ.', 'გეომეტრია'],
        ],
        76 => [
            'lt-utf8' => ['hindust.', 'hindustanų'],
            'ka-utf8' => ['ჰინდ.', 'ჰინდუსტანი'],
        ],
        78 => [
            'lt-utf8' => ['skiem.', 'skiemuo'],
            'ka-utf8' => ['მარცვ.', 'მარცვალი'],
        ],
        81 => [
            'lt-utf8' => ['liep. nuos.', 'liepiamoji nuosaka'],
            'ka-utf8' => ['ბრძან.', 'ბრძანებითი'],
        ],
        83 => [
            'lt-utf8' => ['perf.', 'perfektas'],
            'ka-utf8' => ['პერფ.', 'პერფექტი'],
        ],
        85 => [
            'lt-utf8' => ['veter.', 'veterinarija'],
            'ka-utf8' => ['ვეტ.', 'ვეტერინარია'],
        ],
        88 => [
            'lt-utf8' => ['mitol.', 'mitologija'],
            'ka-utf8' => ['მითოლ.', 'მითოლოგია'],
        ],
        89 => [
            'lt-utf8' => ['parl.', 'parlamento'],
            'ka-utf8' => ['პარლ.', 'საპარლამენტო'],
        ],
        90 => [
            'lt-utf8' => ['patol.', 'patologija'],
            'ka-utf8' => ['პათოლ.', 'პათოლოგია'],
        ],
        91 => [
            'lt-utf8' => ['farm.', 'farmacija, farmakologija'],
            'ka-utf8' => ['ფარმ.', 'ფარმაცია, ფარმაკოლოგია'],
        ],
        92 => [
            'lt-utf8' => ['finik.', 'finikiečių'],
            'ka-utf8' => ['ფინიკ.', 'ფინიკიური'],
        ],
        93 => [
            'lt-utf8' => ['polit.', 'politika'],
            'ka-utf8' => ['პოლიტ.', 'პოლიტიკა'],
        ],
        95 => [
            'lt-utf8' => ['sociol.', 'sociologija'],
            'ka-utf8' => ['სოციოლ.', 'სოციოლოგია'],
        ],
        96 => [
            'lt-utf8' => ['telekom.', 'telekomunikacija'],
            'ka-utf8' => ['ტელეკომ.', 'ტელეკომუნიკაცია'],
        ],
        97 => [
            'lt-utf8' => ['teatr.', 'teatras'],
            'ka-utf8' => ['თეატრ.', 'თეატრალური'],
        ],
        99 => [
            'lt-utf8' => ['žarg.', 'žargonas, slengas'],
            'ka-utf8' => ['ჟარგ.', 'ჟარგონი, სლენგი'],
        ],
        100 => [
            'lt-utf8' => ['afrik.', 'afrikanų'],
            'ka-utf8' => ['აფრიკ.', 'აფრიკაანსი'],
        ],
        101 => [
            'lt-utf8' => ['arab.', 'arabų'],
            'ka-utf8' => ['არაბ.', 'არაბული'],
        ],
        103 => [
            'lt-utf8' => ['angl.', 'anglų'],
            'ka-utf8' => ['ინგლ.', 'ინგლისური'],
        ],
        104 => [
            'lt-utf8' => ['suom.', 'suomių'],
            'ka-utf8' => ['ფინ.', 'ფინური'],
        ],
        105 => [
            'lt-utf8' => ['pranc.', 'prancūzų'],
            'ka-utf8' => ['ფრანგ.', 'ფრანგული'],
        ],
        106 => [
            'lt-utf8' => ['vok.', 'vokiečių'],
            'ka-utf8' => ['გერმ.', 'გერმანული'],
        ],
        107 => [
            'lt-utf8' => ['graik.', 'graikų'],
            'ka-utf8' => ['ბერძ.', 'ბერძნული'],
        ],
        108 => [
            'lt-utf8' => ['hebr.', 'hebrajų'],
            'ka-utf8' => ['ებრ.', 'ებრაული'],
        ],
        109 => [
            'lt-utf8' => ['interl.', 'interlingua'],
            'ka-utf8' => ['ინტერლ.', 'ინტერლინგვა'],
        ],
        110 => [
            'lt-utf8' => ['lot.', 'lotynų'],
            'ka-utf8' => ['ლათ.', 'ლათინური'],
        ],
        111 => [
            'lt-utf8' => ['bulg.', 'bulgarų'],
            'ka-utf8' => ['ბულგ.', 'ბულგარული'],
        ],
        112 => [
            'lt-utf8' => ['kat.', 'katalonų'],
            'ka-utf8' => ['კატალ.', 'კატალონიური'],
        ],
        113 => [
            'lt-utf8' => ['kelt.', 'keltų'],
            'ka-utf8' => ['კელტ.', 'კელტური'],
        ],
        114 => [
            'lt-utf8' => ['kin.', 'kinų'],
            'ka-utf8' => ['ჩინ.', 'ჩინური'],
        ],
        115 => [
            'lt-utf8' => ['dan.', 'danų'],
            'ka-utf8' => ['დან.', 'დანიური'],
        ],
        116 => [
            'lt-utf8' => ['ol.', 'olandų'],
            'ka-utf8' => ['ჰოლ.', 'ჰოლანდიური'],
        ],
        117 => [
            'lt-utf8' => ['egip.', 'egiptiečių'],
            'ka-utf8' => ['ეგვიპ.', 'ეგვიპტური'],
        ],
        118 => [
            'lt-utf8' => ['esp.', 'esperanto'],
            'ka-utf8' => ['ესპერ.', 'ესპერანტო'],
        ],
        119 => [
            'lt-utf8' => ['vengr.', 'vengrų'],
            'ka-utf8' => ['უნგრ.', 'უნგრული'],
        ],
        120 => [
            'lt-utf8' => ['rus.', 'rusų'],
            'ka-utf8' => ['რუს.', 'რუსული'],
        ],
        121 => [
            'lt-utf8' => ['rumun.', 'rumunų'],
            'ka-utf8' => ['რუმ.', 'რუმინული'],
        ],
        122 => [
            'lt-utf8' => ['isp.', 'ispanų'],
            'ka-utf8' => ['ესპ.', 'ესპანური'],
        ],
        123 => [
            'lt-utf8' => ['šved.', 'švedų'],
            'ka-utf8' => ['შვედ.', 'შვედური'],
        ],
        124 => [
            'lt-utf8' => ['viet.', 'vietnamiečių'],
            'ka-utf8' => ['ვიეტ.', 'ვიეტნამური'],
        ],
        125 => [
            'lt-utf8' => ['pinj.', 'pinyin (kinų mandarinų transkripcija)'],
            'ka-utf8' => ['პინინ.', 'პინინი (ჩინური მანდარინის ტრანსკრიფცია)'],
        ],
        126 => [
            'lt-utf8' => ['latv.', 'latvių'],
            'ka-utf8' => ['ლატვ.', 'ლატვიური'],
        ],
        127 => [
            'lt-utf8' => ['bev. g.', 'bevardė giminė'],
            'ka-utf8' => ['საშ.', 'საშუალო'],
        ],
        128 => [
            'lt-utf8' => ['filos.', 'filosofija'],
            'ka-utf8' => ['ფილოს.', 'ფილოსოფია'],
        ],
        129 => [
            'lt-utf8' => ['turk.', 'turkų'],
            'ka-utf8' => ['თურქ.', 'თურქული'],
        ],
        130 => [
            'lt-utf8' => ['norv.', 'norvegų'],
            'ka-utf8' => ['ნორვ.', 'ნორვეგიული'],
        ],
        131 => [
            'lt-utf8' => ['port. braz.', 'portugalų (Brazilijos)'],
            'ka-utf8' => ['პორტ.ბრაზ.', 'პორტუგალიური (ბრაზილიური)'],
        ],
        132 => [
            'lt-utf8' => ['kastil.', 'kastiliečių'],
            'ka-utf8' => ['კასტილ.', 'კასტილიური'],
        ],
        133 => [
            'lt-utf8' => ['ital.', 'italų'],
            'ka-utf8' => ['იტალ.', 'იტალიური'],
        ],
        134 => [
            'lt-utf8' => ['sen. angl.', 'senoji anglų'],
            'ka-utf8' => ['ძვ. ინგლ.', 'ძველი ინგლისური'],
        ],
        135 => [
            'lt-utf8' => ['sen. skand.', 'senoji skandinavų'],
            'ka-utf8' => ['ძვ. სკანდ.', 'ძველი სკანდინავიური'],
        ],
        136 => [
            'lt-utf8' => ['n. norv.', 'naujoji norvegų (nynorsk)'],
            'ka-utf8' => ['ახ. ნორვ.', 'ახალი ნორვეგიული (ნიუნორსკი)'],
        ],
        137 => [
            'lt-utf8' => ['ček.', 'čekų'],
            'ka-utf8' => ['ჩეხ.', 'ჩეხური'],
        ],
        138 => [
            'lt-utf8' => ['island.', 'islandų'],
            'ka-utf8' => ['ისლ.', 'ისლანდიური'],
        ],
        139 => [
            'lt-utf8' => ['lenk.', 'lenkų'],
            'ka-utf8' => ['პოლ.', 'პოლონური'],
        ],
        140 => [
            'lt-utf8' => ['juok.', 'juokaujant, juokų žodis'],
            'ka-utf8' => ['ხუმრ.', 'ხუმრობით'],
        ],
        141 => [
            'lt-utf8' => ['papild.', 'papildinys'],
            'ka-utf8' => ['დამატ.', 'დამატება'],
        ],
        143 => [
            'lt-utf8' => ['iron.', 'ironiškai vartojamas'],
            'ka-utf8' => ['ირონ.', 'ირონიული'],
        ],
        144 => [
            'lt-utf8' => ['jūr.', 'jūrininkystė'],
            'ka-utf8' => ['საზღვ.', 'საზღვაო საქმე'],
        ],
        145 => [
            'lt-utf8' => ['laiv.', 'laivų statyba'],
            'ka-utf8' => ['გემთმშ.', 'გემთმშენებლობა'],
        ],
        146 => [
            'lt-utf8' => ['fonet.', 'fonetika'],
            'ka-utf8' => ['ფონეტ.', 'ფონეტიკა'],
        ],
        147 => [
            'lt-utf8' => ['univ.', 'universitetas'],
            'ka-utf8' => ['უნივ.', 'უნივერსიტეტი'],
        ],
        148 => [
            'lt-utf8' => ['okeanol.', 'okeanologija'],
            'ka-utf8' => ['ოკეანოლ.', 'ოკეანოლოგია'],
        ],
        149 => [
            'lt-utf8' => ['brand. fiz.', 'branduolinė fizika ir inžinerija'],
            'ka-utf8' => ['ბირთ. ფიზ.', 'ბირთვული ფიზიკა და ტექნიკა'],
        ],
        150 => [
            'lt-utf8' => ['alpin.', 'alpinizmas'],
            'ka-utf8' => ['ალპინ.', 'ალპინიზმი'],
        ],
        151 => [
            'lt-utf8' => ['telev.', 'televizija'],
            'ka-utf8' => ['ტელევ.', 'ტელევიზია'],
        ],
        152 => [
            'lt-utf8' => ['mech.', 'mechanika'],
            'ka-utf8' => ['მექ.', 'მექანიკა'],
        ],
        153 => [
            'lt-utf8' => ['gamt. m.', 'gamtos mokslai'],
            'ka-utf8' => ['ბუნ. მეც.', 'საბუნებისმეტყველო მეცნიერება'],
        ],
        154 => [
            'lt-utf8' => ['mineral.', 'mineralogija'],
            'ka-utf8' => ['მინერ.', 'მინერალოგია'],
        ],
        155 => [
            'lt-utf8' => ['fotogr.', 'fotografija'],
            'ka-utf8' => ['ფოტოგრ.', 'ფოტოგრაფია'],
        ],
        156 => [
            'lt-utf8' => ['meteorol.', 'meteorologija'],
            'ka-utf8' => ['მეტეორ.', 'მეტეოროლოგია'],
        ],
        157 => [
            'lt-utf8' => ['žurnal.', 'žurnalistika'],
            'ka-utf8' => ['ჟურნ.', 'ჟურნალისტიკა'],
        ],
        158 => [
            'lt-utf8' => ['statyb.', 'statyba'],
            'ka-utf8' => ['მშენ.', 'მშენებლობა'],
        ],
        159 => [
            'lt-utf8' => ['lit.', 'literatūra'],
            'ka-utf8' => ['ლიტ.', 'ლიტერატურა'],
        ],
        163 => [
            'lt-utf8' => ['bakteriol.', 'bakteriologija'],
            'ka-utf8' => ['ბაქტ.', 'ბაქტერიოლოგია'],
        ],
        164 => [
            'lt-utf8' => ['moksl.', 'mokslinis terminas'],
            'ka-utf8' => ['მეცნ.', 'სამეცნიერო ტერმინი'],
        ],
        165 => [
            'lt-utf8' => ['mongol.', 'mongolų'],
            'ka-utf8' => ['მონგ.', 'მონღოლური'],
        ],
        166 => [
            'lt-utf8' => ['diplom.', 'diplomatija'],
            'ka-utf8' => ['დიპლ.', 'დიპლომატია'],
        ],
        167 => [
            'lt-utf8' => ['inform.', 'informatika'],
            'ka-utf8' => ['ინფ.', 'ინფორმატიკა'],
        ],
        169 => [
            'lt-utf8' => ['numizm.', 'numizmatika'],
            'ka-utf8' => ['ნუმიზ.', 'ნუმიზმატიკა'],
        ],
        170 => [
            'lt-utf8' => ['jap.', 'japonų'],
            'ka-utf8' => ['იაპ.', 'იაპონური'],
        ],
        171 => [
            'lt-utf8' => ['val.', 'valų (velsiečių)'],
            'ka-utf8' => ['უელს.', 'უელსური'],
        ],
        172 => [
            'lt-utf8' => ['malt.', 'maltiečių'],
            'ka-utf8' => ['მალტ.', 'მალტური'],
        ],
        173 => [
            'lt-utf8' => ['slovak.', 'slovakų'],
            'ka-utf8' => ['სლოვაკ.', 'სლოვაკური'],
        ],
        174 => [
            'lt-utf8' => ['kroat.', 'kroatų'],
            'ka-utf8' => ['ხორვატ.', 'ხორვატული'],
        ],
        175 => [
            'lt-utf8' => ['serb.', 'serbų'],
            'ka-utf8' => ['სერბ.', 'სერბული'],
        ],
        176 => [
            'lt-utf8' => ['zul.', 'zulų'],
            'ka-utf8' => ['ზულუ', 'ზულუ'],
        ],
        177 => [
            'lt-utf8' => ['suah.', 'suahilių'],
            'ka-utf8' => ['სუაჰ.', 'სუაჰილი'],
        ],
        178 => [
            'lt-utf8' => ['bant.', 'bantu'],
            'ka-utf8' => ['ბანტუ', 'ბანტუ'],
        ],
        180 => [
            'lt-utf8' => ['malaj.', 'malajų'],
            'ka-utf8' => ['მალაი.', 'მალაიური'],
        ],
        181 => [
            'lt-utf8' => ['indonez.', 'indoneziečių'],
            'ka-utf8' => ['ინდონეზ.', 'ინდონეზიური'],
        ],
        182 => [
            'lt-utf8' => ['korėj.', 'korėjiečių'],
            'ka-utf8' => ['კორ.', 'კორეული'],
        ],
        183 => [
            'lt-utf8' => ['air.', 'airių'],
            'ka-utf8' => ['ირლ.', 'ირლანდიური'],
        ],
        184 => [
            'lt-utf8' => ['khos.', 'khosa'],
            'ka-utf8' => ['ხოსა', 'ხოსა'],
        ],
        185 => [
            'lt-utf8' => ['alb.', 'albanų'],
            'ka-utf8' => ['ალბ.', 'ალბანური'],
        ],
        186 => [
            'lt-utf8' => ['port.', 'portugalų'],
            'ka-utf8' => ['პორტ.', 'პორტუგალიური'],
        ],
        187 => [
            'lt-utf8' => ['kinų trad.', 'kinų tradicinė'],
            'ka-utf8' => ['ჩინ. ტრად.', 'ჩინური ტრადიციული'],
        ],
        188 => [
            'lt-utf8' => ['knyg.', 'knyginis'],
            'ka-utf8' => ['წიგნ.', 'წიგნური'],
        ],
        189 => [
            'lt-utf8' => ['radijo', 'radioteknika'],
            'ka-utf8' => ['რადიო', 'რადიოტექნიკა'],
        ],
        190 => [
            'lt-utf8' => ['tikr. dkt.', 'tikrinis daiktavardis'],
            'ka-utf8' => ['საკუთ. არს.', 'საკუთარი სახელი'],
        ],
        191 => [
            'lt-utf8' => ['elektrotech.', 'elektrotechnika'],
            'ka-utf8' => ['ელექტროტექ.', 'ელექტროტექნიკა'],
        ],
        192 => [
            'lt-utf8' => ['slovio', 'slovio'],
            'ka-utf8' => ['სლოვიო', 'სლოვიო'],
        ],
        193 => [
            'lt-utf8' => ['roman.', 'romanika'],
            'ka-utf8' => ['რომან.', 'რომანიკა'],
        ],
        194 => [
            'lt-utf8' => ['bask.', 'baskų'],
            'ka-utf8' => ['ბასკ.', 'ბასკური'],
        ],
        195 => [
            'lt-utf8' => ['čerok.', 'čerokiai (tsalagi)'],
            'ka-utf8' => ['ჩეროკ.', 'ჩეროკი (ცალაგი)'],
        ],
        196 => [
            'lt-utf8' => ['čerok. tarim.', 'čerokių tarimas'],
            'ka-utf8' => ['ჩეროკ. გამოთქმ.', 'ჩეროკის გამოთქმა'],
        ],
        197 => [
            'lt-utf8' => ['kin. tarim.', 'kinų tarimas'],
            'ka-utf8' => ['ჩინ. გამოთქმ.', 'ჩინურის გამოთქმა'],
        ],
        198 => [
            'lt-utf8' => ['arm.', 'armėnų'],
            'ka-utf8' => ['სომხ.', 'სომხური'],
        ],
        199 => [
            'lt-utf8' => ['rus. translit.', 'rusų transliteracija'],
            'ka-utf8' => ['ტრანსლიტ. რუს.', 'რუსულის ტრანსლიტერაცია'],
        ],
        200 => [
            'lt-utf8' => ['pušt.', 'puštūnų'],
            'ka-utf8' => ['ფაშტ.', 'ფაშტო'],
        ],
        201 => [
            'lt-utf8' => ['ukrain.', 'ukrainiečių'],
            'ka-utf8' => ['უკრ.', 'უკრაინული'],
        ],
        202 => [
            'lt-utf8' => ['prek. ž.', 'prekės ženklas'],
            'ka-utf8' => ['სავ. ნიშ.', 'სავაჭრო ნიშანი'],
        ],
        203 => [
            'lt-utf8' => ['prek. pav.', 'prekybinis pavadinimas'],
            'ka-utf8' => ['სავ. სახ.', 'სავაჭრო სახელწოდება'],
        ],
        204 => [
            'lt-utf8' => ['bendr. g.', 'bendroji giminė'],
            'ka-utf8' => ['საერთ. სქ.', 'საერთო სქესი'],
        ],
        205 => [
            'lt-utf8' => ['abiejų g.', 'abiejų giminių'],
            'ka-utf8' => ['ორივე სქ.', 'ორივე სქესი'],
        ],
    ];

    $abbreviation_translations_state = static function () use ($query, $table): array {
        $languages = [];
        foreach (['ka-utf8', 'lt-utf8'] as $locale_code) {
            $row = $query(
                'SELECT id_lang FROM ' . $table('languages') . ' WHERE locale_code = ? LIMIT 1',
                [$locale_code]
            )->row_array();
            if (!empty($row['id_lang'])) {
                $languages[$locale_code] = (int) $row['id_lang'];
            }
        }
        $abbr_ids = [];
        foreach ($query('SELECT id_abbr FROM ' . $table('abbr'))->result_array() as $row) {
            $abbr_ids[(int) $row['id_abbr']] = true;
        }
        $has = [];
        if ($languages !== []) {
            foreach ($query(
                'SELECT id_abbr, id_lang FROM ' . $table('abbr_phrase')
                . ' WHERE id_lang IN (' . implode(',', array_map('intval', $languages)) . ')'
            )->result_array() as $row) {
                $has[(int) $row['id_abbr']][(int) $row['id_lang']] = true;
            }
        }
        return [$languages, $abbr_ids, $has];
    };
    $abbreviation_translations_ready = static function () use (
        $abbreviation_translations,
        $abbreviation_translations_state
    ): bool {
        [$languages, $abbr_ids, $has] = $abbreviation_translations_state();
        if ($languages === []) {
            return true;
        }
        foreach ($abbreviation_translations as $id_abbr => $translations) {
            $id_abbr = (int) $id_abbr;
            if (!isset($abbr_ids[$id_abbr])) {
                continue;
            }
            foreach ($languages as $locale_code => $id_lang) {
                $pair = $translations[$locale_code] ?? null;
                if (is_array($pair) && !isset($has[$id_abbr][$id_lang])) {
                    return false;
                }
            }
        }
        return true;
    };
    $apply_abbreviation_translations = static function () use (
        $query,
        $table,
        $abbreviation_translations,
        $abbreviation_translations_state,
        $abbreviation_translations_ready,
        $fail,
        $t
    ): void {
        if ($abbreviation_translations_ready()) {
            return;
        }
        [$languages, $abbr_ids, $has] = $abbreviation_translations_state();
        if ($languages === []) {
            return;
        }
        foreach ($abbreviation_translations as $id_abbr => $translations) {
            $id_abbr = (int) $id_abbr;
            if (!isset($abbr_ids[$id_abbr])) {
                continue;
            }
            foreach ($languages as $locale_code => $id_lang) {
                if (isset($has[$id_abbr][$id_lang])) {
                    continue;
                }
                $pair = $translations[$locale_code] ?? null;
                if (!is_array($pair)) {
                    continue;
                }
                $query(
                    'INSERT INTO ' . $table('abbr_phrase')
                    . ' (`id_abbr`, `id_lang`, `abbr_short`, `abbr_long`) VALUES (?, ?, ?, ?)',
                    [$id_abbr, $id_lang, $pair[0], $pair[1]],
                    false
                );
                $has[$id_abbr][$id_lang] = true;
            }
        }
        if (!$abbreviation_translations_ready()) {
            $fail($t->_(20117));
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
        && $has_intelligence($schema) && !$has_orphan_abbr($schema)
        && $tvs_schema_ready($schema) && $tvs_menu_ready() && $languages_menu_ready()
        && $read_setting(GW_INSTALL_TVS_CHECKSUM) === gw_install_tvs_checksum()
        && $parts_of_speech_ready()
        && $abbreviation_translations_ready()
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
    $finalize_statuses_and_themes = function () use (
        $query,
        $table,
        $quoted_table_name,
        $read_setting,
        $convert_theme_templates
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

        $convert_theme_templates($now);
        // 1.8.17: the XHTML Content-Type option was removed. Keys may be stored legacy-encoded.
        $query(
            'DELETE FROM ' . $table('settings') . ' WHERE settings_key IN (?, ?)',
            ['is_use_xhtml', 'is\\_use\\_xhtml'],
            false
        );
        // 1.8.18: older installers added this setting twice. Keep the row that the settings page saves.
        if ($read_setting('is\\_list\\_numbers') !== null) {
            $query('DELETE FROM ' . $table('settings') . ' WHERE settings_key = ?', ['is\\_list_numbers'], false);
        }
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
            if (!$tvs_schema_ready($schema)) {
                gw_upgrade_tvs_schema($schema_query, $params['db_prefix']);
            }
            gw_upgrade_languages_seed($query, $table);
            gw_install_tvs_import($db);
            gw_upgrade_tvs_directories($db);
            $finalize_statuses_and_themes();
            $apply_tvs_menu();
            $apply_languages_menu();
            if (!$tvs_menu_ready() || !$languages_menu_ready()) {
                $fail($t->_(20117));
            }
            $apply_parts_of_speech();
            $apply_abbreviation_translations();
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
    if (!$complete && ($progress === null || $progress['next'] <= count($themes))) {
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
