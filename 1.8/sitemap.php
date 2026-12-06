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
/* ------------------------------------------------------- */
/**
 *  XML sitemap: sitemap.php, sitemap.php?a=pages, sitemap.php?a=terms&d=1&p=1
 */
/* ------------------------------------------------------- */
define('IN_GW', true);
define('THIS_SCRIPT', 'sitemap.php');
define('GW_IS_BROWSE_WEB', 1);
define('GW_IS_BROWSE_ADMIN', 0);

/**
 * Stop with `404 Not Found`.
 *
 * @return never
 */
function gw_sitemap_not_found()
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    print 'Not Found';
    exit;
}

/* Not installed */
if (!is_file('gw_temp/install_lock.txt') || !is_file('db_config.php')) {
    gw_sitemap_not_found();
}
/* ------------------------------------------------------- */
/* Load configuration */
$sys['is_prepend'] = 1;
include_once('db_config.php');
include_once($sys['path_include_local'] . '/config.inc.php');
include_once($sys['path_include'] . '/func.sitemap.inc.php');
/* Database -> Query storage */
$oSqlQ = new $sys['class_queries'];
$oSqlQ->set_suffix('-' . $sys['db_type'] . '410');
/* Append system settings */
$sys = array_merge($sys, gw_get_settings());
/* Time, the same as on the website */
$sys['time_now'] = isset($_SERVER['REQUEST_TIME']) ? $_SERVER['REQUEST_TIME'] : time();
$sys['time_now_gmt_unix'] = $sys['time_now'] - date('Z');
$sys['time_now_db'] = ($sys['time_now_gmt_unix'] - date("s", $sys['time_now_gmt_unix']));

if (!$sys['is_sitemap']) {
    gw_sitemap_not_found();
}
/* URLs exactly as on the website */
$oHtml = new gw_html;
gw_set_html_url_rules($oHtml);

/* Request: a = pages|terms, d = dictionary ID, p = sitemap number */
$gw_this['vars'] = $oGlobals->register([GW_ACTION, GW_ID_DICT, 'p']);
$action = (string) $gw_this['vars'][GW_ACTION];
$id_dict = preg_match('/^[1-9][0-9]{0,9}$/', (string) $gw_this['vars'][GW_ID_DICT]) ? (int) $gw_this['vars'][GW_ID_DICT] : 0;
$part = preg_match('/^[1-9][0-9]{0,9}$/', (string) $gw_this['vars']['p']) ? (int) $gw_this['vars']['p'] : 0;

$ar_dicts = gw_sitemap_get_dicts();
switch ($action) {
    case '':
        $pages_lastmod = gw_sitemap_get_pages_lastmod($ar_dicts, gw_sitemap_get_pages());
        if (gw_sitemap_send_headers($pages_lastmod)) {
            gw_sitemap_print_index($ar_dicts, $pages_lastmod);
        }
        break;
    case 'pages':
        $ar_pages = gw_sitemap_get_pages();
        $pages_lastmod = gw_sitemap_get_pages_lastmod($ar_dicts, $ar_pages);
        if (gw_sitemap_send_headers($pages_lastmod)) {
            gw_sitemap_print_pages($ar_dicts, $ar_pages, $pages_lastmod);
        }
        break;
    case 'terms':
        if (!isset($ar_dicts[$id_dict]) || ($part < 1) || ($part > $ar_dicts[$id_dict]['int_parts'])) {
            gw_sitemap_not_found();
        }
        if (gw_sitemap_send_headers($ar_dicts[$id_dict]['lastmod'])) {
            gw_sitemap_print_terms($ar_dicts[$id_dict], $part);
        }
        break;
    default:
        gw_sitemap_not_found();
}
