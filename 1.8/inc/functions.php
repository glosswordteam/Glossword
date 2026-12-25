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
 * Replacement for print_r()
 *
 * @param string $a Any string, object, or array.
 * @param string $c Additional marker for better visual display. Try "__FILE__"
 */
function prn_r($a, $c = '')
{
    if (is_array($a)) {
        ksort($a);
        $a = gw_htmlspecialchars_ltgt($a);
    } elseif (is_object($a) || is_string($a)) {
        $a = gw_htmlspecialchars_ltgt($a);
    }
    /* Set font size in pixels because function can be called from various places */
    print '<pre style="text-align:left;color:#000;background:#FFF;font: 14px/16px Consolas,\'Courier New\',monospace">';
    if ($c) {
        print '===&gt; <strong>' . $c . "</strong>\n";
    }
    /* Placing the output into buffer */
    ob_start();
    print_r($a);
    $b = ob_get_clean();
    /* compress indents */
    $b = preg_replace("/(^)?(    )([\(|\)|\[])?/", "  \\3", $b);
    /* highlight Array and Object */
    $b = str_replace('] => Array', '] => <span style="color:#080">Array</span>', $b);
    $b = str_replace('] => Object', '] => <span style="color:#080">Object</span>', $b);
    /* highlight numeric positive and negative keys */
    $b = preg_replace(
        "/\[(-)?(\d+)\] =>/",
        '<span style="color:#888">&#91;<span style="color:#00C">\\1\\2</span>] =></span>',
        $b
    );
    $b = preg_replace(
        "/\[(.*)\] =>/",
        '<span style="color:#888">&#91;<span style="color:#C50">\\1</span>] =></span>',
        $b
    );
    print $b;
    if ($c) {
        print '&lt;===';
    }
    print '</pre>';
}

/**
 * Adds simple HTML highlighting to SQL fragments.
 *
 * Supports strings and arrays recursively.
 *
 * @param mixed $value String or array to highlight
 * @return mixed Highlighted string or array
 */
function gw_highlight_sql($value)
{
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = gw_highlight_sql($item);
        }
        return $value;
    }

    if (is_string($value)) {
        $value = str_replace('(', '<b>(</b>', $value);
        $value = str_replace(')', '<b>)</b>', $value);
        $value = str_replace('&lt;/', '<strong>&lt;/</strong>', $value);
        $value = str_replace('&lt;', '<strong>&lt;</strong>', $value);
        $value = str_replace('&gt;', '<strong>&gt;</strong>', $value);
        $value = str_replace(',', '<i>,</i>', $value);
    }

    return $value;
}

/**
 * Escape a limited set of HTML-sensitive characters recursively.
 *
 * This helper is intentionally simpler and faster than htmlspecialchars().
 * Arrays are converted recursively.
 * Objects are converted to arrays of declared class properties.
 *
 * @param mixed $value Input value.
 *
 * @return mixed
 */
function gw_htmlspecialchars_ltgt($value)
{
    $result = [];

    if (is_array($value)) {
        foreach ($value as $key => $item_value) {
            $result[$key] = gw_htmlspecialchars_ltgt($item_value);
        }

        return $result;
    }

    if (is_object($value)) {
        $class_vars = get_class_vars(get_class($value));

        foreach ($class_vars as $key => $item_value) {
            $result[$key] = isset($value->$key)
                ? gw_htmlspecialchars_ltgt($value->$key)
                : gw_htmlspecialchars_ltgt($item_value);
        }

        return $result;
    }

    if (is_string($value)) {
        return str_replace(
            ['&', '<', '>', '{', '[', '"'],
            ['&amp;', '&lt;', '&gt;', '&#123;', '&#091;', '&quot;'],
            $value
        );
    }

    return $value;
}

/**
 * Unescape a limited set of HTML-sensitive characters recursively.
 *
 * Arrays are converted recursively.
 * Objects are converted to arrays of declared class properties.
 *
 * @param mixed $value Input value.
 *
 * @return mixed
 */
function gw_unhtmlspecialchars_ltgt($value)
{
    $result = [];

    if (is_array($value)) {
        foreach ($value as $key => $item_value) {
            $result[$key] = gw_unhtmlspecialchars_ltgt($item_value);
        }

        return $result;
    }

    if (is_object($value)) {
        $class_vars = get_class_vars(get_class($value));

        foreach ($class_vars as $key => $item_value) {
            $result[$key] = isset($value->$key)
                ? gw_unhtmlspecialchars_ltgt($value->$key)
                : gw_unhtmlspecialchars_ltgt($item_value);
        }

        return $result;
    }

    if (is_string($value)) {
        return str_replace(
            ['&amp;', '&lt;', '&gt;', '&#123;', '&#091;', '&quot;'],
            ['&', '<', '>', '{', '[', '"'],
            $value
        );
    }

    return $value;
}

/**
 * Escape ampersand and quotes in a plain string.
 *
 * Numeric HTML entities are preserved.
 *
 * @param mixed $value Source value.
 *
 * @return mixed
 */
function gw_htmlspecials_amp($value)
{
    if (!is_string($value)) {
        return $value;
    }

    $value = str_replace(
        ['&', '"', '\''],
        ['&amp;', '&quot;', '&#039;'],
        $value
    );

    $value = preg_replace('/&amp;#([0-9]+);/', '&#$1;', $value);

    return $value;
}

/**
 * Unescape ampersand and quotes in a plain string.
 *
 * @param mixed $value Source value.
 *
 * @return mixed
 */
function gw_unhtmlspecials_amp($value)
{
    if (!is_string($value)) {
        return $value;
    }

    $value = str_replace(
        ['&amp;', '&quot;', '&AMP;', '&QUOT;', '&#039;'],
        ['&', '"', '&', '"', '\''],
        $value
    );

    return $value;
}

/**
 * Escapes string using mysqli connection.
 *
 * @param mysqli $conn Active MySQLi connection
 * @param string $str Input string
 * @return string Escaped string
 */
function gw_mysqli_escape($conn, $str)
{
    return mysqli_real_escape_string($conn, $str);
}

/**
 * Normalizes new line character. Recursive, calls by reference.
 * Note: Windows - CRLF, *nix - LF, Mac - CR
 *
 * @depreciated
 * @param string $str String to normalize
 */
function gw_fix_newline(&$t)
{
    if ($t == '') {
        return;
    }
    if (is_array($t) || is_object($t)) {
        array_walk($t, 'gw_fix_newline');
    } else {
        /* parsing 10 KB: preg_replace = 0.021457, str_replace = 0.000364 */
        $t = str_replace("\r\n", "\x01", $t);
        $t = str_replace("\n", "\x01", $t);
        $t = str_replace("\r", "\x01", $t);
        $t = str_replace("\x01", CRLF, $t);
    }
}

/**
 * Safely redirects to another location. Replacement for header()
 *
 * @param string $url Resourse locator name
 * @param int $isDebug [ 0 - silent | 1 - do not redirect and print URL ]
 */
function gwtk_header($url, $is_debug = 0, $fromfile = '', $fromline = '')
{
    global $db;

    $url = str_replace('&amp;', '&', $url);

    if (!empty($db)) {
        $db->close();
    }

    if ($is_debug || headers_sent($filename, $linenum)) {
        if ($filename) {
            print 'Headers already sent in ' . $filename . ' on line ' . $linenum . '<br />';
        }

        print 'Location:<br />' . sprintf(
                '<a href="%s">%s</a><br />%s <b>%s</b>',
                htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($fromfile, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($fromline, ENT_QUOTES, 'UTF-8')
            );
        exit;
    }

    header('Location: ' . $url, true, 303);
    exit;
}

/**
 * Return client IP address.
 *
 * Priority:
 * 1. First valid public IPv4 from X-Forwarded-For
 * 2. REMOTE_ADDR
 *
 * @return string
 */
function gw_get_remote_ip()
{
    $remote_addr = getenv('REMOTE_ADDR');

    if (($remote_addr === false) || ($remote_addr === '')) {
        $remote_addr = '127.0.0.1';
    }

    $x_forwarded_for = getenv('HTTP_X_FORWARDED_FOR');

    if (($x_forwarded_for !== false) && ($x_forwarded_for !== '')) {
        $ip_list = explode(',', $x_forwarded_for);

        foreach ($ip_list as $ip_item) {
            $ip_item = trim($ip_item);

            if ($ip_item === '') {
                continue;
            }

            if (!filter_var($ip_item, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                continue;
            }

            if (gw_is_private_ipv4($ip_item)) {
                continue;
            }

            return $ip_item;
        }
    }

    if (isset($_SERVER['HTTP_HOST']) && ($_SERVER['HTTP_HOST'] === $remote_addr)) {
        return '127.0.0.1';
    }

    return $remote_addr;
}

/**
 * Checks whether IPv4 address is private, loopback, multicast, reserved or local.
 *
 * @param string $ip
 * @return bool
 */
function gw_is_private_ipv4($ip)
{
    return (
        strpos($ip, '127.') === 0 ||
        strpos($ip, '10.') === 0 ||
        strpos($ip, '192.168.') === 0 ||
        preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $ip) ||
        strpos($ip, '0.') === 0 ||
        strpos($ip, '224.') === 0 ||
        strpos($ip, '240.') === 0
    );
}

/**
 * Store flash message (one-time message)
 *
 * @param string $key
 * @param string $message
 * @return void
 */
function gw_flash_set($key, $message)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['_flash'])) {
        $_SESSION['_flash'] = [];
    }

    $_SESSION['_flash'][$key] = $message;
}

/**
 * Get and remove flash message
 *
 * @param string $key
 * @return string
 */
function gw_flash_get($key)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['_flash'][$key])) {
        return '';
    }

    $message = $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);

    // optional cleanup
    if (empty($_SESSION['_flash'])) {
        unset($_SESSION['_flash']);
    }

    return $message;
}

/**
 * Detect current request protocol (http / https).
 *
 * @return string
 */
function gw_get_protocol()
{
    // HTTPS via standard server var
    if (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
    ) {
        return 'https://';
    }

    // HTTPS via reverse proxy
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return 'https://';
        }
    }

    return 'http://';
}

/** Check the format of a saved search identifier. */
function gw_is_valid_search_id(mixed $id_srch): bool
{
    return is_string($id_srch) && preg_match('/\A[a-f0-9]{32}\z/', $id_srch) === 1;
}

/**
 * Send a Set-Cookie header with secure defaults (HttpOnly, SameSite=Lax,
 * auto-Secure on HTTPS).
 *
 * Uses the array signature on PHP 7.3+ (so SameSite is honored); falls back
 * to the positional signature on PHP 5.6 / 7.0-7.2, where SameSite cannot be
 * set directly by PHP.
 *
 * @param string    $name     Cookie name
 * @param string    $value    Cookie value (PHP auto URL-encodes)
 * @param int       $expires  Unix timestamp; 0 = session cookie; past = delete
 * @param string    $path     URL path scope
 * @param string    $domain   Domain scope ('' = current host)
 * @param bool|null $secure   true/false to force; null = auto-detect from HTTPS
 * @param bool      $httponly HTTP-only flag (JS cannot read the cookie)
 * @param string    $samesite 'Lax' | 'Strict' | 'None' (PHP 7.3+ only)
 * @return bool TRUE on success, FALSE on failure
 */
function gw_setcookie($name, $value, $expires, $path = '/', $domain = '', $secure = null, $httponly = true, $samesite = 'Lax')
{
    if ($secure === null) {
        $secure = (gw_get_protocol() === 'https://');
    }
    if (PHP_VERSION_ID >= 70300) {
        return setcookie($name, (string)$value, [
            'expires'  => (int)$expires,
            'path'     => (string)$path,
            'domain'   => (string)$domain,
            'secure'   => (bool)$secure,
            'httponly' => (bool)$httponly,
            'samesite' => (string)$samesite,
        ]);
    }
    return setcookie($name, (string)$value, (int)$expires, (string)$path, (string)$domain, (bool)$secure, (bool)$httponly);
}

/**
 * Return system settings as key-value array.
 *
 * If settings are missing and installer exists, redirect to installation.
 * Refuse to start with an incompatible database or during maintenance.
 *
 * @return array
 */
function gw_get_settings()
{
    global $oSqlQ, $oDb, $sys;

    $settings = [];
    // The upgrade gate must see the current database state, not cached settings.
    $settings_rows = [];
    try {
        $settings_rows = $oDb->sqlExec($oSqlQ->getQ('get-settings'));
    } catch (mysqli_sql_exception $error) {
        // A freshly created database has no tables (MySQL error 1146) and a
        // database that has not been provisioned yet is absent (1049). Both
        // mean the application is not installed, so fall through to the setup
        // wizard instead of dying with a fatal database error.
        if (!in_array($error->getCode(), [1049, 1146], true)) {
            throw $error;
        }
        error_log('Glossword: database is not installed (' . $error->getMessage() . ')');
    }

    /* No system settings found, run installer */
    if (empty($settings_rows)) {
        if (file_exists('gw_install/index.php')) {
            /*
             * The installer lock asserts that an installation exists. When the
             * database has no settings at all that assert is stale, for example
             * after a container rebuild keeps gw_temp but recreates the
             * database. Drop the stale lock so the setup wizard can run again.
             */
            $lock_file = __DIR__ . '/../gw_temp/install_lock.txt';
            if (is_file($lock_file)) {
                @unlink($lock_file);
            }

            /*
             * db_config.php normally provides these values already. Only fill
             * in what is missing and derive the base directory from the
             * executing script (SCRIPT_NAME), never from REQUEST_URI: with
             * PATH_INFO routing the latter can be "/index.php/term/1,5.xhtml",
             * which made the "/gw_install/" segment grow on every redirect.
             */
            if (!isset($sys['server_proto'])) {
                $sys['server_proto'] = gw_get_protocol();
            }
            if (!isset($sys['server_host'])) {
                $sys['server_host'] = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
            }
            if (!isset($sys['server_dir'])) {
                $script_dir = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : ''));
                $sys['server_dir'] = ($script_dir === '.' || $script_dir === '/') ? '' : rtrim($script_dir, '/');
            }

            gwtk_header($sys['server_proto'] . $sys['server_host'] . $sys['server_dir'] . '/gw_install/index.php');
            return [];
        }

        print '<p>Software is not installed.</p>';
        print '<p><a href="' . $sys['server_dir'] . '/gw_install/index.php">Run installation script</a></p>';
        exit;
    }

    foreach ($settings_rows as $row) {
        $settings[$row['settings_key']] = $row['settings_val'];
    }

    $release_version = require __DIR__ . '/../version.php';
    $settings['version'] = trim($settings['version'] ?? '');
    $installed_version = $settings['version'];
    $message = match (true) {
        !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $installed_version) =>
            'The installed database version could not be determined.',
        version_compare($installed_version, $release_version, '>') =>
            'Glossword is temporarily unavailable. Restore compatible release files.',
        $installed_version !== $release_version =>
            'Glossword is temporarily unavailable. Run the updater at gw_install/index.php.',
        isset($settings['upgrade_progress']) || !is_file(__DIR__ . '/../gw_temp/install_lock.txt') =>
            'Glossword is in maintenance mode.',
        default => null,
    };
    if ($message !== null) {
        /* Keep version details in the server log, never in the public response. */
        error_log(
            'Glossword: request refused. Installed version: ' . $installed_version
            . '. Files: ' . $release_version . '.'
        );
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        exit($message);
    }

    return $settings;
}

function gw_get_dict_authors($dict_id)
{
    global $oSqlQ, $oDb, $oHtml, $oTpl, $oUrlBuilder, $arDictParam;

    $ar_authors = [];
    if ($arDictParam['is_show_authors']) {
        $arSql = $oDb->sqlRun($oSqlQ->getQ('get-users-by-dict_id', (int)$dict_id), 'dict');
        $ar_authors = [];

        foreach ($arSql as $ar_v) {
            $ar_authors[] = $oHtml->a(
                $oUrlBuilder->build_index_url(
                    GW_A_PROFILE,
                    null,
                    [GW_TARGET => GW_A_VIEW, 'id' => (int)$ar_v['id_user']]
                ),
                strip_tags((string)$ar_v['user_name'])
            );
        }
    }
    return implode(', ', $ar_authors);
}

/**
 * Load custom language data and merge or return it.
 *
 * @param string $f_name
 * @param string $localename
 * @param string $mode
 *
 * @return array|null
 */
function gw_get_stop_words_locales()
{
    global $gw_this, $oL;
    $result = [];
    foreach ($gw_this['vars']['ar_languages'] as $locale_code => $locale_name_origin) {
        $ar_stop_words = $oL->fetchCustomPhrases('stop_words', $locale_code);
        if (!empty($ar_stop_words)) {
            $result[$locale_code] = $locale_name_origin;
        }
    }
    return $result;
}

/**
 * Recursively merge arrays and overwrite existing values by key.
 *
 * Numeric keys are preserved and are not reindexed.
 * If both values are arrays, they are merged recursively.
 * Otherwise, the value from the second array overwrites the first one.
 *
 * @param array $array_1
 * @param array $array_2
 *
 * @return array|bool
 */
function gw_array_merge_clobber($array_1, $array_2)
{
    if (!is_array($array_1) || !is_array($array_2)) {
        return false;
    }

    $result = $array_1;

    foreach ($array_2 as $key => $value) {
        if (isset($result[$key]) && is_array($result[$key]) && is_array($value)) {
            $result[$key] = gw_array_merge_clobber($result[$key], $value);
        } else {
            $result[$key] = $value;
        }
    }

    return $result;
}

/**
 * Escape value for safe HTML output.
 *
 * @param mixed $value
 * @return string
 */
function gw_html_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


/**
 * Reset the interface language to the default one when the selected locale is not available.
 *
 * Updates the `il`, `lang_enc` and `locale_name` request variables in place and
 * removes the saved language cookie, if any.
 *
 * @param array $vars Request variables, usually `$gw_this['vars']`.
 * @param array $ar_languages Available locales, as returned by gwtk::getLanguages().
 * @param string $default_locale Default locale name, for example `en-utf8`.
 * @return void
 */
function gw_fix_interface_locale(array &$vars, array $ar_languages, $default_locale)
{
    if (isset($ar_languages[$vars['locale_name']])) {
        return;
    }
    $vars[GW_LANG_I] = preg_replace('/-([a-z0-9])+$/', '', $default_locale);
    $vars['lang_enc'] = preg_replace('/^.*-/', '', $default_locale);
    $vars['locale_name'] = $vars[GW_LANG_I] . '-' . $vars['lang_enc'];

    gw_clear_saved_interface_locale($vars);
}

/**
 * Remove the saved interface language cookies.
 *
 * @param array $vars Request variables, usually `$gw_this['vars']`.
 * @return void
 */
function gw_clear_saved_interface_locale(array &$vars)
{
    global $sys, $gw_this;

    gw_setcookie('gw_' . GW_LANG_I . $sys['token'], '', $sys['time_now'] - 2, $sys['server_dir']);
    gw_setcookie('gw_is_save_' . GW_LANG_I . $sys['token'], 1, $sys['time_now'] - 2, $sys['server_dir']);
    $gw_this['cookie']['gw_' . GW_LANG_I] = '';
    $gw_this['cookie']['gw_is_save_' . GW_LANG_I] = '';
    $vars['is']['save_' . GW_LANG_I] = 0;
}

/**
 * Apply the interface language saved in the user profile.
 *
 * Uses the saved locale when it is active and saves it for the client. When the
 * saved locale is no longer active, the client is reset to the default language
 * without changing the saved profile value.
 *
 * @param array  $vars           Request variables, usually `$gw_this['vars']`.
 * @param array  $ar_languages   Active locales, locale code => display name.
 * @param mixed  $saved_locale   Locale code saved in the profile.
 * @param string $default_locale Default locale name, for example `en-utf8`.
 * @return void
 */
function gw_sync_profile_interface_locale(array &$vars, array $ar_languages, $saved_locale, $default_locale)
{
    global $sys, $gw_this;

    $saved_locale = trim((string) $saved_locale);
    if ($saved_locale === '') {
        return;
    }

    if (isset($ar_languages[$saved_locale])) {
        $vars[GW_LANG_I] = preg_replace('/-([a-z0-9])+$/', '', $saved_locale);
        $vars['lang_enc'] = preg_replace('/^.*-/', '', $saved_locale);
        $vars['locale_name'] = $saved_locale;
        gw_setcookie('gw_' . GW_LANG_I . $sys['token'], $vars[GW_LANG_I], $sys['time_now'] + $sys['time_sec_y'], $sys['server_dir']);
        gw_setcookie('gw_is_save_' . GW_LANG_I . $sys['token'], 1, $sys['time_now'] + $sys['time_sec_y'], $sys['server_dir']);
        $gw_this['cookie']['gw_' . GW_LANG_I] = $vars[GW_LANG_I];
        $gw_this['cookie']['gw_is_save_' . GW_LANG_I] = 1;
        $vars['is']['save_' . GW_LANG_I] = 1;
        return;
    }

    /* The saved language is no longer active: reset the client to the default language */
    $vars[GW_LANG_I] = preg_replace('/-([a-z0-9])+$/', '', $default_locale);
    $vars['lang_enc'] = preg_replace('/^.*-/', '', $default_locale);
    $vars['locale_name'] = $default_locale;
    gw_clear_saved_interface_locale($vars);
}

/**
 * Read all interface phrases of a locale.
 *
 * A missing translation is taken from the default language, then from English.
 *
 * @param string $locale Locale code, for example `en-utf8`.
 * @return array<string,string> Phrases by key.
 */
function gw_get_phrases(string $locale): array
{
    global $oSqlQ, $oDb, $sys;

    return array_column($oDb->sqlExec($oSqlQ->getQ(
        'get-phrases',
        gw_sql_escape($locale),
        gw_sql_escape($sys['locale_name']),
        'en-utf8'
    )), 'tv_value', 'phrase_key');
}

/**
 * Interface languages that have at least one translation, including inactive ones.
 *
 * @return array Rows of the language registry.
 */
function gw_get_translated_languages(): array
{
    global $oSqlQ, $oDb;

    return $oDb->sqlExec($oSqlQ->getQ('get-translated-languages'));
}

/**
 * Keep only the active interface languages from the language registry.
 *
 * Locales that are missing from the registry or inactive are removed, keeping
 * the input order. The input list is returned unchanged when the registry has
 * no active languages, for example on a database error.
 *
 * @param array $ar_languages Installed locales, locale code => display name.
 * @return array Active locales, locale code => display name.
 */
function gw_filter_active_interface_languages(array $ar_languages): array
{
    global $oSqlQ, $oDb;

    if ($ar_languages === []) {
        return [];
    }

    $sql = $oSqlQ->getQ('get-active-languages');
    if ($sql === '') {
        return $ar_languages;
    }

    $active = [];
    foreach ($oDb->sqlExec($sql) as $language) {
        $locale_code = (string) ($language['locale_code'] ?? '');
        if ($locale_code !== '') {
            $active[$locale_code] = true;
        }
    }
    if ($active === []) {
        return $ar_languages;
    }

    return array_intersect_key($ar_languages, $active);
}

/**
 * Return the directory with page templates stored as files.
 *
 * The directory is set by `$sys['path_tpl_files']` and may be located outside the web root.
 *
 * @return string The directory, or an empty string when PHP cannot read it,
 *                for example because of `open_basedir` or file permissions.
 */
function gw_get_template_files_path()
{
    global $sys;
    static $ar_checked = [];

    $path = rtrim((string) ($sys['path_tpl_files'] ?? ''), '/\\');
    if ($path === '') {
        return '';
    }
    if (!isset($ar_checked[$path])) {
        /* Suppress open_basedir warnings; an unreadable directory means "no template files" */
        $ar_checked[$path] = @is_dir($path) && @is_readable($path);
    }

    return $ar_checked[$path] ? $path : '';
}

/**
 * Return the file of a visual theme page template, if the template is stored as a file.
 *
 * Only page templates (`tpl_*` keys) can be stored as files:
 * `<path_tpl_files>/<id_theme>/<settings_key>.html`.
 *
 * @param string $id_theme Visual theme ID, for example `gw_brand`.
 * @param string $settings_key Template key, for example `tpl_header`.
 * @return string Path to the file, or an empty string when the template has no file.
 */
function gw_get_template_file($id_theme, $settings_key)
{
    $id_theme = (string) $id_theme;
    $settings_key = (string) $settings_key;
    if (!preg_match('/^[a-z0-9_-]+$/i', $id_theme) || !preg_match('/^tpl_[a-z0-9_]+$/i', $settings_key)) {
        return '';
    }
    $path = gw_get_template_files_path();
    if ($path === '') {
        return '';
    }
    $filename = $path . '/' . $id_theme . '/' . $settings_key . '.html';

    return is_file($filename) ? $filename : '';
}

/**
 * Count or remove compiled template files.
 *
 * @param bool $is_clean Remove the files instead of counting them.
 * @return array `files` and `bytes` of the compiled template files, `names` of the removed files.
 */
function gw_get_template_cache_info($is_clean = false)
{
    global $sys;

    $ar = ['files' => 0, 'bytes' => 0, 'names' => []];
    $ar_files = glob($sys['path_cache_tpl'] . '/*/*.php');
    foreach (is_array($ar_files) ? $ar_files : [] as $filename) {
        if ($is_clean) {
            if (@unlink($filename)) {
                $ar['names'][] = $filename;
            }
            continue;
        }
        $ar['files']++;
        $ar['bytes'] += (int) filesize($filename);
    }

    return $ar;
}
