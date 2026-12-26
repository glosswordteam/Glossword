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
if ($this->gw_this['vars']['mode'] === self::LOGIN_AS_MODE) {
    $this->_login_as();
    return;
}

$this->str .= $this->_get_nav();

/* Load user settings */
if ($this->sys['is_profile_owner']) {
    $arSql = $this->oSess->user_get();
} else {
    $arSql = $this->oSess->user_load_values($this->gw_this['vars']['w1']);
    /* No such user */
    if (empty($arSql)) {
        $this->str .= '<p>' . $this->oL->m('1297') . '</p>';
        return false;
    }
}
$ar_req_fields = ['login'];

/* Users without permissions can't edit "login" field */
if (!$this->oSess->is('is-users')) {
    $ar_req_fields = [];
}

$bSuccess = true;

/* correct unknown settings */
$ar_user_settings = [
    'is_dst'        => date('I'),
    'locale_name'   => $this->gw_this['vars']['locale_name'],
    'visualtheme'   => 'intelligence',
    'location'      => '',
    'affiliation'   => '',
    'avatar_img'    => '',
    'is_use_avatar' => 0,
    'is_htmled'     => '1',
    'gmt_offset'    => 0,
    'date_format'   => 'F j, Y, g:i a',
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

    $arSql['dictionaries'] = $arSql['user_settings']['dictionaries'];

    /* Removing */
    if ($this->gw_this['vars']['remove']) {
        $target_user_id = (int) $this->gw_this['vars']['w1'];
        $remove_sessions = $this->gw_this['vars']['remove'] === 'sessions';
        if (!$this->ar_state['is_user_edit'] || $target_user_id <= $this->oSess->id_guest || (!$remove_sessions && $target_user_id === 2)) {
            $this->str .= '<div class="xt">' . $this->oL->m('reason_13') . '</div>';
            return;
        }
        $label = $this->oL->m($remove_sessions ? 'user_remove_sessions' : 'user_remove_account');
        /* Change heading */
        $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) .
            ': ' . $label;

        $o_confirm = gwConfirmWindow::for_removal(
            $this->sys['page_admin'],
            $label,
            $arSql['login'] . ' ' . $arSql['user_email'],
            $this->oL,
            $this->ar_theme
        );
        $o_confirm->setField('hidden', 'w1', $target_user_id);
        if ($remove_sessions) {
            $o_confirm->setField('hidden', 'remove', 'sessions');
        }
        $o_confirm->setField('hidden', GW_ACTION, GW_A_REMOVE);
        $o_confirm->setField('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        $this->str .= $o_confirm->Form();

        return;
    }

    $this->str .= $this->get_form_user($arSql, $is_first, 0, $ar_req_fields);
} else {
    /* */
    $arPost =& $this->gw_this['vars']['arPost'];

    /* The avatar file is set by an upload only, never by the submitted form */
    if (!is_array($arPost['user_settings'] ?? null)) {
        $arPost['user_settings'] = [];
    }
    unset($arPost['user_settings']['avatar_img'], $arPost['user_settings']['avatar_img_x'], $arPost['user_settings']['avatar_img_y']);

    /* Fix on/off options */
    $arIsV = ['is_show_contact', 'is_send_notice'];
    foreach ($arIsV as $k => $v) {
        $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
    }
    $arBroken = [];
    /* The reason why nothing is saved */
    $error_note = $this->oL->m('1255');

    /* If someone edits other profile */
    $id_user = ($this->gw_this['vars']['w1'] != '') ? $this->gw_this['vars']['w1'] : $this->oSess->id_user;
    $ar_user = $this->oSess->user_load_values($id_user, 'return');

    /* compare changed username with existent */
    if (isset($arPost['login'])) {
        $arExistent = $this->oSess->auth_info('', $arPost['login']);
        foreach ($arExistent as $k => $arV) {
            if (isset($arV['id_user']) && ($arV['id_user'] != $id_user)) {
                $arBroken['login'] = true;
                $error_note = $this->oL->m('reason_15');
                $this->str .= '<p class="xr"><span class="red">' . $error_note . '</span></p>';
            }
        }
        if (!$arPost['login']) {
            $arBroken['login'] = true;
            $error_note = $this->oL->m('1370');
        }
    }
    /* check e-mail */
    if (isset($arPost['user_email']) && $arPost['user_email']) {
        $arExistent = $this->oSess->auth_info('', '', $arPost['user_email']);
        foreach ($arExistent as $k => $arV) {
            if (isset($arV['id_user']) && ($arV['id_user'] != $id_user)) {
                $arBroken['user_email'] = true;
                $bSuccess = false;
                $error_note = $this->oL->m('reason_18');
                $this->str .= '<p class="xr"><span class="red">' . $error_note . '</span></p>';
            }
        }
    }
    /* parse password change */
    $is_pass_changed = 0;
    if (!empty($arPost['pass_new']) || !empty($arPost['pass_confirm'])) {
        if ($arPost['pass_new'] != $arPost['pass_confirm']) {
            $arBroken['pass_new'] = $arBroken['pass_confirm'] = true;
            $error_note = $this->oL->m('reason_14');
            $this->str .= '<p class="xr"><span class="red">' . $error_note . '</span></p>';
            $bSuccess = false;
        } else {
            if (strlen($arPost['pass_new']) > gw_session_1_9::PASSWORD_MAX_LENGTH) {
                $arBroken['pass_new'] = $arBroken['pass_confirm'] = true;
                $error_note = $this->oL->m('reason_19');
                $this->str .= '<p class="xr"><span class="red">' . $error_note . '</span></p>';
                $bSuccess = false;
            } else {
                if ($this->gw_this['vars']['w1'] == $this->oSess->id_user) {
                    /* password changed by current user */
                    $is_pass_changed = 1;
                }
            }
        }
    }
    /* New login correct, current password is ok, both passwords is correct */
    if (sizeof($arBroken) == 0) {
        $bSuccess = true;
    } else {
        $bSuccess = false;
        /* Admin changes profile of another user */
        if ($this->sys['is_profile_owner']) {
            $arPost['dictionaries'] = $this->oSess->user_get('dictionaries');
        }
        $arSql['pass_new'] = '';
        $arSql['pass_confirm'] = '';

#		$arPost = array_merge_clobber($arPost, $arSql);
#		$arSql = $this->oSess->user_load_values($this->gw_this['vars']['w1']);

        $this->oTpl->addVal('v:note_afterpost', gw_toast($this->oL->m(1370), false));
        $this->str .= $this->get_form_user($arSql, 0, $arBroken, $ar_req_fields);
    }
    $file_location = '';

    if (isset($this->gw_this['vars']['_files']['file_location'])) {
        $file_location = $this->gw_this['vars']['_files']['file_location'];
    }
    /* */
    if (!empty($file_location) && ($file_location['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_NO_FILE) {
        $avatar_file = isset($file_location['tmp_name']) ? $file_location['tmp_name'] : '';
        $ar_img_size = $avatar_file ? @getimagesize($avatar_file) : false;

        if ($bSuccess && (!$ar_img_size || !isset($ar_img_size[2]) || !in_array($ar_img_size[2], [IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG], true))) {
            $bSuccess = false;
        } elseif ($bSuccess && is_uploaded_file($avatar_file)) {
            $file_target = bin2hex(random_bytes(16)) . '.jpg';
            $avatar_path = $this->sys['path_temporary'] . '/a/' . $file_target;

            /* Create the avatar directory before moving the uploaded file. */
            $this->oFunc->file_put_contents($avatar_path, '');
            if (move_uploaded_file($avatar_file, $avatar_path)) {
                include_once($this->sys['path_include'] . '/func.img.inc.php');

                if (!gw_image_resize($avatar_path, $avatar_path, $this->sys['avatar_max_x'], 0)) {
                    @unlink($avatar_path);
                    $bSuccess = false;
                } else {
                    $ar_img_size = getimagesize($avatar_path);

                    if (!$ar_img_size) {
                        @unlink($avatar_path);
                        $bSuccess = false;
                    } else {
                        /* Remove old avatar after the new image is safely stored. */
                        $this->_remove_avatar_file($ar_user['user_settings']['avatar_img'] ?? '');
                        $arPost['user_settings']['avatar_img_x'] = $ar_img_size[0];
                        $arPost['user_settings']['avatar_img_y'] = $ar_img_size[1];
                        $arPost['user_settings']['avatar_img'] = $file_target;
                    }
                }
            } else {
                $bSuccess = false;
            }
        } elseif ($bSuccess) {
            $bSuccess = false;
        }
    } // $file_location

    /* Redirect */
    $url_to = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, GW_T_USERS);
    if ($this->gw_this['vars'][GW_ACTION] == 'edit-own') {
        $url_to = GW_ACTION . '=edit-own&' . GW_TARGET . '=' . GW_T_USERS;
    }

    /* final update */
    if ($bSuccess) {
        $q1 = $ar_q = [];
        if (isset($arPost['pass_confirm']) && ($arPost['pass_confirm'] != '')) {
            $q1['password'] = $this->oSess->user_password_hash($arPost['pass_confirm']);
        }
        $access_revoked = false;
        if ($this->ar_state['is_user_edit']) {
            /* Unchecked checkboxes are not submitted. */
            $q1['is_active'] = in_array($arPost['is_active'] ?? null, [1, '1'], true) ? 1 : 0;
            $access_revoked = $q1['is_active'] === 0;
        }

        $is_multiple = (bool) $arSql['is_multiple'];
        if ($this->_can_edit_simultaneous_access()) {
            $is_multiple = in_array($arPost['is_multiple'] ?? null, [1, '1'], true);
            $q1['is_multiple'] = (int) $is_multiple;
        }

        /* Fix on/off options for user  */
        $ar_user_settings_on_off = ['is_dst', 'is_use_avatar', 'is_htmled'];
        foreach ($ar_user_settings_on_off as $k => $v) {
            if (!isset($arPost['user_settings'][$v])) {
                $arPost['user_settings'][$v] = 0;
            }
        }

        $q1['is_show_contact'] = $arPost['is_show_contact'];

        /* Login */
        if ($this->oSess->is('is-users') || $this->oSess->is('is-login')) {
            $q1['login'] = $arPost['login'];
        }
        /* E-mail */
        if ($this->oSess->is('is-users') || $this->oSess->is('is-email')) {
            $q1['user_email'] = $arPost['user_email'];
        }

        $q1['user_fname'] = $arPost['user_fname'];
        $q1['user_sname'] = $arPost['user_sname'];

        /* Change interface language */
        if ($this->sys['is_profile_owner']) {
            $this->gw_this['vars'][GW_LANG_I] = preg_replace("/-([a-z0-9])+$/", '', $arPost['user_settings']['locale_name']);
            $this->gw_this['vars']['lang_enc'] = preg_replace("/^.*-/", '', $this->gw_this['vars']['lang_enc']);
            $this->gw_this['vars']['locale_name'] = $this->gw_this['vars'][GW_LANG_I] . '-' . $this->gw_this['vars']['lang_enc'];
            $this->oL->setLocale($this->gw_this['vars'][GW_LANG_I] . '-' . $this->gw_this['vars']['lang_enc']);
        }

        /* 1.8.10: clear previously assigned settings */
#		$ar_user['user_settings'] = [];
        /* Import previously assigned settings */
        $arPost = gw_array_merge_clobber($arSql, $arPost);

        /* Assigned dictionaries are changed only while managing another user; an own profile keeps the stored list */
        $arPost['user_settings']['dictionaries'] = $this->ar_state['is_user_edit']
            ? ($arPost['dictionaries'] ?? [])
            : ($ar_user['user_settings']['dictionaries'] ?? []);

#prn_r( $arPost['user_settings']  );

        /* Update avatar settings */
        if ($arPost['is_remove_avatar']) {
            $this->_remove_avatar_file($arPost['user_settings']['avatar_img'] ?? '');
            $arPost['user_settings']['avatar_img_x'] = 0;
            $arPost['user_settings']['avatar_img_y'] = 0;
            $arPost['user_settings']['avatar_img'] = '';
        }

        /* Selected permissions */
        $permissions_changed = false;
        if ($id_user != $this->oSess->id_user) {
            $permissions = [];
            foreach ((array) ($arPost['is_permissions'] ?? []) as $permission) {
                if (is_string($permission) && $permission !== '') {
                    $permissions[strtoupper($permission)] = 1;
                }
            }
            $q1['user_perm'] = gw_user_settings_encode($permissions);
            $stored_permissions = array_filter(gw_user_permissions_decode($arSql['user_perm']));
            $stored_dictionaries = (array) ($arSql['user_settings']['dictionaries'] ?? []);
            $dictionaries = (array) $arPost['user_settings']['dictionaries'];
            $permissions_changed = array_diff_key($permissions, $stored_permissions)
                || array_diff_key($stored_permissions, $permissions)
                || array_diff_key($dictionaries, $stored_dictionaries)
                || array_diff_key($stored_dictionaries, $dictionaries);
        }
        #$q1['user_settings'] = array_merge_clobber($ar_user['user_settings'], $arPost['user_settings']);
        $q1['user_settings'] =& $arPost['user_settings'];

#prn_r( $q1, __LINE__ );

        /* Update interface language */
        if ($this->sys['is_profile_owner']) {
            $gw_this['vars'][GW_LANG_I] = preg_replace("/-([a-z0-9])+$/", '', $arPost['user_settings']['locale_name']);
            $gw_this['vars']['lang_enc'] = preg_replace("/^.*-/", '', $arPost['user_settings']['locale_name']);

            /* Save interface language, set cookie */
            gw_setcookie('gw_' . GW_LANG_I . $this->sys['token'], $gw_this['vars'][GW_LANG_I], $this->sys['time_now'] + $this->sys['time_sec_y'], $this->sys['server_dir'], '');
            gw_setcookie('gw_is_save_' . GW_LANG_I . $this->sys['token'], 1, $this->sys['time_now'] + $this->sys['time_sec_y'], $this->sys['server_dir'], '');
        }

        $q1['user_settings'] = gw_user_settings_encode($q1['user_settings']);

        $revoke_all_sessions = $permissions_changed || $access_revoked;
        if ($revoke_all_sessions) {
            $ar_q[] = 'START TRANSACTION';
        }
        $ar_q[] = gw_sql_update($q1, $this->oSess->db_table_users, 'id_user = "' . (int) $id_user . '"', plain_columns: ['user_perm', 'user_settings']);
        if ($revoke_all_sessions || !$is_multiple) {
            /* Keep the current session only for the existing simultaneous-access rule. */
            $sql_delete_sessions = 'DELETE FROM `' . $this->oSess->db_table_sessions . '` ';
            $sql_delete_sessions .= 'WHERE `id_user` = "' . (int) $id_user . '" ';
            $session_key = $this->oSess->get_session_key();
            if (!$revoke_all_sessions && $session_key !== null) {
                $sql_delete_sessions .= 'AND `id_sess` != "' . $session_key . '" ';
            }
            $ar_q[] = $sql_delete_sessions;
        }
        if ($revoke_all_sessions) {
            $ar_q[] = 'COMMIT';
        }

        /* Redirect */
        $this->str .= postQuery($ar_q, $url_to . '&note_afterpost=' . urlencode($this->oL->m('1332')), $this->sys['isDebugQ'], $this->sys['isPause']);
    } else {
        $ar_q = [];
        $this->str .= postQuery($ar_q, $url_to . '&error_afterpost=' . urlencode($error_note), $this->sys['isDebugQ'], $this->sys['isPause']);
    }

    unset($arPost['is_send_notice']);
} // submitted
