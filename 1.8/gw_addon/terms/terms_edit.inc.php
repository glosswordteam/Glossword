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
/* Included from $oAddonAdm->alpha(); */

global $arDictParam;

/* Mass term actions */
$ar_query = [];
#$this->sys['isDebugQ'] = 1;

if (isset($this->gw_this['vars']['arPost']['is_all'])) {
    /* Check for permission */
    $sql_where = ($this->oSess->is('is-terms') ? '' : ' WHERE `id_user` = "' . $this->oSess->user_get('id_user') . '"');

    /* Do something with all terms */
    $mass_status = gw_term_mass_status($this->gw_this['vars']['arPost']);
    if ($mass_status !== null) {
        $sql = 'UPDATE `%s` SET `id_status` = "' . $mass_status . '"' . $sql_where;
        $ar_query[] = sprintf($sql, $arDictParam['tablename']);
        $ar_query[] = 'UPDATE `' . gw_get_tbl_name('history_terms') . '` SET `id_status` = ' . $mass_status
            . ' WHERE `id_dict` = ' . (int) $arDictParam['id']
            . ($sql_where !== '' ? ' AND `id_user` = ' . (int) $this->oSess->user_get('id_user') : '');

        /* Record per-term status transitions for the audit log.
           Skip rows whose status did not actually change. */
        $ar_sql_current = $this->oDb->sqlExec(
            sprintf('SELECT `id`, `id_status` FROM `%s`' . $sql_where, $arDictParam['tablename'])
        );
        if (is_array($ar_sql_current)) {
            $user_id_now = (int) $this->oSess->user_get('id_user');
            $time_now = (int) $this->sys['time_now_gmt_unix'];
            foreach ($ar_sql_current as $ar_row) {
                $history_sql = gw_record_status_history(
                    (int) $arDictParam['id'],
                    (int) $ar_row['id'],
                    (int) $mass_status,
                    $user_id_now,
                    $time_now,
                    'mass_all',
                    (int) $ar_row['id_status']
                );
                if ($history_sql !== '') {
                    $ar_query[] = $history_sql;
                }
            }
        }
    } elseif (isset($this->gw_this['vars']['arPost']['selected_term_move'])) {
        $arDictParamSource = gw_get_dict_param($this->gw_this['vars']['arPost']['id_source']);
        /* Move all terms */
        /*
            1. Add term to Target dictionary
            2. Update gw_wordmap
            3. Update gw_map_user_to_term
            4. Remove term from Source
        */
        $sql = 'SELECT * FROM `%s` ' . $sql_where;
        $arSql = $this->oDb->sqlExec(sprintf($sql, $arDictParamSource['tablename']));
        $id_term = $this->oDb->NextId($arDictParam['tablename'], 'id');
        foreach ($arSql as $k1 => $arV) {
            $ar_q = [];
            $id_term_prev = $arV['id'];
            $arV['id'] = $id_term;
            $ar_q[] = gw_sql_insert($arV, $arDictParam['tablename']);
            $q1['term_id'] = $arV['id'];
            $q1['dict_id'] = $arDictParam['id'];
            $ar_q[] = gw_sql_update($q1, TBL_WORDMAP, sprintf('term_id = "%d" AND dict_id = "%d"', $id_term_prev, $arDictParamSource['id']));
            $ar_q[] = gw_sql_update($q1, TBL_MAP_USER_TERM, sprintf('term_id = "%d" AND dict_id = "%d"', $id_term_prev, $arDictParamSource['id']));
            $ar_q[] = gw_sql_update(
                ['id_term' => $arV['id'], 'id_dict' => $arDictParam['id']],
                gw_get_tbl_name('status_history'),
                sprintf('`id_term` = "%d" AND `id_dict` = "%d"', $id_term_prev, $arDictParamSource['id'])
            );
            $ar_q[] = $this->oSqlQ->getQ('del-by-id', $arDictParamSource['tablename'], $id_term_prev);
            $id_term++;
            if ($this->sys['isDebugQ']) {
                prn_r($ar_q);
            } else {
                /* Post queries */
                foreach ($ar_q as $qk => $qv) {
                    $this->oDb->sqlExec($qv);
                }
            }
        }
        /* Update the last modification date for dictionary */
        $ar_query[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'dict` SET `date_modified` = ' . $this->sys['time_now_gmt_unix'] . ' WHERE `id` = \'' . $arDictParam['id'] . '\'';
    }
} elseif (isset($this->gw_this['vars']['arPost']['ar_id'])) {
    /* Check for permission */
    /* Another syntax required */
    $sql_where = ($this->oSess->is('is-terms') ? '' : ' AND `id_user` = "' . $this->oSess->user_get('id_user') . '"');
    /* Do something with selected terms */
    $mass_status = gw_term_mass_status($this->gw_this['vars']['arPost']);
    if ($mass_status !== null) {
        $term_ids = [];
        foreach ($this->gw_this['vars']['arPost']['ar_id'] as $id_term) {
            $id_term = (int) $id_term;
            if ($id_term > 0) {
                $term_ids[] = $id_term;
            }
        }
        if ($term_ids !== []) {
            $ar_query[] = sprintf(
                'UPDATE `%s` SET `id_status` = "%d" WHERE `id` IN (%s)' . $sql_where,
                $arDictParam['tablename'],
                $mass_status,
                implode(',', $term_ids)
            );
            $user_id_now = (int) $this->oSess->user_get('id_user');
            $time_now = (int) $this->sys['time_now_gmt_unix'];
            /* Read the previous status from the canonical term storage, not
               from `history_terms`. The revision table may have been pruned,
               is dictionary-scoped only through a missing WHERE clause, and
               its latest row can drift from the live `id_status` value. */
            $arPrevRows = $this->oDb->sqlExec(
                sprintf(
                    'SELECT `id`, `id_status` FROM `%s` WHERE `id` IN (%s)' . $sql_where,
                    $arDictParam['tablename'],
                    implode(',', $term_ids)
                )
            );
            $arPrev = [];
            if (is_array($arPrevRows)) {
                foreach ($arPrevRows as $ar_row) {
                    if (isset($ar_row['id'])) {
                        $arPrev[(int) $ar_row['id']] = isset($ar_row['id_status']) ? (int) $ar_row['id_status'] : null;
                    }
                }
            }
            foreach ($arPrev as $id_term => $previous_status) {
                $arCurrent = $this->oDb->sqlExec('SELECT `id` FROM `' . gw_get_tbl_name('history_terms')
                    . '` WHERE `id_term` = ' . $id_term . ' AND `id_dict` = ' . (int) $arDictParam['id']
                    . ' ORDER BY `date_modified` DESC LIMIT 1');
                if (!empty($arCurrent)) {
                    $arCurrent = $arCurrent[0];
                    $ar_query[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'history_terms` SET `id_status` = "'
                        . $mass_status . '", `id_user` = "' . $this->oSess->user_get('id_user')
                        . '" WHERE `id` = "' . $arCurrent['id'] . '"' . $sql_where;
                }
                $history_sql = gw_record_status_history(
                    (int) $arDictParam['id'], $id_term, $mass_status, $user_id_now, $time_now, 'mass_selected', $previous_status
                );
                if ($history_sql !== '') {
                    $ar_query[] = $history_sql;
                }
            }
        }
    } elseif (isset($this->gw_this['vars']['arPost']['selected_term_move'])) {
        /* Check for permission */
        $arDictParamSource = gw_get_dict_param($this->gw_this['vars']['arPost']['id_source']);
        /* Move term */
        /*
            1. Add term to Target dictionary
            2. Update gw_wordmap
            3. Update gw_map_user_to_term
            4. Remove term from Source
        */
        $sql = 'SELECT * FROM `%s` WHERE `id` IN (%s)' . $sql_where;
        $arSql = $this->oDb->sqlExec(sprintf($sql, $arDictParamSource['tablename'], implode(',', $this->gw_this['vars']['arPost']['ar_id'])));
        $id_term = $this->oDb->NextId($arDictParam['tablename'], 'id');
        foreach ($arSql as $k1 => $arV) {
            $ar_q = [];
            $id_term_prev = $arV['id'];
            $arV['id'] = $id_term;
            $ar_q[] = gw_sql_insert($arV, $arDictParam['tablename']);
            $q1['term_id'] = $arV['id'];
            $q1['dict_id'] = $arDictParam['id'];
            $ar_q[] = gw_sql_update($q1, TBL_WORDMAP, sprintf('term_id = "%d" AND dict_id = "%d"', $id_term_prev, $arDictParamSource['id']));
            $ar_q[] = gw_sql_update($q1, TBL_MAP_USER_TERM, sprintf('term_id = "%d" AND dict_id = "%d"', $id_term_prev, $arDictParamSource['id']));
            $ar_q[] = gw_sql_update(
                ['id_term' => $arV['id'], 'id_dict' => $arDictParam['id']],
                gw_get_tbl_name('status_history'),
                sprintf('`id_term` = "%d" AND `id_dict` = "%d"', $id_term_prev, $arDictParamSource['id'])
            );
            $ar_q[] = $this->oSqlQ->getQ('del-by-id', $arDictParamSource['tablename'], $id_term_prev);
            $id_term++;
            if ($this->sys['isDebugQ']) {
                prn_r($ar_q);
            } else {
                /* Post queries */
                foreach ($ar_q as $qk => $qv) {
                    $this->oDb->sqlExec($qv);
                }
            }
        }
        /* Update the last modification date for dictionary */
        $ar_query[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'dict` SET `date_modified` = ' . $this->sys['time_now_gmt_unix'] . ' WHERE `id` = \'' . $arDictParam['id'] . '\'' . $sql_where;
    }
}
/* */
if (!empty($ar_query)) {
    /* Redirect to... */
    $str_url = gw_after_redirect_url(GW_AFTER_SRCH_BACK);
    $this->str .= postQuery($ar_query, $str_url, $this->sys['isDebugQ'], 0);
    return;
}

/* */
$this->str .= $this->_get_nav();

global $arTermParam;

/* Check permissions before to edit the term */
/**
 * Conditions:
 * 1. The user is in the list of users for the dictionary
 * 1a. It is allowed to the user to edit terms, which were created by another users
 * 1b. The term is created by guest
 * 1c. The term is created by the user
 * 2. The user is admin
 */
$is_allow_edit = 0;
$ar_allowed_dicts = $this->oSess->user_get('dictionaries');
/* Condition 1. */
if (isset($ar_allowed_dicts[$this->gw_this['vars']['id']])) {
    /* Conditions 1a, 1b, 1c. */
    $is_allow_edit = ($this->oSess->is('is-terms')
        ? 1
        : ((($arTermParam['id_user'] == $this->oSess->id_guest)
            || ($this->oSess->is('is-terms-own') && ($arTermParam['id_user'] == $this->oSess->id_user)))
            ? 1 : 0)
    );
}
/* Condition 2. */
/* Skip checking on mass editing */
if ($this->oSess->is('is-sys-settings')
    || isset($this->gw_this['vars']['arPost']['selected_term_remove'])) {
    $is_allow_edit = 1;
}
if (!$is_allow_edit) {
    $this->str .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
    $this->str .= '<p class="xu">' . $this->oL->m('1261') . '</p>';
    $this->str .= '<p class="xu">' . $this->oL->m('1259') . '</p>';
    return;
}


/* The history of changes, rollback, keywords */
if ($this->gw_this['vars']['w1'] == 'viewhistory') {
    $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m(1294);

    $this->str .= gw_get_form_title_nav($this->oL->m('term'));
    /* Todo: pagination */
    $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-history-by-term_id', $this->gw_this['vars']['tid'], 'limit 0, 50'));
    $cnt = 0;
    $this->str .= ' ';
    /* No records found */
    if (empty($arSql)) {
        $this->str .= $this->oL->m('1297');
        return;
    }
    /* Select the current term */
    $arCurrent = $this->oDb->sqlExec($this->oSqlQ->getQ('get-history-by-date', $arTermParam['tid'], $arTermParam['date_modified']));
    $arCurrent = isset($arCurrent[0]) ? $arCurrent[0] : ['id' => 0];
    /* */
    $this->str .= '<table class="tbl-browse" cellspacing="1" cellpadding="0" border="0" width="100%">';
    $this->str .= '<thead><tr>';
    $this->str .= '<th style="width:1%">#</th>';
    $this->str .= '<th style="width:10%">' . $this->oL->m('action') . '</th>';
    $this->str .= '<th>' . $this->oL->m('term') . ', ' . $this->oL->m('defn') . '</th>';
    $this->str .= '<th style="width:15%">' . $this->oL->m('date_modif') . ', ' . $this->oL->m('user') . '</th></thead><tbody>';
    foreach ($arSql as $arK => $arV) {
        $cnt % 2 ? ($bgcolor = $this->ar_theme['color_2']) : ($bgcolor = $this->ar_theme['color_1']);
        $cnt++;
        $this->str .= '<tr class="gray" style="background:' . $bgcolor . '">';
        $this->str .= '<td class="xt n">' . $cnt . '</td>';

        $str_edit = '<del>' . $this->oL->m('1295') . '</del>';
        $url_term = strip_tags($arV['term']);
        $href_edit = $this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&w1=rollback&' . GW_TARGET . '=' . GW_T_TERMS . '&id=' . $arV['id_dict'] . '&tid=' . $arV['id_term'] . '&w2=' . $arV['id'] . '&' . gw_csrf_url_param();
        if ($is_allow_edit) {
            $str_edit = $this->oHtml->a($href_edit, $this->oL->m('1295'));
            $url_term = $this->oHtml->a($href_edit, strip_tags($arV['term']));
        }
        /* Indicate as removed */
        $class_color = ($arV['id_status'] == 3 ? 'red ' : '');
        if ($arV['id'] == $arCurrent['id'] && ($arV['id_status'] != 3)) {
            $str_edit = '<del>' . $this->oL->m('1295') . '</del>';
            /* Indicate as active */
            $class_color = 'green ';
        }
        /* */
        $arV['date_modified'] += ($this->oSess->user_get_time_seconds());
        $this->str .= '<td class="actions-third">' . $str_edit . '</td>';
        $this->str .= '<td class="' . $class_color . 'termpreview">' . $arV['term'] . '<div class="xq">' . htmlspecialchars(mb_substr($arV['defn'], 0, 255)) . '</div></td>';
        $this->str .= '<td class="xq" style="white-space:nowrap">';
        $this->str .= date_extract_int($arV['date_modified'], '%H:%i:%s ') . (date_extract_int($arV['date_modified'], '%d') / 1) . date_extract_int($arV['date_modified'], '&#160;%F&#160;%Y');
        $this->oHtml->setTag('a', 'class', 'ext');
        $this->oHtml->setTag('a', 'onclick', 'nw(this);return false');
        if ($arV['user_name']) {
            $this->str .= '<br />' . $this->oHtml->a($this->sys['page_index'] . '?' . GW_ACTION . '=profile&' . GW_TARGET . '=view&id=' . $arV['id_user'], $arV['user_name']);
        }
        $this->oHtml->setTag('a', 'class', '');
        $this->oHtml->setTag('a', 'onclick', '');
        $this->str .= '</td>';
        $this->str .= '</tr>';
    }
    $this->str .= '</tbody></table>';
} elseif ($this->gw_this['vars']['w1'] == 'rollback') {
    $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m(1294);

    $arH = $this->oDb->sqlExec($this->oSqlQ->getQ('get-history-to-rollback', $this->gw_this['vars']['w2']));
    $arH = $arH[0] ?? [];
    if (!$arH || (int) $arH['id_dict'] !== (int) $arDictParam['id']
        || (int) $arH['id_term'] !== (int) $arTermParam['tid']) {
        return;
    }
    $id_dict = $arH['id_dict'];
    $arKeywords = unserialize($arH['keywords']);
    $cnt = 0;
    $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-term-by-id-adm', $arDictParam['tablename'], $arH['id_term']));
    $arSql = $arSql[0] ?? [];
    if (!$arSql) {
        return;
    }
    $arQ = [];
    /* Debug mode for rollback */
#$this->sys['isDebugQ'] = 1;
    /* Restore from removed */
    if ($arH['id_status'] == 3) {
        $arH['id_status'] = 1;
        $arQ[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'history_terms` SET id_status = "1" WHERE id = "' . $this->gw_this['vars']['w2'] . '"';
    }
    /* -- Rollback to selected term -- */
    /* Replace User ID */
    $arQ[] = gw_sql_update(['user_id' => $arH['id_user']], $this->sys['tbl_prefix'] . 'map_user_to_term', 'term_id = ' . $arTermParam['tid'] . ' AND dict_id = ' . $id_dict);
    /* Replace Term */
    $id_status_rollback_prev = isset($arSql['id_status']) ? (int) $arSql['id_status'] : null;
    $id_term_rollback = isset($arH['id_term']) ? (int) $arH['id_term'] : (int) $arTermParam['tid'];
    $id_status_rollback_new = isset($arH['id_status']) ? (int) $arH['id_status'] : 1;
    unset($arH['keywords'], $arH['id_user'], $arH['id_term'], $arH['id_dict'], $arH['id']);
    $arQ[] = gw_sql_update($arH, $arDictParam['tablename'], 'id = ' . $arTermParam['tid']);
    /* Record rollback as a status transition when status actually changes. */
    $history_sql = gw_record_status_history(
        $id_dict,
        $id_term_rollback,
        $id_status_rollback_new,
        $this->oSess->user_get('id_user'),
        $this->sys['time_now_gmt_unix'],
        'rollback',
        $id_status_rollback_prev
    );
    if ($history_sql !== '') {
        $arQ[] = $history_sql;
    }
    /* Replace search keywords */
    gw_add_keywords($id_dict, $arTermParam['tid'], $arKeywords, $arTermParam['tid'], 1, $arTermParam['date_created']);
    /* Redirect to... */
    $str_url = GW_ACTION . '=' . GW_A_EDIT . '&w1=viewhistory&id=' . $id_dict . '&amp;' . GW_TARGET . '=' . GW_T_TERMS . '&tid=' . $arTermParam['tid'];
    $this->str .= postQuery($arQ, $str_url, $this->sys['isDebugQ'], 0);
} elseif ($this->gw_this['vars']['w1'] == 'viewkeywords') {
    $arKeywords = $this->oDb->sqlExec($this->oSqlQ->getQ('get-keywords-by-term_id', $this->gw_this['vars']['tid'], $this->gw_this['vars']['id']));
    $this->str .= gw_get_form_title_nav($this->oL->m('term'));
    $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m(1284);

    $this->str .= '<table class="gw2TableFieldset" width="100%"><tbody>';
    $this->str .= '<tr><td class="xu">';
    foreach ($arKeywords as $k => $arV) {
        $arKeywords[] = '<a href="' .
            $this->oHtml->url_normalize($this->sys['page_index'] . '?' . GW_ACTION . '=' . GW_A_SEARCH . '&d=' . $this->gw_this['vars']['id'] . ($arV['term_match'] == '1' ? '&srch[in]=1' : '') . '&q=' . $arV['word_text']) .
            '" onclick="window.open(this.href);return false">' .
            ($arV['term_match'] == '1' ? '<strong>' . $arV['word_text'] . '</strong>' : $arV['word_text']) . '</a>';
        unset($arKeywords[$k]);
    }
    $this->str .= implode(', ', $arKeywords);
    $this->str .= '</td>';
    $this->str .= '</tr></tbody></table>';
}
if ($this->gw_this['vars']['w1']) {
    return;
}


/* */
global $oDom, $arFields;

$arPre =& $this->gw_this['vars']['arPre'];
$arPost =& $this->gw_this['vars']['arPost'];
$ar_req_fields = ['term'];

if ($this->gw_this['vars']['post'] == '') {
    if (!isset($arTermParam)) {
        $ar_terms = [];
        if (isset($this->gw_this['vars']['arPost']['ar_id'])) {
            foreach ($this->gw_this['vars']['arPost']['ar_id'] as $k1 => $id_term) {
                $arTermParam = getTermParam($id_term);
                $ar_terms[] = $arTermParam['term'];
            }
        }
        $arTermParam['term'] = implode(', ', $ar_terms);
        $arTermParam['defn'] = '';
    }
    /* 1.8.7: check for empty terms */
    if (!isset($this->gw_this['vars']['arPost']['ar_id'])
        && !isset($this->gw_this['vars']['arPost']['is_all'])
        && !$this->gw_this['vars']['tid']) {
        $this->str .= '<p class="xu">' . $this->oL->m('1348') . '</p>';
        return;
    }

    /* Removing */
    if ($this->gw_this['vars']['remove']) {
        /* Change heading */
        $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) .
            ': ' . $this->oL->m('3_remove');

        /* Construct question */
        $str_question = '<p class="xr red"><strong>' . $this->oL->m('9_remove') . '</strong></p>';
        $str_question .= '<p class="xt"><span class="gray">' . $this->oL->m('3_remove') . ':</span><br />' . $arTermParam['term'] . '</p>';
        if ($arTermParam['defn'] != '') {
            $str_question .= '<p class="xt"><span class="gray">' . $this->oL->m('defn') . ':</span><br />';
            $str_question .= mb_substr(strip_tags(str_replace('><', '> <', $arTermParam['defn'])), 0, $this->sys['int_max_char_defn']) . '&#8230;</p>';
        }
        /* */
        $tmp['after_post'] = $this->oSess->user_get('after_post_term');
        if (!$tmp['after_post']) {
            $tmp['after_post'] = GW_AFTER_SRCH_BACK;
        }
        $tmp['ar_after_posting'] = [
            GW_AFTER_TERM_ADD    => $this->oL->m('3_add_term'),
            GW_AFTER_DICT_UPDATE => $this->oL->m('after_post_1'),
            GW_AFTER_SRCH_BACK   => $this->oL->m('after_post_3'),
        ];
        $oForm = new gw_htmlforms;
        $oForm->unsetTag('select');
        $oForm->setTag('select', 'class', 'input');

        $str_question .= '<table class="gw2TableFieldset" width="100%"><tbody>';
        $str_question .= '<tr><td style="width:25%"></td><td></td></tr>';
        $str_question .= '<tr>' .
            '<td class="td1">' . $this->oL->m('after_post') . '</td>' .
            '<td class="td2">' . $oForm->field('select', 'arPost[after]', $tmp['after_post'], '100%', $tmp['ar_after_posting']) . '</td>' .
            '</tr>';
        $str_question .= '<tr>' .
            '<td class="td1">' . $oForm->field('checkbox', 'arPost[is_save_history]', 1) . '</td>' .
            '<td class="td2"><label for="arPost_is_save_history_">' . $this->oL->m('1374') . '</label></td>' .
            '</tr>';
        $str_question .= '</tbody></table>';


        $oConfirm = new gwConfirmWindow;
        $oConfirm->action = $this->sys['page_admin'];
        $oConfirm->submitok = $this->oL->m('3_remove');
        $oConfirm->submitcancel = $this->oL->m('3_cancel');
        $oConfirm->formbgcolor = $this->ar_theme['color_2'];
        $oConfirm->formbordercolor = $this->ar_theme['color_4'];
        $oConfirm->formbordercolorL = $this->ar_theme['color_1'];
        $oConfirm->setQuestion($str_question);
        $oConfirm->tAlign = 'center';
        $oConfirm->formwidth = '400';
        $oConfirm->setField('hidden', GW_ACTION, GW_A_REMOVE);
        $oConfirm->setField('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        $oConfirm->setField('hidden', 'id', $this->gw_this['vars']['id']);
        $oConfirm->setField('hidden', 'tid', $this->gw_this['vars']['tid']);
        /* 1.8.10: Remove all at once */
        if (isset($this->gw_this['vars']['arPost']['is_all'])) {
            $oConfirm->setField('hidden', 'arPost[is_all]', $this->gw_this['vars']['tid']);
        }
        /* Multiple terms selected */
        if (isset($this->gw_this['vars']['arPost']['ar_id'])) {
            foreach ($this->gw_this['vars']['arPost']['ar_id'] as $k1 => $id_term) {
                $oConfirm->setField('hidden', 'arPost[ar_id][]', $id_term);
            }
        }
        /* 24 feb 2008: Append to URL */
        foreach ($this->sys['ar_url_append'] as $k => $v) {
            $oConfirm->setField('hidden', $k, $v);
        }
        $oConfirm->setField('hidden', $this->oSess->sid, $this->oSess->id_sess);
        $this->str .= $oConfirm->Form();
        return;
    }
    // read data from database,
    // see `if(!empty($tid))' in admin.php
    if (isset($arTermParam['term'])) {
        $arParsed['term'][0]['value'] = $arTermParam['term'];
        $arParsed['term'][0]['attributes']['is_active'] = $arTermParam['is_active'];

        $arParsed['term'][0]['attributes']['t1'] = $arTermParam['term_1'];
        $arParsed['term'][0]['attributes']['t2'] = $arTermParam['term_2'];
        $arParsed['term'][0]['attributes']['t3'] = $arTermParam['term_3'];
        $arParsed['term'][0]['attributes']['uri'] = $arTermParam['term_uri'];
        $arParsed['term'][0]['attributes']['term_order'] = $arTermParam['term_order'];
        $arParsed['is_parse_url'] = $this->oSess->user_get('is_parse_url');
        $arParsed['date_created'] = $arTermParam['date_created'];
        $arParsed['date_modified'] = $arTermParam['date_modified'];
        $arParsed['is_active'] = $arTermParam['is_active'];
        $arParsed['id_status'] = isset($arTermParam['id_status']) ? (int) $arTermParam['id_status'] : 1;

        /* Convert XML data into structured array */
        $arParsed = gw_array_merge_clobber($arParsed, gw_Xml2Array($arTermParam['defn']));
        /* */
        $oDom = new gw_domxml;
        $oDom->setCustomArray($arParsed);
        /* */
        $is_first = 1;
        if (!empty($arPre)) {
            $is_first = 0;
            $arParsed = gw_ParsePre($arParsed, $arPre);
        }
        /* Show HTML-form */
#		$arParsed['term'][0]['attributes']['is_complete'] = 2;
        $this->str .= $this->get_form_term($arParsed, $is_first, $ar_req_fields);
    } else {
        /* on error */
        $this->str .= $this->oL->m('reason_13');
    }
} else {
    $arPre = $this->_term_apply_status($arPre, $arPost);
    $oDom = new gw_domxml;
    $oDom->setCustomArray($arPre);
    $isPostError = 0;
    $is_add_another = ($this->gw_this['vars']['post'] === 'add_another');
    $arPost['after'] = $is_add_another
        ? GW_AFTER_TERM_ADD
        : (!empty($arPost['after_return_search'])
            ? GW_AFTER_SRCH_BACK
            : (isset($arPost['after']) ? $arPost['after'] : GW_AFTER_TERM_ADD));
    if (!$is_add_another) {
        $this->oSess->user_set('after_post_term', $arPost['after']);
    }
    $arPre['is_parse_url'] = isset($arPost['is_parse_url']) ? 1 : 0;
    /* Check for broken fields */
    if ($arPre['term'][0]['value'] == '') {
        $is_first = 0;
        $isPostError = 1;
        $arPre['is_active'] = 1;
        $arPre['date_modified'] = $this->sys['time_now_gmt_unix'];
        $this->oTpl->addVal('v:note_afterpost', gw_get_note_afterpost($this->oL->m(1370)));
        $this->str .= $this->get_form_term($arPre, $is_first, $ar_req_fields);
    }
    if (!$isPostError) {
        /* Changes for custom DOM model */
        $arPre['term'][0]['tag'] = 'term';
        /* */
        $tmp['cssTrClass'] = 'xt';
        $oRender = new gw_render;
        $oRender->Set('Gtmp', $tmp);
        $oRender->Set('Gsys', $this->sys); // system, settings
        $oRender->Set('oL', $this->oL); // language
        $oRender->Set('objDom', $oDom);
        $oRender->Set('arDictParam', $arDictParam);
        $oRender->Set('arEl', $arPre);
        $oRender->Set('arFields', $arFields);
        /* */
        $arPre['parameters']['xml'] = $oRender->array_to_xml($arPre);
        $arPre['parameters']['action'] = GW_A_UPDATE;
        /* */
        $queryA = $q = [];

        /* Status transitions for the audit log are recorded inside
           `gwAddTerm()` so a single shared path covers single add, edit and
           restore without emitting anything when the form validation or the
           existence check refuses the change. */
        $arPre['is_specialchars'] = 1;
        $arPre['is_overwrite'] = 1;
        /* Convert date */
        if (isset($arPost['date_modifS'])) /* Fix date */ {
            $arPost['date_createdS'] = str_replace(":", "", $arPost['date_createdS']);
            if (!preg_match("/[0-9]{6}/", $arPost['date_createdS'])) {
                $arPost['date_createdS'] = '000000';
            }
        }
        if (isset($arPost['date_modifS'])) /* Fix date */ {
            $arPost['date_modifS'] = str_replace(":", "", $arPost['date_modifS']);
            if (!preg_match("/[0-9]{6}/", $arPost['date_modifS'])) {
                $arPost['date_modifS'] = '000000';
            }
        }
        $arPre['date_created'] = $arPost['date_createdY'] . $arPost['date_createdM'] . $arPost['date_createdD'] . preg_replace('/[^\d+]/', '', $arPost['date_createdS']);
        $tmp['ar_created_his'] = explode(':', $arPost['date_createdS']);
        /* hour, minute, second, month, day, year  */
        $arPre['date_created'] = mktime($tmp['ar_created_his'][0], $tmp['ar_created_his'][1], $tmp['ar_created_his'][2],
            $arPost['date_createdM'], $arPost['date_createdD'], $arPost['date_createdY']);
        $arPre['date_created'] -= $this->oSess->user_get_time_seconds();
        $arTermParam['term'] = $arPre['term'][0]['value'];
        /* Debug mode for editing */
#$this->sys['isDebugQ'] = 1;

        /* Exclude stopwords */
        $arStop = gw_get_stopwords($arDictParam);
        /* Automatically parse URLs */
        if ($arPre['is_parse_url']) {
            $arPre['parameters']['xml'] = preg_replace_callback(
                '/(^|\[|\s)((http|https|news|ftp|aim|callto|ed2k):\/\/\w+[^\s\[\]\\\\]+)/i',
                'gw_regex_url',
                $arPre['parameters']['xml']
            );
        }
        /* Construct queries for the term */
        $ar = gwAddTerm($arPre, $this->gw_this['vars']['id'], $arStop, 1, $arPre['is_specialchars'], $arPre['is_overwrite'], 0, 1);
        /* */
        if (is_array($ar)) {
            $queryA = array_merge($queryA, $ar);
        } else {
            $this->str .= $ar;
            return;
        }
        /* Term was edited, clean search results for edited dictionary */
        $queryA[] = $this->oSqlQ->getQ('del-srch-by-dict', $this->gw_this['vars']['id']);
        /* Clear cache */
        $this->str .= gw_tmp_clear($this->gw_this['vars']['id']);
        /* */
        $queryA[] = 'UPDATE `' . gw_get_tbl_name('dict') . '` SET `date_modified` = ' . $this->sys['time_now_gmt_unix'] . ' WHERE `id` = \'' . $this->gw_this['vars']['id'] . '\'';
        $this->oSess->user_set('is_parse_url', $arPre['is_parse_url']);
        /* Keep the field set for the next add form only after "Save & Add Another" */
        if ($is_add_another) {
            $this->_save_form_next($arPre);
        }
        /* Redirect to... */
        $str_url = gw_after_redirect_url($arPost['after'], $this->gw_this['vars']['tid']);
        $this->str .= postQuery($queryA, $str_url, $this->sys['isDebugQ'], 0);
    }
}
