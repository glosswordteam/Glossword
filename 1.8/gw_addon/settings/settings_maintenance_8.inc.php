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


    /* Recommented tasks */
    $arStatus[] = ['<br />' . $oL->m('see') . ':', ''];
    $arStatus[] = [
        sprintf('<a href="%s">%s</a>',
            append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&w1=2'),
            $oL->m('1002')
        ),
        '',
    ];
    $arStatus[] = [
        sprintf('<a href="%s">%s</a>',
            append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&w1=4'),
            $oL->m('1004')
        ),
        '',
    ];
    $arStatus[] = [
        sprintf('<a href="%s">%s</a>',
            append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&w1=9'),
            $oL->m('1305')
        ),
        '',
    ];

    return $arStatus;
}

/**
 * Write one table to an SQL file of the backup.
 *
 * @param string $tablename Full table name.
 * @return string HTML with the file name and size, or an error message.
 */
function gw_export_sqltable($tablename)
{
    global $sys, $oDb, $oFunc, $oL;
    $dirname = 'sql_backup_' . date("Y-mM-d");
    $filename = $sys['path_export'] . '/' . $dirname . '/backup_' . $tablename . '_' . md5($tablename . time() . uniqid()) . '.sql';
    $is_users = $tablename === gw_get_tbl_name('users');
    $translation_columns = match ($tablename) {
        gw_get_tbl_name('languages') => ['locale_code', 'lang_name', 'lang_native', 'region', 'direction'],
        gw_get_tbl_name('pid') => ['phrase_key'],
        gw_get_tbl_name('pid_meta') => ['meta_type', 'meta_value'],
        gw_get_tbl_name('tvs') => ['tv_value'],
        default => [],
    };
    $strQ = ($is_users || $translation_columns !== [] ? "SET NAMES 'utf8mb4';" : "SET NAMES 'utf8';") . CRLF;
    if ($tablename === gw_get_tbl_name('statuses')) {
        /* Preserve id_status = 0 (draft) on AUTO_INCREMENT restore. */
        $strQ .= 'SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, \',NO_AUTO_VALUE_ON_ZERO\');' . CRLF;
    }
    /* Allow restoring a table over the active schema with foreign keys. */
    $strQ .= 'SET FOREIGN_KEY_CHECKS=0;' . CRLF;
    $strQ .= 'DROP TABLE IF EXISTS `' . $tablename . '`;' . CRLF;

    $sql = 'SHOW CREATE TABLE `' . $tablename . '`';
    $arSql = $oDb->sqlExec($sql);

    $strQ .= ($arSql[0]['Create Table'] ?? '') . ';' . CRLF;
    /* A hexadecimal literal in a numeric column would be restored as another number. */
    $numeric_columns = [];
    foreach ($oDb->sqlExec('SHOW COLUMNS FROM `' . $tablename . '`') as $column) {
        if (preg_match('/^(?:(?:tiny|small|medium|big)?int|decimal|float|double)\b/i', $column['Type'])) {
            $numeric_columns[] = $column['Field'];
        }
    }
    $fields = $is_users
        ? 'src.*, CAST(src.`user_perm` AS BINARY) AS `user_perm`, CAST(src.`user_settings` AS BINARY) AS `user_settings`'
        : 'src.*';
    $sql = 'SELECT SQL_BIG_RESULT ' . $fields . ' FROM `' . $tablename . '` AS src';
    $arSql = $oDb->sqlExec($sql);
    if ($tablename === gw_get_tbl_name('settings')) {
        /* One key can be stored in two encodings. Keep the row that the application uses, the last one. */
        $arSql = array_column($arSql, null, 'settings_key');
    }
    /* */
    foreach ($arSql as $arK => $arV) {
        $plain_columns = $is_users ? ['user_perm', 'user_settings'] : array_values(array_filter(
            $translation_columns,
            static fn (string $column): bool => $arV[$column] !== null
        ));
        foreach ($arV as $kV => $vV) {
            if (
                !in_array($kV, $plain_columns, true)
                && !in_array($kV, $numeric_columns, true)
                && ($arV[$kV] != '')
                && !preg_match('/^(?:id_|int_)|_id$/', $kV)
                && preg_match('/(word_|abbr_|settings|code|topic|page_|character|term|defn)/', $kV)
            ) {
                $arV[$kV] = '0x' . bin2hex($arV[$kV]);
            }
        }
        $strQ .= gw_sql_insert($arV, $tablename, 0, plain_columns: $plain_columns) . ';';
    }
    $strQ .= CRLF . 'SET FOREIGN_KEY_CHECKS=1;' . CRLF;
    $oFunc->file_put_contents($sys['path_export'] . '/' . $dirname . '/index.html', '-', 'w');
    $isWrite = $oFunc->file_put_contents($filename, $strQ, 'w');
    return ($isWrite ? '<span class="xt"><span class="gray">' . $filename . '</span><br />' . $oFunc->number_format(strlen($strQ), 0, $oL->languagelist(4)) . ' ' . $oL->m('bytes') : $oL->m('error')) . '</span>';
}

/* */
function gw_backup()
{
    global $oFunc, $sys, $oL, $gw_this, $oDb;
    global $gw_cnt_dicts;
    $arStatus = [];
    $arTables = [];
    @set_time_limit(3600);

    /* */
    switch ($gw_this['vars']['w2']) {
        case 1:
            /* Clean-up the history of changes */
            $sql = 'DELETE FROM `' . $sys['tbl_prefix'] . 'history_terms` WHERE `id_status` = "3"';
            $oDb->sqlExec($sql);

            /* See also class.uninstall.php */
            $arTables = [
                'languages',
                'pid',
                'pid_meta',
                'tvs',
                'abbr',
                'abbr_phrase',
                'component',
                'component_map',
                'component_actions',
                'dict',
                'pages',
                'pages_phrase',
                'pages_legacy_php',
                'search_results',
                'sessions',
                'settings',
                'statuses',
                'stat_dict',
                'stat_search',
                'captcha',
                'topics',
                'topics_phrase',
                'users',
                'import_sessions',
                'custom_az',
                'custom_az_profiles',
                'virtual_keyboard',
                'auth_restore',
            ];
            foreach ($arTables as $k => $tablename) {
                /* Add table prefix */
                $arTables[$k] = $sys['tbl_prefix'] . $tablename;
            }
            break;
        case 2:
            $arDictTables = $arDictIds = [];
            $sql = 'SELECT * FROM `' . $sys['tbl_prefix'] . 'dict` ORDER BY id ASC';
            $arSql = $oDb->sqlExec($sql);

            /* create valid dictionary list */
            foreach ($arSql as $arK => $arV) {
                if ($arV['id'] >= $gw_this['vars']['w3']) {
                    $arDictTables[] = $arV['tablename'];
                    $arDictIds[] = $arV['id'];
                }
            }
            if (empty($arSql)) {
                $arDictIds[0] = 0;
            }

            /* Set the next Dictionary Id */
            $gw_this['vars']['w3'] = isset($arDictIds[1]) ? $arDictIds[1] : ($arDictIds[0] + 1);
            $gw_cnt_dicts = sizeof($arDictTables);
            /* Select one dictionary table */
            if ($gw_cnt_dicts > 0) {
                $arTables[] = $arDictTables[0];
                --$gw_cnt_dicts;
            }
            $arDictTables = [];

            /* create a new list of not yet updated dictionaries  */
            foreach ($arSql as $arK => $arV) {
                if ($arV['id'] >= $gw_this['vars']['w3']) {
                    $arDictTables[] = $arV['tablename'];
                }
            }
            /* Back to one step */
            if ($gw_cnt_dicts > 0) {
                --$gw_this['vars']['w2'];
            } else {
                $gw_this['vars']['w3'] = '';
            }
            break;
        case 3:
            $gw_cnt_dicts = 0;
            $arTables = [$sys['tbl_prefix'] . 'map_user_to_dict', $sys['tbl_prefix'] . 'map_user_to_term'];
            break;
        case 4:
            $gw_cnt_dicts = 0;
            $arTables = [$sys['tbl_prefix'] . 'theme_settings', $sys['tbl_prefix'] . 'theme', $sys['tbl_prefix'] . 'theme_group'];
            break;
        case 5:
            $gw_cnt_dicts = 0;
            $arTables = [gw_get_tbl_name('history_terms'), gw_get_tbl_name('status_history')];
            break;
        case 6:
            $gw_cnt_dicts = 0;
            $arTables = [$sys['tbl_prefix'] . 'wordlist'];
            break;
        case 7:
            $gw_cnt_dicts = 0;
            $arTables = [$sys['tbl_prefix'] . 'wordmap'];
            break;
    }
    ++$gw_this['vars']['w2'];
    /* */
    if ($gw_this['vars']['w2'] < 8) {
        $arStatus[] = [
            '',
            sprintf(
                '<span class="actions-third"><a href="%s">%s <span id="countdown"></span></a>',
                append_url($sys['page_admin'] . '?' . GW_ACTION . '=' . $gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $gw_this['vars'][GW_TARGET] . '&w1=' . $gw_this['vars']['w1'] . '&w2=' . $gw_this['vars']['w2'] . '&w3=' . $gw_this['vars']['w3'] . '&' . gw_csrf_url_param()),
                $oL->m('1183')) . '</span>',
        ];
    } else {
        $arStatus[] = ['', $oL->m('2_success')];
    }
    /* Display the number of dictionaries */
    if ($gw_this['vars']['w2'] == 2 || $gw_this['vars']['w2'] == 3) {
        $arStatus[] = ['', $oL->m('1335') . ': <strong>' . ($gw_cnt_dicts) . '</strong>'];
    }
    /* */
    foreach ($arTables as $k => $v) {
        $arStatus[] = [$v, gw_export_sqltable($v)];
    }
    return $arStatus;
}

/* Script action below */
global $gw_cnt_dicts;
$int_pbar = 0;
/** @var gw_addon_settings_admin $this */
$gw_cnt_dicts = sizeof($this->gw_this['ar_dict_list']);

$str_proc = '';
if ($this->gw_this['vars']['w2']) {
    $str_proc .= html_array_to_table_multi(gw_backup(), 0);

    if ($this->gw_this['vars']['w2'] < 8) {
        $url_refresh = $this->sys['server_url'] . '/' . $this->sys['file_admin'] . '?' . GW_ACTION . '=' . $this->gw_this['vars'][GW_ACTION] . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET] . '&w1=' . $this->gw_this['vars']['w1'] . '&w2=' . $this->gw_this['vars']['w2'] . '&w3=' . $this->gw_this['vars']['w3'] . '&' . gw_csrf_url_param();
        $this->oTpl->addVal('v:meta_refresh', gethtml_metarefresh($url_refresh, $this->sys['time_refresh']));
        /* countdown */
        $this->oTpl->addVal('v:javascripts', '
		<script type="text/javascript">
			var total_sec = ' . ($this->sys['time_refresh']) . ';
			function display_countdown() {
				document.getElementById("countdown").innerHTML = total_sec--;
				if (total_sec > -1) {
					setTimeout(\'display_countdown()\', 1000);
				}
			}
			display_countdown();
		</script>');
    }
} else {
    $str_proc .= html_array_to_table_multi(gw_show_form(), 0);
}
$int_steps_total = 8 + sizeof($this->gw_this['ar_dict_list']);
$int_step = intval($this->gw_this['vars']['w2']) + (sizeof($this->gw_this['ar_dict_list']) - $gw_cnt_dicts);
$int_pbar = intval((100 / $int_steps_total) * $int_step);
/* Set background color for progress bar */
$color_bg = ($int_pbar == 100) ? $this->ar_theme['color_4'] : $this->ar_theme['color_5'];

$this->str .= text_progressbar($int_pbar, $this->ar_theme['color_black'], $color_bg);
$this->str .= gw_get_form_title_nav($this->oL->m('1266'));
$this->str .= '<div class="margin-inside xu">';
$this->str .= $str_proc;
$this->str .= '</div>';
