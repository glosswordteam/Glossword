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


/* Script functions below */
function gw_get_sql_cache()
{
    global $oDb, $oFunc, $oL, $sys, $gw_this;

    if (($gw_this['vars']['isConfirm'] == '2') && $oDb->sqlExec(sprintf('DELETE FROM `%s`', $sys['tbl_prefix'] . 'search_results'))) {
        $arStatus[] = ['<span class="green">' . $oL->m('2_success') . '</span>'];
    }

    $arTableInfo = $oDb->table_info($sys['tbl_prefix'] . 'search_results');
    $int_size = ($arTableInfo['Data_length'] > 1) ? $arTableInfo['Data_length'] + $arTableInfo['Index_length'] : 0;
    $arStatus[] = [$oL->m('1020'), $oFunc->number_format($int_size, 0, $oL->languagelist(LOCALE_LANG_RULES))];
    $arStatus[] = [$oL->m('1021'), $oFunc->number_format($arTableInfo['Rows'], 0, $oL->languagelist(LOCALE_LANG_RULES))];

    /* Link to confirm */
    if (($int_size > 1) && ($gw_this['vars']['isConfirm'] != 2)) {
        $arStatus[] = [
            sprintf('<strong class="xw">%s</strong>', $oL->m('1023')),
            sprintf('<span class="actions-third"><a href="%s">%s</a></span>',
                append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&w1=' . $gw_this['vars']['w1'] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&isConfirm=2' . '&' . gw_csrf_url_param()),
                $oL->m('1183')),
        ];
        $arStatus[] = ['&#160;'];
    }
    return $arStatus;
}

/**
 * Show the size of the SQL file cache, with a link to clear it.
 *
 * @return array Status rows.
 */
function gw_get_file_cache()
{
    global $oFunc, $oL, $sys, $gw_this;

    $arStatus = [];
    $is_clean = ($gw_this['vars']['isConfirm'] == '1');
    $ar_tree = gw_parse_tree($sys['path_cache_sql'], $is_clean);
    if ($is_clean) {
        $arStatus[] = ['<span class="green">' . $oL->m('2_success') . '</span>'];
    }
    $arStatus[] = [$oL->m('1022'), $oFunc->number_format($ar_tree['bytes'], 0, $oL->languagelist(LOCALE_LANG_RULES))];
    $arStatus[] = [$oL->m('1021'), $oFunc->number_format($ar_tree['files'], 0, $oL->languagelist(LOCALE_LANG_RULES))];
    /* Link to confirm */
    if (($ar_tree['files'] > 0) && !$is_clean) {
        $arStatus[] = [
            sprintf('<strong class="xw">%s</strong>', $oL->m('1023')),
            sprintf('<span class="actions-third"><a href="%s">%s</a></span>',
                append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&w1=' . $gw_this['vars']['w1'] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&isConfirm=1' . '&' . gw_csrf_url_param()),
                $oL->m('1183')),
        ];
        $arStatus[] = ['&#160;'];
    }
    return $arStatus;
}

/**
 * Show the size of the compiled template cache, with a link to clear it.
 *
 * @return array Status rows.
 */
function gw_get_tpl_cache()
{
    global $oFunc, $oL, $sys, $gw_this;

    $arStatus = [];
    if ($gw_this['vars']['isConfirm'] == '3') {
        gw_get_template_cache_info(true);
        $arStatus[] = ['<span class="green">' . $oL->m('2_success') . '</span>'];
    }
    $ar_cache = gw_get_template_cache_info();
    $arStatus[] = [$oL->m('tpl_cache_bytes'), $oFunc->number_format($ar_cache['bytes'], 0, $oL->languagelist(LOCALE_LANG_RULES))];
    $arStatus[] = [$oL->m('1021'), $oFunc->number_format($ar_cache['files'], 0, $oL->languagelist(LOCALE_LANG_RULES))];
    /* Link to confirm */
    if (($ar_cache['files'] > 0) && ($gw_this['vars']['isConfirm'] != '3')) {
        $arStatus[] = [
            sprintf('<strong class="xw">%s</strong>', $oL->m('1023')),
            sprintf('<span class="actions-third"><a href="%s">%s</a></span>',
                append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&w1=' . $gw_this['vars']['w1'] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&isConfirm=3' . '&' . gw_csrf_url_param()),
                $oL->m('1183')),
        ];
        $arStatus[] = ['&#160;'];
    }
    return $arStatus;
}

/**
 * Count or remove the SQL cache files in a directory.
 *
 * Only cache files (`*.tmp`, and `*.part` left by an interrupted write) are counted and removed;
 * service files such as `index.html` and `.htaccess`, and subdirectories, are kept.
 *
 * @param string $path Cache directory.
 * @param bool $is_clean Remove the cache files.
 * @return array `files` and `bytes` of the cache files that remain in the directory.
 */
function gw_parse_tree($path, $is_clean = false)
{
    $ar = ['files' => 0, 'bytes' => 0];
    $path = rtrim($path, '/');
    if (!is_dir($path) || ($h_dir = opendir($path)) === false) {
        return $ar;
    }
    while (($filename = readdir($h_dir)) !== false) {
        $file_path = $path . '/' . $filename;
        if (!preg_match('/\.(tmp|part)$/', $filename) || !is_file($file_path)) {
            continue;
        }
        if ($is_clean && @unlink($file_path)) {
            continue;
        }
        $ar['files']++;
        $ar['bytes'] += (int) filesize($file_path);
    }
    closedir($h_dir);

    return $ar;
}

/* Script action below */
/** @var gw_addon_settings_admin $this */
$this->str .= gw_get_form_title_nav($this->oL->m(1004));
$arStatus = [];
$arStatus = array_merge($arStatus, gw_get_sql_cache());
$arStatus = array_merge($arStatus, gw_get_file_cache());
$arStatus = array_merge($arStatus, gw_get_tpl_cache());

$this->str .= '<div class="margin-inside xu">';
$this->str .= html_array_to_table_multi($arStatus, 0);
$this->str .= '</div>';

