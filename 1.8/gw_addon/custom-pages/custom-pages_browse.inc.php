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

/* */
/** @var gw_addon_custom_pages_admin $this */

/* Show the post-save notice as a floating toast; the yellow banner stays elsewhere. */
$toast_notice = trim((string) ($this->gw_this['vars']['note_afterpost'] ?? ''));
$toast_error = trim((string) ($this->gw_this['vars']['error_afterpost'] ?? ''));
if ($toast_notice !== '' || $toast_error !== '') {
    $this->oTpl->addVal('v:note_afterpost', '');
    if ($toast_notice !== '') {
        $this->str .= gw_toast($toast_notice, true);
    }
    if ($toast_error !== '') {
        $this->str .= gw_toast($toast_error, false);
    }
}

$this->str .= $this->_get_nav();


/* Old */
global $topic_mode;

/* */
$this->str .= '<table class="tbl-browse" cellspacing="1" cellpadding="0" border="0" width="100%">';
$this->str .= '<thead><tr>';
$this->str .= '<th style="width:1%">N</th>';
$this->str .= '<th>' . $this->oL->m('page') . '</th>';
$this->str .= '<th style="width:20%">' . $this->oL->m('order') . '</th>';
$this->str .= '<th style="width:32%">' . $this->oL->m('action') . '</th>';
$this->str .= '<th style="width:5%">' . $this->oL->m('1320') . '</th>';
$this->str .= '</tr></thead><tbody>';

$topic_mode = 'html';

// init() -> gw_create_tree_custom_pages()
$this->str .= gw_get_thread_pages($this->ar);

$this->str .= '</tbody></table>';
$this->str .= '<br />';

