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

$this->str .= $this->_get_nav();

$ar_post = $this->gw_this['vars']['arPost'] ?: [];
$xml = is_string($ar_post['xml'] ?? null) ? $ar_post['xml'] : '';
$is_overwrite = !empty($ar_post['is_overwrite']);

if ($this->gw_this['vars']['post'] !== '' && ($this->gw_this['vars']['_method'] ?? '') === 'post') {
    $file = $this->gw_this['vars']['_files']['file_location']['tmp_name'] ?? '';
    $uploaded = is_string($file) && is_uploaded_file($file) ? (string) file_get_contents($file) : '';
    try {
        $result = $this->_import_file($uploaded !== '' ? $uploaded : $xml, $is_overwrite);
        $note = $this->oL->m(
            'tvs_import_done',
            $result['total'],
            $result['saved'],
            $result['total'] - $result['saved'] - $result['skipped']
        );
        if ($result['skipped'] > 0) {
            $note .= ' ' . $this->oL->m('tvs_import_skipped', $result['skipped']);
        }
        gw_admin_finish_request($this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
            'note_afterpost' => $note,
        ]));
    } catch (UnexpectedValueException $error) {
        $this->oTpl->addVal('v:note_afterpost', gw_toast($this->oL->m($error->getMessage()), false));
    }
}

$form = $this->_new_form($this->oL->m('3_import'));
if ($this->sys['is_upload']) {
    $form->Set('enctype', 'multipart/form-data');
}
$rows = '<tr><td class="td1"><label for="arPost_xml_">XML</label>:</td>'
    . '<td class="td2"><textarea class="input" style="width:100%" name="arPost[xml]" id="arPost_xml_" dir="ltr" cols="45" rows="10">'
    . gw_htmlspecialchars_ltgt($xml) . '</textarea></td></tr>';
if ($this->sys['is_upload']) {
    $form->setTag('file', 'id', 'file_location_xml');
    $form->setTag('file', 'dir', 'ltr');
    $rows .= '<tr><td class="td1">&#160;</td><td class="td2">' . $form->field('file', 'file_location', '') . '</td></tr>';
}
$rows .= '<tr><td class="td1">' . $form->field('checkbox', 'arPost[is_overwrite]', (int) $is_overwrite) . '</td>'
    . '<td class="td2"><label for="' . $form->text_field2id('arPost[is_overwrite]') . '">'
    . $this->oL->m('overwrite') . '</label></td></tr>';
$this->str .= $this->_form_html($form, $this->oL->m('3_import'), $rows);
