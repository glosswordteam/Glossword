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

/** @var gw_addon_tvs_admin $this */

if (!$this->oSess->is('is-tvs')) {
    if (!empty($this->sys['is_ajax'])) {
        gw_admin_finish_request('', 'error', $this->oL->m('reason_13'));
    }
    $this->str .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
    return;
}

$languages = [];
foreach ((array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-languages')) as $language) {
    if ((int) $language['cnt_translated'] > 0) {
        $languages[(int) $language['id_lang']] = $language;
    }
}
$ar_post = $this->gw_this['vars']['arPost'] ?: [];
$id_lang = is_scalar($ar_post['id_lang'] ?? null) ? (int) $ar_post['id_lang'] : 0;

if ($this->gw_this['vars']['post'] !== '' && isset($languages[$id_lang])) {
    $phrases = [];
    foreach ((array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-export', $id_lang)) as $row) {
        $phrases[$row['phrase_key']] = ['topic' => (string) $row['topic'], 'value' => (string) $row['tv_value']];
    }
    $locale = $languages[$id_lang]['locale_code'];
    $xml = gw_tvs_build_xml($locale, $phrases, (string) $this->sys['version']);
    header('Content-Type: application/xml; charset=UTF-8');
    header('Content-Length: ' . strlen($xml));
    header('Content-Disposition: attachment; filename="tvs_' . preg_replace('/[^a-z0-9_-]/i', '', $locale) . '.xml"');
    print $xml;
    exit;
}

$this->str .= $this->_get_nav();
$options = [];
foreach ($languages as $id => $language) {
    $options[$id] = gw_admin_language_label($language, $this->oL->getLocale());
}
asort($options);
$form = $this->_new_form($this->oL->m('3_export'));
$form->setTag('select', 'class', 'input50');
$form->setTag('select', 'style', '');
$rows = '<tr><td class="td1">' . $this->oL->m('lang') . ':</td>'
    . '<td class="td2">' . $form->field('select', 'arPost[id_lang]', $id_lang, 0, $options) . '</td></tr>';
$this->str .= $this->_form_html($form, $this->oL->m('3_export'), $rows);
