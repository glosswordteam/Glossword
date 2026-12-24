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

require_once __DIR__ . '/../../lib/class.session-1.9.php';

/** Check whether the anonymous profile has no usable password or reset key. */
function gw_guest_credentials_disabled(callable $query, callable $table): bool
{
    $guest_id = gw_session_1_9::GUEST_USER_ID;
    return !$query('SELECT 1 FROM ' . $table('users') . ' WHERE id_user = ? AND password <> ?',
        [$guest_id, gw_session_1_9::PASSWORD_DISABLED])->row_array()
        && !$query('SELECT 1 FROM ' . $table('auth_restore') . ' WHERE id_user = ?', [$guest_id])->row_array();
}

/** Disable the guest password without deactivating the anonymous profile. */
function gw_disable_guest_credentials(callable $query, callable $table): void
{
    if (gw_guest_credentials_disabled($query, $table)) {
        return;
    }
    $guest_id = gw_session_1_9::GUEST_USER_ID;
    $disabled = gw_session_1_9::PASSWORD_DISABLED;
    $query('UPDATE ' . $table('users') . ' SET password = ? WHERE id_user = ? AND password <> ?',
        [$disabled, $guest_id, $disabled], false);
    $query('DELETE FROM ' . $table('auth_restore') . ' WHERE id_user = ?', [$guest_id], false);
}

/** Determine which name and user ID columns still use the old schema. */
function gw_pending_user_columns(callable $query, callable $table): array
{
    $pending = [];
    foreach (['user_fname', 'user_sname'] as $name) {
        $column = $query('SHOW FULL COLUMNS FROM ' . $table('users') . ' WHERE Field = ?', [$name])->row_array();
        if (!$column) {
            throw new UnexpectedValueException('Missing users.' . $name);
        }
        if ($column['Type'] !== 'varchar(64)' || $column['Collation'] !== 'utf8mb4_unicode_ci' || $column['Null'] !== 'NO') {
            $pending['users'][] = 'MODIFY COLUMN `' . $name . '` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL';
        }
    }
    foreach (['dict' => 'id_user', 'map_user_to_dict' => 'user_id', 'pages' => 'id_user', 'topics' => 'id_user'] as $name => $field) {
        $column = $query('SHOW COLUMNS FROM ' . $table($name) . ' WHERE Field = ?', [$field])->row_array();
        $type = $column['Type'] ?? '';
        if (preg_match('/\Aint(?:\(\d+\))? unsigned\z/i', $type)) {
            continue;
        }
        if (!preg_match('/\Asmallint(?:\(\d+\))? unsigned\z/i', $type)) {
            throw new UnexpectedValueException('Unexpected type of ' . $name . '.' . $field);
        }
        $default = $column['Default'];
        if ($default !== null && !ctype_digit((string) $default)) {
            throw new UnexpectedValueException('Unexpected default for ' . $name . '.' . $field);
        }
        $pending[$name][] = 'MODIFY COLUMN `' . $field . '` INT UNSIGNED'
            . ($column['Null'] === 'YES' ? ' NULL' : ' NOT NULL')
            . ($default === null ? '' : ' DEFAULT ' . (int) $default);
    }
    return $pending;
}

/** Widen the legacy columns without rewriting stored names or changing user IDs. */
function gw_upgrade_user_columns(callable $query, callable $table): void
{
    $pending = gw_pending_user_columns($query, $table);
    if (isset($pending['users'])) {
        $invalid = [];
        foreach (['user_fname', 'user_sname'] as $name) {
            $raw = 'CAST(`' . $name . '` AS BINARY)';
            $text = 'CONVERT(' . $raw . ' USING utf8mb4)';
            $invalid[] = 'CAST(' . $text . ' AS BINARY) <> ' . $raw . ' OR CHAR_LENGTH(' . $text . ') > 64';
        }
        $bad_name = $query('SELECT `id_user` FROM ' . $table('users') . ' WHERE '
            . implode(' OR ', $invalid) . ' LIMIT 1')->row_array();
        if ($bad_name) {
            throw new UnexpectedValueException('User names cannot be converted losslessly for user ' . (int) $bad_name['id_user']);
        }
    }
    foreach ($pending as $name => $columns) {
        $query('ALTER TABLE ' . $table($name) . ' ' . implode(', ', $columns), false, false);
    }
}
