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
    die('<!-- Not in App -->');
}
/* Included from $oAddonAdm->alpha(); */

/* */
/** @var gw_addon_users_admin $this */
$this->str .= $this->_get_nav();


$ar_req_fields = ['login', 'pass_new', 'pass_confirm'];

/* correct unknown settings */
$ar_user_settings = [
    'is_show_contact' => 1,
    'locale_name'     => $this->gw_this['vars']['locale_name'],
    'visualtheme'     => 'intelligence',
    'location'        => '',
    'affiliation'     => '',
    'avatar_img'      => '',
    'is_use_avatar'   => 0,
    'is_htmled'       => '1',
    'gmt_offset'      => 0,
    'date_format'     => 'F j, Y, g:i a',
];
foreach ($ar_user_settings as $k => $v) {
    if (!isset($arSql['user_settings'][$k])) {
        $arSql['user_settings'][$k] = $v;
    }
}
/* Not submitted */
if ($this->gw_this['vars']['post'] == '') {
    $is_first = 1;
    $arSql['pass_new'] = '';
    $arSql['pass_confirm'] = '';
    $arSql['login'] = gw_make_uid('user-', 13, 1);
    $arSql['user_email'] = '';
    $arSql['user_fname'] = '';
    $arSql['user_sname'] = '';
    $arSql['user_perm'] = 'a:0:{}';
    $arSql['is_send_notice'] = 0;
    $arSql['dictionaries'] = [];

    $ar_user_perm = $this->oSess->get_access_names();
    foreach ($ar_user_perm as $k => $v) {
        $ar_permissions[strtoupper($k)] = $v;
    }
    $arSql['user_perm'] = serialize($ar_permissions);

    $this->str .= $this->get_form_user($arSql, $is_first, 0, $ar_req_fields);
} else {
    /* */
    $arPost =& $this->gw_this['vars']['arPost'];

    /* Fix on/off options */
    $arIsV = ['is_show_contact', 'is_send_notice'];
    foreach ($arIsV as $k => $v) {
        $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
    }
    $arBroken = [];


    /* protect other's username from changing */
    if (isset($arPost['login']) && !$this->oSess->is('is-users') && $this->gw_this['vars']['w1'] != '') {
        unset($arPost['login']);
    }
    /* If someone edits other profile */
    $id_user = ($this->gw_this['vars']['w1'] != '') ? $this->gw_this['vars']['w1'] : $this->oSess->id_user;
#	$ar_user = array('');

    /* compare username with existent */
    if ($arPost['login']) {
        $arExistent = $this->oSess->auth_info('', $arPost['login']);
        foreach ($arExistent as $k => $arV) {
            if (isset($arV['id_user']) && ($arV['id_user'] != $id_user)) {
                $arBroken['login'] = true;
                $this->str .= '<p class="xr"><span class="red">' . $this->oL->m('reason_15') . '</span></p>';
                $isPostError = 1;
            }
        }
    } else {
        /* Login is required */
        $arBroken['login'] = true;
    }
    /* check e-mail */
    if ($arPost['user_email']) {
        $arExistent = $this->oSess->auth_info('', '', $arPost['user_email']);

        foreach ($arExistent as $k => $arV) {
            if (isset($arV['id_user'])) {
                $arBroken['user_email'] = true;
                $isPostError = 1;
                $this->str .= '<p class="xr"><span class="red">' . $this->oL->m('reason_18') . '</span></p>';
            }
        }
    } elseif ($arPost['is_send_notice']) {
        /* Registration notice requires an e-mail address */
        $arBroken['user_email'] = true;
        $this->str .= '<p class="xr"><span class="red">' . $this->oL->m('user_notice_no_email') . '</span></p>';
    }
    /* parse password change */
    $is_pass_changed = 0;
    if (!empty($arPost['pass_new']) || !empty($arPost['pass_confirm'])) {
        if ($arPost['pass_new'] != $arPost['pass_confirm']) {
            $arBroken['pass_new'] = $arBroken['pass_confirm'] = true;
            $this->str .= '<p class="xr"><span class="red">' . $this->oL->m('reason_14') . '</span></p>';
            $isPostError = 1;
        } else {
            if (strlen($arPost['pass_new']) > gw_session_1_9::PASSWORD_MAX_LENGTH) {
                $arBroken['pass_new'] = $arBroken['pass_confirm'] = true;
                $this->str .= '<p class="xr"><span class="red">' . $this->oL->m('reason_19') . '</span></p>';
                $isPostError = 1;
            } else {
                if ($this->gw_this['vars']['w1'] == $this->oSess->id_user) {
                    /* password changed by current user */
                    $is_pass_changed = 1;
                }
            }
        }
    }
    /* Password cannot be null */
    if (!$this->ar_state['is_profile'] && !$arPost['pass_new']) {
        $isPostError = 1;
        $arBroken['pass_new'] = $arBroken['pass_confirm'] = true;
    }

    /* New login correct, current password is ok, both passwords is correct */
    if (sizeof($arBroken) == 0) {
        $isPostError = 0;
    } else {
        $isPostError = 1;

        $arPost['pass_new'] = '';
        $arPost['pass_confirm'] = '';
        /* */
        if (empty($arPost['is_permissions'])) {
            $arPost['user_perm'] = serialize([]);
        } else {
            foreach ($arPost['is_permissions'] as $k => $v) {
                $ar_permissions[strtoupper($v)] = 1;
            }
            $arPost['user_perm'] = serialize($ar_permissions);
        }
#prn_r( $arPost );
        $this->oTpl->addVal('v:note_afterpost', gw_toast($this->oL->m(1370), false));
        $this->str .= $this->get_form_user($arPost, 0, $arBroken, $ar_req_fields);
    }

    /* final update */
    if (!$isPostError) {
#$this->sys['isDebugQ'] = 1;

        $q1 = $ar_q = [];
        if (isset($arPost['username'])) {
            $q1['login'] = $arPost['username'];
        }
        if (isset($arPost['pass_confirm']) && ($arPost['pass_confirm'] != '')) {
            $q1['password'] = $this->oSess->user_password_hash($arPost['pass_confirm']);
        }

        /* */
        if ($arPost['is_send_notice']) {
            $this->oL->applyCustomPhrases('mail', $this->sys['locale_name'], 'join');

            /* Start new messenger */
            $oMail = new tkit_mail('mail_feedback');
            $this->sys['is_debug_mail'] = 0;
            /* Turn debug mode on for localhosts */
            if (strpos($this->sys['server_host'], '127.0.0') !== false) {
                $this->sys['is_debug_mail'] = 1;
            }
            /* Prepage subject */
            $str_subject = $this->oL->m('2_page_user_register');
            /* Prepage mail body */
            $url_to_login = $this->sys['server_url'] . '/' . $this->sys['file_login'];
            $str_body = str_replace(
                ['{USERNAME}', '{SITENAME}', '{LOGIN_URL}', '{CONTACT_EMAIL}', '{LOGIN}', '{PASSWORD}', '{U_LOGIN}', '{U_PASSWORD}'],
                [
                    $arPost['user_fname'] . ' ' . $arPost['user_sname'],
                    strip_tags($this->sys['site_name']),
                    $this->oHtml->a($url_to_login, $url_to_login),
                    $this->sys['y_email'],
                    $this->oL->m('login'),
                    $this->oL->m('password'),
                    $arPost['login'],
                    $arPost['pass_confirm'],
                ],
                $this->oL->m('mail_newuser')
            );
            /* Send mail */
            $oMail->send(
                $this->sys['site_name'],
                $this->sys['site_email_from'],
                $arPost['user_fname'] . ' ' . $arPost['user_sname'],
                $arPost['user_email'],
                $this->sys['mail_subject_prefix'] . $str_subject,
                $oMail->create_message($str_subject, $str_body),
                $this->sys['is_debug_mail']
            );
        }

        /* Assigned dictionaries */
        $arPost['user_settings']['dictionaries'] = isset($arPost['dictionaries']) ? $arPost['dictionaries'] : [];

        /* Selected permissions */
        $arPost['is_permissions'] = isset($arPost['is_permissions']) ? $arPost['is_permissions'] : [];
        foreach ($arPost['is_permissions'] as $k => $v) {
            $arPost['is_permissions'][strtoupper($v)] = 1;
            unset($arPost['is_permissions'][$k]);
        }

        $q1['id_user'] = $this->oDb->NextId($this->oSess->db_table_users, 'id_user');
        $q1['is_active'] = isset($arPost['is_active']) ? $arPost['is_active'] : 1;

        $q1['login'] = $arPost['login'];
        $q1['is_show_contact'] = 1;
        $q1['date_reg'] = $this->sys['time_now_gmt_unix'];
        $q1['user_email'] = $arPost['user_email'];
        $q1['user_perm'] = serialize($arPost['is_permissions']);
        $q1['user_fname'] = $arPost['user_fname'];
        $q1['user_sname'] = $arPost['user_sname'];
#		$q1['user_settings'] = array_merge_clobber($ar_user['user_settings'], $arPost['user_settings']);
        $q1['user_settings'] = serialize($arPost['user_settings']);

        $ar_q[] = gw_sql_insert($q1, $this->oSess->db_table_users, 'id_user = "' . $id_user . '"');

        /* Assign dictionaries map */
        foreach ($arPost['user_settings']['dictionaries'] as $k => $v) {
            $q2 = [];
            $q2['user_id'] = $q1['id_user'];
            $q2['dict_id'] = $k;
            $ar_q[] = gw_sql_replace($q2, gw_get_tbl_name('map_user_to_dict'));
        }

        /* Redirect. */
        $ar_params = [];

        if ((int) $this->gw_this['vars']['w1'] !== (int) $this->oSess->id_user) {
            $ar_params['w1'] = (int) $this->gw_this['vars']['w1'];
        }
        $ar_params['note_afterpost'] = $this->oL->m('2_success');

        $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, GW_T_USERS, $ar_params);
        $this->str .= postQuery(
            $ar_q,
            $redirect_url,
            $this->sys['isDebugQ'],
            $this->sys['isPause']
        );
    }

    unset($arPost['is_send_notice']);
}
