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

/** Read one TVS statement from the bundled installer SQL, where semicolon-newline terminates a statement. */
function gw_install_tvs_statement(string $sql, string $kind, string $name): string
{
    $start = strpos($sql, "\n" . $kind . ' `{prefix}' . $name . '`');
    $end = $start === false ? false : strpos($sql, ";\n", $start);
    if ($start === false || $end === false) {
        throw new UnexpectedValueException('Missing bundled TVS statement for ' . $name);
    }

    return substr($sql, $start + 1, $end - $start - 1);
}

/** Create the translation tables on the updater's DDL connection; the language registry already exists. */
function gw_upgrade_tvs_schema(callable $query, string $prefix): void
{
    $schema = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../sql/install-structure.sql'));
    foreach (['pid', 'pid_meta', 'tvs'] as $name) {
        $ddl = gw_install_tvs_statement($schema, 'CREATE TABLE', $name);
        $ddl = substr_replace($ddl, ' IF NOT EXISTS', strlen('CREATE TABLE'), 0);
        $query(str_replace('{prefix}', str_replace('`', '``', $prefix), $ddl), false, false);
    }
}

/** Merge the bundled seed in the updater transaction without replacing existing translations or language settings. */
function gw_upgrade_tvs_seed(callable $query, callable $table): void
{
    $seed = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../sql/install-data.sql'));
    $staging = [];
    foreach (['languages', 'pid', 'pid_meta', 'tvs'] as $name) {
        $staging[$name] = '`gw-install-seed-' . $name . '`';
        $query('CREATE TEMPORARY TABLE ' . $staging[$name] . ' LIKE ' . $table($name), false, false);
        $insert = gw_install_tvs_statement($seed, 'INSERT INTO', $name);
        $insert = substr_replace($insert, $staging[$name], strlen('INSERT INTO '), strlen('`{prefix}' . $name . '`'));
        $query($insert, false, false);
    }

    $languages = $table('languages');
    $pid = $table('pid');
    $meta = $table('pid_meta');
    $tvs = $table('tvs');

    $query('INSERT INTO ' . $languages
        . ' (locale_code, lang_name, lang_native, region, direction, is_active, is_default)'
        . ' SELECT s.locale_code, s.lang_name, s.lang_native, s.region, s.direction, s.is_active, s.is_default'
        . ' FROM ' . $staging['languages'] . ' AS s LEFT JOIN ' . $languages . ' AS l ON l.locale_code = s.locale_code'
        . ' WHERE l.id_lang IS NULL ORDER BY s.id_lang', false, false);
    $query('INSERT INTO ' . $pid . ' (phrase_key, cdate, mdate)'
        . ' SELECT s.phrase_key, s.cdate, s.mdate FROM ' . $staging['pid'] . ' AS s'
        . ' LEFT JOIN ' . $pid . ' AS p ON p.phrase_key = s.phrase_key'
        . ' WHERE p.id_pid IS NULL ORDER BY s.id_pid', false, false);

    // Seed IDs are internal to the snapshot. Resolve existing IDs using the locale and phrase codes.
    $query('INSERT INTO ' . $meta . ' (id_pid, meta_type, meta_value)'
        . ' SELECT p.id_pid, s.meta_type, s.meta_value FROM ' . $staging['pid_meta'] . ' AS s'
        . ' JOIN ' . $staging['pid'] . ' AS sp ON sp.id_pid = s.id_pid'
        . ' JOIN ' . $pid . ' AS p ON p.phrase_key = sp.phrase_key'
        . ' LEFT JOIN ' . $meta . ' AS m ON m.id_pid = p.id_pid AND m.meta_type = s.meta_type'
        . ' WHERE m.id_meta IS NULL ORDER BY s.id_meta', false, false);
    $query('INSERT INTO ' . $tvs . ' (id_lang, id_pid, tv_value)'
        . ' SELECT l.id_lang, p.id_pid, s.tv_value FROM ' . $staging['tvs'] . ' AS s'
        . ' JOIN ' . $staging['languages'] . ' AS sl ON sl.id_lang = s.id_lang'
        . ' JOIN ' . $languages . ' AS l ON l.locale_code = sl.locale_code'
        . ' JOIN ' . $staging['pid'] . ' AS sp ON sp.id_pid = s.id_pid'
        . ' JOIN ' . $pid . ' AS p ON p.phrase_key = sp.phrase_key'
        . ' LEFT JOIN ' . $tvs . ' AS t ON t.id_lang = l.id_lang AND t.id_pid = p.id_pid'
        . ' WHERE t.id_pid IS NULL ORDER BY s.id_lang, s.id_pid', false, false);
}
