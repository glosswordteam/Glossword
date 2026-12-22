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

/* */

class gw_addon_terms_admin extends gw_addon
{
    public $str;
    public $ar           = [];
    public $ar_component = [];
    /* Current component name */
    public $component;

    /* Autoexec */
    public function __construct()
    {
        $this->init();
    }

    /* */
    public function _get_nav()
    {
        global $arDictParam, $arTermParam;
        $this->oHtml->setTag('a', 'class', 'ext');
        $this->oHtml->setTag('a', 'onclick', 'nw(this);return false');

        /* Link to term */
        $url_view_term = '';
        if (isset($arDictParam['is_active'])
            && $arDictParam['is_active'] == 1) {
            $url_view_term = (
            $this->gw_this['vars']['tid'] && ($arTermParam['is_active'] != 3) && ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) ?
                $this->oHtml->a(
                    $this->sys['page_index'] . '?' . GW_ACTION . '=' . GW_T_TERM . '&d=' . $arDictParam['uri'] . '&' . GW_TARGET . '=' . $arTermParam['uri'],
                    $this->oL->m('1283'),
                    $this->oL->m('terms') . ': ' . $this->oL->m('1283')
                )
                : ''
            );
        }
        $this->oHtml->setTag('a', 'onclick', '');
        $this->oHtml->setTag('a', 'class', '');
        /* */
        return '<div class="actions-secondary">' .
            implode(' ', $this->gw_this['ar_actions_list'][$this->component]) .
            ($this->gw_this['vars']['id'] ? ' ' . $this->oHtml->a(
                    $this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&' . GW_TARGET . '=' . GW_T_DICTS . '&id=' . $this->gw_this['vars']['id'],
                    $this->oL->m('1335') . ': ' . $this->oL->m('3_edit'),
                    $this->oL->m('1335') . ': ' . $this->oL->m('3_edit')
                ) : '') .
            (
            $this->gw_this['vars']['tid'] && $this->gw_this['vars']['w1'] != '' && ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) ?
                $this->oHtml->a(
                    $this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&id=' . $this->gw_this['vars']['id'] . '&' . GW_TARGET . '=' . GW_T_TERMS . '&tid=' . $this->gw_this['vars']['tid'],
                    $this->oL->m('3_edit'),
                    $this->oL->m('terms') . ': ' . $this->oL->m('3_edit')
                )
                : ''
            ) .
            (
            $this->gw_this['vars']['tid'] && ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) ?
                $this->oHtml->a(
                    $this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&w1=viewhistory&id=' . $this->gw_this['vars']['id'] . '&' . GW_TARGET . '=' . GW_T_TERMS . '&tid=' . $this->gw_this['vars']['tid'],
                    $this->oL->m('1294'),
                    $this->oL->m('terms') . ': ' . $this->oL->m('1294')
                )
                : ''
            ) .
            (
            $this->gw_this['vars']['tid'] && ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) ?
                $this->oHtml->a(
                    $this->sys['page_admin'] . '?' . GW_ACTION . '=' . GW_A_EDIT . '&w1=viewkeywords&id=' . $this->gw_this['vars']['id'] . '&' . GW_TARGET . '=' . GW_T_TERMS . '&tid=' . $this->gw_this['vars']['tid'],
                    $this->oL->m('1284'),
                    $this->oL->m('terms') . ': ' . $this->oL->m('1284')
                )
                : ''
            ) . $url_view_term .
            '</div>';
    }

    /* */
    public function get_dates($db_table)
    {
        $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-date-mm', $db_table));
        $strA = ['max' => time(), 'min' => 0];
        foreach ($arSql as $arK => $arV) {
            if (empty($arV['max']) && empty($arV['min'])) {
                /* no date */
                $strA['max'] = $strA['min'] = $this->sys['time_now_gmt_unix'];
            } else {
                $strA['max'] = $arV['max'];
                $strA['min'] = $arV['min'];
            }
        }
        return $strA;
    }

    /* HTML-form for Export */
    public function get_form_export($vars)
    {
        $str_form = '';
        /* */
        $oForm = new gwForms();
        $oForm->Set('action', $this->sys['page_admin']);
        $oForm->Set('submitdel', $this->oL->m('3_remove'));
        $oForm->Set('submitok', $this->oL->m('1168') . ' 2');
        $oForm->Set('submitcancel', $this->oL->m('3_cancel'));
        $oForm->Set('isButtonQuickSave', 0);
        $oForm->Set('formbgcolor', $this->ar_theme['color_2']);
        $oForm->Set('formbordercolor', $this->ar_theme['color_4']);
        $oForm->Set('formbordercolorL', $this->ar_theme['color_1']);
        $oForm->Set('align_buttons', $this->sys['css_align_right']);
        $oForm->Set('formwidth', '100%');
        $oForm->Set('charset', 'UTF-8');
        /* */
        $str_form .= gw_get_form_title_nav($this->oL->m('3_export'), '<span style="float:right">' . $oForm->get_button('submit') . '</span>');

        $str_form .= '<table class="gw2TableFieldset" width="100%"><tbody><tr><td style="vertical-align:top">';

        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<tr><td style="width:15%"></td><td></td></tr><tbody>';
        $str_form .= '<tr><td></td><td class="td2">' . $this->oL->m('tip001') . '</td></tr>';
        $str_form .= '<tr>' .
            '<td class="td1">' . $this->oL->m('from_time') . ':</td>' .
            '<td class="td2">' . htmlFormSelectDate('arPost[date_min]', date("YmdHis", $vars['min'])) . '</td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="td1">' . $this->oL->m('till_time') . ':</td>' .
            '<td class="td2">' . htmlFormSelectDate('arPost[date_max]', date("YmdHis", $vars['max'])) . '</td>' .
            '</tr>';

        $str_form .= '<tr><td></td>' .
            '<td class="td2" style="text-align:center;background:' . $this->ar_theme['color_1'] . '">';
        $str_form .= '<a href="javascript:setToday();">' . $this->oL->m('today') . '</a>';
        $str_form .= ' • <a href="javascript:setD();">' . $this->oL->m('yesterday') . '</a>';
        $str_form .= ' • <a href="javascript:setM();">' . $this->oL->m('month') . '</a>';
        $str_form .= ' • <a href="javascript:setAll();">' . $this->oL->m('3_all_time') . '</a>';
        $str_form .= '</td>';
        $str_form .= '</tr>';
        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        $str_form .= '</td><td style="width:25%;vertical-align:top">';

        $str_form .= '<fieldset class="admform"><legend class="xt gray">' . $this->oL->m('select_format') . '</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<tr><td style="width:15%"></td><td></td></tr><tbody>';
        foreach ($vars['ar_formats'] as $fmt) {
            $str_form .= '<tr>' .
                '<td class="td1">' . '<input ' . (($vars['fmt_default'] == $fmt) ? 'checked="checked" ' : '') . 'type="radio" name="arPost[fmt]" id="arPost-fmt-' . $fmt . '" value="' . $fmt . '" />' . '</td>' .
                '<td class="td2">' . '<label for="arPost-fmt-' . $fmt . '">' . $fmt . '</label></td>' .
                '</tr>';
        }
        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        $str_form .= '</td></tr></tbody></table>';
        /* */
        $strForm = '';
        include($this->sys['path_include'] . '/' . GW_ACTION . '.' . $this->gw_this['vars'][GW_ACTION] . '.js.php');
        $str_form .= $strForm;

        $str_form .= $oForm->field('hidden', GW_ACTION, $this->gw_this['vars'][GW_ACTION]);
        $str_form .= $oForm->field('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        $str_form .= $oForm->field('hidden', 'id', $this->gw_this['vars']['id']);
        $str_form .= $oForm->field('hidden', 'w1', 2);
        return $oForm->Output($str_form);
    }

    /** Render the term form with an initial HTML preview when the editor is enabled. */
    public function get_form_term($vars, $runtime = 0, $ar_broken = [], $ar_req = [])
    {
        global $arDictParam, $arFields, $arTermParam;
        global $oDom;

        $str_form = ''; // all HTML-code for the form
        $tmp = []; // all temporary variables for this function
        $tmp['cssTrClass'] = 'xt';
        // ----------------------------------------------------
        // prepare HTML-form settings
        $oForm = new gw_htmlforms;
        $oForm->Set('method', 'post');
        $oForm->Set('action', $this->sys['page_admin']);
        $oForm->Set('submitok', $this->oL->m('3_save'));
        $oForm->Set('submitcancel', $this->oL->m('3_cancel'));
        $oForm->Set('formbgcolor', $this->ar_theme['color_2']);
        $oForm->Set('formbordercolor', $this->ar_theme['color_4']);
        $oForm->Set('formbordercolorL', $this->ar_theme['color_1']);
        $oForm->Set('align_buttons', $this->sys['css_align_right']);
        $oForm->Set('charset', 'UTF-8');
        $arDictParam['is_htmled'] = $this->oSess->user_get('is_htmled');
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) {
            $oForm->Set('isButtonDel', 1);
            $oForm->Set('submitdelname', 'remove');
            $oForm->Set('submitdel', $this->oL->m('3_remove'));
        }
        $oForm->Set('Gsys', $this->sys); /* system, settings */
        $oForm->Set('Gtmp', $tmp); /* temporary settings for current function */
        $oForm->Set('oL', $this->oL); /* Language object */
        $oForm->Set('objDom', $oDom);
        $oForm->Set('arDictParam', $this->arDictParam);
        $current_status = isset($vars['id_status']) ? (int) $vars['id_status'] : 1;
        $oForm->Set('ar_status_options', $this->_term_status_options($current_status));
        $oForm->Set('id_status', $current_status);
        if ($this->sys['is_upload']) {
            $oForm->Set('enctype', 'multipart/form-data');
        }
        $oForm->load_abbr_trns();
        /* ---------------------------------------------------- */
        $str_form .= $oForm->field('hidden', GW_TARGET, GW_T_TERMS);
        $str_form .= $oForm->field('hidden', 'id', $this->gw_this['vars']['id']);
        $str_form .= $oForm->field('hidden', 'tid', $this->gw_this['vars']['tid']);
        /* Save button in the form title, the same as in other admin forms; edit mode only */
        $str_title_nav = '';
        if ($oForm->isButtonSubmit && $this->gw_this['vars'][GW_ACTION] == GW_A_EDIT) {
            $str_title_nav = '<span style="float:right">' . $oForm->get_button('submit') . '</span>';
        }
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_ADD) {
            $tmp['intFormHeight'] = 8;
            $str_form .= $oForm->field('hidden', GW_ACTION, GW_A_ADD);
        } else {
            $str_form .= $oForm->field('hidden', 'arPre[date_created]', $vars['date_created']);
            $str_form .= $oForm->field('hidden', GW_ACTION, GW_A_EDIT);
        }
        $str_form .= gw_get_form_title_nav($this->oL->m('term'), $str_title_nav);

        // Send XML array to $oForm class
        $oForm->Set('arEl', $vars);

        // prepare form fields
        $str_form .= '<script type="text/javascript">/*<![CDATA[*/
var gw_term_html_source_label = ' .
            json_encode($this->oL->m('defn') . ' (' . $this->oL->m('term_html_source') . ')') . ';
var gw_term_html_preview_label = ' .
            json_encode($this->oL->m('defn') . ' (' . $this->oL->m('term_html_preview') . ')') . ';
function gw_preview_url_is_safe(url)
{
	var value = String(url || "").toLowerCase();
	if (!value) { return false; }
	if (value.indexOf("//") === 0) { return false; }
	return value.indexOf("http://") === 0 || value.indexOf("https://") === 0 ||
		value.indexOf("mailto:") === 0 || value.indexOf("tel:") === 0 ||
		value.indexOf("/") === 0 || value.indexOf("#") === 0 || value.indexOf("./") === 0 ||
		value.indexOf("../") === 0 || (value.indexOf(":") === -1 && value.indexOf("//") !== 0);
}
function gw_preview_copy_node(source, target)
{
	if (source.nodeType === 3) {
		target.appendChild(document.createTextNode(source.nodeValue));
		return;
	}
	if (source.nodeType !== 1) { return; }
	var source_tag = source.nodeName.toLowerCase();
	if (source_tag === "script" || source_tag === "style" || source_tag === "iframe" ||
		source_tag === "object" || source_tag === "embed" || source_tag === "form") { return; }
	var tag = source_tag === "xref" ? "a" : (source_tag === "stress" ? "span" : source_tag);
	var allowed = {a:1, b:1, big:1, blockquote:1, br:1, caption:1, code:1, dd:1, del:1,
		dl:1, dt:1, div:1, em:1, h1:1, h2:1, h3:1, h4:1, h5:1, h6:1, hr:1, i:1,
		img:1, li:1, mark:1, ol:1, p:1, pre:1, s:1, small:1, span:1, strong:1, sub:1,
		sup:1, table:1, tbody:1, td:1, tfoot:1, th:1, thead:1, tr:1, tt:1, u:1, ul:1};
	if (!Object.prototype.hasOwnProperty.call(allowed, tag)) {
		for (var child = 0; child < source.childNodes.length; child++) {
			gw_preview_copy_node(source.childNodes[child], target);
		}
		return;
	}
	var element = document.createElement(tag);
	if (source_tag === "xref") {
		var link = source.getAttribute("link");
		if (gw_preview_url_is_safe(link)) { element.setAttribute("href", link); }
	}
	if (source_tag === "a" || source_tag === "img") {
		var url = source.getAttribute(source_tag === "img" ? "src" : "href");
		if (gw_preview_url_is_safe(url)) { element.setAttribute(source_tag === "img" ? "src" : "href", url); }
	}
	var title = source.getAttribute("title");
	if (title) { element.setAttribute("title", title); }
	if (source_tag === "span" && source.getAttribute("class") === "underline") {
		element.setAttribute("class", "underline");
	}
	if (source_tag === "stress") { element.setAttribute("class", "stress"); }
	if (source_tag === "img") {
		var alt = source.getAttribute("alt");
		if (alt) { element.setAttribute("alt", alt); }
	} else {
		for (var index = 0; index < source.childNodes.length; index++) {
			gw_preview_copy_node(source.childNodes[index], element);
		}
	}
	target.appendChild(element);
}
function gw_render_definition_preview(id)
{
	var source = gw_getElementById("arPre_" + id + "_value_");
	var preview = gw_getElementById("d_" + id);
	if (!window.DOMParser) {
		preview.textContent = source.value;
		return;
	}
	var parser = new DOMParser();
	var parsed = parser.parseFromString(source.value, "text/html");
	while (preview.firstChild) { preview.removeChild(preview.firstChild); }
	for (var index = 0; index < parsed.body.childNodes.length; index++) {
		gw_preview_copy_node(parsed.body.childNodes[index], preview);
	}
}
function switch2edit(id)
{
	var editor = gw_getElementById("term-editor-shell-" + id.split("_").pop());
	var source = gw_getElementById("arPre_" + id + "_value_");
	var preview = gw_getElementById("d_" + id);
	var key = id.split("_").pop();
	editor.style.display = "block";
	preview.style.display = "none";
	gw_getElementById("toolbar_" + id).style.display = "block";
	gw_getElementById("term-preview-button-" + key).style.display = "inline-flex";
	gw_getElementById("term-edit-button-" + key).style.display = "none";
	gw_getElementById("term-definition-label-" + key).innerHTML = gw_term_html_source_label;
	source.focus();
}
function switch2preview(id)
{
	var key = id.split("_").pop();
	var editor = gw_getElementById("term-editor-shell-" + key);
	var preview = gw_getElementById("d_" + id);
	gw_render_definition_preview(id);
	editor.style.display = "none";
	preview.style.display = "block";
	toolbar_off(key);
	gw_getElementById("term-preview-button-" + key).style.display = "none";
	gw_getElementById("term-edit-button-" + key).style.display = "inline-flex";
	gw_getElementById("term-definition-label-" + key).innerHTML = gw_term_html_preview_label;
}
document.addEventListener("DOMContentLoaded", function () {
	var previews = document.querySelectorAll(".term-definition-preview[id^=d_]");
	for (var index = 0; index < previews.length; index++) {
		switch2preview(previews[index].id.slice(2));
	}
});
/*]]>*/</script>';
        $str_form .= '<table class="gw2TableFieldset term-root-fields" width="100%"><tbody>';
        $oForm->Set('arFields', $arFields);
        $is_definitions_form = false;
        // Go for each configured root field.
        foreach ($arFields as $fK => $fV) {
            if (isset($fV[4]) && $fV[4]) // select root elements only here
            {
                if ($fV[0] == 'term') // terms always presents
                {
                    $str_form .= $oForm->tag2field($fV[0]);
                } else {
                    // other tags are switchable, parsed inside $oForm class
                    if ($arDictParam['is_' . $fV[0]]) {
                        $str_form .= $oForm->tag2field($fV[0]);
                        if ($fV[0] == 'defn') {
                            $is_definitions_form = true;
                        }
                    }
                }
            } // end of root elements
        } // end of per-field process
        $str_form .= '</tbody></table>' . ($is_definitions_form ? '</fieldset></div>' : '');

        $is_edit_form = ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT);
        // Return to search results is automatic when editing and a previous search exists.
        $is_return_search = $is_edit_form && ((string) $this->oSess->user_get('q') !== '');

        $date_created = date('YmdHis', $vars['date_created'] + $this->oSess->user_get_time_seconds());
        $str_form .= $oForm->field('hidden', 'arPost[date_createdY]', substr($date_created, 0, 4));
        $str_form .= $oForm->field('hidden', 'arPost[date_createdM]', substr($date_created, 4, 2));
        $str_form .= $oForm->field('hidden', 'arPost[date_createdD]', substr($date_created, 6, 2));
        $str_form .= $oForm->field(
            'hidden',
            'arPost[date_createdS]',
            substr($date_created, 8, 2) . ':' . substr($date_created, 10, 2) . ':' . substr($date_created, 12, 2)
        );

        $str_form .= $oForm->field('hidden', 'arPost[after]', GW_AFTER_TERM_ADD);
        $str_form .= '<fieldset class="admform"><legend class="xt gray">' . $this->oL->m('options') . '</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%" cellpadding="0" cellspacing="0"><tbody>';
        $str_form .= '<tr>' .
            '<td class="td1" style="width:13%">' . $oForm->field('checkbox', 'arPost[is_parse_url]', $vars['is_parse_url']) . '</td>' .
            '<td class="td2"><label for="' . $oForm->text_field2id('arPost[is_parse_url]') . '">' . $this->oL->m('1118') . '</label></td>' .
            '</tr>';
        if ($is_return_search) {
            $str_form .= '<tr>' .
                '<td class="td1">' . $oForm->field('hidden', 'arPost[after_return_search]', 1) . '</td>' .
                '<td class="td2"><span class="gray">' . $this->oL->m('term_after_return_search') . '</span></td>' .
                '</tr>';
        }
        $str_form .= '</tbody></table></fieldset>';

        $str_form .= '<table class="gw2TableFieldset" width="100%"><tbody><tr>';
        $oForm->submitok = $this->oL->m('3_save');
        $oForm->submitcancel = $this->oL->m('3_cancel');
        if ($is_edit_form) {
            $oForm->submitdel = $this->oL->m('3_remove');
        }
        $str_form .= '<td style="text-align:right"><span class="term-action-main">';
        $str_form .= '<span class="term-action-buttons">';
        $str_form .= $oForm->get_button('cancel');
        if ($is_edit_form) {
            $str_form .= $oForm->get_button('delete');
        }
        $str_form .= '<button type="submit" class="term-save-add-another" name="post" value="add_another">' .
            $this->oL->m('term_save_add_another') . '</button>';
        if ($oForm->isButtonSubmit) {
            $str_form .= $oForm->get_button('submit');
        }
        if ($oForm->isButtonQuickSave && defined('GW_IS_BROWSE_ADMIN') && GW_IS_BROWSE_ADMIN) {
            $str_form .= $oForm->get_button('quicksave');
        }
        $str_form .= '</span></span></td></tr></tbody></table>';
        $oForm->isButtonCancel = 0;
        $oForm->isButtonDel = 0;
        $oForm->isButtonSubmit = 0;
        $oForm->strNotes = '';
        return $oForm->Output($str_form);
    }

    /**
     * Stores the field set of a saved term for the next "Terms: Add" form.
     * Used after "Save & Add Another" only; the add form reads it once.
     * Only the structure is kept: no values, sort keys, URI, dates or generated XML.
     *
     * @param array $ar_pre Posted term structure.
     * @return void
     */
    private function _save_form_next($ar_pre)
    {
        unset(
            $ar_pre['parameters'],
            $ar_pre['date_created'],
            $ar_pre['date_modified'],
            $ar_pre['is_specialchars'],
            $ar_pre['is_overwrite'],
            $ar_pre['term'][0]['attributes']['term_order']
        );
        $ar_pre['term'][0]['attributes']['t1'] = '';
        $ar_pre['term'][0]['attributes']['t2'] = '';
        $ar_pre['term'][0]['attributes']['t3'] = '';
        $ar_pre['term'][0]['attributes']['uri'] = '';
        $this->oSess->user_set('form_term_next_' . $this->gw_this['vars']['id'], array_clear_key($ar_pre, 'value'));
    }

    /* */
    public function alpha()
    {
        global $strR;
        /* Call an action */
        if (file_exists($this->sys['path_component_action'])) {
            /* check for permissions */
            $ar_perms = $this->oSess->ar_permissions;
            foreach ($ar_perms as $permission => $is) {
                if (!$is) {
                    unset($ar_perms[$permission]);
                }
            }
            $ar_sql_like2 = 'cmm.req_permission_map LIKE "%:' . implode(':%" OR cmm.req_permission_map LIKE "%:', array_keys($ar_perms)) . ':%"';
            $arSql = $this->oDb->sqlRun($this->oSqlQ->getQ('get-component-action-perm',
                $ar_sql_like2,
                $this->gw_this['vars'][GW_ACTION],
                $this->gw_this['vars'][GW_TARGET])
            );
            $this->ar_component = isset($arSql[0]) ? $arSql[0] : [];
            /* Component settings found */
            if (!empty($this->ar_component)) {
                $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m($this->ar_component['aname']);
                $this->component =& $this->ar_component['id_component_name'];
                include_once($this->sys['path_component_action']);
                $strR .= $this->str;
            } else {
                $this->sys['id_current_status'] = '';
                $strR .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
                $strR .= '<p class="xt">' . $this->gw_this['vars'][GW_TARGET] . ': ' . $this->gw_this['vars'][GW_ACTION] . '</p>';
            }
        }
    }

    /**
     * Status labels for the term form, keyed by id_status.
     *
     * The editorial chain is draft, in review, approved, published.
     * Removed stays available only when the term is already removed.
     *
     * @param int $current_id
     *
     * @return array<int, string>
     */
    private function _term_status_options($current_id = 0)
    {
        $current_id = (int) $current_id;
        $rows = $this->oDb->sqlExec(
            'SELECT `id_status`, `status_code` FROM `' . TBL_STATUSES . '`'
            . ' WHERE `status_code` != \'removed\' OR `id_status` = ' . $current_id
            . ' ORDER BY `int_sort`, `id_status`'
        );
        $options = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $label = $this->oL->m('status_' . $row['status_code']);
                if ($label === 'status_' . $row['status_code']) {
                    $label = $row['status_code'];
                }
                $options[(int) $row['id_status']] = $label;
            }
        }
        if ($options === []) {
            $options[0] = $this->oL->m('status_draft');
            $options[1] = $this->oL->m('status_published');
        }
        return $options;
    }

    /**
     * Apply the posted status to the term payload.
     *
     * @param array $ar_pre
     * @param array $ar_post
     *
     * @return array
     */
    private function _term_apply_status($ar_pre, $ar_post)
    {
        $id_status = isset($ar_post['id_status']) ? (int) $ar_post['id_status'] : 1;
        $options = $this->_term_status_options($id_status);
        if (!isset($options[$id_status])) {
            $id_status = 1;
        }
        $ar_pre['id_status'] = $id_status;
        $ar_pre['term'][0]['attributes']['id_status'] = $id_status;
        return $ar_pre;
    }
}

/* */
$oAddonAdm = new gw_addon_terms_admin;
$oAddonAdm->alpha();
/* */
$arPageNumbers['terms_' . GW_A_UPDATE] = '';
/* Do not load old components */
$pathAction = '';
