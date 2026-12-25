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

/** Read the bundled one-tuple-per-line seed as derived tables of SQL literals. */
function gw_install_tvs_seed_batches(string $seed, string $table, int $batch_size): iterable
{
    $insert = gw_install_tvs_statement($seed, 'INSERT INTO', $table);
    [$header, $body] = explode("\n", $insert, 2);
    if (!preg_match('/\AINSERT INTO `\{prefix\}\w+` \((`\w+`(?:, `\w+`)*)\) VALUES\z/', $header, $matches)) {
        throw new UnexpectedValueException('Invalid bundled TVS header for ' . $table);
    }
    $columns = explode(', ', $matches[1]);
    $aliases = implode(', ', array_map(static fn ($column) => 'NULL AS ' . $column, $columns));
    // Quoted values use doubled apostrophes; values with backslashes or line breaks use hex literals.
    $literal = <<<'REGEX'
(?:'(?:[^'\\]++|'')*'|0x[0-9a-fA-F]+|[0-9]+|NULL)
REGEX;
    $pattern = '/\A\((' . $literal . '(?:, ' . $literal . '){' . (count($columns) - 1) . '})\),?\z/';
    foreach (array_chunk(explode("\n", $body), $batch_size) as $batch) {
        $parts = ['SELECT ' . $aliases . ' WHERE 1 = 0'];
        foreach ($batch as $row) {
            if (!preg_match($pattern, $row, $matches)) {
                throw new UnexpectedValueException('Invalid bundled TVS row for ' . $table);
            }
            $parts[] = 'SELECT ' . $matches[1];
        }
        yield '(' . implode(' UNION ALL ', $parts) . ')';
    }
}

/** Compare seed text using the same collation as the destination column, not the connection default. */
function gw_install_tvs_collation(callable $query, string $table, string $column): string
{
    $info = $query('SHOW FULL COLUMNS FROM ' . $table . ' WHERE Field = ?', [$column])->row_array();
    $collation = $info['Collation'] ?? '';
    if (preg_match('/\Autf8mb4_[a-z0-9_]+\z/i', $collation) !== 1) {
        throw new UnexpectedValueException('Unexpected TVS collation for ' . $column);
    }
    return ' COLLATE ' . $collation;
}

/** Merge the seed with ordinary INSERT/SELECT statements; retain all existing overrides. */
function gw_upgrade_tvs_seed(callable $query, callable $table): void
{
    $seed = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../sql/install-data.sql'));
    $languages = $table('languages');
    $pid = $table('pid');
    $meta = $table('pid_meta');
    $tvs = $table('tvs');
    $locale_collation = gw_install_tvs_collation($query, $languages, 'locale_code');
    $phrase_collation = gw_install_tvs_collation($query, $pid, 'phrase_key');
    $meta_collation = gw_install_tvs_collation($query, $meta, 'meta_type');

    // Retain the seed IDs only in the derived tables. Resolve destination IDs by locale and phrase key.
    $language_batches = [];
    foreach (gw_install_tvs_seed_batches($seed, 'languages', 300) as $batch) {
        $language_batches[] = $batch;
        $query('INSERT INTO ' . $languages
            . ' (locale_code, lang_name, lang_native, region, direction, is_active, is_default)'
            . ' SELECT s.locale_code, s.lang_name, s.lang_native, s.region, s.direction, s.is_active, s.is_default'
            . ' FROM ' . $batch . ' AS s LEFT JOIN ' . $languages . ' AS l'
            . ' ON l.locale_code = CONVERT(s.locale_code USING utf8mb4)' . $locale_collation
            . ' WHERE l.id_lang IS NULL ORDER BY s.id_lang', false, false);
    }
    $phrase_batches = [];
    foreach (gw_install_tvs_seed_batches($seed, 'pid', 300) as $batch) {
        $phrase_batches[] = $batch;
        $query('INSERT INTO ' . $pid . ' (phrase_key, cdate, mdate)'
            . ' SELECT s.phrase_key, s.cdate, s.mdate FROM ' . $batch . ' AS s'
            . ' LEFT JOIN ' . $pid . ' AS p ON p.phrase_key = CONVERT(s.phrase_key USING utf8mb4)' . $phrase_collation
            . ' WHERE p.id_pid IS NULL ORDER BY s.id_pid', false, false);
    }
    $locale_map = gw_install_tvs_seed_id_map($query, $language_batches, $languages, 'id_lang', 'locale_code', $locale_collation);
    $phrase_map = gw_install_tvs_seed_id_map($query, $phrase_batches, $pid, 'id_pid', 'phrase_key', $phrase_collation);
    foreach (gw_install_tvs_seed_batches($seed, 'pid_meta', 300) as $batch) {
        $query('INSERT INTO ' . $meta . ' (id_pid, meta_type, meta_value)'
            . ' SELECT p.id, s.meta_type, s.meta_value FROM ' . $batch . ' AS s'
            . ' JOIN ' . $phrase_map . ' AS p ON p.seed_id = s.id_pid'
            . ' LEFT JOIN ' . $meta . ' AS m ON m.id_pid = p.id'
            . ' AND m.meta_type = CONVERT(s.meta_type USING utf8mb4)' . $meta_collation
            . ' WHERE m.id_meta IS NULL ORDER BY s.id_meta', false, false);
    }
    foreach (gw_install_tvs_seed_batches($seed, 'tvs', 300) as $batch) {
        $query('INSERT INTO ' . $tvs . ' (id_lang, id_pid, tv_value)'
            . ' SELECT l.id, p.id, s.tv_value FROM ' . $batch . ' AS s'
            . ' JOIN ' . $locale_map . ' AS l ON l.seed_id = s.id_lang'
            . ' JOIN ' . $phrase_map . ' AS p ON p.seed_id = s.id_pid'
            . ' LEFT JOIN ' . $tvs . ' AS t ON t.id_lang = l.id AND t.id_pid = p.id'
            . ' WHERE t.id_pid IS NULL ORDER BY s.id_lang, s.id_pid', false, false);
    }
}

/** Build a numeric-only derived table mapping snapshot IDs to IDs in the destination. */
function gw_install_tvs_seed_id_map(
    callable $query,
    array $batches,
    string $table,
    string $id,
    string $key,
    string $collation
): string {
    $parts = ['SELECT 0 AS seed_id, 0 AS id WHERE 1 = 0'];
    foreach ($batches as $batch) {
        $rows = $query('SELECT s.' . $id . ' AS seed_id, d.' . $id . ' AS id FROM ' . $batch . ' AS s'
            . ' LEFT JOIN ' . $table . ' AS d ON d.' . $key
            . ' = CONVERT(s.' . $key . ' USING utf8mb4)' . $collation)->result_array();
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                throw new UnexpectedValueException('Could not resolve a bundled TVS ID for ' . $key);
            }
            $parts[] = 'SELECT ' . (int) $row['seed_id'] . ', ' . (int) $row['id'];
        }
    }
    return '(' . implode(' UNION ALL ', $parts) . ')';
}
