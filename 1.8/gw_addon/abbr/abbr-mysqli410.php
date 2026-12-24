<?php
$tmp['ar_queries'] = array(
	'get-abbr-base-info' => 'SELECT a.id_abbr, a.id_dict, a.id_group, a.flag_code, a.is_active
				FROM `'.gw_get_tbl_name('abbr').'` AS a
				WHERE a.id_abbr = "%d"
				LIMIT 1
			',
	'get-abbr-all-phrases' => 'SELECT b.id_abbr_phrase, b.id_lang, b.abbr_short, b.abbr_long
				FROM `'.gw_get_tbl_name('abbr_phrase').'` AS b
				WHERE b.id_abbr = "%d"
				ORDER BY b.id_lang
			',
	'get-abbr-browse' => 'SELECT a.id_abbr, a.is_active, a.flag_code, b.id_abbr_phrase, b.id_lang, b.abbr_short, b.abbr_long, l.locale_code
				FROM `'.gw_get_tbl_name('abbr').'` AS a
				LEFT JOIN `'.gw_get_tbl_name('abbr_phrase').'` AS b ON a.id_abbr = b.id_abbr
				LEFT JOIN `'.gw_get_tbl_name('languages').'` AS l ON l.id_lang = b.id_lang
				WHERE a.id_group = "%d"
				ORDER BY a.id_abbr, l.locale_code
			',
);
