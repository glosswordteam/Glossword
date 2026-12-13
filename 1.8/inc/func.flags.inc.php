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
 * Return default country flag codes for built-in translation languages (group 4).
 *
 * Languages without a single sovereign country (such as Latin, Esperanto,
 * Interlingua, Cherokee, historical languages, or transcriptions) are
 * intentionally omitted so they keep an empty flag_code and render the neutral
 * icon.
 *
 * @return array<int, string> Map of id_abbr => lowercase flag code.
 */
function gw_get_default_lang_flags(): array
{
    return [
        76 => 'in',
        100 => 'za',
        101 => 'sa',
        103 => 'gb',
        104 => 'fi',
        105 => 'fr',
        106 => 'de',
        107 => 'gr',
        108 => 'il',
        111 => 'bg',
        114 => 'cn',
        115 => 'dk',
        116 => 'nl',
        119 => 'hu',
        120 => 'ru',
        121 => 'ro',
        122 => 'es',
        123 => 'se',
        124 => 'vn',
        126 => 'lv',
        129 => 'tr',
        130 => 'no',
        131 => 'br',
        132 => 'es',
        133 => 'it',
        136 => 'no',
        137 => 'cz',
        138 => 'is',
        139 => 'pl',
        165 => 'mn',
        170 => 'jp',
        172 => 'mt',
        173 => 'sk',
        174 => 'hr',
        175 => 'rs',
        176 => 'za',
        180 => 'my',
        181 => 'id',
        182 => 'kr',
        183 => 'ie',
        184 => 'za',
        185 => 'al',
        186 => 'pt',
        187 => 'tw',
        198 => 'am',
        200 => 'af',
        201 => 'ua',
    ];
}

/**
 * Normalize and validate a flag code.
 *
 * Accepts ISO 3166-1 alpha-2 codes (e.g. "ru", "gb") and optional subdivision
 * suffixes (e.g. "gb-wls"). Returns an empty string for empty or invalid input.
 *
 * @param string $flag_code Raw flag code value.
 *
 * @return string Normalized lowercase flag code or empty string.
 */
function gw_normalize_flag_code(string $flag_code): string
{
    $normalized = strtolower(trim($flag_code));
    if ($normalized === '' || !preg_match('/\A[a-z]{2}(?:-[a-z0-9]{2,4})?\z/', $normalized)) {
        return '';
    }

    return $normalized;
}

/**
 * Return the filesystem directory containing SVG flag assets.
 *
 * @return string
 */
function gw_get_flags_dir_path(): string
{
    global $sys;

    $path_img_ph = isset($sys['path_img_ph']) && $sys['path_img_ph'] !== ''
        ? trim((string) $sys['path_img_ph'], '/')
        : 'img';

    return dirname(__DIR__) . '/' . $path_img_ph . '/flags';
}

/**
 * Return the web URL prefix for SVG flag assets.
 *
 * @return string
 */
function gw_get_flags_url_base(): string
{
    global $sys;

    $path_img = isset($sys['path_img']) && $sys['path_img'] !== ''
        ? rtrim((string) $sys['path_img'], '/')
        : 'img';

    return $path_img . '/flags';
}

/**
 * Check whether an SVG asset exists for the given sanitized flag key.
 *
 * @param string $flag_key Sanitized filename stem without extension.
 *
 * @return bool
 */
function gw_flag_asset_exists(string $flag_key): bool
{
    static $exists_cache = [];

    if (!isset($exists_cache[$flag_key])) {
        $exists_cache[$flag_key] = is_file(gw_get_flags_dir_path() . '/' . $flag_key . '.svg');
    }

    return $exists_cache[$flag_key];
}

/**
 * Resolve a flag code to an existing SVG asset stem or "default".
 *
 * Languages without a country (empty flag code) or without a matching SVG file
 * resolve to the neutral "default" globe icon.
 *
 * @param string $flag_code Stored flag code.
 *
 * @return string Existing SVG asset key, or empty string if assets are missing.
 */
function gw_resolve_trns_flag_key(string $flag_code): string
{
    $normalized = gw_normalize_flag_code($flag_code);
    if ($normalized !== '' && gw_flag_asset_exists($normalized)) {
        return $normalized;
    }

    return gw_flag_asset_exists('default') ? 'default' : '';
}

/**
 * Render an HTML image tag for a translation language flag or neutral icon.
 *
 * @param string $flag_code Stored country flag code, or empty for stateless languages.
 * @param string $extra_class Optional extra CSS class names.
 *
 * @return string Rendered HTML <img> element or empty string if asset is missing.
 */
function gw_render_trns_flag(string $flag_code, string $extra_class = ''): string
{
    $flag_key = gw_resolve_trns_flag_key($flag_code);
    if ($flag_key === '') {
        return '';
    }

    $classes = ['trns-flag'];
    if ($flag_key === 'default') {
        $classes[] = 'trns-flag-neutral';
    }
    if ($extra_class !== '') {
        $classes[] = trim($extra_class);
    }

    $src = htmlspecialchars(
        gw_get_flags_url_base() . '/' . $flag_key . '.svg',
        ENT_QUOTES,
        'UTF-8'
    );
    $class_attr = htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8');

    return '<img class="' . $class_attr . '" src="' . $src
        . '" alt="" width="18" height="12" decoding="async" loading="lazy" />';
}

/**
 * Return select options for assigning a flag code in the admin panel.
 *
 * Includes the empty "no country" option, built-in country flags sorted by
 * label, and any custom SVG files added to img/flags/.
 *
 * @param string $none_label Localized label for the empty (no country) option.
 * @param string $current_code Currently saved flag code to preserve if custom.
 *
 * @return array<string, string>
 */
function gw_get_flag_options(string $none_label = '—', string $current_code = ''): array
{
    $country_names = [
        'af' => 'Afghanistan',
        'al' => 'Albania',
        'ar' => 'Argentina',
        'am' => 'Armenia',
        'au' => 'Australia',
        'at' => 'Austria',
        'az' => 'Azerbaijan',
        'bd' => 'Bangladesh',
        'by' => 'Belarus',
        'be' => 'Belgium',
        'ba' => 'Bosnia and Herzegovina',
        'bw' => 'Botswana',
        'br' => 'Brazil',
        'bg' => 'Bulgaria',
        'ca' => 'Canada',
        'cl' => 'Chile',
        'cn' => 'China',
        'co' => 'Colombia',
        'hr' => 'Croatia',
        'cu' => 'Cuba',
        'cy' => 'Cyprus',
        'cz' => 'Czechia',
        'dk' => 'Denmark',
        'eg' => 'Egypt',
        'ee' => 'Estonia',
        'et' => 'Ethiopia',
        'fi' => 'Finland',
        'fr' => 'France',
        'ge' => 'Georgia',
        'de' => 'Germany',
        'gr' => 'Greece',
        'hu' => 'Hungary',
        'is' => 'Iceland',
        'in' => 'India',
        'id' => 'Indonesia',
        'ir' => 'Iran',
        'ie' => 'Ireland',
        'il' => 'Israel',
        'it' => 'Italy',
        'jp' => 'Japan',
        'kz' => 'Kazakhstan',
        'ke' => 'Kenya',
        'kr' => 'Korea (South)',
        'kg' => 'Kyrgyzstan',
        'lv' => 'Latvia',
        'lt' => 'Lithuania',
        'lu' => 'Luxembourg',
        'my' => 'Malaysia',
        'mt' => 'Malta',
        'mx' => 'Mexico',
        'md' => 'Moldova',
        'mn' => 'Mongolia',
        'ma' => 'Morocco',
        'nl' => 'Netherlands',
        'nz' => 'New Zealand',
        'ng' => 'Nigeria',
        'mk' => 'North Macedonia',
        'no' => 'Norway',
        'pk' => 'Pakistan',
        'pe' => 'Peru',
        'ph' => 'Philippines',
        'pl' => 'Poland',
        'pt' => 'Portugal',
        'ro' => 'Romania',
        'ru' => 'Russia',
        'sa' => 'Saudi Arabia',
        'rs' => 'Serbia',
        'sg' => 'Singapore',
        'sk' => 'Slovakia',
        'si' => 'Slovenia',
        'za' => 'South Africa',
        'es' => 'Spain',
        'se' => 'Sweden',
        'ch' => 'Switzerland',
        'tw' => 'Taiwan',
        'tj' => 'Tajikistan',
        'tz' => 'Tanzania',
        'th' => 'Thailand',
        'tr' => 'Turkey',
        'tm' => 'Turkmenistan',
        'ua' => 'Ukraine',
        'ae' => 'United Arab Emirates',
        'gb' => 'United Kingdom',
        'us' => 'United States',
        'uz' => 'Uzbekistan',
        'vn' => 'Vietnam',
    ];

    $available = [];
    $svg_files = glob(gw_get_flags_dir_path() . '/*.svg') ?: [];
    foreach ($svg_files as $svg_file) {
        $stem = gw_normalize_flag_code(basename($svg_file, '.svg'));
        if ($stem === '' || $stem === 'default') {
            continue;
        }
        $name = $country_names[$stem] ?? strtoupper($stem);
        $available[$stem] = $name . ' (' . strtoupper($stem) . ')';
    }

    $normalized_current = gw_normalize_flag_code($current_code);
    if ($normalized_current !== '' && !isset($available[$normalized_current])) {
        $name = $country_names[$normalized_current] ?? strtoupper($normalized_current);
        $available[$normalized_current] = $name . ' (' . strtoupper($normalized_current) . ')';
    }

    asort($available, SORT_NATURAL | SORT_FLAG_CASE);

    return ['' => $none_label] + $available;
}
