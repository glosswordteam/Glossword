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
    die('<!-- Not in App  -->');
}

/* Included from $oAddonAdm->alpha(); */

/** @var gw_addon_vkbd_admin $this */
$this->str .= $this->_get_nav();

$ar_req_fields = ['vkbd_name', 'vkbd_letters'];

if ($this->gw_this['vars']['post'] == '') {
    /* Profile */
    $arPost = [];
    $arPost['is_active'] = 1;
    $arPost['is_index_page'] = 1;
    $arPost['vkbd_name'] = '';
    $arPost['vkbd_letters'] = '';

    $this->str .= $this->get_form_vkbd($arPost, 0, 0, $ar_req_fields);
} else {
    $arPost =& $this->gw_this['vars']['arPost'];

    /* Fix on/off options */
    $arIsV = ['is_active', 'is_index_page'];

    foreach ($arIsV as $v) {
        $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
    }

    /* Checking posted vars */
    $errorStr = '';
    $ar_broken = validatePostWalk($arPost, $ar_req_fields);

    if (empty($ar_broken)) {
        $q1 =& $arPost;
        $ar_query = [];
        if ($arPost['is_index_page']) {
            $ar_query[] = gw_sql_update(
                ['is_index_page' => '0'],
                $this->sys['tbl_prefix'] . 'virtual_keyboard',
                'is_index_page = \'1\''
            );
        }
        $ar_query[] = gw_sql_insert($q1, $this->sys['tbl_prefix'] . 'virtual_keyboard');
        $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, [
            'note_afterpost' => $this->oL->m('2_success'),
        ]);
        $this->str .= postQuery(
            $ar_query,
            $redirect_url,
            $this->sys['isDebugQ'],
            $this->sys['isPause']
        );
    } else {
        $this->oTpl->addVal('v:note_afterpost', gw_toast($this->oL->m(1370), false));
        $this->str .= $this->get_form_vkbd($arPost, 1, $ar_broken, $ar_req_fields);
    }
}
