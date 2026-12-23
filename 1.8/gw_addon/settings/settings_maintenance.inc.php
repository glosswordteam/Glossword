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
/**
 *  The list of tasks
 */
/* Included from $oAddonAdm->alpha(); */

/* */
/** @var gw_addon_settings_admin $this */
$this->str .= $this->_get_nav();
/* */
if (!$this->gw_this['vars']['w1']) {
    $ar_task[1] = $this->oL->m(1001);
    $ar_task[2] = $this->oL->m(1002);
    $ar_task[3] = $this->oL->m(1003);
    $ar_task[4] = $this->oL->m(1004);
    $ar_task[5] = $this->oL->m(1005);
    $ar_task[7] = $this->oL->m(1007);
    $ar_task[8] = $this->oL->m(1266);
    $ar_task[9] = $this->oL->m(1305);
    $ar_task[10] = $this->oL->m(1363);
    if ($this->oSess->is('is-sys-mnt')) {
        $ar_task[11] = $this->oL->m('maintenance_sessions');
    }

    $this->str .= '<div class="margin-inside">';
    $this->str .= '<div class="xu">' . $this->oL->m('task_list') . '</div>';
    $this->str .= '<ul class="gwsql form-value75">';
    foreach ($ar_task as $k => $v) {
        $badge = $k === 11 ? ' <span class="badge badge-primary badge-status">' . $this->oL->m('maintenance_sessions_new') . '</span>' : '';
        $this->str .= sprintf('<li ><a class="xw" href="%s">%s</a>%s</li>',
            append_url($this->sys['page_admin'] . '?' . GW_ACTION . '=' . $this->gw_this['vars'][GW_ACTION] . '&w1=' . $k . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET]),
            $v,
            $badge
        );
    }
    $this->str .= '</ul>';
    $this->str .= '</div>';
}
/* Security: `w1` is a part of the included file path, accept task numbers only */
$tmp['int_task'] = (int)$this->gw_this['vars']['w1'];
$tmp['filename'] = $this->sys['path_addon'] . '/' . $this->gw_this['vars'][GW_TARGET] . '/' . $this->gw_this['vars'][GW_TARGET] . '_' . $this->gw_this['vars'][GW_ACTION] . '_' . $tmp['int_task'] . '.inc.php';
if ($tmp['int_task'] > 0 && file_exists($tmp['filename'])) {
    include_once($tmp['filename']);
}

/* */
function html_array_to_table_multi($ar, $is_print = 1)
{
    if (empty($ar)) {
        $ar = [];
    }
    if (is_string($ar)) {
        $ar = [[$ar]];
    }
    $str = '<table cellpadding="2" cellspacing="1" width="95%" border="0"><tbody>';
    foreach ($ar as $k => $arV) {
        if (is_string($arV)) {
            $arV = [$arV];
        }
        $td_width = empty($arV) ? 1 : ceil(100 / sizeof($arV));
        $td_style = '';
        if ($k == 0) {
            $td_style = ' style="width:' . $td_width . '%"';
        }
        $str .= '<tr>';
        foreach ($arV as $k2 => $v2) {
            $str .= '<td' . $td_style . '>' . $v2 . '</td>';
        }
        $str .= '</tr>';
    }
    $str .= '</tbody></table>';
    if ($is_print) {
        print $str;
    } else {
        return $str;
    }
}
