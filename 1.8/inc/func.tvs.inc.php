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
 * Import and export of interface translations.
 *
 * The installer, the updater and the administration area share these functions.
 * Requires func.sql.inc.php for the storage format of text values.
 */

/** Maximum length of one translation in bytes; the column type is TEXT. */
const GW_TVS_MAX_BYTES = 65000;

/** Use one line break style, as XML parsers do. */
function gw_tvs_normalize(string $value): string
{
    return str_replace(["\r\n", "\r"], "\n", $value);
}

/**
 * Read a translation file and check it completely before anything is stored.
 *
 * @param string $xml Contents of a translation file.
 * @return array{locale:string,phrases:array<array{topic:string,value:string}>} Phrases by key.
 * @throws UnexpectedValueException The message is a phrase key of the tvs add-on.
 */
function gw_tvs_parse_xml(string $xml): array
{
    $invalid = static fn () => new UnexpectedValueException('tvs_import_invalid');
    if (trim($xml) === '') {
        throw $invalid();
    }
    $previous = libxml_use_internal_errors(true);
    try {
        $document = new DOMDocument();
        if (!$document->loadXML(ltrim($xml), LIBXML_NONET) || $document->doctype !== null) {
            throw $invalid();
        }
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    $root = $document->documentElement;
    $sections = [];
    foreach ($root->childNodes as $node) {
        if ($node instanceof DOMElement) {
            $sections[] = $node;
        }
    }
    if ($root->tagName !== 'glossword' || count($sections) !== 1 || $sections[0]->tagName !== 'tvs') {
        throw $invalid();
    }
    $locale = $sections[0]->getAttribute('locale');
    if (preg_match('/\A[a-z0-9_-]{1,35}\z/i', $locale) !== 1) {
        throw $invalid();
    }

    $phrases = [];
    foreach ($sections[0]->childNodes as $entry) {
        if (!$entry instanceof DOMElement) {
            continue;
        }
        $key = $entry->getAttribute('key');
        $topic = $entry->getAttribute('topic');
        if ($entry->tagName !== 'entry' || isset($phrases[$key])
            || preg_match('/\A[a-z0-9_.-]{1,255}\z/i', $key) !== 1
            || preg_match('/\A[a-z0-9_-]{0,64}\z/i', $topic) !== 1) {
            throw $invalid();
        }
        $value = gw_tvs_normalize($entry->textContent);
        if (strlen($value) > GW_TVS_MAX_BYTES) {
            throw new UnexpectedValueException('tvs_too_long');
        }
        $phrases[$key] = ['topic' => $topic, 'value' => $value];
    }
    if ($phrases === []) {
        throw $invalid();
    }

    return ['locale' => $locale, 'phrases' => $phrases];
}

/**
 * Build a translation file. Untranslated phrases are omitted.
 *
 * @param string $locale Locale code.
 * @param array $phrases Phrases by key, as returned by gw_tvs_parse_xml().
 * @param string $version Application version.
 */
function gw_tvs_build_xml(string $locale, array $phrases, string $version): string
{
    $attribute = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    // A stable order keeps the differences between two exports small.
    ksort($phrases, SORT_STRING);
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<glossword version="' . $attribute($version) . '">' . "\n"
        . '<tvs locale="' . $attribute($locale) . '">' . "\n";
    foreach ($phrases as $key => $phrase) {
        // XML 1.0 does not allow most control characters, even in CDATA.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', gw_tvs_normalize($phrase['value']));
        if (trim($value) === '') {
            continue;
        }
        $xml .= "\t" . '<entry key="' . $attribute((string) $key) . '"'
            . ($phrase['topic'] === '' ? '' : ' topic="' . $attribute($phrase['topic']) . '"')
            . '><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $value) . ']]></entry>' . "\n";
    }

    return $xml . '</tvs>' . "\n" . '</glossword>' . "\n";
}

/**
 * Store parsed translations. The caller owns the transaction.
 *
 * Bundled translations add new phrases and replace every value that was not
 * changed on this site. An administrator's file adds missing translations,
 * replaces the others only when asked to, and marks the rows it changes.
 *
 * @param array $data Result of gw_tvs_parse_xml().
 * @param callable $run Runs one statement, returns rows for SELECT, throws on failure.
 * @param callable $escape Escapes a string for a quoted SQL literal.
 * @param callable $table Returns a quoted table name with the prefix.
 * @param bool $is_bundled The file belongs to the application.
 * @param bool $is_overwrite Replace existing translations; ignored for bundled files.
 * @return array{total:int,saved:int,skipped:int} Phrases in the file, changed translations, phrases unknown to this version.
 * @throws UnexpectedValueException The message is a phrase key of the tvs add-on.
 */
function gw_tvs_import(
    array $data,
    callable $run,
    callable $escape,
    callable $table,
    bool $is_bundled,
    bool $is_overwrite = false
): array {
    $quote = static fn (string $value): string => "'" . $escape($value) . "'";
    $language = $run('SELECT id_lang FROM ' . $table('languages') . ' WHERE locale_code = ' . $quote($data['locale']));
    if (!$language) {
        throw new UnexpectedValueException('tvs_import_unknown_language');
    }
    $id_lang = (int) $language[0]['id_lang'];
    $now = $quote(gmdate('Y-m-d H:i:s'));

    $read_ids = static function () use ($run, $table): array {
        return array_map('intval', array_column(
            $run('SELECT id_pid, phrase_key FROM ' . $table('pid')),
            'id_pid',
            'phrase_key'
        ));
    };
    $ids = $read_ids();
    $unknown = array_diff_key($data['phrases'], $ids);
    // Only the application adds phrases: an unused key would make every language incomplete.
    if ($is_bundled && $unknown !== []) {
        foreach (array_chunk(array_keys($unknown), 300) as $keys) {
            $run('INSERT INTO ' . $table('pid') . ' (phrase_key, cdate, mdate) VALUES ' . implode(', ', array_map(
                static fn ($key): string => '(' . $quote((string) $key) . ', ' . $now . ', ' . $now . ')',
                $keys
            )));
        }
        $ids = $read_ids();
        $topics = [];
        foreach ($unknown as $key => $phrase) {
            if ($phrase['topic'] !== '') {
                $topics[] = '(' . $ids[$key] . ", 'topic', " . $quote($phrase['topic']) . ')';
            }
        }
        foreach (array_chunk($topics, 300) as $rows) {
            $run('INSERT INTO ' . $table('pid_meta') . ' (id_pid, meta_type, meta_value) VALUES ' . implode(', ', $rows));
        }
        $unknown = [];
    }

    $current = [];
    // HEX() keeps the text away from the legacy decoding of the application's database class.
    foreach ($run('SELECT id_pid, HEX(tv_value) AS tv_hex, is_custom FROM ' . $table('tvs')
        . ' WHERE id_lang = ' . $id_lang . ' FOR UPDATE') as $row) {
        $current[(int) $row['id_pid']] = [
            'value' => gw_tvs_normalize(gw_db_legacy_decode(hex2bin($row['tv_hex']))),
            'is_custom' => (int) $row['is_custom'] === 1,
        ];
    }

    $changed = [];
    foreach (array_diff_key($data['phrases'], $unknown) as $key => $phrase) {
        $id_pid = $ids[$key];
        $row = $current[$id_pid] ?? null;
        if ($row !== null && $row['value'] === $phrase['value']) {
            continue;
        }
        if ($is_bundled) {
            $is_allowed = $row === null || !$row['is_custom'];
        } else {
            $is_allowed = trim($phrase['value']) !== ''
                && ($is_overwrite || $row === null || trim($row['value']) === '');
        }
        if ($is_allowed) {
            $changed[$id_pid] = $phrase['value'];
        }
    }
    foreach (array_chunk($changed, 300, true) as $batch) {
        $rows = [];
        foreach ($batch as $id_pid => $value) {
            // The same storage format as in the phrase editor.
            $rows[] = '(' . $id_lang . ', ' . $id_pid . ', '
                . $quote(strtr($value, gw_db_legacy_chars())) . ', ' . ($is_bundled ? 0 : 1) . ')';
        }
        $run('INSERT INTO ' . $table('tvs') . ' (id_lang, id_pid, tv_value, is_custom) VALUES ' . implode(', ', $rows)
            . ' ON DUPLICATE KEY UPDATE tv_value = VALUES(tv_value), is_custom = VALUES(is_custom)');
        $run('UPDATE ' . $table('pid') . ' SET mdate = ' . $now
            . ' WHERE id_pid IN (' . implode(', ', array_keys($batch)) . ')');
    }

    return ['total' => count($data['phrases']), 'saved' => count($changed), 'skipped' => count($unknown)];
}
