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

$table_virtual_keyboard = gw_get_tbl_name('virtual_keyboard');

/* Page ID is not defined */
/** @var gw_addon_vkbd_admin $this */
if (!$this->gw_this['vars'][GW_TARGET_ID]) {
    /* Change heading */
    $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m('3_browse');
    $this->gw_this['vars'][GW_ACTION] = 'browse';
    $this->sys['path_component_action'] = $this->sys['path_addon']
        . '/' . $this->gw_this['vars'][GW_TARGET]
        . '/' . $this->gw_this['vars'][GW_TARGET]
        . '_' . $this->gw_this['vars'][GW_ACTION]
        . '.inc.php';

    include_once($this->sys['path_component_action']);
    return;
}

/* Publication is independent of which keyboard is selected for the index page. */
$mode = $this->gw_this['vars']['mode'];
if (in_array($mode, ['publish', 'unpublish'], true)) {
    $profile_id = filter_var($this->gw_this['vars'][GW_TARGET_ID], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$this->oSess->is('is-sys-settings') || $profile_id === false) {
        $this->str .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
        return;
    }

    $this->str .= postQuery(
        [gw_sql_update(['is_active' => (int) ($mode === 'publish')], $table_virtual_keyboard, '`id_profile` = ' . $profile_id)],
        $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component),
        $this->sys['isDebugQ'],
        $this->sys['isPause']
    );
    return;
}

/* */
$this->str .= $this->_get_nav();

/* Get profile settings */
$arSql = $this->oDb->sqlExec(
    $this->oSqlQ->getQ('get-vkbd-profile', $this->gw_this['vars'][GW_TARGET_ID]),
    $this->component
);
$arSql = isset($arSql[0]) ? $arSql[0] : [];

$ar_query = [];

/* Switching On/off */
if ($this->gw_this['vars']['mode'] == 'off') {
    $ar_query[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'virtual_keyboard`
                    SET `is_index_page` = "0"
                    WHERE `id_profile` = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"';

    $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, ['saved' => 1]);
    $this->str .= postQuery(
        $ar_query,
        $redirect_url,
        $this->sys['isDebugQ'],
        $this->sys['isPause']
    );
    return;
} elseif ($this->gw_this['vars']['mode'] == 'on') {
    /* Only one virtual keyboard for the index page */
    $ar_query[] = gw_sql_update(
        ['is_index_page' => '0'],
        $this->sys['tbl_prefix'] . 'virtual_keyboard',
        'is_index_page = \'1\' AND id_profile != \'' . $this->gw_this['vars'][GW_TARGET_ID] . '\''
    );
    $ar_query[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'virtual_keyboard`
                    SET `is_index_page` = "1"
                    WHERE `id_profile` = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"';

    $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, ['saved' => 1]);
    $this->str .= postQuery(
        $ar_query,
        $redirect_url,
        $this->sys['isDebugQ'],
        $this->sys['isPause']
    );
    return;
}

$ar_req_fields = ['vkbd_name', 'vkbd_letters'];

if ($this->gw_this['vars']['post'] == '') {
    /* Removing */
    if ($this->gw_this['vars']['remove']) {
        /* Change heading */
        $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m('3_remove');

        $msg = $arSql['vkbd_name'];

        $oFormConfirm = new gwConfirmWindow();
        $oFormConfirm->action = $this->sys['page_admin'];
        $oFormConfirm->submitok = $this->oL->m('3_remove');
        $oFormConfirm->submitcancel = $this->oL->m('3_cancel');
        $oFormConfirm->formbgcolor = $this->ar_theme['color_2'];
        $oFormConfirm->formbordercolor = $this->ar_theme['color_4'];
        $oFormConfirm->formbordercolorL = $this->ar_theme['color_1'];
        $oFormConfirm->setQuestion(
            '<p class="xr"><strong class="red">' . $this->oL->m('9_remove') . '</strong></p>' . '<p class="xt"><span class="gray">' . $this->oL->m('3_remove') . ': </span>' . $msg . '</p>'
        );
        $oFormConfirm->tAlign = 'center';
        $oFormConfirm->formwidth = '400';
        $oFormConfirm->setField('hidden', GW_TARGET_ID, $this->gw_this['vars']['tid']);
        $oFormConfirm->setField('hidden', GW_ACTION, GW_A_REMOVE);
        $oFormConfirm->setField('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        $this->str .= $oFormConfirm->Form();
        return;
    }

    /* Not submitted */
    $this->str .= $this->get_form_vkbd($arSql, 0, 0, $ar_req_fields);
} else {
    $arPost =& $this->gw_this['vars']['arPost'];
    $arPost['vkbd_name'] = trim($arPost['vkbd_name']);
    $arPost['vkbd_letters'] = str_replace('  ', ' ', $arPost['vkbd_letters']);

    /* Fix on/off options */
    $arIsV = ['is_active', 'is_index_page'];
    foreach ($arIsV as $v) {
        $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
    }

    /* Checking posted vars */
    $ar_broken = validatePostWalk($arPost, $ar_req_fields);

    if (empty($ar_broken)) {
        $q1 =& $arPost;

        /* Only one virtual keyboard for the index page */
        if ($arPost['is_index_page']) {
            $ar_query[] = gw_sql_update(
                ['is_index_page' => '0'],
                $table_virtual_keyboard,
                'is_index_page = \'1\' AND id_profile != \'' . $this->gw_this['vars'][GW_TARGET_ID] . '\''
            );
        }

        $ar_query[] = gw_sql_update(
            $q1,
            $table_virtual_keyboard,
            'id_profile = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"'
        );

        $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, [
            GW_TARGET_ID => $this->gw_this['vars'][GW_TARGET_ID],
            'r' => time(),
            'note_afterpost' => $this->oL->m('1332'),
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
