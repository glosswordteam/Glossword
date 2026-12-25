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

header('Cache-Control: no-store');
$this->oHtml->append_html_title($this->oTkit->_(20002));

$this->set_steps(7);

/* Configuration file written by the setup wizard */
$file_config = '../db_config.php';
/* Maximum password length in bytes: password_hash() with bcrypt uses only the first 72 bytes */
$int_password_max_length = 72;
$int_admin_name_max_length = 64;
/* Match the login length accepted by the application's sign-in form. */
$int_admin_login_max_length = 32;
/* The longest built-in table suffix (custom_az_profiles) uses 18 of MySQL's 64 identifier characters. */
$int_prefix_max_length = 46;

/**
 * Get the full path of a file for messages.
 *
 * @param string $filename
 *
 * @return string
 */
$fn_real_filename = static function (string $filename): string {
    $dir = realpath(dirname($filename));

    return str_replace('\\', '/', $dir ? $dir . '/' . basename($filename) : $filename);
};

/**
 * Check whether the configuration file can be replaced atomically.
 */
$fn_is_config_writable = static function (string $filename): bool {
    return is_writable(dirname($filename)) && !is_link($filename)
        && (!file_exists($filename) || (is_file($filename) && is_writable($filename)));
};

/** Write the configuration without exposing credentials or truncating an existing file on failure. */
$fn_write_config = static function (string $filename, string $contents): bool {
    // Keep the staging file on the same filesystem and executable as PHP, not served as text.
    $temporary = dirname($filename) . '/.db_config-' . bin2hex(random_bytes(16)) . '.php';
    $previous_umask = umask(0077);
    try {
        $handle = @fopen($temporary, 'xb');
    } finally {
        umask($previous_umask);
    }
    if ($handle === false) {
        return false;
    }

    $written = @chmod($temporary, 0600) && @fwrite($handle, $contents) === strlen($contents);
    $closed = @fclose($handle);
    if (!$written || !$closed || !@rename($temporary, $filename)) {
        @unlink($temporary);
        return false;
    }
    return true;
};

/** Read statements from the bundled schema or data files. */
$fn_install_sql = static function (string $filename, string $prefix, bool $multiline = false): array {
    $sql = @file_get_contents($filename);
    if ($sql === false) {
        return [];
    }
    $sql = str_replace(["\r\n", "\r"], "\n", $sql);
    $sql = preg_replace('/--(.*)\n/', '', str_replace('{prefix}', $prefix, $sql));
    if (!$multiline) {
        $sql = str_replace("\n", ' ', $sql);
    }
    $sql = preg_replace('/ {2,}/', ' ', $sql);
    return array_filter(array_map('trim', explode($multiline ? ";\n" : ';', $sql)), 'strlen');
};

/** Execute a required batch and stop at its first error. */
$fn_run_install_sql = function (array $statements): bool {
    foreach ($statements as $statement) {
        if (!$this->oDb->query($statement)) {
            error_log('Glossword installer: database error ' . $this->oDb->_error_number());
            return false;
        }
    }
    return $statements !== [];
};

/** Run data writes atomically, after all required CREATE TABLE statements have finished. */
$fn_install_transaction = function (callable $write): bool {
    if (!$this->oDb->query('START TRANSACTION', false, false)) {
        return false;
    }

    $committed = false;
    try {
        $committed = $write() && $this->oDb->query('COMMIT', false, false);
        return $committed;
    } finally {
        if (!$committed) {
            $this->oDb->query('ROLLBACK', false, false);
        }
    }
};

/** Match a table prefix, which may be empty. */
$fn_valid_prefix = static fn ($value): bool => is_string($value)
    && strlen($value) <= $int_prefix_max_length && preg_match('/\A[a-z0-9_]*\z/i', $value) === 1;

/**
 * Build the "You cannot continue" note with the Back button and, optionally, the Reload button.
 *
 * @param bool $is_reload
 *
 * @return string
 */
$fn_html_cannot_continue = function (bool $is_reload): string {
    return $this->oHtml->get_note_afterpost($this->oTkit->_(10048), false)
        . '<br /><br /><div class="center">'
        . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(20007) . '</a>'
        . ($is_reload
            ? ' <a href="#" class="submitcancel" onclick="window.location.reload();return false">' . $this->oTkit->_(10049) . '</a>'
            : '')
        . '</div>';
};

if (intval($this->gv['step']) > 1 && ($this->gv['license_accepted'] ?? '') !== '1') {
    $this->gv['step'] = '1';
}
/**
 * Decode state passed between installation steps.
 *
 * @param mixed $encoded_state
 *
 * @return array|null
 */
$fn_decode_install_state = static function ($encoded_state): ?array {
    if (!is_string($encoded_state)) {
        return null;
    }

    $json = base64_decode($encoded_state, true);
    if (!is_string($json)) {
        return null;
    }

    $state = json_decode($json, true);

    return is_array($state) ? $state : null;
};

/**
 * Validate and normalize state used by the final installation steps.
 *
 * @param mixed $state
 *
 * @return array|null
 */
$fn_validate_install_state = static function ($state) use ($fn_valid_prefix): ?array {
    if (!is_array($state) || !isset($state['db_settings']) || !is_array($state['db_settings'])) {
        return null;
    }

    $db_settings = $state['db_settings'];
    $required_db_settings = [
        'db_host',
        'db_user',
        'db_pass',
        'db_prefix',
        'db_type',
        'db_name_new',
        'db_name_existent',
        'use_db',
    ];
    foreach ($required_db_settings as $setting_name) {
        if (!array_key_exists($setting_name, $db_settings) || !is_string($db_settings[$setting_name])) {
            return null;
        }
    }

    if ($db_settings['db_type'] !== 'mysqli'
        || !in_array($db_settings['use_db'], ['new', 'existent'], true)
        || !$fn_valid_prefix($db_settings['db_prefix'])
        || $db_settings['db_host'] === ''
        || $db_settings['db_user'] === '') {
        return null;
    }

    $db_name_key = $db_settings['use_db'] === 'existent' ? 'db_name_existent' : 'db_name_new';
    if ($db_settings[$db_name_key] === ''
        || strlen($db_settings[$db_name_key]) > 64
        || str_contains($db_settings[$db_name_key], "\0")) {
        return null;
    }
    $db_settings['db_name'] = $db_settings[$db_name_key];

    foreach (['admin_name', 'admin_login', 'admin_pass', 'admin_email', 'server_proto', 'server_host', 'server_dir'] as $setting_name) {
        if (!array_key_exists($setting_name, $state) || !is_string($state[$setting_name])) {
            return null;
        }
    }

    if (!in_array($state['server_proto'], ['http://', 'https://'], true)
        || preg_match('/^[a-z0-9._:\[\]-]{1,255}$/i', $state['server_host']) !== 1
        || strlen($state['server_dir']) > 255
        || strpbrk($state['server_dir'], "\0\r\n") !== false
        || str_contains($state['admin_pass'], "\0")) {
        return null;
    }

    $state['db_settings'] = $db_settings;
    return $state;
};

$step = (int) $this->gv['step'];
if ($step >= 4 && $step <= 7) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('GWINSTALL');
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'cookie_secure' => gw_get_protocol() === 'https://',
            'cookie_httponly' => 1,
            'cookie_samesite' => 'Strict',
        ])) {
            http_response_code(503);
            $this->oTpl->addVal('v:text_inside', $fn_html_cannot_continue(true));
            return;
        }
    }
    $token = $_SESSION['gw_install_token'] ??= bin2hex(random_bytes(32));
    $token_field = '<input type="hidden" name="install_token" value="' . $token . '" />';
    $install_progress = $_SESSION['gw_install_progress'] ?? [];
    if ($step >= 5 && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !is_string($_POST['install_token'] ?? null) || !hash_equals($token, $_POST['install_token'])
        || ($step >= 6 && ($install_progress['step'] ?? null) !== $step))) {
        http_response_code(403);
        $this->oTpl->tmp['d']['if:install'] = true;
        $this->oTpl->addVal('v:text_inside', $fn_html_cannot_continue(false));
        return;
    }
    if ($step >= 6 && @hash_file('sha256', $file_config) !== $install_progress['config_hash']) {
        http_response_code(503);
        $this->oTpl->tmp['d']['if:install'] = true;
        $this->oTpl->addVal('v:text_inside', $fn_html_cannot_continue(true));
        return;
    }
}

switch ($this->gv['step']) {
    case 1:
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20022));
        $this->oHtml->append_html_title($this->oTkit->_(20022));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* License agreement */

        /* Only English and Russian versions of the license agreement are avaiable */
        $license_file = ($this->gv['il'] == 'russian') ? 'license_ru.html' : 'license_en.html';
        if (file_exists($this->g('path_locale') . '/' . $license_file)) {
            $license_text = implode('', file($this->g('path_locale') . '/' . $license_file));

            $this->oTpl->addVal('v:text_inside', '<div class="iframe">' . $license_text . '</div>');
            $this->oTpl->addVal(
                'v:text_before',
                '<form accept-charset="utf-8" action="' . $this->g(
                    'file_index'
                ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">' . '<p>' . $this->oTkit->_(
                    20023
                ) . '</p><p>' . $this->oTkit->_(20024) . '</p>'
            );

            $this->oTpl->addVal(
                'v:text_after',
                '<div class="center">' . '<p>' . $this->oTkit->_(
                    20025
                ) . '</p>' . '<input type="hidden" name="arg[target]" value="' . $this->gv['target'] . '" />' . '<input type="hidden" name="arg[license_accepted]" value="1" />' . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step(
                    $this->gv['step']
                ) . '" />' . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                    20026
                ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                    20027
                ) . '</a>' . '</div></form>'
            );
        }
        break;
    case 2:
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20028));
        $this->oHtml->append_html_title($this->oTkit->_(20028));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* == Database settings == */

        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">' . '<p>' . $this->oTkit->_(
                20029
            ) . '</p>'
        );

        if (empty($this->gv['arp'])) {
            $this->gv['arp']['db_host'] = 'localhost';
            $this->gv['arp']['db_user'] = 'glossword';
            $this->gv['arp']['db_pass'] = 'glossword';
            $this->gv['arp']['db_prefix'] = 'gw_';
            $this->gv['arp']['db_name_new'] = $this->gv['arp']['db_name_existent'] = 'glossword18';
            $is_str_checked_new = '';
            $is_str_checked_existent = ' checked="checked"';
            $is_str_checked_preinstall = ' checked="checked"';
        } else {
            $is_str_checked_new = $is_str_checked_existent = $is_str_checked_preinstall = '';
            /* Checkbox */
            if (isset($this->gv['arp']['is_preinstall'])) {
                $is_str_checked_preinstall = ' checked="checked"';
            }
            /* Radio */
            if ($this->gv['arp']['use_db'] == 'existent') {
                $is_str_checked_existent = ' checked="checked"';
            } else {
                $is_str_checked_new = ' checked="checked"';
            }
        }
        /* Highlight incorrect fields */
        foreach ($this->gv['arp'] as $field_name => $v) {
            $ar_class_incorrect[$field_name] = '';
        }
        foreach ($this->ar_broken as $field_name => $v) {
            $ar_class_incorrect[$field_name] = ' class="state-warning"';
        }

        $this->oTpl->addVal(
            'v:text_after',
            '<div class="center">' . '<input type="hidden" name="arg[target]" value="' . $this->gv['target'] . '" />' . '<input type="hidden" name="arg[license_accepted]" value="1" />' . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step(
                $this->gv['step']
            ) . '" />' . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />' . '<input type="hidden" name="arp[post]" value="1" />' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                20007
            ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                10002
            ) . '</a>' . '</div></form>'
        );

        /* */
        $this->oTpl->addVal(
            'v:text_inside',
            '
<fieldset><legend>' . $this->oTkit->_(20028) . '</legend>

<label for="arp-db-type-"><em>' . $this->oTkit->_(20030) . '&#160;<strong class="state-warning">*</strong></em>
	<select id="arp-db-type-" class="inp w25" name="arp[db_type]"><option value="mysqli" selected="selected">MySQLi</option></select>
</label>

<label for="arp-db-host-"' . $ar_class_incorrect['db_host'] . '><em>' . $this->oTkit->_(20031) . '&#160;<strong class="state-warning">*</strong></em>
	<input id="arp-db-host-" type="text" class="inp w50" name="arp[db_host]" value="' . $this->gv['arp']['db_host'] . '"/>
	<em class="tip">' . $this->oTkit->_(20032) . ' ' . $this->oTkit->_(20078) . '</em>
</label>

<label for="arp-db-user-"' . $ar_class_incorrect['db_user'] . '><em>' . $this->oTkit->_(20033) . '&#160;<strong class="state-warning">*</strong></em>
	<input id="arp-db-user-" type="text" class="inp w50" name="arp[db_user]" value="' . $this->gv['arp']['db_user'] . '"/>
	<em class="tip">' . $this->oTkit->_(20034) . '</em>
</label>

<label for="arp-db-pass-"' . $ar_class_incorrect['db_pass'] . '><em>' . $this->oTkit->_(20035) . '&#160;<strong class="state-warning">*</strong></em>
	<span class="password-field">
		<input id="arp-db-pass-" type="password" class="inp" name="arp[db_pass]" value="' . $this->gv['arp']['db_pass'] . '"/>
		<button class="password-toggle" type="button" onclick="INSTALL_toggle_password(this)" title="' . $this->oTkit->_(20076) . '" aria-label="' . $this->oTkit->_(20076) . '" aria-pressed="false" data-input-id="arp-db-pass-" data-label-show="' . $this->oTkit->_(20076) . '" data-label-hide="' . $this->oTkit->_(20077) . '">' . self::PASSWORD_TOGGLE_ICON . '</button>
	</span>
	<em class="tip">' . $this->oTkit->_(20036) . '</em>
</label>

<label for="arp-db-prefix-"><em>' . $this->oTkit->_(20037) . '</em>
	<input id="arp-db-prefix-" type="text" class="inp w25" name="arp[db_prefix]" maxlength="' . $int_prefix_max_length . '" value="' . $this->gv['arp']['db_prefix'] . '" />
	<em class="tip">' . $this->oTkit->_(20038) . '</em>
</label>

<label for="arp-is-preinstall-"><em>&#160;<input id="arp-is-preinstall-" type="checkbox" name="arp[is_preinstall]" value="1" ' . $is_str_checked_preinstall . '/></em>
	' . $this->oTkit->_(20039) . '
	<em class="tip">' . $this->oTkit->_(20040) . '</em>
</label>

</fieldset>

<fieldset>
<legend>' . $this->oTkit->_(20041) . '</legend>

<label for="arp-name-new"' . $ar_class_incorrect['db_name_new'] . '><em>' . $this->oTkit->_(20042) . '</em>
<input onkeydown="INSTALL_select_db_name(\'arp-use-new\')" onclick="INSTALL_select_db_name(\'arp-use-new\')" type="text" id="arp-name-new" name="arp[db_name_new]" class="inp w50" value="' . $this->gv['arp']['db_name_new'] . '" />
<input type="radio" id="arp-use-new" name="arp[use_db]" value="new"' . $is_str_checked_new . ' />
<em class="tip">' . $this->oTkit->_(20044) . '</em>
</label>

<label for="arp-name-existent"' . $ar_class_incorrect['db_name_existent'] . '><em>' . $this->oTkit->_(20043) . '</em>
<input onkeydown="INSTALL_select_db_name(\'arp-use-existent\')" onclick="INSTALL_select_db_name(\'arp-use-existent\')" type="text" id="arp-name-existent" name="arp[db_name_existent]" class="inp w50" value="' . $this->gv['arp']['db_name_existent'] . '" />
<input type="radio" id="arp-use-existent" name="arp[use_db]" value="existent"' . $is_str_checked_existent . ' />
<em class="tip">' . $this->oTkit->_(20045) . '</em>
</label>

</fieldset>

<script type="text/javascript">
function INSTALL_select_db_name(id)
{
	document.forms[0][id].checked = true;
}

</script>
				'
        );

        break;
    case 3:
        /* Check database requirements */
        /* Validate */
        $is_error_db_name_existent = $is_error_db_name_new = 0;
        foreach ($this->gv['arp'] as $k => $v) {
            if ($v == '') {
                $this->ar_broken[$k] = true;
            }
            /* Special mode for radio buttons */
            if ($k == 'use_db' && $v == 'existent' && $this->gv['arp']['db_name_existent'] == '') {
                $this->ar_broken['db_name_existent'] = true;
                $is_error_db_name_existent = 1;
            } elseif ($k == 'use_db' && $v == 'new' && $this->gv['arp']['db_name_new'] == '') {
                $this->ar_broken['db_name_new'] = true;
                $is_error_db_name_new = 1;
            }
        }
        /* */
        if (!$is_error_db_name_existent && !$is_error_db_name_new) {
            if (isset($this->ar_broken['db_name_existent'])) {
                unset($this->ar_broken['db_name_existent']);
            }
            if (isset($this->ar_broken['db_name_new'])) {
                unset($this->ar_broken['db_name_new']);
            }
        }
        if ($fn_valid_prefix($this->gv['arp']['db_prefix'] ?? null)) {
            unset($this->ar_broken['db_prefix']);
        } else {
            $this->ar_broken['db_prefix'] = true;
        }
        /* Fields are incorrect */
        if (!empty($this->ar_broken)) {
            $this->oTpl->addVal('v:note_afterpost', $this->oHtml->get_note_afterpost($this->oTkit->_(20046), false));
            $this->gv['step']--;
            $this->page_body();
            return;
        }
        /* A new database must not be selected until it has been created. */
        $db_name = $this->gv['arp']['use_db'] === 'new' ? null : $this->gv['arp']['db_name_existent'];
        $db_conn = $this->_db_connect(
            $this->gv['arp']['db_host'],
            $this->gv['arp']['db_user'],
            $this->gv['arp']['db_pass'],
            $db_name
        );

        if ($db_conn) {
            if ($this->gv['arp']['use_db'] == 'new') {
                /* Create new database */
                if ($this->_db_select_db($db_conn, $this->gv['arp']['db_name_new'])) {
                    /* Database already exists */
                    $this->oTpl->addVal(
                        'v:note_afterpost',
                        $this->oHtml->get_note_afterpost(
                            $this->oTkit->_(
                                20052,
                                '<strong>' . $this->gv['arp']['db_name_new'] . '</strong>'
                            ) . '<br />' . $this->oTkit->_(20053),
                            false
                        )
                    );
                    $this->ar_broken['db_name_new'] = true;
                    $this->gv['step']--;
                    $this->page_body();
                    return;
                }

                $sql = "CREATE DATABASE `" . $this->_db_escape_identifier($this->gv['arp']['db_name_new']) . "`";

                if (!$this->_db_query($db_conn, $sql)) {
                    /* Unable to create new database */
                    $this->oTpl->addVal(
                        'v:note_afterpost',
                        $this->oHtml->get_note_afterpost(
                            $this->oTkit->_(
                                20050,
                                '<strong>' . $this->gv['arp']['db_name_new'] . '</strong>'
                            ) . '<br />' . $this->oTkit->_(20051),
                            false
                        )
                    );
                    $this->ar_broken['db_name_new'] = true;
                    $this->gv['step']--;
                    $this->page_body();
                    return;
                }
            } elseif ($this->gv['arp']['use_db'] == 'existent') {
                /* Use an existent database */
                if ($this->_db_select_db($db_conn, $this->gv['arp']['db_name_existent'])) {
                    /* New database selected */
                    $this->oTpl->addVal(
                        'v:note_afterpost',
                        $this->oHtml->get_note_afterpost(
                            $this->oTkit->_(20054, $this->gv['arp']['db_name_existent']),
                            true
                        )
                    );
                } else {
                    /* No such database, could not select */
                    $this->oTpl->addVal(
                        'v:note_afterpost',
                        $this->oHtml->get_note_afterpost(
                            $this->oTkit->_(
                                20049,
                                '<strong>' . $this->gv['arp']['db_name_existent'] . '</strong>'
                            ) . '<br />' . $this->oTkit->_(20048),
                            false
                        )
                    );
                    $this->ar_broken['db_name_existent'] = true;
                    $this->gv['step']--;
                    $this->page_body();
                    return;
                }
            }
        } else {
            /* Could not connect */
            $this->oTpl->addVal(
                'v:note_afterpost',
                $this->oHtml->get_note_afterpost(
                    $this->oTkit->_(
                        20047,
                        '<strong>' . $this->gv['arp']['db_host'] . '</strong>',
                        '<strong>' . $this->gv['arp']['db_user'] . '</strong>'
                    ) . '<br />' . $this->oTkit->_(20048) . '<br />' . $this->_db_connect_error(),
                    false
                )
            );
            $this->gv['step']--;
            $this->page_body();
            return;
        }
        /* Continue */
        $config = $this->oXml->get('reqcheck_glossword.xml');
        if (!is_array($config)) {
            $this->oTpl->addVal(
                'v:note_afterpost',
                $this->oHtml->get_note_afterpost(
                    $this->oTkit->_(20119, 'reqcheck_glossword.xml'),
                    false
                )
            );
            $this->gv['step']--;
            $this->page_body();
            return;
        }
        $this->oChecker->SetCfg($config);
        $ar_info = $this->oChecker->GetInfo();
        $ar_info['version'] = $this->g('version');
        $ar_results = $this->oChecker->GetResults();
        $points = $this->oChecker->GetPoints();

        /* Select version */
        $result = $this->_db_query($db_conn, 'SELECT VERSION() AS version');
        $db_version = '';
        if ($result) {
            while ($arV = mysqli_fetch_assoc($result)) {
                $db_version = $arV['version'];
            }
            mysqli_free_result($result);
        }
        $ar_results[] = [
            'tag'     => 'db',
            'name'    => $this->oTkit->_(10043),
            'val_ini' => $db_version,
            'val_req' => '5.7.0',
            'point'   => '',
            'descr'   => $this->oTkit->_(10044),
            'status'  => (version_compare($db_version, '5.7.0') > 0),
        ];
        /* Select max_packed size */
        $result = $this->_db_query($db_conn, 'SHOW VARIABLES LIKE "max_allowed_packet"');
        $db_max_allowed_packet = 0;
        if ($result) {
            while ($arV = mysqli_fetch_assoc($result)) {
                $db_max_allowed_packet = (int)$arV['Value'];
            }
            mysqli_free_result($result);
        }
        $ar_results[] = [
            'tag'     => 'db',
            'name'    => $this->oTkit->_(10041, 'max_allowed_packet'),
            'val_ini' => $this->oTkit->number_format($db_max_allowed_packet / 1024 / 1024, 1) . ' ' . $this->oTkit->_(10052),
            'val_req' => '1 ' . $this->oTkit->_(10052),
            'point'   => '',
            'descr'   => $this->oTkit->_(10042),
            'status'  => ($db_max_allowed_packet >= 512 * 1024),
        ];
        /* Checking permissions for folders */
        $ar_paths = [
            $this->g('path_temp_app'),
            $this->g('path_temp_app') . '/t',
            $this->g('path_temp_app') . '/a',
            $this->g('path_temp_app') . '/gw_cache_sql',
            $this->g('path_temp_app') . '/gw_export',
            $this->g('path_temp_app') . '/gw_logs',
        ];
        foreach ($ar_paths as $folder) {
            @$this->oFunc->file_put_contents($folder . '/index.html', 'Browsing disabled', 'w');
            $is_return = false;
            if (file_exists($folder) && is_dir($folder) && is_writeable($folder)) {
                $is_return = true;
            }
            $real_folder = realpath($folder) ? realpath($folder) : $folder;
            $real_folder = str_replace('\\', '/', $real_folder);
            $ar_results[] = [
                'tag'     => 'dir',
                'name'    => $this->oTkit->_(10045, $folder),
                'val_ini' => $is_return,
                'val_req' => true,
                'point'   => '',
                'descr'   => $this->oTkit->_(10046, $real_folder),
                'status'  => $is_return,
            ];
        }
        /* Checking permissions for files */
        $ar_files = [
            '../db_config.php',
        ];
        foreach ($ar_files as $filename) {
            $is_return = $fn_is_config_writable($filename);
            $real_filename = realpath(dirname($filename)) ? realpath(dirname($filename)) . '/' . basename(
                    $filename
                ) : $filename;
            $real_filename = str_replace('\\', '/', $real_filename);
            $ar_results[] = [
                'tag'     => 'file',
                'name'    => $this->oTkit->_(10047, $filename),
                'val_ini' => $is_return,
                'val_req' => true,
                'point'   => '',
                'descr'   => $this->oTkit->_(10046, $real_filename),
                'status'  => $is_return,
            ];
        }

        /* Heading */
        $this->oTpl->addVal(
            'v:current_status',
            $this->oTkit->_(
                10012
            ) . ': <strong>' . $ar_info['product'] . '</strong> ' . $ar_info['version']
        );
        $this->oHtml->append_html_title($this->oTkit->_(10012));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* Start HTML */
        $this->oTpl->set_tpl(GW2_TPL_WEB_INDEX);
        /* */
        foreach ($ar_results as $k => $v) {
            $class_li = $v['status'] ? 'status-ok' : 'status-error';
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == false ? $this->oTkit->_(10016) : $v['val_ini'];
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == true ? $this->oTkit->_(10017) : $v['val_ini'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == false ? $this->oTkit->_(10016) : $v['val_req'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == true ? $this->oTkit->_(10017) : $v['val_req'];
            $v['val_req'] = ($v['val_req'] == '-1') ? $this->oTkit->_(10018) : $v['val_req'];
            /* */
            switch ($v['name']) {
                case 'PHP_VERSION':
                    $v['name'] = $this->oTkit->_(10021);
                    $v['descr'] = $this->oTkit->_(10022);
                    break;
                case 'register_globals':
                    $v['descr'] = $this->oTkit->_(10024);
                    break;
                case 'getimagesize':
                    $v['descr'] = $this->oTkit->_(10026);
                    break;
                case 'PCRE_UTF8':
                    $v['name'] = $this->oTkit->_(10027);
                    $v['descr'] = $this->oTkit->_(10028);
                    break;
                case 'REQUEST_URI':
                    $v['descr'] = $this->oTkit->_(10031);
                    break;
                case 'mysqli':
                    $v['descr'] = $this->oTkit->_(10032);
                    break;
                case 'xml':
                    $v['descr'] = $this->oTkit->_(10033);
                    break;
                case 'gd':
                    $v['descr'] = $this->oTkit->_(10034);
                    break;
                case 'zlib':
                    $v['descr'] = $this->oTkit->_(10040);
                    break;
                case 'mbstring':
                    $v['descr'] = $this->oTkit->_(10035);
                    break;
                case 'mbstring.func_overload':
                    $v['descr'] = $this->oTkit->_(10036);
                    break;
                case 'mbstring.encoding_translation':
                    $v['descr'] = $this->oTkit->_(10037);
                    break;
                case 'mbstring.http_input':
                    $v['descr'] = $this->oTkit->_(10038);
                    break;
                case 'mbstring.http_output':
                    $v['descr'] = $this->oTkit->_(10039);
                    break;
            }
            /* */
            switch ($v['tag']) {
                case 'ini':
                    $v['name'] = $this->oTkit->_(10023, $v['name']);
                    break;
                case 'extension':
                    $v['name'] = $this->oTkit->_(10029, $v['name']);
                    break;
                case 'function':
                    $v['name'] = $this->oTkit->_(10025, $v['name']);
                    break;
                case 'servervar':
                    $v['name'] = $this->oTkit->_(10030, $v['name']);
                    break;
                /* Additions: to gwreqcheck */
                case 'db':
                case 'dir':
                case 'file':
                    /* Overwrite checker setting */
                    if ($this->oChecker->is_checked_total) {
                        $this->oChecker->is_checked_total = $v['status'];
                    }
                    break;
            }
            /* */
            $this->oTpl->assign([
                'v:id'            => hash('md5', $v['name']),
                'v:li_class'      => $class_li,
                'v:subject'       => $v['name'],
                'v:val_ini'       => $v['val_ini'],
                'v:val_req'       => $v['val_req'],
                'v:pts'           => $v['point'],
                'v:description'   => $v['descr'],
                'v:passed_failed' => $v['status'] ? $this->oTkit->_(10007) : $this->oTkit->_(10006),
            ]);
            $this->oTpl->parseDynamic('foreach:sequence');
        }
        /* Total */
        $this->oTpl->assign([
            'v:total_points'        => '',
            'v:total_passed_failed' => $this->oChecker->GetChecked() ? $this->oTkit->_(
                10007
            ) : $this->oTkit->_(10006),
        ]);
        $this->oTpl->tmp['d']['if:sequence'] = true;

        /* Next step */
        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
        );
        $this->oTpl->addVal(
            'v:text_inside',
            '<input type="hidden" name="arg[target]" value="' . $this->gv['target'] . '" />' . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step(
                $this->gv['step']
            ) . '" />' . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />' . '<input type="hidden" name="arg[license_accepted]" value="1" />' . '<input type="hidden" name="arp[db_settings]" value="' . base64_encode(
                json_encode($this->gv['arp'])
            ) . '" />
		'
        );
        if ($this->oChecker->GetChecked()) {
            $this->oTpl->addVal(
                'v:text_after',
                '<div class="center">' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                    20007
                ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                    10002
                ) . '</a>' . '</div></form>'
            );
        } else {
            $this->oTpl->addVal(
                'v:text_after',
                $this->oHtml->get_note_afterpost(
                    $this->oTkit->_(10048),
                    false
                ) . '<br /><br /><div class="center">' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                    20007
                ) . '</a>' . ' <a href="#" class="submitcancel" onclick="window.location.reload();return false">' . $this->oTkit->_(
                    10049
                ) . '</a>' . '</div></form>'
            );
        }
        break;
    case 4:
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20067));
        $this->oHtml->append_html_title($this->oTkit->_(20067));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* Admin account and installation path */
        if (!isset($this->gv['arp']['post'])) {
            $server_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '');
            /* E-mail addresses cannot contain a port, so use the host name only. */
            $email_host = preg_replace('/:[0-9]+$/', '', $server_host);
            $this->gv['arp']['admin_name'] = 'Admin User';
            $this->gv['arp']['admin_login'] = 'admin';
            $this->gv['arp']['admin_pass'] = '';
            $this->gv['arp']['server_host'] = $server_host;
            $this->gv['arp']['admin_email'] = 'admin@' . ($email_host !== '' ? $email_host : 'localhost');
            $this->gv['arp']['server_dir'] = dirname(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');
            $ar_path = explode("/", $this->gv['arp']['server_dir']);
            unset($ar_path[sizeof($ar_path) - 1]);
            $this->gv['arp']['server_dir'] = implode('/', $ar_path);
        }

        /* Highlight incorrect fields */
        foreach ($this->gv['arp'] as $field_name => $v) {
            $ar_class_incorrect[$field_name] = '';
        }
        foreach ($this->ar_broken as $field_name => $v) {
            $ar_class_incorrect[$field_name] = ' class="state-warning"';
        }

        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
        );
        $this->oTpl->addVal(
            'v:text_after',
            '<div class="center">' . $token_field . '<input type="hidden" name="arg[target]" value="install" />' . '<input type="hidden" name="arg[license_accepted]" value="1" />' . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step(
                $this->gv['step']
            ) . '" />' . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />' . '<input type="hidden" name="arp[post]" value="1" />' . '<input type="hidden" name="arp[db_settings]" value="' . ($this->gv['arp']['db_settings'] ?? '') . '" />' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                20007
            ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                10002
            ) . '</a>' . '</div></form>'
        );

        $this->oTpl->addVal(
            'v:text_inside',
            '
<fieldset><legend>' . $this->oTkit->_(20068) . '</legend>
<label for="arp-admin-name-"' . $ar_class_incorrect['admin_name'] . '><em>' . $this->oTkit->_(20055) . '&#160;<strong class="state-warning">*</strong></em>
	<input id="arp-admin-name-" type="text" class="inp w50" name="arp[admin_name]" maxlength="' . $int_admin_name_max_length . '" value="' . $this->gv['arp']['admin_name'] . '" />
</label>

<label for="arp-admin-email-"><em>' . $this->oTkit->_(20056) . '</em>
	<input id="arp-admin-email-" type="text" class="inp w50" name="arp[admin_email]" value="' . $this->gv['arp']['admin_email'] . '" />
</label>

<label for="arp-admin-login-"' . $ar_class_incorrect['admin_login'] . '><em>' . $this->oTkit->_(20057) . '&#160;<strong class="state-warning">*</strong></em>
	<input id="arp-admin-login-" type="text" class="inp w50" name="arp[admin_login]" maxlength="' . $int_admin_login_max_length . '" value="' . $this->gv['arp']['admin_login'] . '" />
</label>

<label for="arp-admin-pass-"' . $ar_class_incorrect['admin_pass'] . '><em>' . $this->oTkit->_(20058) . '&#160;<strong class="state-warning">*</strong></em>
	<span class="password-field w50">
		<input id="arp-admin-pass-" type="password" class="inp" name="arp[admin_pass]" maxlength="' . $int_password_max_length . '" value="' . htmlspecialchars((string)$this->gv['arp']['admin_pass'], ENT_QUOTES, 'UTF-8') . '" />
		<button class="password-toggle" type="button" onclick="INSTALL_toggle_password(this)" title="' . $this->oTkit->_(20076) . '" aria-label="' . $this->oTkit->_(20076) . '" aria-pressed="false" data-input-id="arp-admin-pass-" data-label-show="' . $this->oTkit->_(20076) . '" data-label-hide="' . $this->oTkit->_(20077) . '">' . self::PASSWORD_TOGGLE_ICON . '</button>
	</span>
</label>
</fieldset>

<fieldset><legend>' . $this->oTkit->_(20059) . '</legend>

<label for="arp-server-proto-"><em>' . $this->oTkit->_(20060) . '&#160;<strong class="state-warning">*</strong></em>
<select id="arp-server-proto-" name="arp[server_proto]" class="inp w25"><option value="http://" selected="selected">http://</option><option value="https://">https://</option></select></label>

<label for="arp-server-host-"' . $ar_class_incorrect['server_host'] . '><em>' . $this->oTkit->_(20061) . '&#160;<strong class="state-warning">*</strong></em>
<input id="arp-server-host-" name="arp[server_host]" maxlength="255" type="text" class="inp w75" value="' . $this->gv['arp']['server_host'] . '" />
<em class="tip">127.0.0.1, www.domain.tld</em></label>

<label for="arp-server-dir-"' . $ar_class_incorrect['server_dir'] . '><em>' . $this->oTkit->_(20062) . '</em>
<input id="arp-server-dir-" name="arp[server_dir]" maxlength="255" type="text" class="inp w75" value="' . $this->gv['arp']['server_dir'] . '" />
<em class="tip">' . $this->oTkit->_(20064) . '</em>
</label>

<label>
<em>' . $this->oTkit->_(20063) . '</em>
<textarea rows="2" cols="40" id="full-path" class="inp w75 disabled" disabled="disabled"></textarea>
</label>

</fieldset>

<script type="text/javascript">
function INSTALL_update_full_path()
{
	document.forms[0][\'full-path\'].value = 
		document.forms[0][\'arp-server-proto-\'].value +
		document.forms[0][\'arp-server-host-\'].value + 
		document.forms[0][\'arp-server-dir-\'].value;
	start_timer_full_path();
}
function start_timer_full_path()
{
	setTimeout(function(){INSTALL_update_full_path();}, 500);
}
start_timer_full_path();
</script>
'
        );
        break;
    case 5:
        /* Validate */
        foreach ($this->gv['arp'] as $k => $v) {
            if ($v == '') {
                $this->ar_broken[$k] = true;
            }
        }
        /* Not required */
        if (isset($this->ar_broken['admin_email'])) {
            unset($this->ar_broken['admin_email']);
        }
        if (isset($this->ar_broken['server_dir'])) {
            unset($this->ar_broken['server_dir']);
        }
        $admin_name = $this->gv['arp']['admin_name'] ?? null;
        if (!is_string($admin_name) || preg_match('/\A.{1,' . $int_admin_name_max_length . '}\z/su', $admin_name) !== 1) {
            $this->ar_broken['admin_name'] = true;
        }
        $admin_login = $this->gv['arp']['admin_login'] ?? null;
        if (!is_string($admin_login) || preg_match('/\A.{1,' . $int_admin_login_max_length . '}\z/su', $admin_login) !== 1) {
            $this->ar_broken['admin_login'] = true;
        }
        if (strlen((string)$this->gv['arp']['admin_pass']) > $int_password_max_length) {
            $this->ar_broken['admin_pass'] = true;
        }
        /* Fields are incorrect */
        if (!empty($this->ar_broken)) {
            $this->oTpl->addVal('v:note_afterpost', $this->oHtml->get_note_afterpost($this->oTkit->_(20046), false));
            $this->gv['step']--;
            $this->page_body();
            return;
        }
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20065));
        $this->oHtml->append_html_title($this->oTkit->_(20065));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* Stop before any database changes when the configuration file cannot be written */
        if (!$fn_is_config_writable($file_config)) {
            $this->oTpl->set_tpl(GW2_TPL_WEB_INDEX);
            $this->oTpl->assign([
                'v:id'            => hash('md5', $this->oTkit->_(20070)),
                'v:li_class'      => 'status-error',
                'v:subject'       => $this->oTkit->_(10047, $file_config),
                'v:val_ini'       => $this->oTkit->_(10016),
                'v:val_req'       => $this->oTkit->_(10017),
                'v:pts'           => '',
                'v:description'   => $this->oTkit->_(10046, $fn_real_filename($file_config)),
                'v:passed_failed' => $this->oTkit->_(10006),
            ]);
            $this->oTpl->parseDynamic('foreach:sequence');
            $this->oTpl->assign([
                'v:total_points'        => '',
                'v:total_passed_failed' => $this->oTkit->_(10006),
            ]);
            $this->oTpl->tmp['d']['if:sequence'] = true;
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }

        $ar_results = [];

        $this->gv['arp']['db_settings'] = $fn_decode_install_state($this->gv['arp']['db_settings'] ?? null);
        $install_state = $fn_validate_install_state($this->gv['arp']);
        if ($install_state === null) {
            $this->oTpl->set_tpl(GW2_TPL_WEB_INDEX);
            $this->oTpl->addVal(
                'v:text_inside',
                $this->oHtml->get_note_afterpost($this->oTkit->_(20046), false)
            );
            break;
        }

        $this->gv['arp'] = $install_state;
        $db_settings = $install_state['db_settings'];

        /* Prepare configuration file */
        $str_file = '<' . '?php';
        $str_file .= CRLF . '/* Database settings for Glossword */';
        $str_file .= CRLF . sprintf("define('GW_DB_HOST', %s);", var_export($db_settings['db_host'], true));
        $str_file .= CRLF . sprintf("define('GW_DB_DATABASE', %s);", var_export($db_settings['db_name'], true));
        $str_file .= CRLF . sprintf("define('GW_DB_USER', %s);", var_export($db_settings['db_user'], true));
        $str_file .= CRLF . sprintf("define('GW_DB_PASSWORD', %s);", var_export($db_settings['db_pass'], true));
        $str_file .= CRLF . sprintf("\$sys['tbl_prefix'] = %s;", var_export($db_settings['db_prefix'], true));
        $str_file .= CRLF . sprintf("\$sys['db_type'] = %s;", var_export($db_settings['db_type'], true));
        $str_file .= CRLF . '/* Path names for Glossword */';
        $str_file .= CRLF . sprintf("\$sys['server_proto'] = %s;", var_export((string) $this->gv['arp']['server_proto'], true));
        $str_file .= CRLF . sprintf("\$sys['server_host'] = %s;", var_export((string) $this->gv['arp']['server_host'], true));
        $str_file .= CRLF . sprintf("\$sys['server_dir'] = %s;", var_export((string) $this->gv['arp']['server_dir'], true));
        $str_file .= CRLF . '/* Path to sources */';
        $str_file .= CRLF . "\$sys['server_url'] = \$sys['server_proto'].\$sys['server_host'].\$sys['server_dir'];";
        $str_file .= CRLF . "\$sys['file_login'] = 'gw_login.php';";
        $str_file .= CRLF . "\$sys['file_admin'] = 'gw_admin.php';";
        $str_file .= CRLF . "\$sys['path_addon'] = 'gw_addon';";
        $str_file .= CRLF . "\$sys['path_admin'] = 'gw_admin';";
        $str_file .= CRLF . "\$sys['path_gwlib'] = 'lib';";
        $str_file .= CRLF . "\$sys['path_img'] = 'img';";
        $str_file .= CRLF . "\$sys['path_include'] = 'inc';";
        $str_file .= CRLF . "\$sys['path_include_local'] = 'inc';";
        $str_file .= CRLF . "\$sys['path_locale'] = 'gw_locale';";
        $str_file .= CRLF . "\$sys['path_tpl'] = 'templates';";
        $str_file .= CRLF . "\$sys['path_css_script'] = \$sys['server_dir'];";
        $str_file .= CRLF . "\$sys['page_admin'] = \$sys['server_dir'] .'/'. \$sys['file_admin'];";
        $str_file .= CRLF . "\$sys['page_login'] = \$sys['server_dir'] .'/'. \$sys['file_login'];";
        $str_file .= CRLF . "\$sys['token'] = '" . bin2hex(random_bytes(16)) . "';";
        $str_file .= CRLF . "\$sys['is_allow_tech_support'] = 0;";
        $str_file .= CRLF . "/* CAPTCHA on the login and lost-password forms; 0 turns it off */";
        $str_file .= CRLF . "\$sys['is_login_captcha'] = 1;";
        $str_file .= CRLF;

        /* Connect to database */
        /* Set Database class */
        $this->oDb = $this->_init_db($db_settings);
        $schema_sql = array_values($fn_install_sql('sql/install-structure.sql', $db_settings['db_prefix']));
        $seed_sql = $fn_install_sql('sql/install-data.sql', $db_settings['db_prefix'], true);
        $schema_tables = [];
        foreach ($schema_sql as $sql) {
            if (preg_match('/\ACREATE TABLE `([a-z0-9_]+)`/i', $sql, $matches)) {
                $schema_tables[] = $matches[1];
            }
        }
        if (!$schema_tables || count($schema_tables) !== count($schema_sql) || !$seed_sql) {
            $this->oTpl->addVal('v:text_inside', $fn_html_cannot_continue(false));
            break;
        }
        $ar_sql_tables = $schema_tables;
        if (isset($db_settings['is_preinstall'])) {
            $ar_sql_tables[] = $db_settings['db_prefix'] . 'dict_example';
        }

        // Only resume tables this session created in this database, not tables that were already present.
        $destination = [$db_settings['db_host'], $db_settings['db_name'], $db_settings['db_prefix']];
        $created_tables = ($install_progress['step'] ?? null) === 5 && ($install_progress['destination'] ?? null) === $destination
            ? $install_progress['created_tables']
            : [];
        $created_count = count($created_tables);
        $placeholders = implode(', ', array_fill(0, count($ar_sql_tables), '?'));
        $existing = $this->oDb->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME IN (' . $placeholders . ') ORDER BY TABLE_NAME',
            $ar_sql_tables
        );
        if (!$existing) {
            $this->oTpl->addVal('v:text_inside', $this->oHtml->get_note_afterpost($this->oTkit->_(20097), false));
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }
        $existing_tables = array_column($existing->result_array(), 'TABLE_NAME');
        $conflicts = array_diff($existing_tables, $created_tables);
        if ($conflicts) {
            $this->oTpl->addVal('v:text_inside', $this->oHtml->get_note_afterpost(
                $this->oTkit->_(20127, gw_htmlspecialchars_ltgt(implode(', ', $conflicts))),
                false
            ));
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(false));
            break;
        }
        if ($created_tables !== array_slice($schema_tables, 0, $created_count) || array_diff($created_tables, $existing_tables)) {
            $this->oTpl->addVal('v:text_inside', $this->oHtml->get_note_afterpost($this->oTkit->_(20097), false));
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }
        $_SESSION['gw_install_progress'] = ['step' => 5, 'destination' => $destination, 'created_tables' => $created_tables];
        $is_return = true;
        for ($i = $created_count, $count = count($schema_sql); $i < $count; $i++) {
            if (!$fn_run_install_sql([$schema_sql[$i]])) {
                $is_return = false;
                break;
            }
            $_SESSION['gw_install_progress']['created_tables'][] = $schema_tables[$i];
        }
        /* Step results */
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20066),
            'val_ini' => $is_return,
            'val_req' => true,
            'point'   => '',
            'descr'   => '(' . sizeof($ar_sql_tables) . ') ' . implode(', ', $ar_sql_tables),
            'status'  => $is_return,
        ];
        /* Change default settings */
        require_once __DIR__ . '/../../inc/func.sql.inc.php';
        require_once __DIR__ . '/../includes/tvs-migration.php';
        $default_theme = 'intelligence';
        $version_row = $is_return ? $this->oDb->get_where('settings', ['settings_key' => 'version'], 1) : false;
        // The empty version row is written only when the seed and settings transaction commits.
        $version = $version_row ? ($version_row->row_array()['settings_val'] ?? null) : null;
        $settings_written = $version_row && ($version === null || trim($version) === '') && $fn_install_transaction(function () use (
            $version,
            $fn_run_install_sql,
            $seed_sql,
            $default_theme
        ): bool {
            if ($version === null) {
                if (!$fn_run_install_sql($seed_sql)) {
                    return false;
                }
                try {
                    gw_install_tvs_import($this->oDb);
                } catch (UnexpectedValueException $error) {
                    error_log('Glossword installer: ' . $error->getMessage());
                    return false;
                }
            }
            if (!$this->oDb->update('users', [
                'password'      => password_hash(
                    (string)$this->gv['arp']['admin_pass'],
                    PASSWORD_DEFAULT
                ),
                // Store the legacy login format; the database driver handles SQL escaping separately.
                'login'         => strtr($this->gv['arp']['admin_login'], gw_db_legacy_chars()),
                'is_active'     => 1,
                'date_reg'      => $this->g(
                    'time_gmt'
                ),
                'user_fname'    => $this->gv['arp']['admin_name'],
                'user_sname'    => ' ',
                'user_email'    => $this->gv['arp']['admin_email'],
                'user_perm'     => gw_user_settings_encode(array_fill_keys([
                    'IS-EMAIL', 'IS-LOGIN', 'IS-PASSWORD', 'IS-USERS', 'IS-TOPICS-OWN', 'IS-TOPICS',
                    'IS-DICTS-OWN', 'IS-DICTS', 'IS-TERMS-OWN', 'IS-TERMS', 'IS-TERMS-IMPORT', 'IS-TERMS-EXPORT',
                    'IS-CPAGES-OWN', 'IS-CPAGES', 'IS-SYS-SETTINGS', 'IS-SYS-MNT', 'IS-TVS',
                ], 1)),
                'user_settings' => gw_user_settings_encode([
                    'avatar_img'    => '',
                    'avatar_img_y'  => '',
                    'avatar_img_x'  => '',
                    'gmt_offset'    => '3',
                    'is_htmled'     => '1',
                    'is_use_avatar' => 0,
                    'locale_name'   => 'en-utf8',
                    'location'      => '',
                    'visualtheme'   => $default_theme,
                    'dictionaries'  => [],
                ]),
            ], ['id_user' => '2'])) {
                return false;
            }
            /* The installed version is recorded only when setup is complete. */
            foreach ([
                'y\_name' => $this->gv['arp']['admin_name'],
                'y\_email' => $this->gv['arp']['admin_email'],
                'site\_email' => $this->gv['arp']['admin_email'],
                'site\_email\_from' => $this->gv['arp']['admin_email'],
                'visualtheme' => $default_theme,
                'site\_name' => $this->g('site_name'),
                'site\_desc' => $this->g('site_desc'),
            ] as $key => $value) {
                if (!$this->oDb->update('settings', ['settings_val' => $value], ['settings_key' => $key])) {
                    return false;
                }
            }
            return true;
        });
        $ar_results[] = [
            'tag'     => 'db',
            'name'    => $this->oTkit->_(20015),
            'val_ini' => $settings_written,
            'val_req' => true,
            'point'   => '',
            'descr'   => '',
            'status'  => $settings_written,
        ];

        /* The bundled translations are imported in the same transaction. */
        $ar_items = array_map('basename', gw_install_tvs_files());
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20129),
            'val_ini' => $settings_written,
            'val_req' => true,
            'point'   => '',
            'descr'   => '(' . count($ar_items) . ') ' . implode(', ', $ar_items),
            'status'  => $settings_written,
        ];

        /* Import custom pages */
        $pages_imported = $settings_written && $this->import_custom_pages_file('xml/gw_custom_pages.xml');
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20069),
            'val_ini' => $pages_imported,
            'val_req' => true,
            'point'   => '',
            'descr'   => 'gw_custom_pages.xml',
            'status'  => $pages_imported,
        ];

        /* Publish the configuration only after the required database steps succeed. */
        $is_config_written = $pages_imported && $fn_write_config($file_config, $str_file);
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20070),
            'val_ini' => $is_config_written,
            'val_req' => true,
            'point'   => '',
            'descr'   => $this->oTkit->_(10047, $fn_real_filename($file_config)),
            'status'  => $is_config_written,
        ];

        /* */
        $this->oTpl->set_tpl(GW2_TPL_WEB_INDEX);
        /* */
        foreach ($ar_results as $k => $v) {
            $class_li = $v['status'] ? 'status-ok' : 'status-error';
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == false ? $this->oTkit->_(10016) : $v['val_ini'];
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == true ? $this->oTkit->_(10017) : $v['val_ini'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == false ? $this->oTkit->_(10016) : $v['val_req'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == true ? $this->oTkit->_(10017) : $v['val_req'];
            $v['val_req'] = ($v['val_req'] == '-1') ? $this->oTkit->_(10018) : $v['val_req'];
            $this->oTpl->assign([
                'v:id'            => hash('md5', $v['name']),
                'v:li_class'      => $class_li,
                'v:subject'       => $v['name'],
                'v:val_ini'       => $v['val_ini'],
                'v:val_req'       => $v['val_req'],
                'v:pts'           => $v['point'],
                'v:description'   => $v['descr'],
                'v:passed_failed' => $v['status'] ? $this->oTkit->_(10007) : $this->oTkit->_(10006),
            ]);
            $this->oTpl->parseDynamic('foreach:sequence');
        }
        /* The installation can continue only when all required writes succeeded. */
        $this->oTpl->assign([
            'v:total_points'        => '',
            'v:total_passed_failed' => $is_config_written ? $this->oTkit->_(10007) : $this->oTkit->_(10006),
        ]);
        $this->oTpl->tmp['d']['if:sequence'] = true;
        if (!$is_config_written) {
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }
        unset($install_state['admin_pass']);
        $_SESSION['gw_install_progress'] = [
            'step' => 6,
            'state' => $install_state,
            'config_hash' => hash('sha256', $str_file),
        ];

        /* Write OpenSearch */
        $str_oo = $this->oFunc->file_get_contents('../templates/common/opensearch.xml');
        $str_oo = str_replace('{v:site_name}', $this->g('site_name'), $str_oo);
        $str_oo = str_replace('{v:site_desc}', $this->g('site_desc'), $str_oo);
        $str_oo = str_replace(
            '{v:server_url}',
            strip_tags(
                $this->gv['arp']['server_proto'] . $this->gv['arp']['server_host'] . $this->gv['arp']['server_dir']
            ),
            $str_oo
        );
        $this->oFunc->file_put_contents($this->g('path_temp_app') . '/opensearch.xml', $str_oo, 'w');

        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
        );
        $this->oTpl->addVal(
            'v:text_inside',
            $token_field . '<input type="hidden" name="arg[target]" value="install" />'
            . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step($this->gv['step']) . '" />'
            . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />'
            . '<input type="hidden" name="arg[license_accepted]" value="1" />'
        );


        $this->oTpl->addVal(
            'v:text_after',
            '<div class="center">' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                20007
            ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                10002
            ) . '</a>' . '</div></form>'
        );
        break;
    case 6:
        /* Import: topics, visual themes, custom alphabetic order */

        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20071));
        $this->oHtml->append_html_title($this->oTkit->_(20071));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        $ar_results = [];
        $this->gv['arp'] = $install_progress['state'];

        /* Connect to database */
        /* Set Database class */
        $this->oDb = $this->_init_db($this->gv['arp']['db_settings']);
        $this->oDb->db_debug_q = false;

        /* Import sample data */
        if (isset($this->gv['arp']['db_settings']['is_preinstall'])) {
            if (empty($install_progress['sample_imported'])) {
                $prefix = $install_progress['state']['db_settings']['db_prefix'];
                $example_sql = $fn_install_sql('sql/install-example.sql', $prefix);
                $example_table = $prefix . 'dict_example';
                $create = array_shift($example_sql);
                $ready = is_string($create) && str_starts_with($create, 'CREATE TABLE `' . $example_table . '`')
                    && $example_sql !== [];
                if ($ready && empty($install_progress['sample_created'])) {
                    $ready = $fn_run_install_sql([$create]);
                    if ($ready) {
                        $_SESSION['gw_install_progress']['sample_created'] = true;
                    }
                }
                // The dictionary row is part of the same transaction as the example terms and index.
                $sample_row = $ready ? $this->oDb->get_where('dict', ['id' => 1], 1) : false;
                $sample_table = $sample_row ? ($sample_row->row_array()['tablename'] ?? null) : null;
                $sample_imported = $sample_row && ($sample_table === $example_table || ($sample_table === null
                    && $fn_install_transaction(static fn (): bool => $fn_run_install_sql($example_sql))));
                if (!$sample_imported) {
                    $this->oTpl->addVal('v:text_inside', $this->oHtml->get_note_afterpost($this->oTkit->_(20097), false));
                    $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
                    break;
                }
                $_SESSION['gw_install_progress']['sample_imported'] = true;
            }
            /* Update dictionary dates */
            $dates = ['date_created' => $this->g('time_gmt') - 60, 'date_modified' => $this->g('time_gmt')];
            $is_return = $this->oDb->update('dict', $dates, ['id' => '1'])
                && $this->oDb->update('history_terms', $dates, ['id_dict' => '1']);
            $ar_results[] = [
                'tag'     => 'db',
                'name'    => $this->oTkit->_(20039),
                'val_ini' => $is_return,
                'val_req' => true,
                'point'   => '',
                'descr'   => $this->oTkit->_(20040),
                'status'  => $is_return,
            ];
        }
        /* Import topics */
        $is_return = $this->import_topics_file('xml/gw_topics_map.xml');
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20012),
            'val_ini' => $is_return,
            'val_req' => true,
            'point'   => '',
            'descr'   => 'gw_topics_map.xml',
            'status'  => $is_return,
        ];

        /* Import visual themes */
        $theme_files = $this->get_visual_theme_files();
        $is_return = $theme_files !== [];
        $ar_items = [];
        foreach ($theme_files as $filename) {
            if (!$this->import_visual_themes_file($filename)) {
                $is_return = false;
            }
            $ar_items[] = basename($filename);
        }
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20011),
            'val_ini' => $is_return,
            'val_req' => true,
            'point'   => '',
            'descr'   => '(' . sizeof($ar_items) . ') ' . implode(', ', $ar_items),
            'status'  => $is_return,
        ];

        /* Import alphabetic orders */
        $az_files = glob('xml/custom-az_*.xml') ?: [];
        $is_return = $az_files !== []
            && $this->oDb->truncate('custom_az')
            && $this->oDb->truncate('custom_az_profiles')
            && $this->oDb->insert(
                'custom_az_profiles',
                ['id_profile' => '1', 'is_active' => '1', 'profile_name' => '! UTF-8 Order']
            );
        if ($is_return) {
            foreach ($az_files as $filename) {
                if (!$this->import_custom_az_file($filename)) {
                    $is_return = false;
                }
            }
        }
        $ar_items = array_map('basename', $az_files);
        $ar_results[] = [
            'tag'     => 'file',
            'name'    => $this->oTkit->_(20010) . ': ' . $this->oTkit->_(20072),
            'val_ini' => $is_return,
            'val_req' => true,
            'point'   => '',
            'descr'   => '(' . sizeof($ar_items) . ') ' . implode(', ', $ar_items),
            'status'  => $is_return,
        ];
        /* Optimize and check tables */
        $this->oDb->query('CHECK TABLE `' . $this->gv['arp']['db_settings']['db_prefix'] . 'custom_az`');

        /* */
        $this->oTpl->set_tpl(GW2_TPL_WEB_INDEX);
        $all_passed = true;
        foreach ($ar_results as $k => $v) {
            $all_passed = $all_passed && $v['status'];
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == false ? $this->oTkit->_(10016) : $v['val_ini'];
            $v['val_ini'] = is_bool($v['val_ini']) && $v['val_ini'] == true ? $this->oTkit->_(10017) : $v['val_ini'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == false ? $this->oTkit->_(10016) : $v['val_req'];
            $v['val_req'] = is_bool($v['val_req']) && $v['val_req'] == true ? $this->oTkit->_(10017) : $v['val_req'];
            $v['val_req'] = ($v['val_req'] == '-1') ? $this->oTkit->_(10018) : $v['val_req'];
            $class_li = $v['status'] ? 'status-ok' : 'status-error';
            $this->oTpl->assign([
                'v:id'            => hash('md5', $v['name']),
                'v:li_class'      => $class_li,
                'v:subject'       => $v['name'],
                'v:val_ini'       => $v['val_ini'],
                'v:val_req'       => $v['val_req'],
                'v:pts'           => $v['point'],
                'v:description'   => $v['descr'],
                'v:passed_failed' => $v['status'] ? $this->oTkit->_(10007) : $this->oTkit->_(10006),
            ]);
            $this->oTpl->parseDynamic('foreach:sequence');
        }
        $this->oTpl->assign([
            'v:total_points'        => '',
            'v:total_passed_failed' => $this->oTkit->_($all_passed ? 10007 : 10006),
        ]);
        $this->oTpl->tmp['d']['if:sequence'] = true;
        if (!$all_passed) {
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }
        $_SESSION['gw_install_progress']['step'] = 7;

        /* */
        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
        );
        $this->oTpl->addVal(
            'v:text_inside',
            $token_field . '<input type="hidden" name="arg[target]" value="install" />'
            . '<input type="hidden" name="arg[step]" value="' . $this->get_next_step($this->gv['step']) . '" />'
            . '<input type="hidden" name="arg[il]" value="' . $this->gv['il'] . '" />'
            . '<input type="hidden" name="arg[license_accepted]" value="1" />'
        );
        $this->oTpl->addVal(
            'v:text_after',
            '<div class="center">' . ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                20007
            ) . '</a>' . ' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">' . $this->oTkit->_(
                10002
            ) . '</a>' . '</div></form>'
        );


        break;
    case 7:
        $this->gv['arp'] = $install_progress['state'];

        /* Record the installed database version only after every setup step is
           complete, so a fresh install and an upgraded database expose the same
           version marker for future updates. */
        $this->oDb = $this->_init_db($this->gv['arp']['db_settings']);
        $this->oDb->db_debug_q = false;
        $this->oDb->update('settings', ['settings_val' => $this->g('version')], ['settings_key' => 'version']);
        $query_version = $this->oDb->get_where('settings', ['settings_key' => 'version'], 1);
        $row_version = $query_version ? $query_version->row_array() : [];
        if (!isset($row_version['settings_val']) || trim((string)$row_version['settings_val']) !== $this->g('version')) {
            $this->oTpl->addVal('v:current_status', $this->oTkit->_(20090));
            $this->oHtml->append_html_title($this->oTkit->_(20090));
            $this->oTpl->addVal(
                'v:text_inside',
                '<p class="state-warning">' . $this->oTkit->_(20090) . '</p>'
                . $fn_html_cannot_continue(true)
            );
            break;
        }

        $lock_file = $this->g('file_lock');
        if ((!is_file($lock_file) && !@touch($lock_file)) || !is_file($lock_file)) {
            http_response_code(503);
            $this->oTpl->addVal('v:current_status', $this->oTkit->_(20018));
            $this->oTpl->addVal('v:text_inside', $this->oHtml->get_note_afterpost($this->oTkit->_(20128), false));
            $this->oTpl->addVal('v:text_after', $fn_html_cannot_continue(true));
            break;
        }
        unset($_SESSION['gw_install_progress'], $_SESSION['gw_install_token']);

        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20074));
        $this->oHtml->append_html_title($this->oTkit->_(20074));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* Link to administrative interface */
        $this->gv['arp']['server_url'] = $this->gv['arp']['server_proto'] . $this->gv['arp']['server_host'] . rtrim(
                $this->gv['arp']['server_dir'],
                '/'
            );
        $login_url = htmlspecialchars($this->gv['arp']['server_url'] . '/gw_login.php', ENT_QUOTES, 'UTF-8');
        $site_url = htmlspecialchars($this->gv['arp']['server_url'] . '/', ENT_QUOTES, 'UTF-8');

        $lock_path = gw_htmlspecialchars_ltgt($fn_real_filename($lock_file));

        $this->oTpl->addVal(
            'v:text_inside',
            '
<label>
<em>' . $this->oTkit->_(20057) . '</em>
<strong>' . htmlspecialchars((string)$this->gv['arp']['admin_login'], ENT_QUOTES, 'UTF-8') . '</strong>
</label>
<label>
<em>' . $this->oTkit->_(20068) . '</em>
<a href="' . $login_url . '" rel="noopener" target="_blank">' . $login_url . '</a>
</label>
<label>
<em>' . $this->oTkit->_(20073) . '</em>
<a href="' . $site_url . '" rel="noopener" target="_blank">' . $site_url . '</a>
</label>
<p class="note-afterpost" style="text-align: left;">' . $this->oTkit->_(20079, '<samp>' . $lock_path . '</samp>') . '</p>
'
        );

        break;
}

/* */
$this->oTpl->tmp['d']['if:install'] = true;
