<?php
/**
 * Glossword - glossary compiler (http://glossword.biz/)
 * © 2008-2026 Glossword.biz team <team at glossword dot biz>
 * © 2002-2008 Dmitry N. Shilnikov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * See <http://www.gnu.org/licenses/>.
 */
if (!defined('IN_GW')) {
    die('<!-- Not in App -->');
}

require_once __DIR__ . '/../../inc/func.sql.inc.php';

/** Quote one of the user columns migrated from PHP serialization to JSON. */
function gw_user_json_column(string $column): string
{
    return match ($column) {
        'user_settings' => '`user_settings`',
        'user_perm' => '`user_perm`',
        default => throw new InvalidArgumentException('Unsupported user JSON column'),
    };
}

/** Select user data which is not already stored as a JSON array or object. */
function gw_user_settings_migration_source(string $users_table, string $column = 'user_settings'): string
{
    $settings = 'CONVERT(' . gw_user_json_column($column) . ' USING utf8mb4)';
    return ' FROM ' . $users_table . ' WHERE CASE WHEN JSON_VALID(' . $settings . ')'
        . ' THEN JSON_TYPE(' . $settings . ") NOT IN ('OBJECT', 'ARRAY') ELSE 1 END";
}

/** Read a legacy user map only in the installer, rejecting malformed serialized data. */
function gw_install_decode_legacy_user_map(string $raw): ?array
{
    if ($raw === '') {
        return [];
    }
    // Older install-data.sql padded the serialized administrator permissions with a space.
    $raw = rtrim($raw, " \t\r\n");
    $decode = static function (string $value): ?array {
        $malformed = false;
        set_error_handler(static function () use (&$malformed): bool {
            $malformed = true;
            return true;
        });
        try {
            $decoded = unserialize($value, ['allowed_classes' => false, 'max_depth' => 512]);
        } finally {
            restore_error_handler();
        }
        return !$malformed && is_array($decoded) ? $decoded : null;
    };
    // Legacy SQL writers escaped underscores, percent signs, and backslashes after serializing.
    return $decode($raw) ?? $decode(gw_db_legacy_decode($raw));
}

/** Authorize installer operations both before and after the permissions migration. */
function gw_install_user_permissions_decode(string $raw): array
{
    $permissions = json_decode($raw, true);
    if (!is_array($permissions)) {
        $permissions = gw_install_decode_legacy_user_map($raw) ?? [];
    }
    return gw_user_permissions_normalize($permissions) ?? [];
}

/** Convert a legacy user map inside the caller's transaction. */
function gw_migrate_user_settings(callable $query, string $users_table, string $column = 'user_settings'): int
{
    $field = gw_user_json_column($column);
    $rows = $query('SELECT `id_user`, CAST(' . $field . ' AS BINARY) AS `stored_value`'
        . gw_user_settings_migration_source($users_table, $column) . ' ORDER BY `id_user` FOR UPDATE')->result_array();
    foreach ($rows as $row) {
        $id_user = (int) $row['id_user'];
        $settings = gw_install_decode_legacy_user_map($row['stored_value']);
        if ($settings === null || ($column === 'user_perm' && gw_user_permissions_normalize($settings) === null)) {
            throw new UnexpectedValueException('Invalid legacy ' . $column . ' for user ' . $id_user);
        }
        $json = gw_user_settings_encode($settings);
        if (gw_user_settings_decode($json) !== $settings) {
            throw new UnexpectedValueException($column . ' cannot be converted losslessly for user ' . $id_user);
        }
        $query('UPDATE ' . $users_table . ' SET ' . $field . ' = ? WHERE `id_user` = ?', [$json, $id_user], false);
    }
    return count($rows);
}

/** Recognize native MySQL JSON and the MariaDB alias with its JSON_VALID check. */
function gw_user_settings_has_json_column(callable $query, string $users_table, string $column = 'user_settings'): bool
{
    $field = preg_quote(gw_user_json_column($column), '/');
    $row = $query('SHOW CREATE TABLE ' . $users_table)->row_array();
    $definition = $row['Create Table'] ?? '';
    return preg_match('/^\s*' . $field . '\s+json\s+NOT NULL\b/im', $definition) === 1
        || (preg_match('/^\s*' . $field . '\s+longtext\b[^\r\n]*\bNOT NULL\b/im', $definition) === 1
            && preg_match('/\bCHECK\s*\(\s*json_valid\s*\(\s*' . $field . '\s*\)\s*\)/i', $definition) === 1);
}

/** Convert settings and apply the JSON column type on a dedicated schema connection. */
function gw_upgrade_user_settings_storage(callable $query, string $users_table, string $column = 'user_settings'): int
{
    $field = gw_user_json_column($column);
    $json_column = gw_user_settings_has_json_column($query, $users_table, $column);
    if ($json_column && !$query('SELECT 1' . gw_user_settings_migration_source($users_table, $column) . ' LIMIT 1')->row_array()) {
        return 0;
    }

    $query('START TRANSACTION', false, false);
    try {
        $converted = gw_migrate_user_settings($query, $users_table, $column);
        $query('COMMIT', false, false);
    } catch (Throwable $error) {
        $query('ROLLBACK', false, false);
        throw $error;
    }

    if (!$json_column) {
        $metadata = $query('SHOW FULL COLUMNS FROM ' . $users_table . ' WHERE Field = ?', [$column])->row_array();
        // MySQL cannot convert a binary string directly to JSON. DDL can be retried after either ALTER.
        if (($metadata['Type'] ?? '') !== 'longtext' || ($metadata['Collation'] ?? '') !== 'utf8mb4_bin') {
            $query('ALTER TABLE ' . $users_table . ' MODIFY COLUMN ' . $field
                . ' LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL', false, false);
        }
        $query('ALTER TABLE ' . $users_table . ' MODIFY COLUMN ' . $field . ' JSON NOT NULL', false, false);
        if (!gw_user_settings_has_json_column($query, $users_table, $column)) {
            throw new UnexpectedValueException($column . ' is not JSON after schema update');
        }
    }
    return $converted;
}
