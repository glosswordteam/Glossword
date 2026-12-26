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

$languages = gw_sql_identifier(gw_get_tbl_name('languages'));
$tvs = gw_sql_identifier(gw_get_tbl_name('tvs'));
$phrases = gw_sql_identifier(gw_get_tbl_name('pid'));
$settings = gw_sql_identifier(gw_get_tbl_name('settings'));
$topics_phrase = gw_sql_identifier(gw_get_tbl_name('topics_phrase'));
$pages_phrase = gw_sql_identifier(gw_get_tbl_name('pages_phrase'));
$dict = gw_sql_identifier(gw_get_tbl_name('dict'));
$users = gw_sql_identifier(gw_get_tbl_name('users'));
$select = 'SELECT l.id_lang, l.locale_code, l.lang_name, l.lang_native, l.region, l.direction, l.is_active,
        EXISTS (SELECT 1 FROM ' . $tvs . ' AS tv WHERE tv.id_lang = l.id_lang) AS has_translations';
$from = ' FROM ' . $languages . ' AS l';

$tmp['ar_queries'] = [
    'get-interface-languages' => $select . ',
        (SELECT COUNT(*) FROM ' . $tvs . " AS tv WHERE tv.id_lang = l.id_lang AND TRIM(tv.tv_value) <> '')
            AS cnt_translated,
        (SELECT COUNT(*) FROM " . $phrases . ') AS phrase_total'
        . $from . ' ORDER BY cnt_translated DESC, l.lang_name, l.locale_code',
    'get-interface-language' => $select . ',
        (SELECT COUNT(*) FROM ' . $tvs . " AS tv WHERE tv.id_lang = l.id_lang AND TRIM(tv.tv_value) <> '')
            AS cnt_translated,
        (SELECT COUNT(*) FROM " . $phrases . ') AS phrase_total'
        . $from . ' WHERE l.id_lang = %d',
    'add-interface-language' => 'INSERT INTO ' . $languages . "
        (locale_code, lang_name, lang_native, region, direction, is_active)
        VALUES ('%s', '%s', NULLIF('%s', ''), NULLIF('%s', ''), '%s', %d)",
    'update-interface-language' => 'UPDATE ' . $languages . "
        SET locale_code = '%s', lang_name = '%s', lang_native = NULLIF('%s', ''), region = NULLIF('%s', ''),
            direction = '%s', is_active = %d
        WHERE id_lang = %d",
    // Content that stores the locale code itself instead of the language id.
    'get-locale-code-usage' => 'SELECT 1 FROM ' . $topics_phrase . " WHERE id_lang = '%s'
        UNION SELECT 1 FROM " . $pages_phrase . " WHERE id_lang = '%s'
        UNION SELECT 1 FROM " . $dict . " WHERE lang = '%s'
        UNION SELECT 1 FROM " . $users . ' WHERE INSTR(user_settings, \'"locale_name":"%s"\') > 0',
    'update-default-interface-locale' => 'REPLACE INTO ' . $settings . " (settings_key, settings_val)
        VALUES ('locale_name', '%s')",
];
