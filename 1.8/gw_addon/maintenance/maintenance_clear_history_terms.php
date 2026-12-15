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
/*
	Maintenance task
*/
/* */
include($sys['path_addon'] . '/class.gw_addon.php');

/* */

class gw_addon_clear_history_terms extends gw_addon
{
    public $addon_name = 'clear_history_terms';

    /* Autoexec */
    public function __construct()
    {
        $this->init_m();
    }

    /* */
    public function _gw_clear()
    {
        /* Clear history of changes */
        $sql = sprintf('DELETE FROM `%s` WHERE `date_modified` < %s',
            $this->sys['tbl_prefix'] . 'history_terms',
            $this->sys['time_now_gmt_unix'] - ($this->sys['max_days_history_terms'] * 24) * 3600);
        $this->oDb->sqlExec($sql);
        $this->oDb->sqlExec('CHECK TABLE `' . $this->sys['tbl_prefix'] . 'history_terms`');
        /* Clear terms */
        $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-history-to-remove'));
        $arTermIds = $arQ = [];
        /* Group terms by dictionary */
        foreach ($arSql as $k => $v) {
            $arTermIds[$v['id_dict']][] = $v['id_term'];
            unset($arSql[$k]);
        }
        foreach ($arTermIds as $id_dict => $v) {
            if (!isset($this->gw_this['ar_dict_list'][$id_dict]['tablename'])) {
                continue;
            }
            $dict_table = $this->gw_this['ar_dict_list'][$id_dict]['tablename'];
            $delete_ids = $this->oDb->sqlExec(
                'SELECT `id` FROM `' . $dict_table . '` WHERE `id_status` = 3 AND `id` IN (' . implode(',', $v) . ')'
            );
            if (!is_array($delete_ids) || $delete_ids === []) {
                continue;
            }
            $delete_ids = array_map(static fn ($row) => (int) $row['id'], $delete_ids);
            $ids_sql = implode(',', $delete_ids);
            $sql = 'DELETE FROM `' . $dict_table . '` WHERE `id` IN (' . $ids_sql . ') AND `id_status` = 3';
            $this->oDb->sqlExec($sql);
            $sql = 'DELETE FROM `' . TBL_WORDMAP . '` WHERE term_id IN (' . $ids_sql . ') AND dict_id = "' . (int) $id_dict . '"';
            $this->oDb->sqlExec($sql);
            $sql = 'DELETE FROM `' . TBL_MAP_USER_TERM . '` WHERE term_id IN (' . $ids_sql . ') AND dict_id = "' . (int) $id_dict . '"';
            $this->oDb->sqlExec($sql);
            if (function_exists('gw_term_status_counts_clear')) {
                gw_term_status_counts_clear((int) $id_dict);
            }
        }
    }

    /* */
    public function alpha()
    {
        if ((mt_rand() % 100) < $this->sys['prbblty_tasks']) {
            $this->_gw_clear();
        }
    }

    /* */
    public function omega() {}
}

/* */
$oM = new gw_addon_clear_history_terms;
$oM->alpha();
$oM->omega();
unset($oM);
