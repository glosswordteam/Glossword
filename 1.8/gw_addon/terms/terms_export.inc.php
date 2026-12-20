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
/** @var gw_addon_terms_admin $this */
$this->str .= $this->_get_nav();


if (!function_exists('gw_get_export_filename')) {
    /**
     * Build export filename with the export hash and a sequence placeholder.
     * Example result pattern: "file_<md5>_%02d_of_%02d.ext".
     * Used by export-XML, export-CSV and export-SQL.
     *
     * @param string $filename    Base filename without extension.
     * @param int    $parts_count Total parts count.
     * @param string $format      File extension or format.
     * @return string
     */
    function gw_get_export_filename($filename, $parts_count, $format)
    {
        $digits = strlen((string) $parts_count);
        $sequence_pattern = '_%0' . $digits . 'd_of_%0' . $digits . 'd';
        return $filename . '_' . gw_get_export_hash() . $sequence_pattern . '.' . $format;
    }
}


if (empty($this->gw_this['ar_dict_list'])) {
    $this->str .= '<div class="margin-inside">';
    $this->str .= '<div class="xu">' . $this->oL->m('reason_4') . '</div>';
    $this->str .= '<p class="actions-third">' . $this->oHtml->a($this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_ADD . '&' . GW_TARGET . '=' . GW_T_DICTS, $this->oL->m('3_add'), $this->oL->m(1335) . ': ' . $this->oL->m('3_add')) . '</p>';
    $this->str .= '</div>';
    return;
}
if (!$this->gw_this['vars']['id']) {
    /* Provide the list of dictionaries */
    $this->str .= '<div class="margin-inside">';
    $this->str .= '<div class="xu">' . $this->oL->m('srch_selectdict') . ':</div>';
    $this->str .= '<ul class="gwsql">';
    $cnt_dict = 0;
    $ar_allowed_dicts = $this->oSess->user_get('dictionaries');
    foreach ($this->gw_this['ar_dict_list'] as $k => $v) {
        if ($this->oSess->is('is-sys-settings')
            || (isset($ar_allowed_dicts[$v['id']])
                && $this->oSess->is('is-terms-export'))
        ) {
            $this->str .= '<li>' . gw_dict_browse_for_select($v) . '</li>';
            $cnt_dict++;
        }
    }
    /* No allowed dictionaries */
    if (!$cnt_dict) {
        $this->str .= '<li>' . $this->oL->m('reason_13') . '</li>';
    }
    $this->str .= '</ul>';
    $this->str .= '</div>';
    return;
}

global $arDictParam, $oSess;
/* Language */
$this->oL->applyCustomPhrases('export', $this->gw_this['vars'][GW_LANG_I] . '-' . $this->gw_this['vars']['lang_enc']);

$arPost =& $this->gw_this['vars']['arPost'];

/* Checkboxes */
$ar_onoff = [];
/* Required fields */
$ar_required = ['date_min', 'date_max'];

#$is_idadd   = isset($arPost['is_idadd']) ? $arPost['is_idadd'] : 0;
#$is_idupdate= isset($arPost['is_idupdate']) ? $arPost['is_idupdate'] : 1;
#$is_struc   = isset($arPost['is_struc']) ? $arPost['is_struc'] : 1;

/* */
/* Not submitted */
if ($this->gw_this['vars']['post'] == '') {
    /* get MAX and MIN date from terms */
    $vars = $this->get_dates($arDictParam['tablename']);
    $vars['fmt_default'] = 'XML';
    /* Read available formats */
    $ar_formats = file_readDirD($this->sys['path_addon'] . '/' . $this->gw_this['vars'][GW_TARGET] . '/', '/^export-/');
    $vars['ar_formats'] = str_replace('export-', '', $ar_formats);
    $vars['ar_formats'] = str_replace('-', ' ', $vars['ar_formats']);
    /* Adjust time to user */
    $vars['min'] += $this->oSess->user_get_time_seconds();
    $vars['max'] += $this->oSess->user_get_time_seconds();
    $this->str .= $this->get_form_export($vars);
} else {
    /* Security: `fmt` is a part of the included file path, accept only existing export formats */
    $ar_formats = file_readDirD($this->sys['path_addon'] . '/' . $this->gw_this['vars'][GW_TARGET] . '/', '/^export-/');
    if (!isset($arPost['fmt']) || !is_string($arPost['fmt']) || !isset($ar_formats['export-' . $arPost['fmt']])) {
        $this->str .= '<p class="xu">' . $this->oL->m('reason_9') . ': fmt</p>';
        return;
    }
    $vars['fmt'] = $arPost['fmt'];

    if ($this->gw_this['vars']['w1'] == 3) {
        /* Export to selected format */
        foreach ($ar_onoff as $k => $v) {
            $arPost[$v] = isset($arPost[$v]) ? '1' : '0';
        }
    } elseif ($this->gw_this['vars']['w1'] == 2) {
        /* The format settings */
        $tmp['ar_min_his'] = explode(':', $arPost['date_minS']);
        $tmp['ar_max_his'] = explode(':', $arPost['date_maxS']);
        /* hour, minute, second, month, day, year  */
        $vars['min'] = mktime($tmp['ar_min_his'][0], $tmp['ar_min_his'][1], $tmp['ar_min_his'][2],
            $arPost['date_minM'], $arPost['date_minD'], $arPost['date_minY']);
        $vars['max'] = mktime($tmp['ar_max_his'][0], $tmp['ar_max_his'][1], $tmp['ar_max_his'][2],
            $arPost['date_maxM'], $arPost['date_maxD'], $arPost['date_maxY']);
        /* Adjust time to db */
        $vars['min'] -= $this->oSess->user_get_time_seconds();
        $vars['max'] -= $this->oSess->user_get_time_seconds();
    }
    /* Increase time limit */
    @set_time_limit(3600);
    $filename = $this->sys['path_addon'] . '/' . $this->gw_this['vars'][GW_TARGET] . '/export-' . $vars['fmt'] . '/index.inc.php';
    file_exists($filename)
        ? include_once($filename)
        : printf($oL->m('reason_10'), $filename);
}
