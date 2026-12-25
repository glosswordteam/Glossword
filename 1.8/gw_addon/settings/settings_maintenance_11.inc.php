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

/** @var gw_addon_settings_admin $this */
if (!$this->oSess->is('is-sys-mnt')) {
    http_response_code(403);
    $this->str .= $this->oL->m('reason_13');
    return;
}

$sessions_url = $this->oUrlBuilder->build_admin_url(GW_A_MAINTENANCE, GW_T_SYSTEM, ['w1' => 11]);
$sessions_table = $this->oSess->db_table_sessions;
$users_table = $this->oSess->db_table_users;
$current_session = $this->oSess->get_session_key();
$active_since = $this->oSess->time_now_gmt_unix - $this->oSess->int_timeout;
$guest_id = (int) $this->oSess->id_guest;

$sessions = $this->oDb->sqlExec(
    "SELECT s.id_sess, s.id_user, s.date_changed, INET_NTOA(NULLIF(s.ip, 0)) AS ip, HEX(s.ua) AS ua_hex, u.login
     FROM `$sessions_table` AS s
     INNER JOIN `$users_table` AS u ON u.id_user = s.id_user
     WHERE s.date_changed >= $active_since AND s.id_user <> $guest_id
     ORDER BY s.date_changed DESC, s.id_sess"
);

/* Expose only session-specific removal handles, never other users' login credentials. */
$removal_secret = $this->oSess->id_sess;
$removal_handle = static fn(string $session_id): string =>
    hash_hmac('sha256', 'gw-session-removal:' . $session_id, $removal_secret);

$request_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$is_post = $request_method === 'POST';
$handle = $is_post
    ? ($this->gw_this['vars']['arPost']['session_remove'] ?? '')
    : $this->gw_this['vars']['remove'];
$remove_label = $this->oL->m('maintenance_session_remove');

if ($is_post || ($request_method === 'GET' && $handle !== '')) {
    /* The admin dispatcher checks CSRF on every POST before including this task. */
    if (!is_string($handle) || preg_match('/\A[a-f0-9]{64}\z/', $handle) !== 1
        || ($is_post && $this->gw_this['vars']['isConfirm'] !== '1')
    ) {
        gw_admin_reject_request();
    }

    foreach ($sessions as $session) {
        $session_id = $session['id_sess'];
        if ($session_id === $current_session
            || preg_match('/\A[a-f0-9]{32}\z/', $session_id) !== 1
            || !hash_equals($removal_handle($session_id), $handle)
        ) {
            continue;
        }

        if (!$is_post) {
            $this->sys['id_current_status'] = $this->oL->m('maintenance_sessions') . ': ' . $remove_label;
            $subject = $session['login'];
            if ($session['ip'] !== null) {
                $subject .= ' (' . $session['ip'] . ')';
            }
            $o_confirm = gwConfirmWindow::for_removal(
                $this->oSess->url($sessions_url),
                $remove_label,
                $subject,
                $this->oL,
                $this->ar_theme
            );
            $o_confirm->setField('hidden', 'arPost[session_remove]', $handle);
            $this->str .= $o_confirm->Form();
            return;
        }

        $session_id_sql = gw_text_sql($session_id);
        if (!$this->oDb->sqlExec("DELETE FROM `$sessions_table` WHERE id_sess = '$session_id_sql' LIMIT 1")) {
            break;
        }
        $this->oSess->sess_close();
        gwtk_header($this->oSess->url($sessions_url));
    }

    $this->str .= '<p class="red">' . $this->oL->m('maintenance_session_remove_failed') . '</p>';
}

$this->str .= gw_get_form_title_nav($this->oL->m('maintenance_sessions'));
$this->str .= '<table class="tbl-browse gray" cellspacing="1" cellpadding="0" border="0" width="100%">'
    . '<thead><tr style="color:' . $this->ar_theme['color_1'] . ';background:' . $this->ar_theme['color_6'] . '">'
    . '<th scope="col" style="width:1%">N</th>'
    . '<th scope="col">' . $this->oL->m('login') . '</th>'
    . '<th scope="col">' . $this->oL->m('maintenance_session_ip') . '</th>'
    . '<th scope="col">' . $this->oL->m('maintenance_session_user_agent') . '</th>'
    . '<th scope="col" aria-sort="descending">' . $this->oL->m('maintenance_session_last_activity') . '</th>'
    . '<th scope="col">' . $this->oL->m('maintenance_session_time_left') . '</th>'
    . '<th scope="col">' . $this->oL->m('action') . '</th></tr></thead><tbody>';

if (!$sessions) {
    $this->str .= '<tr><td colspan="7" class="center">' . $this->oL->m('1297') . '</td></tr>';
}

$time_offset = $this->oSess->user_get_time_seconds();
$row_number = 1;
$activity_units = [
    [365 * 86400, 365 * 86400, 'maintenance_activity_years'],
    [30 * 86400, 30 * 86400, 'maintenance_activity_months'],
    [86400 + 1, 86400, 'maintenance_activity_days'],
    [3600 + 1, 3600, 'maintenance_activity_hours'],
    [0, 60, 'maintenance_activity_minutes'],
];
foreach ($sessions as $session) {
    $user_url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, GW_T_USERS, ['w1' => (int) $session['id_user']]);
    $login = htmlspecialchars($session['login'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    $ip = $session['ip'] ?? '&#8212;';
    /* Read the bytes unchanged by the database layer's legacy text decoder. */
    $user_agent = gw_session_1_9::sanitize_user_agent(hex2bin($session['ua_hex']));
    $user_agent = $user_agent === '' ? '&#8212;' : htmlspecialchars($user_agent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $elapsed = max(0, $this->oSess->time_now_gmt_unix - $session['date_changed']);
    foreach ($activity_units as [$threshold, $seconds_per_unit, $phrase]) {
        if ($elapsed >= $threshold) {
            $last_activity = $this->oL->m($phrase, intdiv($elapsed, $seconds_per_unit));
            break;
        }
    }
    $activity_date = date_extract_int($session['date_changed'] + $time_offset, '%d %FL %Y %H:%i:%s');
    $is_current = $session['id_sess'] === $current_session;
    /* The admin request refreshes its own session when it closes. */
    $remaining = $is_current ? $this->oSess->int_timeout : max(0, $session['date_changed'] - $active_since);
    $time_left = sprintf('%02d:%02d:%02d', intdiv($remaining, 3600), intdiv($remaining % 3600, 60), $remaining % 60);
    $row_color = $row_number % 2 ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];
    $this->str .= '<tr style="background:' . $row_color . '">'
        . '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $row_number . '</td>'
        . '<td class="xu">' . $this->oHtml->a($user_url, $login) . '</td>'
        . '<td class="xt">' . $ip . '</td>'
        . '<td class="xt" style="overflow-wrap:anywhere">' . $user_agent . '</td>'
        . '<td class="xt" title="' . htmlspecialchars($activity_date, ENT_QUOTES, 'UTF-8') . '">'
        . $last_activity . '</td><td class="xt">' . $time_left . '</td>'
        . '<td class="actions-third" style="text-align:center">';

    if ($is_current) {
        $this->str .= '<span class="xt red">' . $this->oL->m('maintenance_session_current') . '</span>';
    } else {
        $confirm_url = $this->oUrlBuilder->build_admin_url(GW_A_MAINTENANCE, GW_T_SYSTEM, [
            'w1' => 11,
            'remove' => $removal_handle($session['id_sess']),
        ]);
        $this->str .= '<a class="submitdel" href="' . htmlspecialchars($this->oSess->url($confirm_url), ENT_QUOTES, 'UTF-8') . '">'
            . $remove_label . '</a>';
    }
    $this->str .= '</td></tr>';
    $row_number++;
}
$this->str .= '</tbody></table>';
