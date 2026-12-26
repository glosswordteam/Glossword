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
 *  Functions for administrative interface.
 */

/**
 * Build dictionary selector item HTML.
 *
 * @param array $ar_dict_param Dictionary parameters.
 * @param array $ar_url_params Additional URL parameters for the dictionary link.
 * @return string
 */
function gw_dict_browse_for_select(array $ar_dict_param, array $ar_url_params = [])
{
    global $gw_this, $oFunc, $oHtml, $oL, $oUrlBuilder;

    $dict_id = isset($ar_dict_param['id']) ? (int)$ar_dict_param['id'] : 0;
    $dict_title = isset($ar_dict_param['title']) ? (string)$ar_dict_param['title'] : '';
    $terms_amount = isset($ar_dict_param['int_terms']) ? (int)$ar_dict_param['int_terms'] : 0;

    return '<div class="xw">'
        . $oHtml->a(
            $oUrlBuilder->build_admin_url(
                $gw_this['vars'][GW_ACTION],
                $gw_this['vars'][GW_TARGET],
                ['id' => $dict_id] + $ar_url_params
            ),
            $dict_title
        )
        . '</div>'
        . $oL->m(1364) . ': <strong>' . $dict_id . '</strong> &#8226; '
        . $oL->m('termsamount') . ': <strong>'
        . $oFunc->number_format($terms_amount, 0, $oL->languagelist(LOCALE_LANG_RULES))
        . '</strong>';
}

/**
 * Recounts the number of dictionaries in each topic.
 */
function gw_topic_recount()
{
    global $sys;
    include_once( $sys['path_include'] . '/class.topics_recounter.php' );
	$o = new gw_topics_recounter();
	$o->recount();
}

/* */
function gw_after_redirect_url($action, $id_term = 0)
{
    global $arTermParam, $arDictParam, $oSess, $oHtml, $oDb, $oL, $sys;
    $str_url = '';
    switch ($action) {
        case GW_AFTER_DICT_UPDATE:
            /* Redirect to "Editing dictionary settings" page */
            $str_url = GW_ACTION . '=' . GW_A_EDIT . '&' . GW_TARGET . '=' . GW_T_DICTS . '&id=' . $arDictParam['id'] . '&tid=' . $arDictParam['id'];
            break;
        case GW_AFTER_SRCH_BACK:
            /* Search again */
            if ($oSess->user_get('q')) {
                $str_url = GW_ACTION . '=' . GW_A_SEARCH .
                    '&q=' . $oSess->user_get('q') .
                    '&srch[in]=' . $oSess->user_get('in') .
                    '&srch[adv]=' . $oSess->user_get('srch_adv') .
                    '&srch[by]=' . $oSess->user_get('srch_by') .
                    '&d=' . $arDictParam['id'];
            }
            break;
        case GW_AFTER_TERM_ADD:
            /* Redirect to "Add a term" */
            $str_url = GW_ACTION . '=' . GW_A_ADD . '&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $arDictParam['id'];
            break;
        case GW_AFTER_TERM_GW_A_IMPORT:
            /* Import terms page */
            $str_url = GW_ACTION . '=' . GW_A_IMPORT . '&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $arDictParam['id'];
            break;
    }
    /* Add link to a term */
    if ($id_term && $arDictParam['id']) {
        /* on SEF enabled */
        switch ($sys['pages_link_mode']) {
            case GW_PAGE_LINK_NAME:
                $arTermParam['uri'] = urlencode(gw_fix_input_to_db($arTermParam['term']));
                break;
            case GW_PAGE_LINK_URI:
                $arTermParam['uri'] = urlencode($arTermParam['term_uri']);
                break;
            default:
                $arTermParam['uri'] = $id_term;
                break;
        }
        $str_url .= '&note_afterpost=' .
            urlencode(strip_tags($arTermParam['term']) . ': <a href="' . $oHtml->url_normalize($sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&d=' . $arDictParam['id'] . '&' . GW_TARGET . '=' . GW_T_TERMS . '&tid=' . $id_term) . '">' . $oL->m('3_edit') . '</a>');
        if ($arDictParam['is_active'] == 1) {
            $str_url .= '  - ' . urlencode('<a class="ext" href="' . $oHtml->url_normalize($sys['page_index'] . '?' . GW_ACTION . '=' . GW_T_TERM . '&d=' . $arDictParam['uri'] . '&' . GW_TARGET . '=' . $arTermParam['uri']) . '" onclick="window.open(this.href);return false">' . $oL->m('1283') . '</a>');
        }
    }
#	prn_r( $str_url );
#	exit;
    return $str_url;
}


/**
 * Return validated dictionary table name.
 *
 * @return string
 */
function gw_sys_dict_get_table_name()
{
    global $arDictParam;

    $table_name = isset($arDictParam['tablename']) ? (string)$arDictParam['tablename'] : '';
    if ($table_name === '') {
        return '';
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table_name)) {
        return '';
    }

    return $table_name;
}

/**
 * Read dictionary counters in a single query.
 *
 * Returns:
 * - int_terms: published terms count
 * - int_terms_total: total terms count except deleted
 * - int_bytes: total bytes
 *
 * @param bool $is_reset Reset static cache for the current dictionary.
 * @return array
 */
function gw_sys_dict_get_stats($is_reset = false)
{
    global $arDictParam, $oDb, $sys;

    static $cache = [];

    $table_name = gw_sys_dict_get_table_name();
    if ($table_name === '') {
        return [
            'int_terms'       => 0,
            'int_terms_total' => 0,
            'int_bytes'       => 0,
        ];
    }

    $dict_id = isset($arDictParam['id']) ? (int)$arDictParam['id'] : 0;
    $time_now_gmt_unix = isset($sys['time_now_gmt_unix']) ? (int)$sys['time_now_gmt_unix'] : 0;

    $cache_key = $dict_id . ':' . $table_name . ':' . $time_now_gmt_unix;

    if ($is_reset) {
        unset($cache[$cache_key]);
    }

    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $sql = 'SELECT
                SUM(CASE WHEN id_status = 1 AND date_created <= ' . $time_now_gmt_unix . ' THEN 1 ELSE 0 END) AS int_terms,
                SUM(CASE WHEN id_status != 3 AND date_created <= ' . $time_now_gmt_unix . ' THEN 1 ELSE 0 END) AS int_terms_total,
                COALESCE(SUM(int_bytes), 0) AS int_bytes
            FROM `' . $table_name . '`';

    $ar_sql = $oDb->sqlExec($sql);
    $ar_row = isset($ar_sql[0]) ? $ar_sql[0] : [];

    $cache[$cache_key] = [
        'int_terms'       => isset($ar_row['int_terms']) ? (int)$ar_row['int_terms'] : 0,
        'int_terms_total' => isset($ar_row['int_terms_total']) ? (int)$ar_row['int_terms_total'] : 0,
        'int_bytes'       => isset($ar_row['int_bytes']) ? (int)$ar_row['int_bytes'] : 0,
    ];

    return $cache[$cache_key];
}

/**
 * Count the number of published terms.
 *
 * @return int
 */
function gw_sys_dict_count_terms()
{
    $ar_stats = gw_sys_dict_get_stats();

    return $ar_stats['int_terms'];
}

/**
 * Count the total number of terms except deleted ones.
 *
 * @return int
 */
function gw_sys_dict_count_terms_total()
{
    $ar_stats = gw_sys_dict_get_stats();

    return $ar_stats['int_terms_total'];
}

/**
 * Count total bytes for all terms.
 *
 * @return int
 */
function gw_sys_dict_count_bytes()
{
    $ar_stats = gw_sys_dict_get_stats();

    return $ar_stats['int_bytes'];
}

/**
 * Update cached dictionary counters.
 *
 * @return void
 */
function gw_sys_dict_update()
{
    global $arDictParam, $oDb;

    $dict_id = isset($arDictParam['id']) ? (int)$arDictParam['id'] : 0;
    if ($dict_id <= 0) {
        return;
    }

    $q_dict = gw_sys_dict_get_stats();

    $arDictParam['int_terms'] = $q_dict['int_terms'];
    $arDictParam['int_terms_total'] = $q_dict['int_terms_total'];
    $arDictParam['int_bytes'] = $q_dict['int_bytes'];

    $sql = gw_sql_update(
        $q_dict,
        gw_get_tbl_name('dict'),
        '`id` = ' . $dict_id
    );

    $oDb->sqlExec($sql);
}

/**
 * Reset cached dictionary counters.
 *
 * @return void
 */
function gw_sys_dict_reset_stats_cache()
{
    gw_sys_dict_get_stats(true);
}

/**
 * Check and optimize a dictionary table.
 *
 * @param string $table Table name.
 * @return void
 */
function gw_sys_dict_check($table)
{
    global $oDb;

    $table = (string)$table;
    if ($table === '') {
        return;
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return;
    }

    $table = '`' . str_replace('`', '``', $table) . '`';

    $oDb->sqlExec('CHECK TABLE ' . $table);
    $oDb->sqlExec('OPTIMIZE TABLE ' . $table);
}


/**
 * Builds an automatically generated navigation toolbar,
 * depends on currect action.
 *
 * @param   string  $a currect target
 * @param   string  $t currect action
 * @return  string  complete HTML-code
 * @globals  object  $oL Translation kit phrases
 */
function gw_admin_menu($a, $t)
{
	global $arDictParam, $sys, $gw_this, $ar_theme, $arPageNumbers;
	global $oL, $oSess, $oHtml, $oDb, $oSqlQ, $oUrlBuilder;

    $arMenu = gw_admin_get_menu_items();

	$gw_this['ar_actions_list'] = [];
	/* Javascript collapsible objects */
	$ar_js_ids = [];
	/* Add search form */
	if ($oSess->is('is-terms') || $oSess->is('is-terms-own'))
	{
		$ar_js_ids[] = 'search';
	}
	$int_menu_el = 1;
	/* */
	$str = '<table id="admmenu" class="admmenu" cellspacing="0" cellpadding="1" border="0" width="100%">';
	$str .= '<tbody>';

    foreach ($arMenu as $id_component => $arV)
	{
		/* for each component */
		/* background color */
		$int_menu_el % 2 ? ($bgcolor = $ar_theme['color_2']) : ($bgcolor = $ar_theme['color_1']);

		$ar_js_ids[$int_menu_el] = str_replace('_', '-', $id_component);

        // Context action list
		$gw_this['ar_actions_list'][$id_component] = [];

		$str .= PHP_EOL.'<tr>';
		$str .= '<td onclick="return toggle_collapse(\''.$ar_js_ids[$int_menu_el].'\')" class="admcomponents" style="text-align:' . $sys['css_align_left'] . '">';
		$str .= '<img id="ci-'.$ar_js_ids[$int_menu_el].'" src="'.$sys['path_img'].'/collapse_on.png" alt="" width="9" height="21" />';
		$str .= $oL->m($arV[0]['cname']);
		$str .= '</td>';
		$str .= '</tr><tr><td id="co-'.$ar_js_ids[$int_menu_el].'" class="actions-primary" style="text-align:' . $sys['css_align_left'] . '">';

		/* for each component action */
        foreach ($arV as $k2 => $arV2) {
            /* Include links to actions for a primary menu */
            if ($arV2['is_in_menu'] == 1) {
                // Build link with an action name `aname`
                $hrefInMenu = $oUrlBuilder->build_admin_url($arV2['aname_sys'], $id_component);
                $str .= ' ' . $oHtml->a(
                        $hrefInMenu,
                        '<span>' . $arV2['icon'] . '</span>&#160;' . $oL->m($arV2['aname']),
                        $oL->m($arV2['aname'])
                    );
            }
            /* Include links to actions for a secondary menu */
            /* Do not include links to actions with is_in_menu = 0 */
            if ((int)$arV2['is_in_menu'] !== 0) {
                $link_params = [];

                if ((int)$gw_this['vars']['tid'] > 0 && ($gw_this['vars'][GW_TARGET] == $id_component)) {
                    $link_params[GW_TARGET_ID] = (int)$gw_this['vars'][GW_TARGET_ID];
                }

                $gw_this['ar_actions_list'][$id_component][$arV2['aname_sys']] = $oHtml->a(
                    $oUrlBuilder->build_admin_url(
                        $arV2['aname_sys'],
                        $arV2['id_component_name'],
                        $link_params
                    ),
                    $oL->m($arV2['aname']),
                    $oL->m($arV2['cname']) . ': ' . $oL->m($arV2['aname'])
                );
            }
        }
        $str .= '</td></tr>';
        $int_menu_el++;
    }
	$str .= '</tbody></table>';
	
	/* Restore path to localizaion files */
	$oL->setHomeDir($sys['path_locale']);
	/* Javascript */
	$str .= '<script type="text/javascript">/*<![CDATA[*/';
	$str .= 'var path_img = "'.$sys['path_img'].'/";';
	$str .= 'var ar_coll_obj = new Array(\''.implode('\',\'', $ar_js_ids).'\');';
	$str .= 'uncollapse_all(true);';
	$str .= '/*]]>*/</script>';
	return $str;
}

/**
 * Outputs all database queries in readable format
 *
 * @param array $arQuery
 * @return string debug information
 * @access private
 * @see htmlspecialchars2()
 */
function htmlspecialchars3($arQuery) {
    $arQuery = array_map('gw_htmlspecialchars_ltgt', $arQuery);
    $arQuery = array_map('gw_highlight_sql', $arQuery);

    return '<ul class="gwsql"><li>' . implode(';</li><li>', $arQuery) . ';</li></ul>';
}

/**
 * Post query to database
 *
 * An AJAX request gets a JSON answer and does not redirect.
 *
 * @param    array  $arQuery   all database queries
 * @param    string $url       redirect to path if success
 * @param    bool   $debug     if true, display query and errors
 * @return   string html-code for redirect or an error
 * @access   public
 */
function postQuery($arQuery, $url = '', $isDebug = 0, $isPause = 1, $lock = '')
{
    global $oDb, $oSqlQ, $sys, $gw_this, $oSess, $oHtml;

    $isPostError = true;
    $strContinue = isset($GLOBALS['oL']) ? $GLOBALS['oL']->m('2_continue') : 'Continue';
    $urlTo = ($url == '') ? $sys['page_admin'] : $url;

    /* Resolve bare query strings against the admin script, not the current path */
    if ($urlTo !== ''
        && strpos($urlTo, '?') === false
        && !preg_match('~^(?:https?:)?//|^/~', $urlTo)
        && preg_match('~^&?[A-Za-z0-9_\[\]%.-]+=~', $urlTo)) {
        $urlTo = $sys['page_admin'] . '?' . ltrim($urlTo, '&');
    }

    if ($isDebug) {
        return htmlspecialchars3($arQuery) . '<p>' . $oHtml->a($urlTo, $strContinue) . ' <span id="countdown"></span></p>';
    }

    ## ----------------------------------------------------
    ## Insert into database
    if (!empty($arQuery)) {
        foreach ($arQuery as $query) {
            $isSelect = (stripos(ltrim($query), 'SELECT') === 0);

            if ($oDb->sqlExec($query)) {
                $isPostError = false;
                continue;
            }

            if ($isSelect) {
                continue;
            }
            if (!empty($sys['is_ajax'])) {
                gw_admin_finish_request($urlTo, 'error', GW_DEBUG ? ('DB ERROR: ' . $query) : '');
            }

            return '<span class="xt red">DB ERROR:</span>' . htmlspecialchars3($arQuery);
        }
    } else {
        $isPostError = false;
    }
    ##
    ## ----------------------------------------------------

    // Return status messages or redirect ofter post
    if ($isPostError) {
        if (!empty($sys['is_ajax'])) {
            gw_admin_finish_request($urlTo, 'error', GW_DEBUG ? 'DB ERROR' : '');
        }
        return '<span class="xt red">DB ERROR:</span>' . $countQuery . htmlspecialchars3($arQuery);
    }

    /* Try to update dictionary settings */
    global $arDictParam, $arPost;
    if (isset($arDictParam) && !empty($arPost)) {
        gw_sys_dict_update();
    }

    /* 12 June 2008 */
    /* Recount the number of dictionaries in each topic */
    if (
        $gw_this['vars'][GW_TARGET] == GW_T_TOPICS
        || $gw_this['vars'][GW_TARGET] == GW_T_DICTS
    ) {
        gw_topic_recount();
    }

    /* */
    if (!empty($sys['is_ajax'])) {
        $oSess->user_close();
        gw_admin_finish_request($urlTo, gw_admin_url_notice($urlTo, true) === '' ? 'ok' : 'error');
    }
    if ($isPause) {
        global $strR;
        $strR .= '<div class="center"><p class="actions-third xw">'
            . $oHtml->a($urlTo, $strContinue . ' <span id="countdown"></span>')
            . ' </p></div>';
        return;
    }

    $oSess->user_close();
    gw_admin_finish_request($urlTo);

    return true;
}


/**
 * Join posted variables with content structure
 *
 * @param    array   $arParsed   fields content structure
 * @param    array   $arPre      additional actions
 * @return   array   new $arParsed;
 * @see ParseFieldDbToInput()
 */
function gw_ParsePre($arParsed, $arPre)
{
    global $arDictParam, $gw_this;

    $arControl =& $gw_this['vars']['arControl'];
    if (!is_array($arParsed) || empty($arPre)) {
        return $arParsed;
    }
    // go for $arPre
    //
    // update some arrays and tags...
    //
    //
    if (isset($arPre['trsp'][0][0]['value'])) {
        $tmp['arTrsp'] = explode(CRLF, trim($arPre['trsp'][0]['value']));
        if (is_array($tmp['arTrsp'])) {
            foreach ($tmp['arTrsp'] as $k => $v) {
                $arPre['trsp'][0][$k]['value'] = $v;
            }
        }
    }
    // for each target [ abbr | trns | defn | syn | .. ]
    foreach ($arPre as $target_name => $arTarget) {
        // replace structures
        $arParsed[$target_name] = $arTarget;
    }
    // for each target [ abbr | trns | defn | syn | .. ]
    foreach ($arPre as $target_name => $arTarget) {
        // is there any direct instructions for this tag?
        if (isset($arControl[$target_name])) // defn | abbr | trns
        {
            // Get ID from current tag followed by direct instructions
            foreach ($arControl[$target_name] as $action => $arId) {
                $tmp['action'] = $action;
                foreach ($arId as $elK => $arCh) {
                    foreach ($arCh as $chK => $ChV) {
                        $tmp['chK'] = $chK;
                        $tmp['elK'] = $elK;
                    }
                }
            }
            // Now script knows what are `chK' and `ehK' for current tag

            if ($tmp['action'] == GW_A_ADD) {
                // add empty values
                if (!empty($arDictParam)) {
                    if (!isset($arParsed['syn']) && $arDictParam['is_syn']) {
                        $arParsed['syn'] = [];
                    }
                    if (!isset($arParsed['antonym']) && $arDictParam['is_antonym']) {
                        $arParsed['antonym'] = [];
                    }
                    if (!isset($arParsed['see']) && $arDictParam['is_see']) {
                        $arParsed['see'] = [];
                    }
                    if (!isset($arParsed['usg']) && $arDictParam['is_usg']) {
                        $arParsed['usg'] = [];
                    }
                    if (!isset($arParsed['src']) && $arDictParam['is_src']) {
                        $arParsed['src'] = [];
                    }
                    if (!isset($arParsed['phone']) && $arDictParam['is_phone']) {
                        $arParsed['phone'] = [];
                    }
                    if (!isset($arParsed['address']) && $arDictParam['is_address']) {
                        $arParsed['address'] = [];
                    }
                }
                //
                if (($target_name == 'abbr') || ($target_name == 'trns')) {
                    $ar_children = isset($arParsed[$target_name][$tmp['elK']]) && is_array($arParsed[$target_name][$tmp['elK']])
                        ? $arParsed[$target_name][$tmp['elK']]
                        : [];
                    $int_new_child = empty($ar_children) ? 0 : max(array_keys($ar_children)) + 1;
                    $arParsed[$target_name][$tmp['elK']][$int_new_child]['value'] = '';
                    $arParsed[$target_name][$tmp['elK']][$int_new_child]['attributes']['lang'] = '--';
                } elseif ($target_name == 'defn') {
                    //
                    gw_array_insert($arParsed[$target_name], $tmp['elK'],
                        ['value' => '']
                    );
                    //
                    gw_array_insert($arParsed['abbr'], $tmp['elK'],
                        [0 => ['value' => '', 'attributes' => ['lang' => '--']]]
                    );
                    gw_array_insert($arParsed['trns'], $tmp['elK'],
                        [0 => ['value' => '', 'attributes' => ['lang' => '--']]]
                    );
                    //
                    gw_array_insert($arParsed['usg'], $tmp['elK'], ['value' => '']);
                    gw_array_insert($arParsed['address'], $tmp['elK'], [0 => ['value' => '']]);
                    gw_array_insert($arParsed['phone'], $tmp['elK'], [0 => ['value' => '']]);
                    gw_array_insert($arParsed['src'], $tmp['elK'], [0 => ['value' => '']]);
                    gw_array_insert($arParsed['see'], $tmp['elK'], [0 => ['value' => '']]);
                    gw_array_insert($arParsed['syn'], $tmp['elK'], [0 => ['value' => '']]);
                    gw_array_insert($arParsed['antonym'], $tmp['elK'], [0 => ['value' => '']]);
                    #prn_r($arParsed['usg'], strval($tmp['elK']));
                } elseif ($target_name == 'page') {
                    gw_array_insert($arParsed[$target_name], $tmp['elK'],
                        ['page_title' => '', 'page_descr' => '', 'page_keywords' => '', 'page_content' => '', 'id_lang' => '', 'id_page_phrase' => '']
                    );
                } elseif ($target_name == 'topic') {
                    gw_array_insert($arParsed[$target_name], $tmp['elK'],
                        ['topic_title' => '', 'topic_descr' => '', 'id_lang' => '', 'id_topic_phrase' => '']
                    );
                }
            } elseif ($tmp['action'] == GW_A_REMOVE) {
                // `Remove' pressed
                //
                if (($target_name == 'abbr') || ($target_name == 'trns')) {
                    if (isset($arParsed[$target_name][$tmp['elK']][$tmp['chK']])) {
                        unset($arParsed[$target_name][$tmp['elK']][$tmp['chK']]);
                    }
                } else {
                    // Remove current key from definition and all related to key tags
                    foreach ($arParsed as $targetK => $targetV) {
                        /* unset only existed keys */
                        if (isset($targetV[$tmp['elK']]) && is_array($arParsed[$targetK][$tmp['elK']])) {
                            unset($arParsed[$targetK][$tmp['elK']]);
                        }
                    }
                } // end of target
            } // end of action
#            prn_r($arPre);
#            prn_r($arParsed);
        } // target_name
        //
        #prn_r($arParsed['abbr'], $target_name);
    } // end of root elements, target
    return $arParsed;
}

/**
 * Clears all cached files for selected dictionary
 *
 * @return   str report with information of deleted (or not) files
 */
function gw_tmp_clear($prefix = 'st')
{
    $str = '';
    $deleted_files = '';
    $str_dir = $GLOBALS['sys']['path_cache_sql'];

    $str .= '<span class="xt">Cache...';

    $prefixes = [
        sprintf('%05d', $prefix),
        'st',
    ];

    $processed = [];

    if (is_dir($str_dir)) {
        foreach ($prefixes as $current_prefix) {
            if (isset($processed[$current_prefix])) {
                continue;
            }
            $processed[$current_prefix] = true;

            $dir = opendir($str_dir);
            if ($dir !== false) {
                while (($f = readdir($dir)) !== false) {
                    if ($f === '.' || $f === '..') {
                        continue;
                    }

                    $full_path = $str_dir . '/' . $f;

                    if (!is_file($full_path)) {
                        continue;
                    }

                    if (!preg_match('/^' . preg_quote($current_prefix, '/') . '_/', $f)) {
                        continue;
                    }

                    $deleted_files .= '<li>' . $full_path;
                    unlink($full_path);
                }
                closedir($dir);
            }
        }
    }

    if ($deleted_files !== '') {
        $str .= '<ul class="red">' . $deleted_files . '</ul>';
    }

    $str .= ' finished.</span>';

    if ($deleted_files === '') {
        $str = '';
    }

    return $str;
}


/** Render translation progress without rounding an incomplete language up to 100%. */
function gw_admin_translation_badge(int $translated, int $total, string $decimal_separator): string
{
    $percent = $total > 0 ? $translated * 100 / $total : 0;
    $label = $translated < $total && round($percent, 1) === 100.0
        ? '>' . number_format(99.9, 1, $decimal_separator, '') . '%'
        : number_format($percent, 1, $decimal_separator, '') . '%';

    return '<span class="tvs-language-count' . ($translated === 0 ? ' tvs-language-count-empty' : '') . '">'
        . '<span>(</span>' . gw_htmlspecialchars_ltgt($label) . '<span>)</span></span>';
}

/**
 * Return a language name in the interface locale, with the native name when it differs.
 *
 * @param array  $language         Row with locale_code, lang_name and lang_native.
 * @param string $interface_locale Interface locale code, for example ru-utf8.
 * @return string
 */
function gw_admin_language_label(array $language, string $interface_locale): string
{
    $language_locale = static fn (string $code): string => preg_replace('/-(?:utf8|iso)\z/i', '', trim($code));
    $interface = $language_locale($interface_locale);
    $label = (string) ($language['lang_name'] ?? '');
    if ($interface !== '' && extension_loaded('intl')) {
        $locale = $language_locale((string) ($language['locale_code'] ?? ''));
        // These Glossword codes omit the variant identified by the stored name.
        $locale = match ($locale) {
            'en' => 'en-US',
            'zh' => 'zh-Hans',
            default => $locale,
        };
        $primary = $locale === '' ? '' : (string) \Locale::getPrimaryLanguage($locale);
        if ($primary !== '') {
            $primary_name = (string) \Locale::getDisplayLanguage($primary, $interface);
            // ICU returns the language code itself when it has no display name.
            if ($primary_name !== '' && $primary_name !== $primary) {
                $localized = (string) \Locale::getDisplayName($locale, $interface);
                if ($localized !== '') {
                    $label = $localized;
                }
            }
        }
    }
    $native = (string) ($language['lang_native'] ?? '');
    if ($native !== '' && mb_strtolower($native, 'UTF-8') !== mb_strtolower($label, 'UTF-8')) {
        $label .= ' — ' . $native;
    }

    return mb_ucfirst($label, 'UTF-8');
}

/**
 * Build select options for languages, named in the interface locale and sorted by name.
 *
 * @param array  $rows             Rows with locale_code, lang_name and lang_native.
 * @param string $interface_locale Interface locale code, for example ru-utf8.
 * @param string $key_field        Column used as the option value.
 * @return array<string,string> Value => language name.
 */
function gw_admin_language_options(array $rows, string $interface_locale, string $key_field = 'locale_code'): array
{
    $options = [];
    foreach ($rows as $row) {
        $key = (string) ($row[$key_field] ?? '');
        if ($key === '') {
            continue;
        }
        $options[$key] = gw_admin_language_label($row, $interface_locale);
    }
    $interface = preg_replace('/-(?:utf8|iso)\z/i', '', trim($interface_locale));
    $collator = ($interface !== '' && extension_loaded('intl')) ? \Collator::create($interface) : null;
    uksort($options, static function ($left, $right) use ($options, $collator): int {
        $order = $collator?->compare($options[$left], $options[$right]);
        if (!is_int($order)) {
            $order = strcasecmp($options[$left], $options[$right]);
        }

        return $order !== 0 ? $order : ($left <=> $right);
    });

    return $options;
}

/**
 * Active interface languages named in the interface locale, keyed by locale code.
 *
 * @return array<string,string>
 */
function gw_admin_active_languages(): array
{
    global $oSqlQ, $oDb, $oL;

    $sql = $oSqlQ->getQ('get-active-languages');
    if ($sql === '') {
        return [];
    }

    return gw_admin_language_options($oDb->sqlExec($sql), $oL->getLocale());
}

/**
 * Add an empty form row for every active language that has no description yet.
 *
 * @param array $rows  Phrase rows with id_lang.
 * @param array $empty Empty phrase row without id_lang.
 * @return array
 */
function gw_admin_add_language_rows(array $rows, array $empty): array
{
    $missing = array_diff_key(gw_admin_active_languages(), array_column($rows, null, 'id_lang'));
    foreach (array_keys($missing) as $locale_code) {
        $rows[] = $empty + ['id_lang' => $locale_code];
    }

    return $rows;
}

/**
 * Active interface languages named in the interface locale, keyed by language id.
 *
 * @return array<int,string>
 */
function gw_admin_active_languages_by_id(): array
{
    global $oSqlQ, $oDb, $oL;

    $sql = $oSqlQ->getQ('get-active-languages');
    if ($sql === '') {
        return [];
    }

    return gw_admin_language_options($oDb->sqlExec($sql), $oL->getLocale(), 'id_lang');
}

/**
 * Render the shortcut to the interface languages editor, or a disabled button without permission.
 *
 * @param bool $is_allowed Whether the current user may edit language translations.
 * @return string
 */
function gw_admin_languages_edit_button(bool $is_allowed): string
{
    global $oUrlBuilder, $oHtml, $oL;

    if (!$is_allowed) {
        return ' <span class="actions-third"><del>' . $oL->m('3_edit') . '</del></span>';
    }

    return ' <span class="actions-third">' . $oHtml->a(
        $oUrlBuilder->build_admin_url(GW_A_BROWSE, GW_T_LANGUAGES),
        $oL->m('3_edit')
    ) . '</span>';
}

/**
 * Get admin menu items available for current user permissions.
 *
 * The method reads active permissions from session, builds SQL condition
 * for component map permissions and groups fetched rows by component name.
 *
 * @return array
 */
function gw_admin_get_menu_items()
{
    global $oSess, $oDb, $oSqlQ;

    $ar_result      = [];
    $ar_permissions = [];

    foreach ((array)$oSess->ar_permissions as $permission_name => $is_allowed) {
        if ($is_allowed) {
            $ar_permissions[] = gw_text_sql($permission_name);
        }
    }

    if (empty($ar_permissions)) {
        return $ar_result;
    }

    $ar_sql_like = [];
    foreach ($ar_permissions as $permission_name) {
        $ar_sql_like[] = 'cmm.req_permission_map LIKE "%:' . $permission_name . ':%"';
    }

    $sql_permissions = implode(' OR ', $ar_sql_like);

    $ar_sql = $oDb->sqlRun(
        $oSqlQ->getQ('get-components-actions', $sql_permissions, '1=1', ' AND cm.is_active = "1" ')
    );

    foreach ($ar_sql as $ar_row) {
        $ar_result[$ar_row['id_component_name']][] = $ar_row;
    }

    return $ar_result;
}

/**
 * Returns a random md5 hash shared by all files of the current export run.
 * Exported files are reachable over HTTP, the hash makes their names unguessable.
 *
 * @return string 32 hex characters.
 */
function gw_get_export_hash()
{
    static $hash = '';
    if ($hash === '') {
        $hash = md5(random_bytes(16));
    }
    return $hash;
}

/**
 * Inserts the export hash before the file extension.
 * Example: "gw_topics_map_2026-12[Dec]-05.xml" -> "gw_topics_map_2026-12[Dec]-05_<md5>.xml".
 *
 * @param string $filename File name with extension, without directory.
 * @return string
 */
function gw_get_export_hashed_name($filename)
{
    $pos = strrpos($filename, '.');
    if ($pos === false) {
        return $filename . '_' . gw_get_export_hash();
    }
    return substr($filename, 0, $pos) . '_' . gw_get_export_hash() . substr($filename, $pos);
}

/** Render the publication state as an existing-style link or, without a URL, a disabled button. */
function gw_admin_published_control(bool $is_published, string $url = '', string $title = '', array $attrs = []): string
{
    global $oL;

    $class = $is_published ? '' : 'submitdel';
    $label = gw_htmlspecialchars_ltgt($oL->m($is_published ? 'is_1' : 'is_0'));
    $extra = '';
    foreach ($attrs as $name => $value) {
        $extra .= ' ' . $name . '="' . gw_htmlspecialchars_ltgt((string)$value) . '"';
    }
    if ($url === '') {
        return '<button type="button" class="' . $class . '" disabled title="'
            . gw_htmlspecialchars_ltgt($title) . '"' . $extra . '>' . $label . '</button>';
    }
    $title_attr = $title === '' ? '' : ' title="' . gw_htmlspecialchars_ltgt($title) . '"';

    return '<a class="' . $class . '" href="' . gw_htmlspecialchars_ltgt($url) . '"' . $title_attr . $extra . '>'
        . $label . '</a>';
}

/** Render the publication state as a table cell. */
function gw_admin_published_cell(bool $is_published, string $url = '', string $disabled_title = '', array $attrs = []): string
{
    return '<td class="actions-third" style="text-align:center">'
        . gw_admin_published_control($is_published, $url, $disabled_title, $attrs) . '</td>';
}

/** Build data attributes for an AJAX publication toggle that updates the control in place. */
function gw_admin_published_ajax_attrs(bool $is_published, string $url_on, string $url_off, string $title_on = '', string $title_off = ''): array
{
    global $oL;

    return [
        'data-published-toggle' => '1',
        'data-state' => $is_published ? '1' : '0',
        'data-url-on' => $url_on,
        'data-url-off' => $url_off,
        'data-label-on' => $oL->m('is_1'),
        'data-label-off' => $oL->m('is_0'),
        'data-title-on' => $title_on,
        'data-title-off' => $title_off,
    ];
}

/** Client-side handler that toggles a publication control in place via AJAX. */
function gw_admin_published_toggle_script(): string
{
    return PHP_EOL . '<script type="text/javascript">/*<![CDATA[*/'
        . '(function(){'
        . 'if(!window.fetch){return;}'
        . 'function apply(link,on){'
        . 'link.setAttribute("data-state",on?"1":"0");'
        . 'link.className=on?"":"submitdel";'
        . 'link.textContent=link.getAttribute(on?"data-label-on":"data-label-off")||"";'
        . 'var title=link.getAttribute(on?"data-title-on":"data-title-off")||"";'
        . 'if(title){link.setAttribute("title",title);}else{link.removeAttribute("title");}'
        . 'link.setAttribute("href",link.getAttribute(on?"data-url-off":"data-url-on")||"");'
        . '}'
        . 'document.addEventListener("click",function(event){'
        . 'var link=event.target;'
        . 'while(link&&link.tagName!=="A"){link=link.parentNode;}'
        . 'if(!link||link.getAttribute("data-published-toggle")!=="1"){return;}'
        . 'if(link.getAttribute("data-waiting")){return;}'
        . 'event.preventDefault();'
        . 'link.setAttribute("data-waiting","1");'
        . 'fetch(link.getAttribute("href"),{credentials:"same-origin",headers:{"X-Requested-With":"XMLHttpRequest"}})'
        . '.then(function(response){'
        . 'var type=response.headers.get("Content-Type")||"";'
        . 'if(type.indexOf("application/json")===-1){throw new Error("not json");}'
        . 'return response.json();'
        . '}).then(function(data){'
        . 'link.removeAttribute("data-waiting");'
        . 'if(!data||data.status!=="ok"){'
        . 'if(data&&data.message&&typeof gw_toast==="function"){gw_toast(data.message,true);}'
        . 'return;'
        . '}'
        . 'apply(link,link.getAttribute("data-state")!=="1");'
        . '}).catch(function(){'
        . 'link.removeAttribute("data-waiting");'
        . 'window.location.href=link.getAttribute("href");'
        . '});'
        . '},false);'
        . '})();'
        . '/*]]>*/</script>';
}

/** Build data attributes for an AJAX "Default" toggle button. */
function gw_admin_default_ajax_attrs(bool $is_active, string $url_on, string $url_off): array
{
    return [
        'data-admin-default' => '1',
        'data-state' => $is_active ? '1' : '0',
        'data-url-on' => $url_on,
        'data-url-off' => $url_off,
    ];
}

/** Client-side handler for AJAX "Default" toggle buttons. */
function gw_admin_default_toggle_script(): string
{
    return PHP_EOL . '<script type="text/javascript">/*<![CDATA[*/'
        . '(function(){'
        . 'if(!window.fetch){return;}'
        . 'function set_state(link,on){'
        . 'link.className=on?"btn-default-on":"btn-default-off";'
        . 'link.setAttribute("data-state",on?"1":"0");'
        . 'link.setAttribute("href",link.getAttribute(on?"data-url-off":"data-url-on")||link.getAttribute("href"));'
        . '}'
        . 'document.addEventListener("click",function(event){'
        . 'var link=event.target;'
        . 'while(link&&link.tagName!=="A"){link=link.parentNode;}'
        . 'if(!link||link.getAttribute("data-admin-default")!=="1"){return;}'
        . 'if(link.getAttribute("data-waiting")){return;}'
        . 'event.preventDefault();'
        . 'link.setAttribute("data-waiting","1");'
        . 'fetch(link.getAttribute("href"),{credentials:"same-origin",headers:{"X-Requested-With":"XMLHttpRequest"}})'
        . '.then(function(response){'
        . 'var type=response.headers.get("Content-Type")||"";'
        . 'if(type.indexOf("application/json")===-1){throw new Error("not json");}'
        . 'return response.json();'
        . '}).then(function(data){'
        . 'link.removeAttribute("data-waiting");'
        . 'if(!data||data.status!=="ok"){'
        . 'if(data&&data.message&&typeof gw_toast==="function"){gw_toast(data.message,true);}'
        . 'return;'
        . '}'
        . 'if(link.getAttribute("data-state")!=="1"){'
        . 'var links=document.querySelectorAll("[data-admin-default]");'
        . 'for(var i=0;i<links.length;i++){set_state(links[i],links[i]===link);}'
        . '}else{set_state(link,false);}'
        . '}).catch(function(){'
        . 'link.removeAttribute("data-waiting");'
        . 'window.location.href=link.getAttribute("href");'
        . '});'
        . '},false);'
        . '})();'
        . '/*]]>*/</script>';
}

/**
 * Check whether an administration request asks to change data.
 *
 * Such requests must carry the form token of the current session.
 * Every POST request changes data. A GET request changes data when it has
 * a parameter that runs an action: save, confirm, turn on/off, move,
 * roll back a term, start a maintenance step, or a bulk action on terms.
 * The search form sends `post` with GET; search does not change data.
 *
 * @param array  $vars           Request variables, `$gw_this['vars']`.
 * @param string $request_method HTTP request method.
 * @return bool
 */
function gw_admin_is_state_changing_request(array $vars, $request_method)
{
    if (strtoupper((string)$request_method) === 'POST') {
        return true;
    }
    $action = isset($vars[GW_ACTION]) ? (string)$vars[GW_ACTION] : '';
    $target = isset($vars[GW_TARGET]) ? (string)$vars[GW_TARGET] : '';
    foreach (['post', 'isConfirm', 'isUpdate', 'mode', 'arPre', 'arControl'] as $key) {
        if ($key === 'post' && $action === GW_A_SEARCH) {
            continue;
        }
        if (!empty($vars[$key])) {
            return true;
        }
    }
    /* Bulk actions on the search results */
    if (isset($vars['arPost']) && is_array($vars['arPost'])) {
        foreach (array_keys($vars['arPost']) as $key) {
            if (str_starts_with((string)$key, 'selected_term_')) {
                return true;
            }
        }
    }
    /* Roll back a term to a saved version */
    if (isset($vars['w1']) && $vars['w1'] === 'rollback') {
        return true;
    }
    /* Move menu items, run steps of maintenance tasks */
    if (isset($vars['w2']) && $vars['w2'] !== '') {
        if (($target === GW_T_MENUMANAGER && $action === GW_A_EDIT)
            || ($target === GW_T_SYSTEM && $action === GW_A_MAINTENANCE)
        ) {
            return true;
        }
    }
    return false;
}

/**
 * Add the form token field to every POST form of an HTML page.
 *
 * Forms come from PHP code and from visual themes stored in the database,
 * so the field is added to the final page output.
 *
 * @param string $html  Page HTML.
 * @param string $token Form token of the current session.
 * @return string
 */
function gw_admin_add_csrf_fields($html, $token)
{
    $field = '<input type="hidden" name="' . GW_CSRF . '" value="' . htmlspecialchars($token, ENT_QUOTES) . '" />';
    return preg_replace_callback('/<form\b[^>]*>/i', function ($m) use ($field) {
        return preg_match('/\bmethod\s*=\s*["\']?post\b/i', $m[0]) ? $m[0] . $field : $m[0];
    }, $html);
}

/**
 * Whether the current administration request expects a JSON response.
 *
 * Only the response format changes: routing, permissions and the form token
 * stay the same. The client sends X-Requested-With: XMLHttpRequest.
 *
 * @return bool
 */
function gw_admin_is_ajax_request()
{
    return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strcasecmp((string)$_SERVER['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') === 0;
}

/**
 * Read a notice from the redirect URL of a save request.
 *
 * @param string $url Redirect URL.
 * @param bool $is_error Read error_afterpost instead of note_afterpost.
 * @return string
 */
function gw_admin_url_notice($url, $is_error = false)
{
    $url = html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8');
    $pos = strpos($url, '?');
    if ($pos === false) {
        return '';
    }
    $query = substr($url, $pos + 1);
    $hash = strpos($query, '#');
    if ($hash !== false) {
        $query = substr($query, 0, $hash);
    }
    parse_str($query, $vars);
    $key = $is_error ? 'error_afterpost' : 'note_afterpost';
    if (isset($vars[$key]) && is_string($vars[$key]) && trim($vars[$key]) !== '') {
        return gw_note_to_text($vars[$key]);
    }
    return '';
}

/**
 * Send a JSON response and stop the request.
 *
 * @param array $payload Response data.
 * @param int $status_code HTTP status code.
 * @return never
 */
function gw_admin_json_response(array $payload, $status_code = 200)
{
    http_response_code($status_code);
    header('Content-Type: application/json; charset=UTF-8');
    $encoded = json_encode(
        $payload,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    print ($encoded === false ? '{"status":"error","message":"","redirect":""}' : $encoded);
    exit;
}

/**
 * Finish a save request: JSON for an AJAX request, redirect otherwise.
 *
 * A normal request keeps the POST-redirect-GET flow. An AJAX request gets
 * {status, message, redirect} and never navigates by itself.
 *
 * @param string $url Redirect URL on success.
 * @param string $status 'ok' or 'error'.
 * @param string $message Notice text; read from the URL when empty.
 * @return never
 */
function gw_admin_finish_request($url = '', $status = 'ok', $message = '')
{
    global $sys, $oL;

    $url = (string)$url;
    if ($url === '') {
        $url = (string)($sys['page_admin'] ?? '');
    }
    $is_error = ($status === 'error');
    if (!empty($sys['is_ajax'])) {
        $text = is_scalar($message) ? trim((string)$message) : '';
        if ($text === '') {
            $text = gw_admin_url_notice($url, $is_error);
        }
        if ($text === '' && is_object($oL)) {
            $text = (string)$oL->m($is_error ? 'quick_save_error' : 'quick_saved');
        }
        gw_admin_json_response([
            'status' => $is_error ? 'error' : 'ok',
            'message' => $text,
            'redirect' => str_replace('&amp;', '&', append_url($url)),
        ]);
    }

    gwtk_header(append_url($url), $sys['is_delay_redirect'] ?? 0);
}

/**
 * Make Quick save submit the form as a normal page request.
 *
 * Call it before saving when the save changes an identifier stored in the form:
 * the page would keep the old one. The client submits the form normally when
 * the answer is not JSON.
 *
 * @return void
 */
function gw_admin_require_page_submit()
{
    global $sys;

    if (!empty($sys['is_ajax'])) {
        header('Content-Type: text/html; charset=UTF-8');
        exit;
    }
}

/**
 * Stop a request that changes data but has no valid form token.
 *
 * Sends HTTP 403 with a short message and a link to the control panel.
 * An AJAX request gets the same message as JSON.
 *
 * @return never
 */
function gw_admin_reject_request()
{
    global $oL, $sys;
    http_response_code(403);
    if (!empty($sys['is_ajax'])) {
        gw_admin_json_response([
            'status' => 'error',
            'message' => (string)$oL->m('reason_27'),
            'redirect' => '',
        ], 403);
    }
    header('Content-Type: text/html; charset=UTF-8');
    print '<!DOCTYPE html><html><head><meta charset="UTF-8" /><title>403</title></head><body>'
        . '<p>' . $oL->m('reason_27') . '</p>'
        . '<p><a href="' . htmlspecialchars($sys['page_admin'], ENT_QUOTES) . '">' . $oL->m('2_page__') . '</a></p>'
        . '</body></html>';
    exit;
}

/**
 * Build a ZIP archive in memory.
 *
 * Needs only zlib, so the zip extension is not required. File names are stored as UTF-8.
 *
 * @param array $ar_files File contents keyed by the path inside the archive.
 * @param int $timestamp Modification time of the files.
 * @return string ZIP archive.
 */
/**
 * Editorial status colors and search filters.
 *
 * @return array<int, array{code:string,color:string,text:string,badge:string,search:int}>
 */
/**
 * Status id posted by a bulk search-result button, or null.
 *
 * @param array $ar_post
 *
 * @return int|null
 */
function gw_term_mass_status($ar_post)
{
    $actions = [
        'selected_term_status_0' => 0,
        'selected_term_status_2' => 2,
        'selected_term_status_4' => 4,
        'selected_term_status_1' => 1,
        'selected_term_off' => 0,
        'selected_term_on' => 1,
    ];
    foreach ($actions as $key => $id_status) {
        if (isset($ar_post[$key])) {
            return $id_status;
        }
    }
    return null;
}

function gw_term_status_map()
{
    return [
        0 => ['code' => 'draft', 'color' => '#6c757d', 'text' => '#fff', 'badge' => 'badge-draft', 'search' => 100],
        2 => ['code' => 'in_review', 'color' => '#ffc107', 'text' => '#212529', 'badge' => 'badge-review', 'search' => 101],
        4 => ['code' => 'approved', 'color' => '#17a2b8', 'text' => '#fff', 'badge' => 'badge-approved', 'search' => 104],
        1 => ['code' => 'published', 'color' => '#28a745', 'text' => '#fff', 'badge' => 'badge-published', 'search' => 103],
        3 => ['code' => 'removed', 'color' => '#dc3545', 'text' => '#fff', 'badge' => 'badge-removed', 'search' => 102],
    ];
}

/**
 * Count terms by status.
 *
 * @param string $table_name
 * @param int    $dict_id
 *
 * @return array<int, int>
 */
function gw_term_status_counts($table_name, $dict_id = 0)
{
    global $oDb;

    $empty_counts = [0 => 0, 2 => 0, 4 => 0, 1 => 0, 3 => 0];
    if (!is_string($table_name) || !preg_match('/\A[A-Za-z0-9_]+\z/', $table_name)) {
        return $empty_counts;
    }
    $dict_id = (int) $dict_id;
    $cache_path = function_exists('gw_term_status_counts_cache_path')
        ? gw_term_status_counts_cache_path($dict_id)
        : '';
    if ($cache_path !== '' && is_file($cache_path)) {
        $age = time() - (int) @filemtime($cache_path);
        if ($age >= 0 && $age <= 300) {
            $cached = @unserialize((string) @file_get_contents($cache_path), ['allowed_classes' => false]);
            if (is_array($cached) && count($cached) === 5) {
                foreach ($empty_counts as $status_id => $value) {
                    $empty_counts[$status_id] = isset($cached[$status_id]) ? (int) $cached[$status_id] : 0;
                }
                return $empty_counts;
            }
        }
        @unlink($cache_path);
    }
    $counts = $empty_counts;
    $rows = $oDb->sqlExec(
        'SELECT `id_status`, COUNT(*) AS n FROM `' . $table_name . '` GROUP BY `id_status`'
    );
    if (!is_array($rows)) {
        return $counts;
    }
    foreach ($rows as $row) {
        $id_status = (int) $row['id_status'];
        if (isset($counts[$id_status])) {
            $counts[$id_status] = (int) $row['n'];
        }
    }
    if ($cache_path !== '') {
        $cache_dir = dirname($cache_path);
        if (is_dir($cache_dir) && is_writable($cache_dir)) {
            @file_put_contents($cache_path, serialize($counts), LOCK_EX);
        }
    }
    return $counts;
}

/**
 * Colored status badge for a term list row.
 *
 * @param int $id_status
 *
 * @return string
 */
function gw_term_status_badge($id_status)
{
    global $oL;

    $map = gw_term_status_map();
    $id_status = (int) $id_status;
    if (!isset($map[$id_status])) {
        return '';
    }
    $item = $map[$id_status];
    $label = htmlspecialchars($oL->m('status_' . $item['code']), ENT_QUOTES, 'UTF-8');
    return '<span class="badge badge-status ' . $item['badge'] . '">' . $label . '</span>';
}

/**
 * Stacked progress bar and status counters for one dictionary.
 *
 * @param array<int, int> $counts
 * @param int $dict_id
 *
 * @return string
 */
function gw_term_status_progress($counts, $dict_id)
{
    global $oL, $oFunc, $sys;

    $map = gw_term_status_map();
    $chain = [0, 2, 4, 1];
    $sum = 0;
    foreach ($chain as $id_status) {
        $sum += (int) ($counts[$id_status] ?? 0);
    }
    $bar = '<span class="term-status-bar">';
    $links = '';
    foreach ($chain as $id_status) {
        $item = $map[$id_status];
        $n = (int) ($counts[$id_status] ?? 0);
        $label = htmlspecialchars($oL->m('status_' . $item['code']), ENT_QUOTES, 'UTF-8');
        $pct = $sum > 0 ? (int) round($n * 100 / $sum) : 0;
        if ($pct > 0) {
            $bar .= '<span class="term-status-segment term-status-' . $item['code'] . '" style="width:' . $pct . '%" title="' . $label . ': ' . $n . '"></span>';
        }
        $href = $sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_SEARCH
            . '&id=' . (int) $dict_id . '&q=*&srch[in]=' . $item['search'] . '&t=dicts';
        $links .= '<a class="term-status-count" href="' . $href . '" title="' . $label . '">'
            . '<i style="background:' . $item['color'] . '"></i>'
            . $oFunc->number_format($n, 0, $oL->languagelist(LOCALE_LANG_RULES))
            . '</a>';
    }
    $bar .= '</span>';
    return '<div class="term-status-progress">' . $bar . '<span class="term-status-counts">' . $links . '</span></div>';
}

function gw_zip_build(array $ar_files, $timestamp)
{
    $ar_date = getdate((int) $timestamp);
    $dos_time = ($ar_date['hours'] << 11) | ($ar_date['minutes'] << 5) | ($ar_date['seconds'] >> 1);
    $dos_date = ((max($ar_date['year'], 1980) - 1980) << 9) | ($ar_date['mon'] << 5) | $ar_date['mday'];
    $str_data = '';
    $str_dir = '';
    foreach ($ar_files as $path => $content) {
        $path = (string) $path;
        $content = (string) $content;
        $crc = crc32($content);
        $data = function_exists('gzdeflate') ? gzdeflate($content, 9) : false;
        $method = ($data === false) ? 0 : 8;
        if ($data === false) {
            $data = $content;
        }
        /* Bit 11: the file name is UTF-8 */
        $header = pack('vvvvvVVVvv', 20, 0x0800, $method, $dos_time, $dos_date, $crc, strlen($data), strlen($content), strlen($path), 0);
        $offset = strlen($str_data);
        $str_data .= "PK\x03\x04" . $header . $path . $data;
        $str_dir .= "PK\x01\x02" . pack('v', 20) . $header . pack('vvvVV', 0, 0, 0, 0, $offset) . $path;
    }

    return $str_data . $str_dir
        . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($ar_files), count($ar_files), strlen($str_dir), strlen($str_data), 0);
}
