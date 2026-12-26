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

/** @var gw_addon_users_admin $this */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !$this->gw_this['vars']['isConfirm']) {
    /* Deletion must be confirmed */
    return;
}

$target_user_id = (int) $this->gw_this['vars']['w1'];
if (!$this->ar_state['is_user_edit'] || $target_user_id <= $this->oSess->id_guest) {
    http_response_code(403);
    $this->str .= '<div class="xt">' . $this->oL->m('reason_13') . '</div>';
    return;
}

$remove_mode = $this->gw_this['vars']['remove'];
if ($remove_mode === 'sessions') {
    $ar_query = [gw_sql_delete($this->oSess->db_table_sessions, ['id_user' => $target_user_id])];
    $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->component, [
        'w1' => $target_user_id,
        'note_afterpost' => $this->oL->m('user_sessions_removed'),
    ]);
    $this->str .= postQuery(
        $ar_query,
        $redirect_url,
        $this->sys['isDebugQ'],
        $this->sys['isPause']
    );
    return;
}
if ($remove_mode !== '' && $remove_mode !== '1') {
    gw_admin_reject_request();
}

/* Keep admin user */
if ($target_user_id === 2) {
    $this->str .= $this->_get_nav();
    $this->str .= '<div class="xt">' . $this->oL->m('1293') . '</div>';

    return;
}

$current_user_id = (int) $this->oSess->user_get('id_user');
$ar_query = [];

/**
 * Remove user:
 * 1. Remove the user from gw_users.
 * 2. Remove dictionary assignments for the user.
 * 3. Reassign dictionary ownership to the current admin.
 * 4. Reassign term ownership to the current admin.
 */
$ar_query[] = gw_sql_delete(
    $this->oSess->db_table_users,
    ['id_user' => $target_user_id]
);

$ar_query[] = gw_sql_delete(
    gw_get_tbl_name('map_user_to_dict'),
    ['user_id' => $target_user_id]
);

$ar_query[] = gw_sql_update(
    ['id_user' => $current_user_id],
    gw_get_tbl_name('dict'),
    '`id_user` = ' . $target_user_id
);

$ar_query[] = gw_sql_update(
    ['user_id' => $current_user_id],
    TBL_MAP_USER_TERM,
    '`user_id` = ' . $target_user_id
);

$redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, [
    'note_afterpost' => $this->oL->m('2_success'),
]);
$this->str .= postQuery(
    $ar_query,
    $redirect_url,
    $this->sys['isDebugQ'],
    $this->sys['isPause']
);
