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


/* Script variables below */
/* Script functions below */
function gw_show_form()
{
    global $oFunc, $sys, $oL, $gw_this;
    $arStatus = [];
    $arStatus[] = [
        sprintf('<strong class="xw">%s</strong>', $oL->m('9_remove')),
        sprintf(
            '<span class="actions-third"><a href="%s">%s</a></span>',
            append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&w1=' . $gw_this['vars']['w1'] . '&w2=1' . '&' . gw_csrf_url_param()),
            $oL->m('1183')
        ),
    ];
    return $arStatus;
}

/**
 * Removes terms scheduled for removal and shrinks the history of changes
 * to the latest entry per term.
 *
 * @return array Status rows for html_array_to_table_multi().
 */
function gw_clear_history()
{
    global $sys, $oL, $oDb, $gw_this;
    $arStatus = [];
    $arQ = [];
    $is_error = 0;
    $tbl_history = gw_get_tbl_name('history_terms');
    @set_time_limit(3600);
#$sys['isDebugQ'] = 1;
    /* Step 1: Remove terms which are scheduled for removal */
    if (!empty($gw_this['ar_dict_list'])) {
        $arQ[] = 'DELETE FROM `' . $tbl_history . '` WHERE `id_status` = "3"';
        /* DISTINCT keeps the query valid with ONLY_FULL_GROUP_BY (MySQL 5.7+) */
        $arSql = $oDb->sqlExec('SELECT DISTINCT `id_dict`, `id_term` FROM `' . $tbl_history . '` WHERE `id_status` = "3"');
        $ar_term_ids_dltd = [];
        foreach ($arSql as $v) {
            $ar_term_ids_dltd[$v['id_dict']][] = (int) $v['id_term'];
        }
        foreach ($ar_term_ids_dltd as $id_dict => $v) {
            /* Skip history of dictionaries which no longer exist */
            if (!isset($gw_this['ar_dict_list'][$id_dict])) {
                continue;
            }
            $arQ[] = 'DELETE FROM `' . $gw_this['ar_dict_list'][$id_dict]['tablename'] . '` WHERE `id` IN (' . implode(',', $v) . ') AND `id_status` = "3"';
            $arStatus[] = [$gw_this['ar_dict_list'][$id_dict]['title'], sizeof($v)];
            if (function_exists('gw_term_status_counts_clear')) {
                gw_term_status_counts_clear((int) $id_dict);
            }
        }
    }
    /* Step 2: Remove terms without history of changes */
    foreach ($gw_this['ar_dict_list'] as $v) {
        $arQ[] = 'DELETE FROM `' . $v['tablename'] . '` WHERE `id_status` = "3"';
        if (function_exists('gw_term_status_counts_clear') && isset($v['id'])) {
            gw_term_status_counts_clear((int) $v['id']);
        }
    }
    /* Step 3: Shrink the history to one (the latest) entry per term */
    $arSql = $oDb->sqlExec('SELECT `id`, `id_dict`, `id_term` FROM `' . $tbl_history . '` WHERE `id_status` != "3" ORDER BY `date_modified` DESC');
    $ar_term_ids = [];
    foreach ($arSql as $v) {
        if (!isset($ar_term_ids[$v['id_dict']][$v['id_term']])) {
            $ar_term_ids[$v['id_dict']][$v['id_term']] = (int) $v['id'];
        }
    }
    /* One query for all dictionaries: per-dictionary NOT IN would wipe the history of other dictionaries */
    $ar_keep_ids = [];
    foreach ($ar_term_ids as $v) {
        array_push($ar_keep_ids, ...array_values($v));
    }
    if (!empty($ar_keep_ids)) {
        $arQ[] = 'DELETE FROM `' . $tbl_history . '` WHERE `id` NOT IN (' . implode(',', $ar_keep_ids) . ')';
    }
    /* Run queries */
    if ($sys['isDebugQ']) {
        $arStatus[] = ['', '<ul class="gwsql"><li>' . implode(';</li><li>', $arQ) . ';</li></ul>'];
    } else {
        foreach ($arQ as $sqlv) {
            if (!$oDb->sqlExec($sqlv)) {
                $is_error = 1;
            }
        }
    }
    if (!$is_error) {
        $arStatus[] = ['', $oL->m('2_success')];
    }
    return $arStatus;
}

/* Script action below */
/** @var gw_addon_settings_admin $this */
$this->str .= gw_get_form_title_nav($this->oL->m('1305'));
$this->str .= '<div class="margin-inside xu">';
if ($this->gw_this['vars']['w2']) {
    $this->str .= html_array_to_table_multi(gw_clear_history(), 0);
} else {
    $this->str .= html_array_to_table_multi(gw_show_form(), 0);
}
$this->str .= '</div>';
