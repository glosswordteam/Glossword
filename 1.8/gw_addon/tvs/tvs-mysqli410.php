<?php
$tmp['ar_queries'] = [
    'get-tvs-languages' => 'SELECT l.id_lang, l.locale_code, l.lang_name, l.lang_native, l.is_active,
				COUNT(tv.id_pid) AS cnt_translated
				FROM `' . $sys['tbl_prefix'] . 'languages` AS l
				LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv
					ON tv.id_lang = l.id_lang AND TRIM(tv.tv_value) <> ""
				GROUP BY l.id_lang, l.locale_code, l.lang_name, l.lang_native, l.is_active
				ORDER BY l.id_lang
			',
    'get-tvs-total' => 'SELECT COUNT(*) AS cnt FROM `' . gw_get_tbl_name('pid') . '`',
    'get-tvs-count' => 'SELECT COUNT(DISTINCT p.id_pid) AS cnt
				FROM `' . $sys['tbl_prefix'] . 'pid` AS p
				LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv2
					ON tv2.id_pid = p.id_pid AND tv2.id_lang = "%d"
				%s
			',
    'get-tvs-list' => 'SELECT p.id_pid, p.phrase_key,
				tv1.tv_value AS tv_value1, tv2.tv_value AS tv_value2,
				GROUP_CONCAT(DISTINCT pm.meta_value ORDER BY pm.id_meta SEPARATOR ", ") AS topic
				FROM `' . $sys['tbl_prefix'] . 'pid` AS p
				LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv1
					ON tv1.id_pid = p.id_pid AND tv1.id_lang = "%d"
				LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv2
					ON tv2.id_pid = p.id_pid AND tv2.id_lang = "%d"
				LEFT JOIN `' . $sys['tbl_prefix'] . 'pid_meta` AS pm
					ON pm.id_pid = p.id_pid AND pm.meta_type = "topic"
				%s
				GROUP BY p.id_pid, p.phrase_key, tv1.tv_value, tv2.tv_value
				ORDER BY p.phrase_key
				LIMIT %d, %d
			',
    'get-tvs-count-search' => 'SELECT COUNT(*) AS cnt
					FROM `' . $sys['tbl_prefix'] . 'pid` AS p
					LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv1
						ON tv1.id_pid = p.id_pid AND tv1.id_lang = "%d"
					LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv2
						ON tv2.id_pid = p.id_pid AND tv2.id_lang = "%d"
					WHERE (
						LOWER(p.phrase_key) REGEXP "%s"
						OR LOWER(p.phrase_key) REGEXP "%s"
						OR LOWER(tv1.tv_value) REGEXP "%s"
						OR LOWER(tv1.tv_value) REGEXP "%s"
						OR LOWER(tv2.tv_value) REGEXP "%s"
						OR LOWER(tv2.tv_value) REGEXP "%s"
						OR EXISTS (
							SELECT 1 FROM `' . $sys['tbl_prefix'] . 'pid_meta` AS pms
							WHERE pms.id_pid = p.id_pid
								AND pms.meta_type = "topic"
								AND (LOWER(pms.meta_value) REGEXP "%s" OR LOWER(pms.meta_value) REGEXP "%s")
						)
					)
					%s
				',
    'get-tvs-list-search' => 'SELECT p.id_pid, p.phrase_key,
					tv1.tv_value AS tv_value1, tv2.tv_value AS tv_value2,
					GROUP_CONCAT(DISTINCT pm.meta_value ORDER BY pm.id_meta SEPARATOR ", ") AS topic
					FROM `' . $sys['tbl_prefix'] . 'pid` AS p
					LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv1
						ON tv1.id_pid = p.id_pid AND tv1.id_lang = "%d"
					LEFT JOIN `' . $sys['tbl_prefix'] . 'tvs` AS tv2
						ON tv2.id_pid = p.id_pid AND tv2.id_lang = "%d"
					LEFT JOIN `' . $sys['tbl_prefix'] . 'pid_meta` AS pm
						ON pm.id_pid = p.id_pid AND pm.meta_type = "topic"
					WHERE (
						LOWER(p.phrase_key) REGEXP "%s"
						OR LOWER(p.phrase_key) REGEXP "%s"
						OR LOWER(tv1.tv_value) REGEXP "%s"
						OR LOWER(tv1.tv_value) REGEXP "%s"
						OR LOWER(tv2.tv_value) REGEXP "%s"
						OR LOWER(tv2.tv_value) REGEXP "%s"
						OR EXISTS (
							SELECT 1 FROM `' . $sys['tbl_prefix'] . 'pid_meta` AS pms
							WHERE pms.id_pid = p.id_pid
								AND pms.meta_type = "topic"
								AND (LOWER(pms.meta_value) REGEXP "%s" OR LOWER(pms.meta_value) REGEXP "%s")
						)
					)
					%s
					GROUP BY p.id_pid, p.phrase_key, tv1.tv_value, tv2.tv_value
					ORDER BY p.phrase_key
					LIMIT %d, %d
				',
    'get-tvs-pid' => 'SELECT p.id_pid
				FROM `' . $sys['tbl_prefix'] . 'pid` AS p
				WHERE p.id_pid = "%d"
				LIMIT 1
			',
    'get-tvs-variant' => 'SELECT tv.id_pid, tv.tv_value
				FROM `' . $sys['tbl_prefix'] . 'tvs` AS tv
				WHERE tv.id_pid = "%d"
				AND tv.id_lang = "%d"
				LIMIT 1
			',
    'get-tvs-export' => 'SELECT p.phrase_key, tv.tv_value,
				(SELECT MIN(pm.meta_value) FROM `' . gw_get_tbl_name('pid_meta') . '` AS pm
					WHERE pm.id_pid = p.id_pid AND pm.meta_type = "topic") AS topic
				FROM `' . gw_get_tbl_name('tvs') . '` AS tv
				JOIN `' . gw_get_tbl_name('pid') . '` AS p ON p.id_pid = tv.id_pid
				WHERE tv.id_lang = "%d"
			',
];
