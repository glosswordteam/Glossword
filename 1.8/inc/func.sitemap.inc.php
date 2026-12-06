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
 * XML sitemap in the sitemaps.org format, served by `sitemap.php`.
 *
 * - `sitemap.php` — sitemap index;
 * - `sitemap.php?a=pages` — the home page, custom pages and dictionary index pages;
 * - `sitemap.php?a=terms&d=<id_dict>&p=<n>` — published terms of a dictionary, `sitemap_max_urls` per file.
 */

/** Terms read from the database at once while a sitemap is written */
const GW_SITEMAP_CHUNK = 5000;

/**
 * Return a website page URL as it is used on the website.
 *
 * @param string $query URL parameters, for example `a=index&d=1`; empty for the home page.
 * @return string Absolute URL, not escaped.
 */
function gw_sitemap_page_url($query = '')
{
    global $sys, $oHtml;

    $url = $oHtml->url_normalize($sys['page_index'] . ($query === '' ? '' : '?' . $query));
    $url = str_replace('&amp;', '&', $url);
    if (!preg_match('#^https?://#i', $url)) {
        $url = $sys['server_proto'] . $sys['server_host'] . $url;
    }

    return $url;
}

/**
 * Return the URL of the sitemap or of one of its files.
 *
 * @param array $params URL parameters, for example `['a' => 'terms', 'd' => 1, 'p' => 2]`.
 * @return string Absolute URL, not escaped.
 */
function gw_sitemap_url(array $params = [])
{
    global $sys;

    $url = $sys['server_proto'] . $sys['server_host'] . $sys['server_dir'] . '/sitemap.php';

    return empty($params) ? $url : $url . '?' . http_build_query($params);
}

/**
 * Return one `<url>` or `<sitemap>` element.
 *
 * @param string $tag `url` or `sitemap`.
 * @param string $loc Absolute URL.
 * @param int $lastmod Modification time, Unix timestamp; 0 to omit `<lastmod>`.
 * @return string
 */
function gw_sitemap_entry($tag, $loc, $lastmod = 0)
{
    $str = '<' . $tag . '><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
    if ($lastmod > 0) {
        $str .= '<lastmod>' . gmdate(DATE_W3C, (int) $lastmod) . '</lastmod>';
    }

    return $str . '</' . $tag . ">\n";
}

/**
 * Return published dictionaries with the information about their published terms.
 *
 * @return array Dictionaries by ID. Added keys: `uri`, `int_terms_sitemap` (published terms),
 *               `int_parts` (number of term sitemaps), `lastmod` (latest change of the dictionary or its terms).
 */
function gw_sitemap_get_dicts()
{
    global $oDb, $oSqlQ, $sys;

    $max_urls = max(1, (int) $sys['sitemap_max_urls']);
    $ar_dicts = [];
    foreach (getDictArray() as $id_dict => $ar_dict) {
        $ar_dict = gw_apply_uri_for_dict_param($ar_dict, $id_dict);
        $arSql = $oDb->sqlExec($oSqlQ->getQ('get-sitemap-terms-info', $ar_dict['tablename'], $sys['time_now_db']));
        $ar_info = isset($arSql[0]) ? $arSql[0] : ['int_terms' => 0, 'date_modified' => 0, 'date_created' => 0];
        $ar_dict['int_terms_sitemap'] = (int) $ar_info['int_terms'];
        $ar_dict['int_parts'] = (int) ceil($ar_dict['int_terms_sitemap'] / $max_urls);
        /* A term with a past publication date appears without changing its modification date */
        $ar_dict['lastmod'] = max((int) $ar_dict['date_modified'], (int) $ar_dict['date_created'], (int) $ar_info['date_modified'], (int) $ar_info['date_created']);
        $ar_dicts[$id_dict] = $ar_dict;
    }

    return $ar_dicts;
}

/**
 * Return active custom pages with the page ID used in URLs.
 *
 * Pages that redirect to another URL from their PHP code are skipped.
 *
 * @return array Pages by ID: `id` (URL value), `date_modified`.
 */
function gw_sitemap_get_pages()
{
    global $oDb, $oSqlQ, $sys;

    /* A page has a title per language; links use the title in the default language */
    $ar_pages = [];
    foreach ($oDb->sqlExec($oSqlQ->getQ('get-sitemap-pages')) as $arV) {
        /* A page whose PHP code redirects (such as Login) has no content of its own */
        if (stripos($arV['page_php_1'], 'gwtk_header(') !== false) {
            continue;
        }
        if (!isset($ar_pages[$arV['id_page']]) || ($arV['id_lang'] == $sys['locale_name'])) {
            $ar_pages[$arV['id_page']] = $arV;
        }
    }
    foreach ($ar_pages as $id_page => $arV) {
        switch ($sys['pages_link_mode']) {
            case GW_PAGE_LINK_NAME:
                $id_url = $arV['page_title'];
                break;
            case GW_PAGE_LINK_URI:
                $id_url = $arV['page_uri'];
                break;
            default:
                $id_url = '';
                break;
        }
        /* Pages without a title or URI are opened by ID */
        $ar_pages[$id_page] = [
            'id'            => ($id_url === '') ? $id_page : urlencode($id_url),
            'date_modified' => (int) $arV['date_modified'],
        ];
    }

    return $ar_pages;
}

/**
 * Return the latest change of the pages listed in the pages sitemap.
 *
 * @param array $ar_dicts Result of gw_sitemap_get_dicts().
 * @param array $ar_pages Result of gw_sitemap_get_pages().
 * @return int Unix timestamp.
 */
function gw_sitemap_get_pages_lastmod(array $ar_dicts, array $ar_pages)
{
    $lastmod = 0;
    foreach ($ar_dicts as $ar_dict) {
        $lastmod = max($lastmod, $ar_dict['lastmod']);
    }
    foreach ($ar_pages as $ar_page) {
        $lastmod = max($lastmod, $ar_page['date_modified']);
    }

    return $lastmod;
}

/**
 * Send the response headers. Answers `304 Not Modified` when the client has the current version.
 *
 * @param int $lastmod Latest change of the listed pages, Unix timestamp.
 * @return bool False when `304 Not Modified` was sent and no content must follow.
 */
function gw_sitemap_send_headers($lastmod)
{
    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    if ($lastmod <= 0) {
        return true;
    }
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastmod) . ' GMT');
    $if_modified_since = isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) : false;
    if (($if_modified_since !== false) && ($if_modified_since >= $lastmod)) {
        http_response_code(304);
        return false;
    }

    return true;
}

/**
 * Print the sitemap index.
 *
 * @param array $ar_dicts Result of gw_sitemap_get_dicts().
 * @param int $pages_lastmod Latest change of the pages sitemap.
 * @return void
 */
function gw_sitemap_print_index(array $ar_dicts, $pages_lastmod)
{
    print '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    print '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    print gw_sitemap_entry('sitemap', gw_sitemap_url([GW_ACTION => 'pages']), $pages_lastmod);
    foreach ($ar_dicts as $id_dict => $ar_dict) {
        for ($part = 1; $part <= $ar_dict['int_parts']; $part++) {
            print gw_sitemap_entry('sitemap', gw_sitemap_url([GW_ACTION => 'terms', GW_ID_DICT => $id_dict, 'p' => $part]), $ar_dict['lastmod']);
        }
    }
    print '</sitemapindex>' . "\n";
}

/**
 * Print the sitemap with the home page, custom pages and dictionary index pages.
 *
 * @param array $ar_dicts Result of gw_sitemap_get_dicts().
 * @param array $ar_pages Result of gw_sitemap_get_pages().
 * @param int $pages_lastmod Latest change of the listed pages.
 * @return void
 */
function gw_sitemap_print_pages(array $ar_dicts, array $ar_pages, $pages_lastmod)
{
    print '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    print '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    print gw_sitemap_entry('url', gw_sitemap_page_url(), $pages_lastmod);
    foreach ($ar_pages as $ar_page) {
        print gw_sitemap_entry('url', gw_sitemap_page_url(GW_ACTION . '=' . GW_A_CUSTOMPAGE . '&id=' . $ar_page['id']), $ar_page['date_modified']);
    }
    foreach ($ar_dicts as $ar_dict) {
        print gw_sitemap_entry('url', gw_sitemap_page_url(GW_ACTION . '=index&' . GW_ID_DICT . '=' . $ar_dict['uri']), $ar_dict['lastmod']);
    }
    print '</urlset>' . "\n";
}

/**
 * Print one sitemap with the published terms of a dictionary.
 *
 * @param array $ar_dict Dictionary from gw_sitemap_get_dicts().
 * @param int $part Sitemap number, starting from 1.
 * @return void
 */
function gw_sitemap_print_terms(array $ar_dict, $part)
{
    global $oDb, $oSqlQ, $sys;

    $max_urls = max(1, (int) $sys['sitemap_max_urls']);
    $offset = ($part - 1) * $max_urls;
    $limit = min($max_urls, $ar_dict['int_terms_sitemap'] - $offset);

    print '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    print '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    /* Read the terms in chunks to keep memory usage low */
    for ($done = 0; $done < $limit; $done += GW_SITEMAP_CHUNK) {
        $arSql = $oDb->sqlExec($oSqlQ->getQ(
            'get-sitemap-terms',
            $ar_dict['tablename'],
            $sys['time_now_db'],
            $offset + $done,
            min(GW_SITEMAP_CHUNK, $limit - $done)
        ));
        if (empty($arSql)) {
            break;
        }
        $str = '';
        foreach ($arSql as $arV) {
            $ar_term = gw_apply_uri_for_term_param($arV, $arV['id']);
            /* Terms without a URI are opened by ID */
            $id_url = ($ar_term['uri'] === '') ? $arV['id'] : $ar_term['uri'];
            $str .= gw_sitemap_entry(
                'url',
                gw_sitemap_page_url(GW_ACTION . '=' . GW_T_TERM . '&' . GW_ID_DICT . '=' . $ar_dict['uri'] . '&' . GW_TARGET . '=' . $id_url),
                $arV['date_modified']
            );
        }
        print $str;
        unset($arSql, $str);
    }
    print '</urlset>' . "\n";
}
