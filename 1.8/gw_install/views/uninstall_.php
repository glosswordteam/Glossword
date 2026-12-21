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

/* */
$this->oHtml->append_html_title($this->oTkit->_(20004));

$this->oTpl->addVal('v:favicon', 'favicon_uninstall.ico');

$this->set_steps(2);

$ar_status = [];

/* Create the list of database tables */
/* See also settings_maintenance_8.inc.php */
$ar_tables = [
    'abbr',
    'abbr_phrase',
    'component',
    'component_map',
    'component_actions',
    'dict',
    'map_user_to_dict',
    'map_user_to_term',
    'pages',
    'pages_phrase',
    'pages_legacy_php',
    'search_results',
    'sessions',
    'settings',
    'stat_dict',
    'stat_search',
    'theme',
    'theme_group',
    'captcha',
    'theme_settings',
    'topics',
    'topics_phrase',
    'users',
    'wordlist',
    'wordmap',
    'history_terms',
    'statuses',
    'status_history',
    'custom_az',
    'custom_az_profiles',
    'virtual_keyboard',
    'auth_restore',
    'import_sessions',
];
/* Read database configuration file */
include('../db_config.php');
$ar_params['db_host'] = GW_DB_HOST;
$ar_params['db_user'] = GW_DB_USER;
$ar_params['db_name'] = GW_DB_DATABASE;
$ar_params['db_pass'] = GW_DB_PASSWORD;
$ar_params['db_prefix'] = $sys['tbl_prefix'];
$ar_params['db_type'] = $sys['db_type'];
$this->oDb = $this->_init_db($ar_params);
$this->oDb->db_debug_q = false;

/* Check if not installed */
if (!$this->oDb->table_exists('settings')) {
    $this->oTpl->addVal(
        'v:text_inside',
        '<p>' . $this->oTkit->_(20020) . '</p>' .
        '<p><a href="' . $this->g('file_index') . '">' . $this->oTkit->_(20021) . '</a></p>'

    );
    $this->oTpl->tmp['d']['if:install'] = true;
    return;
}

$this->oTpl->tmp['d']['if:install'] = true;
$step = (int) $this->gv['step'];
$t = $this->oTkit;
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$auth_error = '';
header('Cache-Control: no-store');

if (!in_array($step, [1, 2], true)) {
    return;
}
if ($step === 2 && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    $this->oTpl->addVal('v:text_inside', '<p>' . $escape($t->_(20099)) . '</p>');
    return;
}

session_name('GWUNINSTALL');
if (!session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_secure' => gw_get_protocol() === 'https://',
    'cookie_httponly' => 1,
    'cookie_samesite' => 'Strict',
])) {
    http_response_code(503);
    $this->oTpl->addVal('v:text_inside', '<p>' . $escape($t->_(20099)) . '</p>');
    return;
}

if ($step === 2) {
    $submitted_token = $_POST['uninstall_token'] ?? null;
    $session_token = $_SESSION['gw_uninstall_token'] ?? null;
    if (!is_string($submitted_token) || !is_string($session_token) || !hash_equals($session_token, $submitted_token)) {
        $auth_error = $t->_(20099);
    } else {
        unset($_SESSION['gw_uninstall_token']);
        $login = $_POST['uninstall_username'] ?? null;
        $password = $_POST['uninstall_password'] ?? null;
        $authorized = false;
        if (is_string($login) && $login !== '' && strlen($login) <= 128
            && is_string($password) && $password !== '' && strlen($password) <= 4096
        ) {
            require_once __DIR__ . '/../../inc/func.sql.inc.php';
            require_once __DIR__ . '/../../lib/class.session-1.9.php';
            $stored_login = strtr($login, gw_db_legacy_chars());
            $users_table = '`' . str_replace('`', '``', $this->oDb->dbprefix('users')) . '`';
            $result = $this->oDb->query(
                'SELECT password, user_perm FROM ' . $users_table
                . ' WHERE is_active = 1 AND id_user > 1 AND login IN (?, ?)'
                . ' ORDER BY (login = ?) DESC, id_user LIMIT 1',
                [$stored_login, $login, $stored_login]
            );
            $user = $result ? $result->row_array() : [];
            if ($user) {
                $permissions = @unserialize($user['user_perm'], ['allowed_classes' => false]);
                $permissions = is_array($permissions) ? array_change_key_case($permissions, CASE_UPPER) : [];
                $authorized = !empty($permissions['IS-SYS-SETTINGS']) && !empty($permissions['IS-SYS-MNT'])
                    && (new gw_session_1_9())->user_password_verify($password, $user['password']);
            }
        }
        if (!$authorized) {
            $auth_error = $t->_(20099);
        }
    }
    if ($auth_error !== '') {
        http_response_code(403);
        $step = 1;
    }
}

if ($step === 1) {
    $token = $_SESSION['gw_uninstall_token'] ??= bin2hex(random_bytes(32));
}
session_write_close();

switch ($step) {
    case 1:
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20004));
        $this->oHtml->append_html_title($this->oTkit->_(20004));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $step);

        /* Skip collecting information */

        /* Select dictionaries */
        $this->oDb->select('tablename');
        $this->oDb->from('dict');
        $query = $this->oDb->get();
        $arSql = $query ? $query->result_array() : [];
        foreach ($arSql as $k => $arV) {
            $v = str_replace('\_', '_', $arV['tablename']);
            $v = str_replace($ar_params['db_prefix'], '', $v);
            $ar_tables[] = $v;
        }

        $this->oTpl->addVal(
            'v:text_inside',
            '<input type="hidden" name="arg[target]" value="uninstall" />' .
            '<input type="hidden" name="arg[step]" value="' . $this->get_next_step($step) . '" />' .
            '<input type="hidden" name="arg[il]" value="' . $escape($this->gv['il']) . '" />' .
            '<input type="hidden" name="arg[post]" value="1" />' .
            '<input type="hidden" name="uninstall_token" value="' . $escape($token) . '" />' .
            ($auth_error !== '' ? '<p class="state-warning" role="alert">' . $escape($auth_error) . '</p>' : '') .
            '<fieldset><legend>' . $escape($t->_(20068)) . '</legend>' .
            '<label for="uninstall-username"><em>' . $escape($t->_(20057)) .
            '&#160;<strong class="state-warning">*</strong></em>' .
            '<input id="uninstall-username" class="inp w50" name="uninstall_username" autocomplete="username" required></label>' .
            '<label for="uninstall-password"><em>' . $escape($t->_(20058)) .
            '&#160;<strong class="state-warning">*</strong></em><span class="password-field w50">' .
            '<input id="uninstall-password" type="password" class="inp" name="uninstall_password" autocomplete="current-password" required>' .
            '<button class="password-toggle" type="button" onclick="INSTALL_toggle_password(this)"' .
            ' title="' . $escape($t->_(20076)) . '" aria-label="' . $escape($t->_(20076)) . '" aria-pressed="false"' .
            ' data-input-id="uninstall-password" data-label-show="' . $escape($t->_(20076)) .
            '" data-label-hide="' . $escape($t->_(20077)) . '">' . self::PASSWORD_TOGGLE_ICON . '</button></span></label></fieldset>' .
            '<div>' . $this->oTkit->_(20006, '<samp>' . $ar_params['db_name'] . '</samp>') . ':</div><br />' .
            '(' . sizeof($ar_tables) . ') ' . implode(', ', $ar_tables)
        );
        $this->oTpl->addVal(
            'v:text_before',
            '<form accept-charset="utf-8" action="' . $this->g(
                'file_index'
            ) . '" enctype="application/x-www-form-urlencoded" id="form-install" method="post">'
        );

        $this->oTpl->addVal(
            'v:text_after',
            '<div class="center">' .
            '<p class="state-warning">' . $this->oTkit->_(20005) . '</p>' .
            ' <a href="#" class="submitcancel" onclick="history.back(-1);return false">' . $this->oTkit->_(
                10016
            ) . '</a>' .
            ' <button type="submit" class="submitok">' . $this->oTkit->_(
                20004
            ) . '</button>' .
            '</div></form>'
        );
        break;
    case 2:
        /* Heading */
        $this->oTpl->addVal('v:current_status', $this->oTkit->_(20004));
        $this->oHtml->append_html_title($this->oTkit->_(20004));
        $this->oHtml->append_html_title($this->oTkit->_(10001) . ' ' . $this->gv['step']);

        /* == Uninstall == */

        /* Select dictionaries */
        $this->oDb->select('tablename');
        $this->oDb->from('dict');
        $query = $this->oDb->get();
        $arSql = $query ? $query->result_array() : [];
        foreach ($arSql as $k => $arV) {
            $v = str_replace('\_', '_', $arV['tablename']);
            $v = str_replace($ar_params['db_prefix'], '', $v);
            $ar_tables[] = $v;
        }
        /* */
        $ar_status[] = '(' . sizeof($ar_tables) . ') ' . implode(', ', $ar_tables);
        foreach ($ar_tables as $tablename) {
            $this->oDb->forge->drop_table($tablename);
        }
        $ar_status[] = $this->oTkit->_(20019);
        $ar_status[] = '<a href="' . $this->g('file_index') . '">' . $this->oTkit->_(20021) . '</a>';
        break;
}

/* */
if (!empty($ar_status)) {
    $this->oTpl->addVal(
        'v:text_inside',
        '<ul class="select-action"><li>' . implode('</li><li>', $ar_status) . '</li></ul>'
    );
}
