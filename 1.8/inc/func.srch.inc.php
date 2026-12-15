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
 * Load stop words list according to dictionary settings.
 *
 * @param array $dict_params Dictionary parameters.
 *
 * @return array
 */
function gw_get_stopwords($dict_params)
{
    global $oL;

    $stopwords = [];

    if (empty($dict_params['is_filter_stopwords'])) {
        return $stopwords;
    }

    if (empty($dict_params['ar_filter_stopwords']) || !is_array($dict_params['ar_filter_stopwords'])) {
        return $stopwords;
    }

    foreach ($dict_params['ar_filter_stopwords'] as $locale_id => $is_enabled) {
        if (!$is_enabled) {
            continue;
        }

        $locale_stopwords = $oL->fetchCustomPhrases('stop_words', $locale_id);

        if (!is_array($locale_stopwords) || empty($locale_stopwords)) {
            continue;
        }

        $stopwords += array_flip($locale_stopwords);
    }

    return array_keys($stopwords);
}


/**
 * Search terms (published only on the web) and redirect single web phrase matches to the term page.
 *
 * @param    string  $q Search query string
 * @param    array   $ar_dict_ids Dictionary IDs
 * @param    array   $a_search_params Search parameters
 * @return   array   String term items, int total terms
 */
function gw_search ( $q, $ar_dict_ids, $a_search_params )
{
	global $arDictParam, $sys, $gw_this;
	global $oSqlQ, $oDb, $oHtml, $oFunc, $oL;

	/* Limit the number of search results to 1000 */
	$i_max_search_results = 1000;

	$id_term_redirect = 0;
	
#	@header( 'Content-Type: text/html; charset=UTF-8' );

	/* */
	$arSql = array ( );
	$strA = array ( 0 => '', 1 => '' );
	$tmp['arIn'] = $tmp['redirect_url'] = $tmp['arCache'] = $tmp['a_results_temp'] = $tmp['arResults'] = array ( );
	$i = 0;

	/* Collect data for `gw_search_results' table */
	$tmp['arCache']['q'] = $q;
	$tmp['arCache']['found'] = 0;

	/* */
	if ( !is_array( $a_search_params['in'] ) )
	{
		$a_search_params['in'] = array ( $a_search_params['in'] );
	}
	/* Save search parameters */
	$tmp['arCache']['srch_settings']['in'] = implode( ',', $a_search_params['in'] );
	$tmp['arCache']['srch_settings']['srch_adv'] = $a_search_params['adv'];
	$tmp['arCache']['srch_settings']['srch_by'] = $a_search_params['by'];

	/* Enable wildcards when building keywords */
	global $oCase;
	$oCase->set_replace_sp( array ( '*' => '*', '?' => '?' ) );

	/* */
	if ( GW_IS_BROWSE_ADMIN )
	{
		$page_index = $sys['page_admin'];
		$a_keywords = text2keywords( text_normalize( $q ), 1, 25, 'UTF-8' );
		if ( $q == '' )
		{
			$tmp['arCache']['found_total'] = 0;
			$tmp['arCache']['hits'] = 0;
			$tmp['arCache']['time'] = 0;
			$tmp['arCache']['html'] = $oL->m( 'reason_5' );
			return $tmp['arCache'];
		}
	}
	else
	{
		$page_index = $sys['page_index'];
		if ( isset( $arDictParam['min_srch_length'] ) )
		{
			/* Search in single dictionary */
			$a_keywords = text2keywords( text_normalize( $q ), $arDictParam['min_srch_length'], 25, 'UTF-8' );
		}
		else
		{
			/* Search in multiple dictionaries */
			$a_keywords = text2keywords( text_normalize( $q ), 1, 25, 'UTF-8' );
			$arDictParam['min_srch_length'] = 1;
		}
		/* Check for empty queries */
		if ( mb_strlen( str_replace( '*', '', $q ) ) < $arDictParam['min_srch_length'] )
		{
			$strA[0] = $oL->m( 'error' );
			return $strA;
		}
		/* Check for empty list of dictionaries */
		if ( empty( $ar_dict_ids ) )
		{
			$strA[0] = $oL->m( 'error' );
			return $strA;
		}
	}

	/* Add visual theme to URL for redirect */
	if ( !isset( $gw_this['cookie']['gw_visualtheme'] ) )
	{
		$tmp['redirect_url'][0] = 'visualtheme=' . $sys['visualtheme'];
	}
	if ( !isset( $gw_this['cookie']['gw_' . GW_LANG_I] ) )
	{
		$tmp['redirect_url'][] = GW_LANG_I . '=' . $gw_this['vars'][GW_LANG_I];
	}

	/* Search in single dictionary */
	$a_stopwords = array ( );
	if ( sizeof( $ar_dict_ids ) == 1 )
	{
		$tmp['arCache']['id_d'] = $ar_dict_ids[0];
		$tmp['redirect_url'][0] = 'd=' . $ar_dict_ids[0];
		/* Get stopwords */
		$a_stopwords = gw_get_stopwords( $arDictParam );
		$a_keywords = gw_array_exclude( $a_keywords, $a_stopwords );
	}
	foreach ($ar_dict_ids as $k => $dictK)
	{
		$tmp['arDictParam'][$dictK] = gw_get_dict_param($dictK );
	}
	$a_stopwords = array ( );
	$tmp['intKeywords'] = sizeof( $a_keywords );
	sort( $a_keywords );

	/* Debug */
	#prn_r( $tmp );
	#prn_r( $a_keywords );
	#prn_r( $arDict_Ids );
	#exit;
	// Assign `Unique ID' to query.
	// Already uppercased, without stopwords, without special symbols, alphabetically sorted. Nice.
	/* Keep public results separate from admin and pre-filter search cache entries. */
	$cache_scope = GW_IS_BROWSE_WEB ? 'public-published:' : '';
	$tmp['arCache']['id_srch'] = md5( $cache_scope . implode( '', $a_keywords ) . implode( '', $ar_dict_ids ) . $tmp['arCache']['srch_settings']['in'] . $a_search_params['adv'] );
	// -----------------------------------------------
	// Check for an existent query, if exists, get results and add hits + 1
	if ( $sys['is_cache_search'] && $a_search_params['adv'] != 'phrase' )
	{
		$arSql = $oDb->sqlExec( $oSqlQ->getQ( 'srch-result-cnt', $tmp['arCache']['id_srch'] ) );
	}
	$tmp['arCache']['hits'] = isset( $arSql[0]['hits'] ) ? $arSql[0]['hits'] : 1;

	/* */
	if ( GW_IS_BROWSE_WEB && !empty( $arSql ) ) /* prev results found, web only */
	{
		$arSql = isset( $arSql[0] ) ? $arSql[0] : array ( );
		// Increase hits, web only
		// Can't place `hits' field into `srch_settings' because hits are used in SQL-requests
		$tmp['arCache']['hits'] = isset( $arSql['hits'] ) ? $arSql['hits'] + 1 : 1;
		$tmp['arCache']['found'] = $arSql['found'];
		/* Update query text to show for user. */
		$oDb->sqlExec( $oSqlQ->getQ( 'upd-srch-q', $tmp['arCache']['hits'], gw_text_sql( $q ), $tmp['arCache']['id_srch'] ) );
	}
	else
	{
		$sql_term_match = '';
		$sql_table_match = '';
		$sql_term_match_all = '';
		/* Search in specified fields */
		if ( !is_array( $a_search_params['in'] ) )
		{
			$a_search_params['in'] = array ( 0 );
		}
		switch ( $a_search_params['in'][0] )
		{
			case -1:
				/* search in terms and definitions, default */

				break;
			case 0:
				/* Search in definitions only */
				$sql_term_match = 'AND m.term_match != "1" AND t.id_status != "3"';
				$sql_term_match_all = 'WHERE t.id_status != "3"';
				break;
			case 100:
				/* Search in unapproved */
#				$sql_table_match = ', `'.$arDictParam['tablename'].'` AS dict';
				$sql_term_match = 'AND m.term_match = "1" AND t.id_status = "0" AND t.id = m.term_id';
				$sql_term_match_all = 'WHERE t.id_status = "0"';
				break;
			case 101:
				/* Search in terms waiting for review */
#				$sql_table_match = ', `'.$arDictParam['tablename'].'` AS dict';
				$sql_term_match = 'AND m.term_match = "1" AND t.id = m.term_id AND t.id_status = "2"';
				$sql_term_match_all = 'WHERE t.id_status = "2"';
				break;
			case 102:
				/* Search in removed terms */
				/* Allow definitions */
				#$sql_table_match = ', `'.$arDictParam['tablename'].'` AS dict';
				$sql_term_match = 'AND t.id = m.term_id AND t.id_status = "3"';
				$sql_term_match_all = 'WHERE t.id_status = "3"';
				break;
			case 103:
				/* Search in published terms */
				#$sql_table_match = ', `'.$arDictParam['tablename'].'` AS dict';
				$sql_term_match = 'AND m.term_match = "1" AND t.id = m.term_id AND t.id_status = "1"';
				$sql_term_match_all = 'WHERE t.id_status = "1"';
				break;
			case 104:
				/* Search in approved terms */
				$sql_term_match = 'AND m.term_match = "1" AND t.id = m.term_id AND t.id_status = "4"';
				$sql_term_match_all = 'WHERE t.id_status = "4"';
				break;
			default:
				/* Search by fields */
				foreach ($a_search_params['in'] as $inK => $inV)
				{
					$tmp['arIn'][] = (int) $inV;
				}
				$sql_term_match = 'AND m.term_match IN (' . implode( ', ', $tmp['arIn'] ) . ') AND t.id_status != "3"';
				$sql_term_match_all = 'WHERE t.id_status != "3"';
				break;
		}

		if (GW_IS_BROWSE_WEB) {
			$sql_term_match .= ' AND t.id_status = "1"';
		}

#		prn_r( $sql_term_match );
#		prn_r( $sql_term_match_all );
#		prn_r( $tmp );
#		exit;

		/* Start timer */
		$oTm = new gw_timer( 'srch' );

		/* Configure to search for 'all', 'phrase', 'any'; */
		if ( $a_search_params['adv'] == 'all'
				|| $a_search_params['adv'] == 'phrase' )
		{

			/* List all terms from one dictionary, for admin only */
			if ( str_replace( '*', '', $q ) == '' )
			{
				if ( GW_IS_BROWSE_ADMIN )
				{
					$sql = $oSqlQ->getQ( 'get-terms-all-adm', $arDictParam['tablename'], $sql_term_match_all, $sys['max_terms_search'] );
				}
				else
				{
					$sql = $oSqlQ->getQ( 'get-terms-all', $arDictParam['tablename'], $ar_dict_ids[0] );
				}
#prn_r( $sql );
#exit;
				$arSql = $oDb->sqlExec( $sql );
				/* Re-organize search results per dictionary . */
				$i_cnt = 0;
				foreach ($arSql as $sqlK => $sqlV)
				{
					$tmp['a_results_temp'][$arDictParam['id']][$sqlV['term_id']][] = $sqlV['term_id'];
					unset( $arSql[$i_cnt] );
					$i_cnt++;
				}
				foreach ($tmp['a_results_temp'] as $dictK => $resultsV)
				{
					foreach ($resultsV as $rK => $rV)
					{
						$tmp['arResults'][$dictK][] = $rK;
						$tmp['arCache']['found']++;
						$i++;
					}
					$tmp['arResults'][$dictK] = implode( ',', $tmp['arResults'][$dictK] );
					unset( $tmp['a_results_temp'][$dictK] );
				}
				unset( $tmp['a_results_temp'] );
			}
			else /* usual search */
			{
				if (GW_IS_BROWSE_ADMIN) {
					$sql_term_match .= ' AND t.id_status != "3"';
				}
                foreach ($ar_dict_ids as $id_dict) {
					/* Go for each word */
                    foreach ($a_keywords as $keyword) {

                        $keyword = (string) $keyword;
                        $sql_like = gw_text_sql_like($keyword);

                        /* 11 April 2008: Enable LIKE fulltext search for Chinese, Japanese and Korean characters */
                        if (preg_match('/[\x{3040}-\x{312F}|\x{3400}-\x{9FFF}|\x{AC00}-\x{D7AF}]/u', $keyword)) {
                            $sql_like = '%' . $sql_like . '%';
                        }

						/* 18 July 2007: Enable auto-asterisks for Chinese characters */
						/* 06 May 2008: Enable auto-asterisks for Japanese and Korean characters */
                        if (mb_strlen($keyword) == 1) {
                            $keyword_numeric = $keyword;
                            $keyword_numeric = mb_encode_numericentity($keyword_numeric, [0x3040, 0x312F, 0, 0xFFFF]);
                            $keyword_numeric = mb_encode_numericentity($keyword_numeric, [0x3400, 0x9FFF, 0, 0xFFFF]);
                            $keyword_numeric = mb_encode_numericentity($keyword_numeric, [0xAC00, 0xD7AF, 0, 0xFFFF]);
                            $keyword_numeric = (int) str_replace(['&#', ';'], '', $keyword_numeric);

                            if (($keyword_numeric >= 0x3040 && $keyword_numeric <= 0x312F)
                                || ($keyword_numeric >= 0x3400 && $keyword_numeric <= 0x9FFF)
                                || ($keyword_numeric >= 0xAC00 && $keyword_numeric <= 0xD7AF)
                            ) {
                                $sql_like = '%' . $sql_like . '%';
                            }
                        }
						/* */
                        $sql_word_srch = "k.word_text LIKE '" . $sql_like . "' ESCAPE '\\\\'";
                        $sql_table_match = ', `' . $tmp['arDictParam'][$id_dict]['tablename'] . '` as t';
						/* Main search query */
						if ( $a_search_params['adv'] == 'phrase' )
						{
							$sql = $oSqlQ->getQ( 'srch-word-cnt-phrase', $sql_table_match, $id_dict, $sql_term_match, $sql_word_srch, $sys['time_now_db'], $sys['time_now_db'] );
						}
						else
						{
							$sql = $oSqlQ->getQ( 'srch-word-cnt', $sql_table_match, $id_dict, $sql_term_match, $sql_word_srch, $sys['time_now_db'], $sys['time_now_db'] );
						}
						/* Frontend */
#prn_r( $sql );
#exit;
                        $ar_sql = $oDb->sqlExec( $sql );

						/* Re-organize search results per dictionary */
						$i_cnt = 0;

						/* SEF mode */
                        switch ($sys['pages_link_mode']) {
                            case GW_PAGE_LINK_NAME:
                                $term_field = 'term';
                                break;
                            case GW_PAGE_LINK_URI:
                                $term_field = 'term_uri';
                                break;
                            default:
                                $term_field = 'term_id';
                                break;
                        }
#						prn_r( $arSql );
						/* $arSql has always at least one item in array */
                        foreach ($ar_sql as $sql_key => $sql_value) {
                            if ($i_cnt >= $i_max_search_results) {
                                break;
                            }

                            /* Term */
                            if (isset($sql_value['term'])) {
                                #       $id_term_redirect = ($sql_value[$term_field] == '') ? $sql_value['term'] : $sql_value[$term_field];
                            } else {
                                /* Search in all dictionaries */
                                $id_term_redirect = $sql_value['term_id'];
                                $term_field = 'term_id';
                            }

                            if ($a_search_params['adv'] == 'phrase') {
                                /* We can select keywords from database or create new */
                                $a_keywords_term = text2keywords(text_normalize($sql_value['term']), 1, 25);
                                sort($a_keywords_term);

                                if (implode('', $a_keywords_term) == implode('', $a_keywords)) {
                                    $tmp['a_results_temp'][(int) $sql_value['dict_id']][(int) $sql_value['term_id']][] = $sql_value[$term_field];
                                    $i_cnt++;
                                    $id_term_redirect = ($sql_value[$term_field] == '') ? $sql_value['term'] : $sql_value[$term_field];
                                } else {
                                    continue;
                                }
                            } else {
                                $tmp['a_results_temp'][(int) $sql_value['dict_id']][(int) $sql_value['term_id']][] = $sql_value[$term_field];
                                $i_cnt++;
                            }
                        } // forarch
                        $arSql = [];
                    }
				}
#prn_r( $tmp );
#exit;
				/* Now sort search results */
				foreach ($tmp['a_results_temp'] as $dictK => $resultsV)
				{
					/* Get stopwords per dictionary */
					$a_current_dict_params = gw_get_dict_param($dictK );
					$a_stopwords = gw_get_stopwords( $a_current_dict_params );
					$a_keywordsD = gw_array_exclude( $a_keywords, $a_stopwords );
					$tmp['intKeywords'] = sizeof( $a_keywordsD );
					$tmp['arResults'][$dictK] = array ( );
					foreach ($resultsV as $rK => $id_terms)
					{
						if ( $a_search_params['adv'] != 'phrase'
								&& sizeof( $id_terms ) != $tmp['intKeywords'] )
						{
							/* not required, but it cleans some memory, I hope */
							unset( $tmp['a_results_temp'][$dictK][$rK] );
						}
						else
						{
							/* collect matched term IDs */
							$tmp['arResults'][$dictK][] = $rK;
							$tmp['arCache']['found']++;
							$i++;
						}
					}
					$tmp['arResults'][$dictK] = implode( ',', $tmp['arResults'][$dictK] );
					if ( $tmp['arResults'][$dictK] == '' )
					{
						unset( $tmp['arResults'][$dictK] );
					}
					#unset($tmp['a_results_temp'][$dictK]);
				}
			}
		}
		else if ( $a_search_params['adv'] == 'exact' )
		{
			/* ----------------------------------------- */
			/* 28 Sep 2010: Exact match */
			/* ----------------------------------------- */
			foreach ( $ar_dict_ids as $kk => $id_dict )
			{
				/* Go for each keyword */
				foreach ( $a_keywords as $k => $v )
				{
					/* 11 April 2008: Enable like fulltext seach for Chinese, Japanese and Korean characters */
					if ( preg_match( '/[\x{3040}-\x{312F}|\x{3400}-\x{9FFF}|\x{AC00}-\x{D7AF}]/u', $v, $ar_matches ) )
					{
						$v = '%' . $v . '%';
					}
					/* 18 July 2007: Enable auto-asterisks for Chinese characters */
					/* 06 May 2008: Enable auto-asterisks for Japanese and Korean characters */
					if ( mb_strlen( $v ) == 1 )
					{
						$v_numeric = $v;
						/* Hiragana, Katakana, Bopomofo */
						$v_numeric = mb_encode_numericentity( $v_numeric, array ( 0x3040, 0x312F, 0, 0xFFFF ));
						/* CJK */
						$v_numeric = mb_encode_numericentity( $v_numeric, array ( 0x3400, 0x9FFF, 0, 0xFFFF ));
						/* Hangul */
						$v_numeric = mb_encode_numericentity( $v_numeric, array ( 0xAC00, 0xD7AF, 0, 0xFFFF ));
						$v_numeric = intval( str_replace( '&#', '', str_replace( ';', '', $v_numeric ) ) );
						if ( ($v_numeric >= 0x3040 && $v_numeric <= 0x312F)
								|| ($v_numeric >= 0x3400 && $v_numeric <= 0x9FFF)
								|| ($v_numeric >= 0xAC00 && $v_numeric <= 0xD7AF)
						)
						{
							$a_keywords[$k] = '%' . $v . '%';
						}
					}
				}

				/* */
				$sql_word_srch = "k.word_text IN ('" . implode( "','", $a_keywords ) . "')";
				$sql_table_match = ', `' . $tmp['arDictParam'][$id_dict]['tablename'] . '` as t';

				/* Main search query */
				$sql = $oSqlQ->getQ( 'srch-word-cnt-phrase', $sql_table_match, $id_dict, $sql_term_match, $sql_word_srch, $sys['time_now_db'], $sys['time_now_db'] );

				/* */
				$arSql = $oDb->sqlExec( $sql );

				/* Re-organize search results per dictionary */
				$i_cnt = 0;

				/* SEF mode */
				switch ( $sys['pages_link_mode'] )
				{
					case GW_PAGE_LINK_NAME:
						$term_field = 'term';
						break;
					case GW_PAGE_LINK_URI:
						$term_field = 'term_uri';
						break;
					default:
						$term_field = 'term_id';
						break;
				}

#				prn_r( $arSql );
#				exit;


				/* Now sort search results */
				foreach ( $tmp['a_results_temp'] as $id_dict_results => $a_results )
				{
					/* Get stopwords per dictionary */
					$a_current_dict_params = gw_get_dict_param($id_dict_results );
					$a_stopwords = gw_get_stopwords( $a_current_dict_params );
					$a_keywords_diff = gw_array_exclude( $a_keywords, $a_stopwords );

					$tmp['intKeywords'] = sizeof( $a_keywords_diff );
					$tmp['arResults'][$id_dict_results] = array ( );

					foreach ($a_results as $rK => $id_terms)
					{
						/* Collect matched Term IDs */
						$tmp['arResults'][$id_dict_results][] = $rK;
						$tmp['arCache']['found']++;
						$i++;
					}
					/* */
					$tmp['arResults'][$id_dict_results] = implode( ',', $tmp['arResults'][$id_dict_results] );

					if ( $tmp['arResults'][$id_dict_results] == '' )
					{
						unset( $tmp['arResults'][$id_dict_results] );
					}
				}
			}
		}

#		prn_r( $sql );
#		prn_r( $tmp );
#		exit;

		/* Collect data for search log */
		$q_search['id_field'] = $tmp['arCache']['srch_settings']['in'];

		/* Search datetime */
		$tmp['arCache']['srch_date'] = $sys['time_now_gmt_unix'];

		/* Save collected Term IDs */
		$tmp['arCache']['srch_settings']['results'] = & $tmp['arResults'];

		/* Save real search time (SQL + PHP) */
		$tmp['arCache']['srch_settings']['time'] = sprintf( "%1.5f", $oTm->end() );

		/* Encode search results */
		$tmp['arCache']['srch_settings'] = serialize( $tmp['arCache']['srch_settings'] );

		/* ----------------------------------------------- */
		/* Save search results */
#		prn_r( $tmp['arCache'] );
		$oDb->sqlExec( gw_sql_replace( $tmp['arCache'], $sys['tbl_prefix'] . 'search_results' ), '', 0 );
	}

	#prn_r( unserialize( $tmp['arCache']['srch_settings'] ), __LINE__ . ' ' . __FILE__ );
	#prn_r( $tmp['arResults'], __LINE__ . ' ' . __FILE__ );
	#prn_r( $oDb->query_array );
	#prn_r( $id_term_redirect );
	#exit;

	/* Write search log */
	if ( GW_IS_BROWSE_WEB && $sys['is_log_search'] )
	{
		$q_search['id_dict'] = $arDictParam['id'];
		$q_search['found'] = $tmp['arCache']['found'];
		$q_search['date_created'] = $sys['time_now_gmt_unix'];
		$q_search['ip_long'] = $oFunc->ip2int( REMOTE_IP );
		$q_search['q'] = $tmp['arCache']['q'];
		$sql = gw_sql_insert( $q_search, $sys['tbl_prefix'] . 'stat_search' );
		$oDb->sqlExec( $sql );
	}

	/* Use the collected results; srch_settings has already been serialized. */
	if (GW_IS_BROWSE_WEB && $a_search_params['adv'] === 'phrase' && $tmp['arCache']['found'] === 1) {
		$id_dict = array_key_first($tmp['arResults']);
		$term_target = $id_term_redirect ?: $tmp['arResults'][$id_dict];
		gwtk_header(
			$sys['server_proto'] . $sys['server_host'] . $oHtml->url_normalize(
				$sys['page_index'] . '?' .
				GW_ACTION . '=' . GW_T_TERM . '&' .
				GW_ID_DICT . '=' . $tmp['arDictParam'][$id_dict]['uri'] . '&' .
				GW_TARGET . '=' . urlencode($term_target)
			),
			$sys['is_delay_redirect'],
			__FILE__,
			__LINE__
		);
	}
	$tmp['redirect_url'][] = 'id_srch=' . $tmp['arCache']['id_srch'];
	$tmp['redirect_url'][] = GW_ACTION . '=' . GW_A_SEARCH;
	$tmp['redirect_url'][] = 'p=1';

	if ( isset( $gw_this['vars']['note_afterpost'] ) )
	{
		$tmp['redirect_url'][] = 'note_afterpost=' . urlencode( $gw_this['vars']['note_afterpost'] );
	}
	/* */
	foreach ($sys['ar_url_append'] as $k => $v)
	{
		$tmp['redirect_url'][] = $k . '=' . $v;
	}
#	prn_r( $tmp );
#	exit;
	/* Redirect to saved search results */
	gwtk_header( $oHtml->url_normalize( $sys['server_proto'] . $sys['server_host'] . $page_index . '?' . implode( '&', $tmp['redirect_url'] ) ), $sys['is_delay_redirect'] );
}


/**
 * Render a saved search page using current publication statuses for public results.
 */
function gw_search_results ( $id_srch, $p, $id_dict = 0 )
{
	global $oDb, $oSqlQ, $oHtml, $oFunc, $oL, $oSess, $oTpl;
	global $sys, $strict, $gw_this, $ar_theme;
	global $arTplVars, $arDictParam;
	$strA = ['found' => 0, 'found_total' => 0, 'q' => '', 'cur_id_dict' => 0, 'hits' => 0, 'time' => 0];
	if (!gw_is_valid_search_id($id_srch)) {
		return $strA;
	}
	if ( (mt_rand() % 100) < $sys['prbblty_tasks'] )
	{
		/* Clean old search results */
		gw_search_cleanup();
	}
# header('Content-Type: text/html; charset=UTF-8');
	/* Fetch saved results and their localized preview labels in one query. */
	$locale = $gw_this['vars'][GW_LANG_I] . '-' . $gw_this['vars']['lang_enc'];
	$preview_abbr_sql = $oSqlQ->getQ('preview-abbr-select', gw_text_sql($locale));
	$arSql = $oDb->sqlExec($oSqlQ->getQ('srch-result-id', $preview_abbr_sql, $id_srch));
	$arSql = $arSql[0] ?? [];
	$preview_abbr = gw_decode_preview_abbr($arSql['preview_abbr'] ?? null);
	unset($arSql['preview_abbr']);
	/* insert all settings into the common array */
	$settings = @unserialize($arSql['srch_settings'] ?? '', ['allowed_classes' => false]);
	if (is_array($settings)) {
		$arSql = array_merge($arSql, $settings);
	}
	$arSql = array_merge( $strA, $arSql );
	if (GW_IS_BROWSE_WEB && !empty($arSql['results'])) {
		/* Saved IDs can include terms that are no longer published. Filter before counting and paging. */
		$arSql['found'] = 0;
		foreach ($arSql['results'] as $dict_id => $term_ids) {
			$dict_params = gw_get_dict_param($dict_id);
			if (empty($dict_params) || $term_ids === '') {
				unset($arSql['results'][$dict_id]);
				continue;
			}

			$term_ids = implode(',', array_map('intval', explode(',', $term_ids)));
			$visible_terms = $oDb->sqlExec($oSqlQ->getQ('get-published-term-ids', $dict_params['tablename'], $term_ids));
			if (empty($visible_terms)) {
				unset($arSql['results'][$dict_id]);
				continue;
			}

			$arSql['results'][$dict_id] = implode(',', array_column($visible_terms, 'term_id'));
			$arSql['found'] += count($visible_terms);
		}
	}
	/* No results */
	if ( empty( $arSql ) || !$arSql['found'] )
	{
		$oTpl->addVal( 'v:search_time', sprintf( "%1.3f", $arSql['time'] ) );
		$oTpl->addVal( 'v:q', $arSql['q'] );
		return $arSql;
	}
	unset( $arSql['srch_settings'] );
	/* */
#prn_r($arSql, __LINE__.' '.__FILE__);
	/* */
	$arResults = array ( );
	/* get Dictionary IDs */
	$arSql['arDictIds'] = array_keys( $arSql['results'] );
	$arSql['found_total'] = $arSql['found'];
	/* If requested dictionary is not in the search results, then reset to 0 */
	$id_dict = in_array( $id_dict, $arSql['arDictIds'] ) ? $id_dict : 0;
	$cnt_dict = 1;
	/* Go for each dictionary */
	foreach ($arSql['results'] as $dictK => $id_terms)
	{
		$tmp['arDictParam'][$dictK] = gw_get_dict_param($dictK );
		if ( $cnt_dict == 1 )
		{
			/* Selected first dictionary from search results. Used in navigation for search results.
			  If no dictionary ID specified, select the first ID from $arSql['results'].
			  Otherwise use specified ID.
			 */
			$id_dict = ($id_dict == 0) ? $dictK : $id_dict;
			$arSql['found'] = sizeof( explode( ',', $arSql['results'][$id_dict] ) );
			$str_terms = $arSql['results'][$id_dict];
		}
		$cnt_dict++;
	}
	$str_compare = str_replace( array ( '*', '?' ), array ( '', '' ), $arSql['q'] );

	$arDictParam = $tmp['arDictParam'][$id_dict];

	/* */
	if ( !isset( $arDictParam['az_sql'] ) )
	{
		/* 1.8.7: Sorting order */
		$arDictParam['az_sql'] = $arDictParam['az_order'] = '';
		/* 1.8.7: Select custom alphabetic order */
		if ( $arDictParam['id_custom_az'] > 1 )
		{
			$arAz = $oDb->sqlExec( $oSqlQ->getQ( 'get-custom_az-int', $arDictParam['id_custom_az'] ) );
			/* A part of SQL-request for listing terms */
			$sql_az = '';
			$ar_az = array ( );
			foreach ($arAz as $k => $v)
			{
				$ar_az[] = $v['value'];
			}
			if ( !empty( $ar_az ) )
			{
				$arDictParam['az_order'] = implode( ', ', $ar_az );
				$arDictParam['az_sql'] = ' FIELD( t.term_a, ' . $arDictParam['az_order'] .
						'), FIELD( t.term_b,' . $arDictParam['az_order'] .
						'), FIELD( t.term_c, ' . $arDictParam['az_order'] .
						'), FIELD( t.term_d, ' . $arDictParam['az_order'] .
						'), FIELD( t.term_e, ' . $arDictParam['az_order'] .
						'), FIELD( t.term_f, ' . $arDictParam['az_order'] . '), ';
			}
		}
	}
	/* Get founded terms in selected dictionary */
	if ( GW_IS_BROWSE_ADMIN )
	{
		$arResults = $oDb->sqlExec(
						$oSqlQ->getQ( 'get-terms-in-adm', $tmp['arDictParam'][$id_dict]['tablename'], $str_terms, $arDictParam['az_sql'],
								$oDb->prn_limit( $arSql['found'], $p, $tmp['arDictParam'][$id_dict]['page_limit_search'] ) ) );
	}
	else
	{
		$page_limit = $arDictParam['page_limit_search'];
		if ($p < 1 || $p > ceil($arSql['found'] / $page_limit)) {
			$p = $gw_this['vars']['p'] = 1;
		}
		$arResults = $oDb->sqlExec(
						$oSqlQ->getQ( 'get-terms-in', $str_compare, $str_compare, $str_compare, $str_compare, $tmp['arDictParam'][$id_dict]['tablename'], $str_terms, $arDictParam['az_sql'],
								$oDb->prn_limit( $arSql['found'], $p, $page_limit ) ) );
	}
#prn_r( $arResults );
	/* change global variables */
	$gw_this['vars'][GW_ID_DICT] = $id_dict;
	$arDictParam = $tmp['arDictParam'][$id_dict];
	if ( empty( $arResults ) )
	{
		$arSql['found_total'] = 0;
		return $arSql;
	}
	/* $id_dict is active */
	// --------------------------------------------------------
	// Settings for HTML-form
	// --------------------------------------------------------
#	$tpl_srch = new gwTemplate;
	// allow multilingual_vars
	gw_addon_multilingual_vars( '', 'oTpl' );
	//
	if ( GW_IS_BROWSE_ADMIN )
	{
		/* Save search query */
		$oSess->user_set( 'id_search', $id_srch );
		$oSess->user_set( 'q', $arSql['q'] );
		$oSess->user_set( 'in', $arSql['in'] );
		$oSess->user_set( 'srch_adv', $arSql['srch_adv'] );
		$oSess->user_set( 'srch_by', $arSql['srch_by'] );
		$page_index = $sys['page_admin'];
#		$oTpl->addVal( "v:search_time",   sprintf("%1.5f", $arQ['time']) );

		$oTpl->addVal( 'l:1072', $oL->m( '1072' ) );
		$oTpl->addVal( 'l:1071', $oL->m( '1071' ) );
		$oTpl->addVal( 'l:1320', $oL->m( '1320' ) );
		$oTpl->addVal( 'l:is_0', $oL->m( 'is_0' ) );
		$oTpl->addVal( 'l:is_1', $oL->m( 'is_1' ) );
		$oTpl->addVal( 'l:3_remove', $oL->m( '3_remove' ) );
		$oTpl->addVal( 'l:select_on', $oL->m( 'select_on' ) );
		$oTpl->addVal( 'l:select_off', $oL->m( 'select_off' ) );
	}
	else
	{
		$page_index = $sys['page_index'];
		$oTpl->addVal( 'v:search_time', sprintf( "%1.3f", $arSql['time'] ) );
	}
	$a_search_params['adv'] = & $arSql['srch_adv'];
	$a_search_params['by'] = & $arSql['srch_by'];
	$a_search_params['adv'] = & $arSql['srch_adv'];

	/* Web only */
	$arTplVars['srch']['v:chk_srch_in_term'] = '';
	$arTplVars['srch']['v:chk_srch_in_defn'] = '';
	$arTplVars['srch']['v:chk_srch_in_both'] = '';
	$arTplVars['srch']['v:chk_srch_in_term_unapproved'] = '';
	$arTplVars['srch']['v:chk_srch_in_term_incomplete'] = '';
	$arTplVars['srch']['v:chk_srch_in_term_removed'] = '';
	$arTplVars['srch']['v:chk_srch_in_term_approved'] = '';
	$arTplVars['srch']['v:chk_srch_in_term_status_approved'] = '';
	if ( $arSql['in'] == -1 )
	{
		$arTplVars['srch']['v:chk_srch_in_both'] = ' checked="checked"';
	}
	elseif ( $arSql['in'] == 0 )
	{
		$arTplVars['srch']['v:chk_srch_in_defn'] = ' checked="checked"';
	}
	elseif ( $arSql['in'] == 1 )
	{
		$arTplVars['srch']['v:chk_srch_in_term'] = ' checked="checked"';
	}
	elseif ( $arSql['in'] == 100 )
	{
		$arTplVars['srch']['v:chk_srch_in_term_unapproved'] = ' selected="selected"';
	}
	elseif ( $arSql['in'] == 101 )
	{
		$arTplVars['srch']['v:chk_srch_in_term_incomplete'] = ' selected="selected"';
	}
	elseif ( $arSql['in'] == 102 )
	{
		$arTplVars['srch']['v:chk_srch_in_term_removed'] = ' selected="selected"';
	}
	elseif ( $arSql['in'] == 103 )
	{
		$arTplVars['srch']['v:chk_srch_in_term_approved'] = ' selected="selected"';
	}
	elseif ( $arSql['in'] == 104 )
	{
		$arTplVars['srch']['v:chk_srch_in_term_status_approved'] = ' selected="selected"';
	}
	/* make preview */
	$arA = gw_sql2defnpreview($arResults, $preview_abbr);
	/* */
	$oHtml->setTag( 'a', 'style', 'text-decoration:underline' );
	/* Resort dictionaries in alphabetic order */
	$arQ['arDictIdsSorted'] = array ( );
	foreach ($arSql['arDictIds'] as $k => $v_id_dict)
	{
		$arSql['arDictIdsSorted'][$v_id_dict]['id'] = $tmp['arDictParam'][$v_id_dict]['id'];
		$arSql['arDictIdsSorted'][$v_id_dict]['title'] = $tmp['arDictParam'][$v_id_dict]['title'];
	}
	unset( $arSql['arDictIds'] );
	ksort( $arSql['arDictIdsSorted'] );
	$cnt_dicts = sizeof( $arSql['arDictIdsSorted'] );
	$tmp['dict_href'][1] = 'a=' . GW_A_SEARCH;
	$tmp['dict_href'][3] = 'id_srch=' . $id_srch;
	$tmp['dict_href'][4] = 'p=1';
	$cnt = 1;
	foreach ($arSql['arDictIdsSorted'] as $k1 => $arV)
	{
		$str_found_dict = $k1;
		/* prepare the list of dictionaries with link to search results */
		$oTpl->tmp['d']['list_dict'][$k1]['v:found_dict'] = sizeof( explode( ',', $arSql['results'][$arV['id']] ) );
		if ( !isset( $gw_this['cookie']['gw_visualtheme'] ) || $gw_this['cookie']['gw_visualtheme'] == '' )
		{
			$tmp['dict_href'][5] = 'visualtheme=' . $sys['visualtheme'];
		}
		if ( !isset( $gw_this['cookie']['gw_' . GW_LANG_I] ) || $gw_this['cookie']['gw_' . GW_LANG_I] == '' )
		{
			$tmp['dict_href'][6] = GW_LANG_I . '=' . $gw_this['vars'][GW_LANG_I];
		}
		/* link to Dictionary ID for search results */
		$tmp['dict_href'][2] = GW_ID_DICT . '=' . $arV['id'];
		$arV['title'] = strip_tags( $arV['title'] );
		$oTpl->tmp['d']['list_dict'][$k1]['url:dict_url_search'] = $oHtml->a( $page_index . '?' . implode( '&', $tmp['dict_href'] ), $arV['title'] );

		/* unlink current dictionary */
		if ( $arV['id'] == $id_dict && isset( $ar_theme['txt_linkmarker'] ) )
		{
			$oTpl->tmp['d']['list_dict'][$k1]['url:dict_url_search'] = $ar_theme['txt_linkmarker'] . $arV['title'];
			$arSql['cur_dict_title'] = $arV['title'];
			$arSql['cur_id_dict'] = $tmp['arDictParam'][$arV['id']]['uri'];
		}
		/* text delimiter for the list of dictionaries */
		$oTpl->tmp['d']['list_dict'][$k1]['v:delimeter'] = ', ';
		if ( $cnt == $cnt_dicts )
		{
			$oTpl->tmp['d']['list_dict'][$k1]['v:delimeter'] = '';
		}
		$cnt++;
	}
	$oHtml->setTag( 'a', 'style', '' );
	$cnt = 0;
#	prn_r( $arA );
	/* For each re-formated results */
	foreach ($arA as $k1 => $v1)
	{
		$arDictParam = gw_get_dict_param($v1['d_id'] );

		/* Collect data for template */
		$oTpl->tmp['d']['search_item'][$k1]['v:term_number'] = (($p - 1) * $arDictParam['page_limit_search']) + $k1 + 1;

		$oTpl->tmp['d']['search_item'][$k1]['v:id_term'] = $v1['t_id'];
		if ( GW_IS_BROWSE_ADMIN )
		{
			$id_status = isset($v1['id_status']) ? (int) $v1['id_status'] : (int) $v1['is_active'];
			$oTpl->tmp['d']['search_item'][$k1]['v:status'] = function_exists('gw_term_status_badge')
				? gw_term_status_badge($id_status)
				: '';
			/* Term is removed */
			if ( $v1['is_active'] == 3 )
			{
				$oTpl->tmp['d']['search_item'][$k1]['v:term'] = text_highlight( $v1['term'], $arSql['q'] );
				$oTpl->tmp['d']['search_item'][$k1]['v:checkbox'] = '<input onchange="term_selected(this.value)" id="id-term-' . $v1['t_id'] . '" name="arPost[ar_id][]" type="checkbox" value="' . $v1['t_id'] . '" />';
				$oTpl->tmp['d']['search_item'][$k1]['url:term_edit'] = '';
				$oTpl->tmp['d']['search_item'][$k1]['url:term_remove'] = '';
			}
			else
			{
				$oTpl->tmp['d']['search_item'][$k1]['v:term'] = $oHtml->a( $page_index
								. '?' . GW_ACTION . '=' . GW_A_EDIT . '&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $v1['d_id']
								. '&tid=' . $v1['t_id'],
								text_highlight( $v1['term'], $arSql['q'] )
				);
				$oTpl->tmp['d']['search_item'][$k1]['v:checkbox'] = '<input onchange="term_selected(this.value)" id="id-term-' . $v1['t_id'] . '" name="arPost[ar_id][]" type="checkbox" value="' . $v1['t_id'] . '" />';
				$oTpl->tmp['d']['search_item'][$k1]['url:term_edit'] = '<span class="actions-third">' . $oHtml->a( $page_index
								. '?' . GW_ACTION . '=' . GW_A_EDIT . '&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $v1['d_id']
								. '&tid=' . $v1['t_id'], $oL->m( '3_edit' ) ) . '</span>';

				$oHtml->setTag( 'a', 'onclick', 'return confirm(\'' . $oL->m( '3_remove' ) . ': &quot;' . htmlspecialchars( $v1['term_text'] ) . '&quot;. ' . $oL->m( '9_remove' ) . '\' )' );
				$oHtml->setTag( 'a', 'class', 'submitdel' );
				$oTpl->tmp['d']['search_item'][$k1]['url:term_remove'] = '<span class="actions-third">' . $oHtml->a( $page_index
								. '?' . GW_ACTION . '=' . GW_A_REMOVE . '&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $v1['d_id'] . '&isConfirm=1&arPost[is_save_history]=1&arPost[after]=' . GW_AFTER_SRCH_BACK
								. '&tid=' . $v1['t_id'] . '&' . gw_csrf_url_param(), $oL->m( '3_remove' ) ) . '</span>';
				$oHtml->setTag( 'a', 'class', '' );
				$oHtml->setTag( 'a', 'onclick', '' );
			}
			/* Check permissions */
#prn_r( $v1['id_user'] );
			if ( ($v1['id_user'] != $oSess->id_user) && !$oSess->is( 'is-terms' ) )
			{
				$oTpl->tmp['d']['search_item'][$k1]['url:term_remove'] = '';
				$oTpl->tmp['d']['search_item'][$k1]['url:term_edit'] = '';
				$oTpl->tmp['d']['search_item'][$k1]['v:checkbox'] = '';
				$oTpl->tmp['d']['search_item'][$k1]['v:term'] = text_highlight( $v1['term'], $arSql['q'] );
			}
		}
		else
		{
			/* highlighted link from search results */
			if ( trim( $v1['defn'] ) == '' )
			{
				$oTpl->tmp['d']['search_item'][$k1]['v:term'] = text_highlight( $v1['term_text'], $arSql['q'], 'UTF-8' );
			}
			else
			{
				$oTpl->tmp['d']['search_item'][$k1]['v:term'] = $oHtml->a( $v1['href'], text_highlight( $v1['term_text'], $arSql['q'], 'UTF-8' ) );
			}
			/* links to edit and remove term */
			/* not in use */
			if ( is_object( $oSess ) && $oSess->is( 'is-terms', $arDictParam['id'] ) )
			{
				$oTpl->tmp['d']['search_item'][$k1]['url:term_edit'] = $oHtml->a( $sys['page_admin']
								. '?' . GW_ACTION . '=' . GW_A_EDIT . '&' . GW_TARGET . '=' . GW_T_TERM . '&id=' . $v1['d_id']
								. '&tid=' . $v1['t_id'], $oL->m( '3_edit' ) );
				$oTpl->tmp['d']['search_item'][$k1]['url:term_remove'] = $oHtml->a( $sys['page_admin']
								. '?' . GW_ACTION . '=' . GW_A_REMOVE . '&' . GW_TARGET . '=' . GW_T_TERM . '&id=' . $v1['d_id']
								. '&tid=' . $v1['t_id'], $oL->m( '3_remove' ) );
			}
		}
		$oTpl->tmp['d']['search_item'][$k1]['v:defn'] = gw_highlight_search_preview($v1['defn'], $arSql['q']);
		$cnt++;
	}
	$oTpl->addVal( 'v:cnt_term_start', (($p - 1) * $arDictParam['page_limit_search']) + 1 );
	$oTpl->addVal( 'v:cnt_term_end', (($p - 1) * $arDictParam['page_limit_search']) + $cnt );

	$oTpl->addVal( 'l:1371', $oL->m( 1371 ) );
	$oTpl->addVal( 'l:1372', $oL->m( 1372 ) );
	$oTpl->addVal( 'l:1373', $oL->m( 1373 ) );

	if ( GW_IS_BROWSE_WEB && $ar_theme['columns'] > 1 )
	{
		include_once( $sys['path_gwlib'] . '/class.cells_tpl.php' );
		$oCells = new gw_cells_tpl();
		$oCells->class_tpl = $sys['class_tpl'];
		$oCells->tpl = 'tpl_cells_term';
		$oCells->id_theme = $gw_this['vars']['visualtheme'];
		$oCells->arK = & $oTpl->tmp['d']['search_item'];
		$oCells->X = $ar_theme['columns'];
		$oCells->Y = $sys['page_limit'];
		$oCells->int_page = $gw_this['vars']['p'];
		$oCells->is_odd = 1;
		$oCells->tSpacing = 1;
		$oCells->tPadding = 0;
		$oCells->tAttrClass = 'tbl-browse';
		$oTpl->addVal( 'block:columns', $oCells->output() );
		$oTpl->tmp['d']['list_item'] = array ( );
	}
	else if ( GW_IS_BROWSE_WEB )
	{
		$oTpl->tmp['d']['if:one_column'] = true;
	}
	return $arSql;
}


/**
 * Cleans search results table.
 * Removes old queries
 */
function gw_search_cleanup ()
{
	global $oDb, $oSqlQ, $sys;
	$sql = sprintf( 'DELETE FROM `%s` WHERE srch_date < %d',
					$sys['tbl_prefix'] . 'search_results',
					$sys['time_now_gmt_unix'] - ($sys['max_days_searchcache'] * 24) * 3600 );
	$oDb->sqlExec( $sql );
	$sql = sprintf( 'DELETE FROM `%s` WHERE date_created < %d',
					$sys['tbl_prefix'] . 'stat_search',
					$sys['time_now_gmt_unix'] - ($sys['max_days_searchlog'] * 24) * 3600 );
	$oDb->sqlExec( $sql );
	$oDb->sqlExec( 'CHECK TABLE `' . $sys['tbl_prefix'] . 'stat_search`' );
}

/**
 * Highlight search terms in a definition preview while keeping translation labels and flags intact.
 *
 * @param string $defn Rendered preview HTML from gw_sql2defnpreview().
 * @param string $query User search query string.
 *
 * @return string Highlighted HTML preview.
 */
function gw_highlight_search_preview(string $defn, string $query): string
{
	if (!str_contains($defn, 'trns-preview-label')) {
		return text_highlight($defn, $query, 'UTF-8');
	}

	$tokens = [];
	$digits = ["\x02", "\x03", "\x04", "\x05"];
	$masked = preg_replace_callback(
		'/<span class="trns-preview-label">(?:<img class="trns-flag[^"]*"[^>]*\/>)?[^<]*<\/span>/u',
		static function (array $match) use (&$tokens, $digits): string {
			$index = count($tokens);
			$encoded = '';
			$value = $index;
			do {
				$encoded = $digits[$value & 3] . $encoded;
				$value >>= 2;
			} while ($value > 0);
			$placeholder = "\x06" . $encoded . "\x07";
			$tokens[$placeholder] = $match[0];
			return $placeholder;
		},
		$defn
	);

	$highlighted = text_highlight((string) $masked, $query, 'UTF-8');

	return empty($tokens)
		? $highlighted
		: str_replace(array_keys($tokens), array_values($tokens), $highlighted);
}
