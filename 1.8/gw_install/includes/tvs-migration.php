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
    $tvs = '`' . str_replace('`', '``', $prefix . 'tvs') . '`';
    if (!$query('SHOW COLUMNS FROM ' . $tvs . " LIKE 'is_custom'")->row_array()) {
        $query('ALTER TABLE ' . $tvs . " ADD COLUMN `is_custom` tinyint(1) unsigned NOT NULL DEFAULT '0'", false, false);
    }
}

/** Add bundled languages that are missing from the registry; keep the existing rows unchanged. */
function gw_upgrade_languages_seed(callable $query, callable $table): void
{
    $seed = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../sql/install-data.sql'));
    [$header, $body] = explode("\n", gw_install_tvs_statement($seed, 'INSERT INTO', 'languages'), 2);
    $columns = 'locale_code, lang_name, lang_native, region, direction, is_active, is_default';
    if (!str_contains(str_replace('`', '', $header), '(id_lang, ' . $columns . ') VALUES')) {
        throw new UnexpectedValueException('Invalid bundled language header');
    }
    $existing = array_map('strtolower', array_column(
        $query('SELECT locale_code FROM ' . $table('languages'))->result_array(),
        'locale_code'
    ));
    foreach (explode("\n", $body) as $row) {
        if (!preg_match("/\\A\\(\\d+, ('([a-z0-9_-]+)', .+)\\),?\\z/", $row, $matches)) {
            throw new UnexpectedValueException('Invalid bundled language row');
        }
        if (!in_array($matches[2], $existing, true)) {
            $query('INSERT INTO ' . $table('languages') . ' (' . $columns . ') VALUES (' . $matches[1] . ')', false, false);
        }
    }
}

/** List the bundled translation files. */
function gw_install_tvs_files(): array
{
    return glob(__DIR__ . '/../xml/tvs_*.xml') ?: [];
}

/** Settings key with the checksum of the translation files that were imported last. */
const GW_INSTALL_TVS_CHECKSUM = 'tvs_files_checksum';

/** Checksum of the bundled translation files; a difference means that the database needs an import. */
function gw_install_tvs_checksum(): string
{
    return md5(implode('', array_map('md5_file', gw_install_tvs_files())));
}

/**
 * Database callbacks for gw_tvs_import().
 *
 * @param object $db Installer database object.
 * @return array{0:callable,1:callable,2:callable} Run a statement, escape a value, quote a table name.
 */
function gw_install_tvs_db(object $db): array
{
    require_once __DIR__ . '/../../inc/func.sql.inc.php';
    require_once __DIR__ . '/../../inc/func.tvs.inc.php';

    return [
        static function (string $sql) use ($db): array {
            $result = $db->query($sql);
            if ($result === false) {
                throw new UnexpectedValueException('Translation import: database error ' . $db->_error_number());
            }
            return is_object($result) ? $result->result_array() : [];
        },
        [$db, 'escape_str'],
        static fn (string $name): string => '`' . str_replace('`', '``', $db->dbprefix($name)) . '`',
    ];
}

/**
 * Import the bundled translations with the function used by the administration area.
 *
 * @param object $db Installer database object; the caller owns the transaction.
 */
function gw_install_tvs_import(object $db): void
{
    [$run, $escape, $table] = gw_install_tvs_db($db);
    $files = gw_install_tvs_files();
    if ($files === []) {
        throw new UnexpectedValueException('Missing bundled translation files');
    }
    foreach ($files as $file) {
        try {
            gw_tvs_import(gw_tvs_parse_xml((string) file_get_contents($file)), $run, $escape, $table, true);
        } catch (UnexpectedValueException $error) {
            throw new UnexpectedValueException(basename($file) . ': ' . $error->getMessage(), 0, $error);
        }
    }
    $checksum = gw_install_tvs_checksum();
    $run('INSERT INTO ' . $table('settings') . " (settings_key, settings_val) VALUES ('" . GW_INSTALL_TVS_CHECKSUM . "', '"
        . $checksum . "') ON DUPLICATE KEY UPDATE settings_val = '" . $checksum . "'");
}

/** Read the phrases of one language directory made for the versions that kept translations in PHP files. */
function gw_upgrade_tvs_read_directory(string $dir): array
{
    $phrases = [];
    // Phrases of the other files replaced the same phrases of global.php.
    foreach (array_unique([...glob($dir . '/global.php') ?: [], ...glob($dir . '/*.php') ?: []]) as $file) {
        // These two files are still read from the directory.
        if (in_array(basename($file), ['custom.php', 'stop_words.php'], true)) {
            continue;
        }
        try {
            $values = (static function (string $file): array {
                $lang = [];
                ob_start();
                try {
                    include $file;
                } finally {
                    ob_end_clean();
                }
                return is_array($lang) ? $lang : [];
            })($file);
        } catch (Throwable $error) {
            error_log('Glossword updater: ' . $file . ': ' . $error->getMessage());
            continue;
        }
        foreach ($values as $key => $value) {
            if (is_string($value) && strlen($value) <= GW_TVS_MAX_BYTES && mb_check_encoding($value, 'UTF-8')) {
                $phrases[$key] = ['topic' => '', 'value' => gw_tvs_normalize($value)];
            }
        }
    }

    return $phrases;
}

/**
 * Move translations added by the site owner from gw_locale/ to the database.
 *
 * Only languages without any translation are filled, so later changes are kept.
 *
 * @param object $db Installer database object; the caller owns the transaction.
 */
function gw_upgrade_tvs_directories(object $db): void
{
    [$run, $escape, $table] = gw_install_tvs_db($db);
    $languages = $run('SELECT l.locale_code FROM ' . $table('languages') . ' AS l'
        . ' WHERE NOT EXISTS (SELECT 1 FROM ' . $table('tvs') . ' AS tv WHERE tv.id_lang = l.id_lang)');
    foreach (array_column($languages, 'locale_code') as $locale) {
        $dir = __DIR__ . '/../../gw_locale/' . $locale;
        if (preg_match('/\A[a-z0-9_-]{1,35}\z/i', $locale) !== 1 || !is_dir($dir)) {
            continue;
        }
        $phrases = gw_upgrade_tvs_read_directory($dir);
        if ($phrases !== []) {
            gw_tvs_import(['locale' => $locale, 'phrases' => $phrases], $run, $escape, $table, false);
        }
    }
}
