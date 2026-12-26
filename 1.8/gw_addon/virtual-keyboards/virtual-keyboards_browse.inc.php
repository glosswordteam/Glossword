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

/* */
/** @var gw_addon_vkbd_admin $this */

$this->str .= $this->_get_nav();

/* */
$this->str .= '<table id="tbl-vkbd" class="tbl-browse" cellspacing="1" cellpadding="0" border="0" width="100%">';
$this->str .= '<thead><tr>';
$this->str .= '<th style="width:1%">N</th>';
$this->str .= '<th style="width:15%">' . $this->oL->m('1289') . '</th>';
$this->str .= '<th>' . $this->oL->m('1306') . '</th>';
$this->str .= '<th style="width:15%">' . $this->oL->m('1401') . '</th>';
$this->str .= '<th class="col-published">' . $this->oL->m('status_published') . '</th>';
$this->str .= '<th class="col-action">' . $this->oL->m('action') . '</th>';
$this->str .= '</tr></thead><tbody>';

/* The list of keyboards */
$countRow = 1;
foreach ($this->ar_profiles as $profileKey => $profile) {
    $this->oHtml->setTag('a', 'class', '');
    $profile['vkbd_letters'] = str_replace(',', ', ', $profile['vkbd_letters']);
    $bgColor = ($countRow % 2) ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];

    $hrefEdit = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->component, [GW_TARGET_ID => $profile['id_profile']]);
    $hrefRemove = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->component, [GW_TARGET_ID => $profile['id_profile'], 'remove' => 1, GW_CSRF => $this->oSess->get_csrf_token()]);
    /* Switch the keyboard shown by default. */
    $hrefTurnOn = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->component, [GW_TARGET_ID => $profile['id_profile'], 'mode' => 'on', GW_CSRF => $this->oSess->get_csrf_token()]);
    $hrefTurnOff = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->component, [GW_TARGET_ID => $profile['id_profile'], 'mode' => 'off', GW_CSRF => $this->oSess->get_csrf_token()]);
    $is_published = (bool) $profile['is_active'];
    $url_publish = '';
    $url_unpublish = '';
    if ($this->oSess->is('is-sys-settings')) {
        $url_publish = $this->oUrlBuilder->build_admin_url(
            GW_A_EDIT,
            $this->component,
            [GW_TARGET_ID => $profile['id_profile'], 'mode' => 'publish', GW_CSRF => $this->oSess->get_csrf_token()]
        );
        $url_unpublish = $this->oUrlBuilder->build_admin_url(
            GW_A_EDIT,
            $this->component,
            [GW_TARGET_ID => $profile['id_profile'], 'mode' => 'unpublish', GW_CSRF => $this->oSess->get_csrf_token()]
        );
    }

    $this->str .= '<tr style="color:' . $this->ar_theme['color_5'] . ';background:' . $bgColor . '">';
    $this->str .= '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $countRow . '</td>';
    $this->str .= '<td class="xu gray">' . $this->oHtml->a($hrefEdit, $profile['vkbd_name']) . '</td>';
    $this->str .= '<td class="xu gray">' . $this->oHtml->a($hrefEdit, $profile['vkbd_letters']) . '</td>';

    $this->str .= '<td class="actions-third" style="text-align:center">';
    $is_default = (bool) $profile['is_index_page'];
    $default_attrs = gw_admin_default_ajax_attrs($is_default, $hrefTurnOn, $hrefTurnOff);
    $this->oHtml->setTag('a', 'class', $is_default ? 'btn-default-on' : 'btn-default-off');
    foreach ($default_attrs as $attr_name => $attr_value) {
        $this->oHtml->setTag('a', $attr_name, gw_htmlspecialchars_ltgt($attr_value));
    }
    $this->str .= $this->oHtml->a($is_default ? $hrefTurnOff : $hrefTurnOn, $this->oL->m('Default'));
    $this->oHtml->setTag('a', 'class', '');
    foreach (array_keys($default_attrs) as $attr_name) {
        $this->oHtml->setTag('a', $attr_name, '');
    }
    $this->str .= '</td>';
    if ($url_publish !== '') {
        $this->str .= gw_admin_published_cell(
            $is_published,
            $is_published ? $url_unpublish : $url_publish,
            '',
            gw_admin_published_ajax_attrs($is_published, $url_publish, $url_unpublish)
        );
    } else {
        $this->str .= gw_admin_published_cell($is_published, '', $this->oL->m('reason_13'));
    }

    $this->str .= '<td class="actions-third" style="text-align:center">';
    $this->str .= $this->oHtml->a($hrefEdit, $this->oL->m('3_edit'));
    $this->str .= ' ';

    $this->oHtml->setTag('a', 'class', 'submitdel');
    $this->str .= $this->oHtml->a($hrefRemove, $this->oL->m('3_remove'));
    $this->oHtml->setTag('a', 'class', '');

    $this->str .= '</td>';
    $this->str .= '</tr>';
    $countRow++;
}
$this->str .= '</tbody></table>';
$this->str .= '<br />';
$this->str .= gw_admin_published_toggle_script() . gw_admin_default_toggle_script();