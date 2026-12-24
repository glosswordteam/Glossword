<?php
/**
 * Glossword - glossary compiler (http://glossword.biz/)
 * � 2008-2026 Glossword.biz team <team at glossword dot biz>
 * � 2002-2008 Dmitry N. Shilnikov
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *  (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
 */

/**
 *  Login process.
 */
define('IN_GW', 1);
/* Turn on any warnings */
error_reporting(E_ALL);
/* Admin is available only after installation is complete. */
if (!is_file('db_config.php') && !is_file('gw_temp/install_lock.txt')) {
    if (is_file('gw_install/index.php')) {
        /* Root-relative path; REQUEST_URI may contain PATH_INFO routing. */
        $script_dir = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : ''));
        $script_dir = ($script_dir === '.' || $script_dir === '/') ? '' : rtrim($script_dir, '/');
        header('Location: ' . $script_dir . '/gw_install/index.php', true, 303);
        exit;
    }
    http_response_code(503);
    exit('Installation is not complete.');
}
/* ------------------------------------------------------- */
/* Load configuration */
$sys['is_prepend'] = 1;
include_once('db_config.php');
include_once($sys['path_include_local'] . '/config.inc.php');

if (!defined('GW_DB_HOST')) {
    print "sys: Can't find config.inc.php GW_DB_HOST is not defined.";
    exit;
}
/* */
include_once($sys['path_include'] . '/class.forms.php');
include_once($sys['path_include'] . '/func.admin.inc.php');
/* --------------------------------------------------------
 * Database -> Query storage
 * ----------------------------------------------------- */
$oSqlQ = new $sys['class_queries'];
$oSqlQ->set_suffix('-' . $sys['db_type'] . '410');
/* ------------------------------------------------------- */
/* Append system settings */
$sys = array_merge($sys, gw_get_settings());

/* Fill empty settings */
$sys['visualtheme'] = isset($sys['visualtheme']) ? $sys['visualtheme'] : 'gw_admin';
/* Auto time for server  */
$sys['time_now'] = isset($_SERVER['REQUEST_TIME']) ? $_SERVER['REQUEST_TIME'] : time();
$sys['time_now_gmt_unix'] = $sys['time_now'] - date('Z');
$tmps = [];
/* --------------------------------------------------------
 * mod_rewrite configuration
 * ------------------------------------------------------- */
$sys['is_mod_rewrite'] = 0;
$oHtml = new gw_html;
$oHtml->setVar('is_htmlspecialchars', 0);
$oHtml->setVar('is_mod_rewrite', $sys['is_mod_rewrite']);
$oHtml->is_append_sid = 0;
$oHtml->id_sess_name = GW_SID;
/* --------------------------------------------------------
 * Register global variables
 * ----------------------------------------------------- */
$gw_this['vars'] = $oGlobals->register([
    GW_ACTION,
    GW_ID_DICT,
    'p',
    'r',
    GW_TARGET,
    'arPost',
    'visualtheme',
    'id',
    'cookie',
    'post',
    'k',
    'uri',
    GW_LANG_I,
    GW_LANG_C,
    'login',
    'q',
    'gw_visualtheme',
    'gw_is_save_visualtheme',
    'gw_' . GW_LANG_I,
    'gw_is_save_' . GW_LANG_I,
]);
$gw_this['cookie'] = [];
if (isset($gw_this['vars']['_cookie'])) {
    $gw_this['cookie'] = $gw_this['vars']['_cookie'];
    unset($gw_this['vars']['_cookie']);
}
$oGlobals->do_default($gw_this['vars'][GW_LANG_C], $gw_this['vars'][GW_LANG_I]);
$oGlobals->do_default($gw_this['vars']['lang_enc'], $sys['locale_name']);
$oGlobals->do_default($gw_this['vars']['uri'], '');
$sys['uri'] =& $gw_this['vars']['uri'];
/* */
$gw_this['vars']['visualtheme'] = 'gw_admin';

/* --------------------------------------------------------
 * Set interface language, last modified: 03 Sep 22007
 * ----------------------------------------------------- */
/* No custom language defined */
if ($gw_this['vars'][GW_LANG_I] == '') {
    $gw_this['vars'][GW_LANG_I] = $sys['locale_name'];
    /* Cookie overwrites default language */
    if (isset($gw_this['cookie']['gw_' . GW_LANG_I]) && $gw_this['cookie']['gw_' . GW_LANG_I] == '') {
        $gw_this['cookie']['gw_' . GW_LANG_I] = $gw_this['vars'][GW_LANG_I];
    } else {
        if (isset($gw_this['cookie']['gw_' . GW_LANG_I])) {
            $gw_this['vars'][GW_LANG_I] = $gw_this['cookie']['gw_' . GW_LANG_I];
        }
    }
}
$gw_this['vars']['is']['save_' . GW_LANG_I] = (isset($gw_this['cookie']['gw_is_save_' . GW_LANG_I]) && $gw_this['cookie']['gw_is_save_' . GW_LANG_I] == 1) ? 1 : 0;
$gw_this['vars'][GW_LANG_I] = preg_replace("/-([a-z0-9])+$/", '', $gw_this['vars'][GW_LANG_I]);
$gw_this['vars']['lang_enc'] = preg_replace("/^([a-z0-9])+-/", '', $gw_this['vars']['lang_enc']);
$gw_this['vars']['locale_name'] = $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc'];

if (isset($gw_this['vars']['arPost']['locale_name'])) {
    $gw_this['vars'][GW_LANG_I] = preg_replace("/-([a-z0-9])+$/", '', $gw_this['vars']['arPost']['locale_name']);
    $gw_this['vars']['lang_enc'] = preg_replace("/^([a-z0-9])+-/", '', $gw_this['vars']['lang_enc']);
    $gw_this['vars']['locale_name'] = $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc'];
}


/* Translation engine */
$oL = new gwtk;
$oL->setHomeDir($sys['path_locale']);
$gw_this['vars']['ar_languages'] = gw_filter_active_interface_languages($oL->getLanguages());
/* Use the default interface language when the selected one is not available */
gw_fix_interface_locale($gw_this['vars'], $gw_this['vars']['ar_languages'], $sys['locale_name']);
$oL->setLocale($gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc']);
$oL->applyCustomPhrases('admin', $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc']);
$oL->applyCustomPhrases('err', $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc']);
$oL->applyCustomPhrases('mail', $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc']);
/* "Refresh image" for the CAPTCHA */
$oL->applyCustomPhrases('options', $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc']);
/* Redirect URL */
$url_admin = $sys['server_proto'] . $sys['server_host'] . $sys['page_admin'];
#print $url_admin;
/* --------------------------------------------------------
 * Template engine
 * ------------------------------------------------------- */
$oTpl = new $sys['class_tpl'];
$oTpl->init('gw_admin');
$oTpl->is_tpl_show_names = $sys['is_tpl_show_names'];
$oTpl->addVal('v:path_tpl', $sys['server_dir'] . '/' . $sys['path_tpl'] . '/common');
$oTpl->addVal('v:language', $oL->languagelist(LOCALE_LANG_CODE));
$oTpl->addVal('v:text_direction', $oL->languagelist(LOCALE_LANG_DIRECTION));
$oTpl->addVal('v:charset', $oL->languagelist(LOCALE_LANG_ENCODING));
$oTpl->addVal('v:top_right', $oL->m('securenote'));
$oTpl->addVal('href:home', $sys['server_dir'] . '/index.php');
$oTpl->addVal('url:title_page', $oHtml->a($sys['page_index'], $oL->m('3_tomain')));
$oTpl->addVal('l:top_of_page', $oL->m('3_top'));
/* Current year, used in the copyright notice */
$oTpl->addVal('v:current_year', date('Y'));
$oTpl->addVal('v:html_title', $sys['site_name'] . $sys['txt_sep_htmltitle'] . $oL->m('2_login'));
$oTpl->addVal('v:path_css_script', $sys['path_css_script']);
$oTpl->addVal('v:path_img', $sys['path_img']);
$oTpl->addVal('v:site_name', $sys['site_name']);
$oTpl->addVal('v:path_css', $sys['server_dir'] . '/' . $sys['path_temporary'] . '/t/' . $gw_this['vars']['visualtheme']);
$oTpl->addVal('v:lang_i_name', GW_LANG_I);
$oTpl->addVal('v:lang_i_value', $gw_this['vars'][GW_LANG_I]);
/* I request you to retain the copyright notice! */
$oTpl->addVal('v:copyright', $sys['str_branding']);

$sys['css_align_right'] = 'right';
$sys['css_align_left'] = 'left';
if ($oL->languagelist(LOCALE_LANG_DIRECTION) == 'rtl') {
    $sys['css_align_right'] = 'left';
    $sys['css_align_left'] = 'right';
}
$oTpl->addVal('v:css_align_right', $sys['css_align_right']);
$oTpl->addVal('v:css_align_left', $sys['css_align_left']);

/* 24 jan 2006: load theme setting from database */
$ar_theme = gw_get_theme($gw_this['vars']['visualtheme']);
$oTpl->addVal('v:visualtheme', str_replace('_', '-', $gw_this['vars']['visualtheme']));
$oTpl->addVal('v:css_rev', (string) filemtime($sys['path_tpl'] . '/common/gw_tags.css'));
$admin_css = $sys['path_temporary'] . '/t/' . $gw_this['vars']['visualtheme'] . '/admin.css';
$oTpl->addVal('v:admin_css_rev', (string) (@filemtime($admin_css) ?: 0));

$tmp['ar_req'] = ['user_name', 'user_pass'];
/* */
$gw_this['str_status'] = '';

/* Start session */
$oSess = new gw_session_1_9;
$oSess->oDb =& $oDb;
$oSess->oL =& $oL;
$oSess->sys =& $sys;
$oSess->load_settings();
/* */
$str_login = '';
$vars = [];
/**
 * Check whether the login and lost-password forms ask for a CAPTCHA.
 *
 * On by default. Set `$sys['is_login_captcha'] = 0;` in db_config.php to turn it off,
 * for example when CAPTCHA images cannot be drawn. Without GD there is no CAPTCHA.
 *
 * @return bool
 */
function gw_login_is_captcha()
{
    global $sys;

    return (bool) ($sys['is_login_captcha'] ?? 1) && function_exists('imagecreatefrompng');
}

/**
 * Build the "Log in" or "Lost password" form.
 *
 * Fields are stacked vertically, a label above each input.
 * Layout and colors are defined in the gw_admin theme (admin.css, tpl_login).
 *
 * Both forms end with the CAPTCHA used by the feedback form, see gw_login_is_captcha().
 *
 * @param array $ar_vars Field values: user_name, user_pass, user_email, locale_name.
 * @param array $ar_broken Fields with invalid values; keys are field names, for example `captcha`.
 * @param array $ar_req Names of required fields.
 * @return string HTML code of the form.
 */
function gw_login_form($ar_vars, $ar_broken = [], $ar_req = [])
{
    global $oL, $oHtml, $oSess;
    global $sys, $gw_this;

    $oForm = new gwForms();
    /* Inputs fill the column; width comes from CSS */
    $oForm->setTag('input', 'style', '');
    $oForm->setTag('input', 'size', '64');

    /* One field: label with the "REQUIRED" mark, error message, control */
    $ar_req = array_flip($ar_req);
    $str_req = '&#160;<span class="red">*</span>';
    $str_broken = '<span class="login-field-error red">' . $oL->m('reason_9') . '</span>';
    $field = static function ($name, $label, $control) use ($oForm, $ar_req, $ar_broken, $str_req, $str_broken) {
        return '<div class="login-field">'
            . '<label for="' . $oForm->text_field2id('arPost[' . $name . ']') . '">' . $label . (isset($ar_req[$name]) ? $str_req : '') . '</label>'
            . (isset($ar_broken[$name]) ? $str_broken : '')
            . $control
            . '</div>';
    };

    $url_login = $oSess->url_login . '?' . GW_TARGET . '=' . GW_T_USERS . '&' . GW_ACTION . '=';
    $str_fields = '';
    if ($gw_this['vars'][GW_ACTION] == 'lostpass') {
        /* "Lost password" page */
        $str_title = $oL->m('3_password_lost');
        $str_submit = $oL->m('3_password_send');
        $str_link = $oHtml->a($url_login . 'login', $oL->m('2_login'));
        $str_fields .= $field('user_name', $oL->m('login'), $oForm->field('input', 'arPost[user_name]', textcodetoform($ar_vars['user_name'])));
        $str_fields .= $field('user_email', $oL->m('y_email'), $oForm->field('input', 'arPost[user_email]', textcodetoform($ar_vars['user_email'])));
        $str_fields .= $oForm->field('hidden', GW_ACTION, 'lostpass');
        $gw_this['str_status'] = $oL->m('1349');
    } else {
        /* "Log in" page */
        $str_title = $oL->m('2_login');
        $str_submit = $oL->m('3_login');
        $str_link = $oHtml->a($url_login . 'lostpass', $oL->m('3_password_lost'));
        $oForm->setTag('input', 'maxlength', '32');
        $oForm->setTag('input', 'autocomplete', 'username');
        $str_fields .= $field('user_name', $oL->m('login'), $oForm->field('input', 'arPost[user_name]', textcodetoform($ar_vars['user_name'])));
        /* The "pass" field resets input tags after use */
        $oForm->setTag('input', 'autocomplete', 'current-password');
        /* Password field with the "eye" button that shows the typed password */
        $str_show = $oL->m('password_show');
        $str_fields .= $field('user_pass', $oL->m('password'), '<span class="password-field">'
            . $oForm->field('pass', 'arPost[user_pass]', textcodetoform($ar_vars['user_pass']), gw_session_1_9::PASSWORD_MAX_LENGTH)
            . '<button class="password-toggle" type="button" onclick="gw_toggle_password(this)"'
            . ' title="' . $str_show . '" aria-label="' . $str_show . '" aria-pressed="false"'
            . ' data-input-id="arPost_user_pass_" data-label-show="' . $str_show . '" data-label-hide="' . $oL->m('password_hide') . '">'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>'
            . '<circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/>'
            . '</svg></button>'
            . '</span>');
        $oForm->setTag('select', 'class', 'input');
        $oForm->setTag('select', 'style', '');
        $str_fields .= $field('locale_name', $oL->m('lang'), $oForm->field('select', 'arPost[locale_name]', $ar_vars['locale_name'], 0, $gw_this['vars']['ar_languages']));
        $str_fields .= $oForm->field('hidden', GW_ACTION, 'login');
    }
    /* CAPTCHA, the same as in the feedback form. Each form gets a new image; the code is never put back into the field. */
    if (gw_login_is_captcha()) {
        $str_token = gw_captcha_token();
        $url_captcha = htmlspecialchars(gw_captcha_url($str_token), ENT_QUOTES, 'UTF-8');
        $oForm->setTag('input', 'style', '');
        $oForm->setTag('input', 'size', '5');
        $oForm->setTag('input', 'maxlength', '5');
        $oForm->setTag('input', 'class', 'input login-captcha-input');
        $oForm->setTag('input', 'autocomplete', 'off');
        $str_fields .= $field('captcha', $oL->m('1269'), '<div class="login-captcha">'
            . '<img id="captcha" src="' . $url_captcha . '0" width="175" height="60" alt="CAPTCHA" />'
            . '<a href="#" onclick="document.getElementById(\'captcha\').src=\'' . $url_captcha . '\'+Math.random();return false">' . $oL->m('1279') . '</a>'
            . '</div>'
            . $oForm->field('input', 'arPost[captcha]', ''));
        $str_fields .= $oForm->field('hidden', 'arPost[captcha_token]', $str_token);
    }
    $str_fields .= $oForm->field('hidden', 'uri', $gw_this['vars']['uri']);

    $str = '<form id="vbform" class="login-form" action="' . $sys['page_login'] . '" method="post" accept-charset="UTF-8" onsubmit="return gw_submit_wait(this)">';
    $str .= '<h1 class="login-title">' . $str_title . '</h1>';
    $str .= '<div class="login-body">';
    $str .= $str_fields;
    /* A disabled button is not sent with the form, so "post" goes in a hidden field */
    $str .= $oForm->field('hidden', 'post', '1');
    $str .= '<button id="submit1" class="login-submit" type="submit" data-wait="1">'
        . '<span class="login-spinner" aria-hidden="true"></span>' . $str_submit . '</button>';
    $str .= '</div>';
    $str .= '<div class="login-links">' . $str_link . '</div>';
    $str .= '</form>';
    return $str;
}

$guest_id = (int) $oSess->id_guest;
/* Activation key */
if ($gw_this['vars']['k']) {
    /* Password reset key lifetime, in seconds (24 hours) */
    $int_auth_key_ttl = 86400;
    /* Select key */
    $sql = 'SELECT u.id_user, u.login, u.user_email, CONCAT(u.user_fname," ",u.user_sname) AS user_name ';
    $sql .= 'FROM `' . $oSess->db_table_users . '` AS u, `' . $sys['tbl_prefix'] . 'auth_restore` AS a  ';
    $sql .= 'WHERE a.auth_key = "' . gw_text_sql($gw_this['vars']['k']) . '" ';
    $sql .= 'AND a.id_user = u.id_user AND u.id_user <> ' . $guest_id . ' ';
    $sql .= 'AND a.date_created >= ' . (int)($sys['time_now_gmt_unix'] - $int_auth_key_ttl) . ' ';
    $sql .= 'LIMIT 1 ';
    $arSql = $oDb->sqlExec($sql);
    $arSql = isset($arSql[0]) ? $arSql[0] : [];

    if (empty($arSql)) {
        /* No key found */
        $gw_this['str_status'] = $oL->m('reason_23');
    } else {
        /* Remove key */
        $sql = 'DELETE FROM `' . $sys['tbl_prefix'] . 'auth_restore` ';
        $sql .= 'WHERE auth_key = "' . gw_text_sql($gw_this['vars']['k']) . '" ';
        $sql .= 'LIMIT 1 ';
        $oDb->sqlExec($sql);

        /* Create a new password */
        $str_password = gw_make_uid('', 8);
        $sql = gw_sql_update(['password' => $oSess->user_password_hash($str_password)], $oSess->db_table_users, 'id_user = "' . $arSql['id_user'] . '"');
        $oDb->sqlExec($sql);

        $sys['is_debug_mail'] = 0;
        /* Turn debug mode on for localhosts */
        if (strpos($sys['server_host'], '127.0.0') !== false) {
            $sys['is_debug_mail'] = 1;
        }
        /* Start new messenger */
        $oMail = new tkit_mail('mail_password');
        /* Prepage subject */
        $str_subject = $oL->m('2_page_22');
        /* Prepage mail body */
        $url_to_login = $sys['server_url'] . '/' . $sys['file_login'];
        $str_body = str_replace(
            ['{USERNAME}', '{SITENAME}', '{LOGIN_URL}', '{CONTACT_EMAIL}', '{LOGIN}', '{PASSWORD}', '{U_LOGIN}', '{U_PASSWORD}'],
            [
                $arSql['user_name'],
                strip_tags($sys['site_name']),
                $oHtml->a($url_to_login, $url_to_login),
                $sys['y_email'],
                $oL->m('login'),
                $oL->m('password'),
                $arSql['login'],
                $str_password,
            ],
            $oL->m('mail_newuser')
        );
        /* Send mail */
        if (!$oMail->send(
            $sys['site_name'],
            $sys['site_email_from'],
            $arSql['user_name'],
            $arSql['user_email'],
            $sys['mail_subject_prefix'] . $str_subject,
            $oMail->create_message($str_subject, $str_body),
            $sys['is_debug_mail']
        )) {
            $gw_this['str_status'] .= $oL->m('1079') . ': ' . $arSql['user_name'] . ' &lt;' . $arSql['user_email'] . '&gt;';
            #$gw_this['str_status'] .= '<textarea cols="40" rows="10" class="input">'.$str_body.'</textarea>';
        } else {
            $gw_this['str_status'] .= $oL->m('reason_22');
        }
    }
}
/* */
if ($gw_this['vars']['post'] == '') {
    $vars['user_name'] = '';
    $vars['user_pass'] = '';
    $vars['user_email'] = '';
    $vars['locale_name'] = $gw_this['vars']['locale_name'];
    $str_login .= gw_login_form($vars);
} else {
    /* Check the CAPTCHA before anything else. A used code is removed, so every form shows a new one. */
    if (gw_login_is_captcha()
        && !gw_captcha_verify($gw_this['vars']['arPost']['captcha'] ?? '', $gw_this['vars']['arPost']['captcha_token'] ?? '')
    ) {
        $gw_this['vars']['arPost']['locale_name'] = $gw_this['vars']['locale_name'];
        $str_login .= gw_login_form($gw_this['vars']['arPost'], ['captcha' => 1]);
        $gw_this['str_status'] = $oL->m('1269') . ': ' . $oL->m('reason_9');
    } elseif ($gw_this['vars'][GW_ACTION] == 'lostpass') {
        /* Reset password */
        $arSql = [];
        if ($gw_this['vars']['arPost']['user_name'] || $gw_this['vars']['arPost']['user_email']) {
            $sql = 'SELECT id_user, user_email, CONCAT(user_fname," ",user_sname) as user_name, is_active ';
            $sql .= 'FROM `' . $oSess->db_table_users . '` WHERE id_user <> ' . $guest_id . ' ';
            if ($gw_this['vars']['arPost']['user_name']) {
                $sql .= 'AND login = "' . gw_text_sql($gw_this['vars']['arPost']['user_name']) . '" ';
            } else {
                $sql .= 'AND user_email = "' . gw_text_sql($gw_this['vars']['arPost']['user_email']) . '" ';
            }
            $sql .= 'LIMIT 1 ';
            $arSql = $oDb->sqlExec($sql);
            $arSql = isset($arSql[0]) ? $arSql[0] : [];
        }
        if (empty($arSql)) {
            /* No such user */
            $str_login .= gw_login_form($gw_this['vars']['arPost']);
            $gw_this['str_status'] = $oL->m('reason_20');
        } else {
            /* User found */
            /* Check for status */
            if ($arSql['is_active'] == '1') {
                /* Remove old activation keys (if exists) */
                $sql = 'DELETE ';
                $sql .= 'FROM `' . $sys['tbl_prefix'] . 'auth_restore` ';
                $sql .= 'WHERE `id_user` = "' . $arSql['id_user'] . '" ';
                $oDb->sqlExec($sql);
                /* Create new activation key */
                $int_act_key = gw_make_uid('', 9, 3);
                $sql = gw_sql_insert(['id_user'      => $arSql['id_user'],
                                      'auth_key'     => $int_act_key,
                                      'date_created' => $sys['time_now_gmt_unix'],
                ], $sys['tbl_prefix'] . 'auth_restore');
                $oDb->sqlExec($sql);

                $sys['is_debug_mail'] = 0;
                /* Turn debug mode on for localhosts */
                if (strpos($sys['server_host'], '127.0.0') !== false) {
                    $sys['is_debug_mail'] = 1;
                }
                /* Start new messenger */
                $oMail = new tkit_mail('mail_password');
                /* Prepage subject */
                $str_subject = $oL->m('2_page_22');
                /* Prepage mail body */
                $url_to_key = $sys['server_url'] . '/' . $sys['file_login'] . '?k=' . $int_act_key;
                $str_body = str_replace(
                    ['{USERNAME}', '{SITENAME}', '{U_ACTIVATE}'],
                    [
                        $arSql['user_name'],
                        strip_tags($sys['site_name']),
                        $oHtml->a($url_to_key, $url_to_key),
                    ],
                    $oL->m('mail_newpass')
                );
                /* 1.8.8 */
                $str_body .= '<br /><div style="font-size:70%">' . REMOTE_IP . '<br />' . REMOTE_UA . '</div>';

                /* Send mail */
                if (!$oMail->send(
                    $sys['site_name'],
                    $sys['site_email_from'],
                    $arSql['user_name'],
                    $arSql['user_email'],
                    $sys['mail_subject_prefix'] . $str_subject,
                    $oMail->create_message($str_subject, $str_body),
                    $sys['is_debug_mail']
                )) {
                    $gw_this['str_status'] .= $oL->m('1079') . ': ' . $arSql['user_name'] . ' &lt;' . $arSql['user_email'] . '&gt;';
#					$gw_this['str_status'] .= '<textarea cols="40" rows="10" class="input">'.$str_body.'</textarea>';
                } else {
                    $gw_this['str_status'] .= $oL->m('reason_22');
                }
            } else {
                $gw_this['str_status'] = $oL->m('reason_16');
            }
        }
    } else {
        /* Try to log in */
        $sql = 'SELECT u.* ';
        $sql .= 'FROM `' . $oSess->db_table_users . '` AS u ';
        $sql .= 'WHERE u.login = "' . gw_text_sql($gw_this['vars']['arPost']['user_name']) . '" ';
        $sql .= 'AND u.id_user <> ' . $guest_id . ' LIMIT 1 ';
        $arSql = $oDb->sqlExec($sql);
        $arSql = isset($arSql[0]) ? $arSql[0] : [];
        /* Check password */
        if (!empty($arSql) && !$oSess->user_password_verify($gw_this['vars']['arPost']['user_pass'], $arSql['password'])) {
            $arSql = [];
        }
        if (!empty($arSql)) {
            /* User found */

            /* Check user status */
            if ($arSql['is_active'] == '1') {
                /* Account is active */
                /* Upgrade a legacy or outdated password hash */
                if ($oSess->user_password_needs_rehash($arSql['password'])) {
                    $sql = gw_sql_update(
                        ['password' => $oSess->user_password_hash($gw_this['vars']['arPost']['user_pass'])],
                        $oSess->db_table_users,
                        'id_user = "' . (int)$arSql['id_user'] . '"'
                    );
                    $oDb->sqlExec($sql);
                }
                /* Load user settings */
                $oSess->is_remember = 1;
                $oSess->user_start($arSql['id_user'], 'merge');
                /* Apply the saved profile language; reset the client when it is inactive */
                gw_sync_profile_interface_locale(
                    $gw_this['vars'],
                    $gw_this['vars']['ar_languages'],
                    $oSess->user_get('locale_name'),
                    $sys['locale_name']
                );
                /* Remove old sessions for the user (if exists) */
                if (!$arSql['is_multiple']) {
                    $sql = 'DELETE ';
                    $sql .= 'FROM `' . $oSess->db_table_sessions . '` ';
                    $sql .= 'WHERE `id_user` = "' . $arSql['id_user'] . '" ';
                    $oDb->sqlExec($sql);
                }
                /* Add session into databse */
                $oSess->sess_insert($arSql['id_user']);
                /* Update last user activity */
                $oSess->user_set_val('date_login', $oSess->time_now_gmt_unix);
                /* The session cookie is set by sess_close(). */
                gw_setcookie($oSess->sid . 'r' . $sys['token'], 1, $sys['time_now'] + ($oSess->int_timeout * 2), $sys['server_dir']);
                /* Close Session class */
                $oSess->sess_close();
                /* 1.8.8 restore URL */
                $uri = '';
                if ($gw_this['vars']['uri']) {
                    $uri .= '?' . base64_decode($gw_this['vars']['uri']);
                }
                /* redirect to admin page */
                gwtk_header($sys['server_url'] . '/' . $sys['file_admin'] . $uri);
                exit;
            } else {
                /* Accound disabled */
                $gw_this['vars']['arPost']['locale_name'] = $gw_this['vars']['locale_name'];
                $str_login .= gw_login_form($gw_this['vars']['arPost']);
                $gw_this['str_status'] = $oL->m('reason_16');
            }
        } else {
            /* No such user */
            $gw_this['vars']['arPost']['locale_name'] = $gw_this['vars']['locale_name'];
            $str_login .= gw_login_form($gw_this['vars']['arPost']);
            $gw_this['str_status'] = $oL->m('reason_20');
        }
    }
}
/* Save the interface language selection of the submitted login form */
if (isset($gw_this['vars']['arPost']['locale_name'])) {
    gw_setcookie('gw_' . GW_LANG_I . $sys['token'], $gw_this['vars'][GW_LANG_I], $sys['time_now'] + $sys['time_sec_y'], $sys['server_dir']);
    gw_setcookie('gw_is_save_' . GW_LANG_I . $sys['token'], 1, $sys['time_now'] + $sys['time_sec_y'], $sys['server_dir']);
}
$oTpl->addVal('non::objLogin', $str_login);

/* Current status */
$oTpl->addVal('non::objStatus', $gw_this['str_status'] === '' ? '' : '<div class="login-status">' . $gw_this['str_status'] . '</div>');
/* Render page. The login page has no footer: tpl_login closes the document itself. */
$oTpl->set_tpl(GW_TPL_LOGIN, '', ['tpl_footer_adm']);

$oTpl->addVal('v:content_type', $sys['content_type']);
$oTpl->parse();

$oHdr->add('Expires: ' . date("D, d M Y H:i:s", $sys['time_now_gmt_unix']) . ' GMT');
$oHdr->add('Last-Modified: ' . date("D, d M Y H:i:s", $sys['time_now_gmt_unix']) . ' GMT');
$oHdr->add('Cache-Control: no-cache, must-revalidate');
$oHdr->add('Pragma: no-cache');
$oHdr->add('Content-Type: ' . $sys['content_type'] . '; charset=' . $oL->languagelist(LOCALE_LANG_ENCODING));
$oHdr->output();

print $oTpl->output();
/* Close session */
#$oSess->user_close();
