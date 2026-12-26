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
class gw_addon_abbr_admin extends gw_addon
{
    private const LANGUAGE_NAMES_GROUP = 4;

    public $addon_name = 'abbr';
    public $ar_groups;
    /** @var array */
    public $ar_component = [];

    /* Autoexec */
    public function __construct()
    {
        $this->init();
        $this->oL->setHomeDir($this->sys['path_locale']);
        $this->ar_groups = [
            '1' => $this->oL->m('speech'),
            '2' => $this->oL->m('science'),
            '3' => $this->oL->m('linguistics'),
            self::LANGUAGE_NAMES_GROUP => $this->oL->m('languages'),
            '5' => $this->oL->m('custom'),
        ];
    }

    /** Group navigation; the list is no longer filtered by interface language. */
    public function _get_nav()
    {
        $ar_groups = [];
        foreach ($this->ar_groups as $k => $v) {
            $ar_groups[] = $this->oHtml->a(
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, ['w2' => $k]),
                $v
            );
        }
        $this->gw_this['vars']['w2'] = ($this->gw_this['vars']['w2']) ? $this->gw_this['vars']['w2'] : 1;

        return sprintf(
            '<p class="xt gray">%s: %s</p>',
            $this->oL->m('topic'),
            implode(' | ', $ar_groups)
        );
    }

    /** Render abbreviation forms with content blocks per active language and common settings. */
    public function get_form_abbr($vars, $runtime = 0, $ar_broken = [], $ar_req = [])
    {
        $str_form = '';
        $v_class_1 = 'td1';
        $v_class_2 = 'td2';
        $v_td1_width = '25%';
        $is_edit = $this->gw_this['vars'][GW_ACTION] == GW_A_EDIT;

        $oForm = new gwForms();
        $oForm->Set('action', $this->sys['page_admin']);
        $oForm->Set('submitok', $this->oL->m('3_save'));
        $oForm->Set('submitcancel', $this->oL->m('3_cancel'));
        $oForm->Set('formbgcolor', $this->ar_theme['color_2']);
        $oForm->Set('formbordercolor', $this->ar_theme['color_4']);
        $oForm->Set('formbordercolorL', $this->ar_theme['color_1']);
        $oForm->Set('align_buttons', $this->sys['css_align_right']);
        $oForm->Set('formwidth', '100%');
        $oForm->Set('charset', 'UTF-8');
        $oForm->setTag('textarea', 'class', 'input50');
        $oForm->setTag('select', 'class', 'input50');
        $oForm->setTag('select', 'style', '');
        if ($is_edit) {
            $oForm->Set('isButtonQuickSave', 1);
            $oForm->isButtonDel = 1;
            $oForm->Set('submitdelname', 'arControl[remove]');
            $oForm->Set('submitdel', $this->oL->m('3_remove'));
        }

        /* mark fields as "Required" and display error message */
        $ar_req_msg = [];
        $ar_broken_msg = [];
        $ar_req = array_flip($ar_req);
        foreach ($vars['base'] as $k => $v) {
            $ar_req_msg[$k] = isset($ar_req[$k]) ? '&#160;<span class="red"><b>*</b></span>' : '';
            $ar_broken_msg[$k] = isset($ar_broken[$k])
                ? '<span class="red"><b>' . $this->oL->m('reason_9') . '</b></span><br />'
                : '';
        }
        foreach ($vars['phrase'] as $ar_v) {
            foreach ($ar_v as $k => $v) {
                $ar_req_msg[$k] = isset($ar_req[$k]) ? '&#160;<span class="red"><b>*</b></span>' : '';
                $ar_broken_msg[$k] = isset($ar_broken[$k])
                    ? '<span class="red"><b>' . $this->oL->m('reason_9') . '</b></span><br />'
                    : '';
            }
        }
        $flag_code = gw_normalize_flag_code((string) ($vars['base']['flag_code'] ?? ''));

        $str_form .= gw_get_form_title_nav($this->oL->m('1061'), $oForm->get_header_quick_save());

        /* Phrases for every active language. */
        $ar_language_labels = gw_admin_active_languages_by_id();
        foreach ($vars['phrase'] as $elK => $arV) {
            $ar_language_label = $ar_language_labels[(int) $arV['id_lang']] ?? (string) $arV['id_lang'];
            $str_form .= '<fieldset class="admform" style="direction:' . $this->sys['css_dir_numbers'] . '">';
            $str_form .= '<legend class="xt gray"><span dir="auto">' . gw_htmlspecialchars_ltgt($ar_language_label) . '</span></legend>';
            $str_form .= '<div style="direction:' . $this->sys['css_dir_text'] . '">';
            $str_form .= '<table class="gw2TableFieldset" width="100%"><tbody>';
            $str_form .= '<tr><td style="width:' . $v_td1_width . '"></td><td>';
            $str_form .= $oForm->field('hidden', 'arPost[phrase][' . $elK . '][id_abbr_phrase]', $arV['id_abbr_phrase']);
            $str_form .= $oForm->field('hidden', 'arPost[phrase][' . $elK . '][id_lang]', $arV['id_lang']);
            $str_form .= '</td></tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('abbr_short') . ($ar_req_msg['abbr_short'] ?? '') . '</td>' .
                '<td class="' . $v_class_2 . '">' . ($ar_broken_msg['abbr_short'] ?? '')
                . $oForm->field('textarea', 'arPost[phrase][' . $elK . '][abbr_short]', $arV['abbr_short']) . '</td>' .
                '</tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('abbr_long') . ($ar_req_msg['abbr_long'] ?? '') . '</td>' .
                '<td class="' . $v_class_2 . '">' . ($ar_broken_msg['abbr_long'] ?? '')
                . $oForm->field('textarea', 'arPost[phrase][' . $elK . '][abbr_long]', $arV['abbr_long']) . '</td>' .
                '</tr>';
            $str_form .= '</tbody></table>';
            $str_form .= '</div>';
            $str_form .= '</fieldset>';
        }

        /* Common settings. */
        $str_form .= gw_get_form_title_nav($this->oL->m('1137'), '');
        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%"><tbody>';
        $str_form .= '<tr><td style="width:' . $v_td1_width . '"></td><td></td></tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_active]', $vars['base']['is_active']) . '</td>' .
            '<td class="' . $v_class_2 . '">' . '<label for="' . $oForm->text_field2id('arPost[is_active]') . '">' . $this->oL->m('1320') . '</label></td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('id_group') . ($ar_req_msg['id_group'] ?? '') . '</td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('select', 'arPost[id_group]', $vars['base']['id_group'], 0, $this->ar_groups) . '</td>' .
            '</tr>';

        $show_flag = (int) $vars['base']['id_group'] === self::LANGUAGE_NAMES_GROUP;
        $ar_flags = gw_get_flag_options($this->oL->m('flag_none'), $flag_code);
        $group_select_id = $oForm->text_field2id('arPost[id_group]');
        $flag_select_id = $oForm->text_field2id('arPost[flag_code]');
        $flag_preview_html = str_replace(
            '<img ',
            '<img id="abbr_flag_preview" ',
            gw_render_trns_flag($flag_code, 'abbr-flag-preview')
        );
        $oForm->setTag('select', 'disabled', $show_flag ? '' : 'disabled');
        $str_form .= '<tr id="abbr_flag_row"' . ($show_flag ? '' : ' hidden="hidden"') . '>' .
            '<td class="' . $v_class_1 . '"><label for="' . htmlspecialchars($flag_select_id, ENT_QUOTES, 'UTF-8') . '">' .
            $this->oL->m('flag_code') . $flag_preview_html . '</label></td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('select', 'arPost[flag_code]', $flag_code, 0, $ar_flags) . '</td>' .
            '</tr>';
        $oForm->unsetTag('select', 'disabled');

        $ar_dict = [0 => $this->oL->m('1113')];
        foreach ($this->gw_this['ar_dict_list'] as $k => $arDictParam) {
            $ar_dict[$arDictParam['id']] = $arDictParam['title'];
        }
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('dict') . '</td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('select', 'arPost[id_dict]', $vars['base']['id_dict'], 0, $ar_dict) . '</td>' .
            '</tr>';
        $str_form .= '</tbody></table></fieldset>';

        $str_form .= $oForm->field('hidden', GW_ACTION, $this->gw_this['vars'][GW_ACTION]);
        $str_form .= $oForm->field('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        if ($is_edit) {
            $str_form .= $oForm->field('hidden', 'arPost[id_abbr]', $vars['base']['id_abbr']);
        }
        $str_form .= $oForm->field('hidden', GW_TARGET_ID, $this->gw_this['vars'][GW_TARGET_ID]);
        $str_form .= $oForm->field('hidden', 'p', $this->gw_this['vars']['p']);
        $flags_url_base = json_encode(gw_get_flags_url_base(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        $group_select_id_js = json_encode($group_select_id, JSON_HEX_TAG);
        $flag_select_id_js = json_encode($flag_select_id, JSON_HEX_TAG);
        $str_form .= PHP_EOL . '<script type="text/javascript">/*<![CDATA[*/'
            . '(function(){var group=document.getElementById(' . $group_select_id_js . ');'
            . 'var sel=document.getElementById(' . $flag_select_id_js . ');'
            . 'var row=document.getElementById("abbr_flag_row");'
            . 'if(!group||!sel||!row){return;}'
            . 'function syncFlagVisibility(){'
            . 'row.hidden=sel.disabled=group.value!=="' . self::LANGUAGE_NAMES_GROUP . '";'
            . '}'
            . 'group.addEventListener("change",syncFlagVisibility);'
            . 'syncFlagVisibility();'
            . 'var img=document.getElementById("abbr_flag_preview");'
            . 'var base=' . $flags_url_base . ';'
            . 'function syncFlagPreview(){'
            . 'if(!img){return;}'
            . 'var code=sel.value||"default";'
            . 'img.src=base+"/"+code+".svg";'
            . 'img.classList.toggle("trns-flag-neutral",!sel.value);'
            . '}'
            . 'sel.addEventListener("change",syncFlagPreview);'
            . 'group.form.addEventListener("reset",function(){'
            . 'setTimeout(function(){syncFlagVisibility();syncFlagPreview();},0);'
            . '});})();'
            . '/*]]>*/</script>';
        return $oForm->Output($str_form);
    }

    /** Render abbreviations of the selected group with their publication state. */
    public function browse()
    {
        global $strR;

        $strR .= $this->_get_nav();
        $is_languages_group = (int) $this->gw_this['vars']['w2'] === self::LANGUAGE_NAMES_GROUP;

        $strR .= '<table class="tbl-browse gray" cellspacing="1" cellpadding="0" border="0" width="100%">';
        $strR .= '<thead><tr style="color:' . $this->ar_theme['color_1'] . ';background:' . $this->ar_theme['color_6'] . '">';
        $strR .= '<th style="width:1%">N</th>';
        if ($is_languages_group) {
            $strR .= '<th style="width:1%">' . $this->oL->m('flag_code') . '</th>';
        }
        $strR .= '<th>' . $this->oL->m('abbr_short') . '</th>';
        $strR .= '<th style="width:46%">' . $this->oL->m('abbr_long') . '</th>';
        $strR .= '<th class="col-published">' . $this->oL->m('status_published') . '</th>';
        $strR .= '<th class="col-action">' . $this->oL->m('action') . '</th>';
        $strR .= '</tr></thead><tbody>';

        $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-browse', $this->gw_this['vars']['w2']), $this->addon_name);
        $ar_abbrs = [];
        foreach ((array) $arSql as $arV) {
            $id_abbr = (int) $arV['id_abbr'];
            if (!isset($ar_abbrs[$id_abbr])) {
                $ar_abbrs[$id_abbr] = ['base' => $arV, 'phrases' => []];
            }
            if (!empty($arV['id_abbr_phrase'])) {
                $ar_abbrs[$id_abbr]['phrases'][] = $arV;
            }
        }

        $cnt_row = 1;
        $preferred_locale = (string) $this->sys['locale_name'];
        foreach ($ar_abbrs as $id_abbr => $data) {
            $bgcolor = $cnt_row % 2 ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];
            $phrase = [];
            foreach ($data['phrases'] as $candidate) {
                if ((string) ($candidate['locale_code'] ?? '') === $preferred_locale) {
                    $phrase = $candidate;
                    break;
                }
            }
            if ($phrase === []) {
                $phrase = $data['phrases'][0] ?? [];
            }

            $href_edit = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->addon_name, [
                GW_TARGET_ID => $id_abbr,
            ]);
            $href_remove = $this->oUrlBuilder->build_admin_url(GW_A_REMOVE, $this->addon_name, [
                GW_TARGET_ID => $id_abbr,
                'w2' => $this->gw_this['vars']['w2'],
                GW_CSRF => $this->oSess->get_csrf_token(),
            ]);
            $is_published = (bool) $data['base']['is_active'];
            $publication_url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->addon_name, [
                GW_TARGET_ID => $id_abbr,
                'w2' => $this->gw_this['vars']['w2'],
                'mode' => $is_published ? 'off' : 'on',
                GW_CSRF => $this->oSess->get_csrf_token(),
            ]);

            $strR .= '<tr id="abbr' . $id_abbr . '" style="background:' . $bgcolor . '">';
            $strR .= '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $cnt_row . '</td>';
            if ($is_languages_group) {
                $flag_code = gw_normalize_flag_code((string) $data['base']['flag_code']);
                $flag_label = $flag_code !== ''
                    ? htmlspecialchars(strtoupper($flag_code), ENT_QUOTES, 'UTF-8')
                    : '<span class="gray">—</span>';
                $strR .= '<td class="xt nobr" style="text-align:center">' . gw_render_trns_flag($flag_code) . $flag_label . '</td>';
            }
            $strR .= '<td class="xu">' . $this->oHtml->a($href_edit, $phrase['abbr_short'] ?? '', $this->oL->m('3_edit')) . '</td>';
            $strR .= '<td class="xu">' . $this->oHtml->a($href_edit, $phrase['abbr_long'] ?? '', $this->oL->m('3_edit')) . '</td>';
            $strR .= gw_admin_published_cell($is_published, $publication_url);
            $strR .= '<td class="actions-third" style="text-align:center">';
            $strR .= $this->oHtml->a($href_edit, $this->oL->m('3_edit'));
            $strR .= ' ';
            $this->oHtml->setTag('a', 'class', 'submitdel');
            $strR .= $this->oHtml->a($href_remove, $this->oL->m('3_remove'));
            $this->oHtml->setTag('a', 'class', '');
            $strR .= '</td>';
            $strR .= '</tr>';
            $cnt_row++;
        }
        $strR .= '</tbody></table>';
    }

    /** Edit an abbreviation and return to the filtered list after saving. Flags are saved only for language names. */
    public function edit()
    {
        global $strR;
        $ar_req_fields = ['id_group'];

        $strR .= $this->_get_nav();

        /* Switching On/off */
        $arQ = [];
        if ($this->gw_this['vars']['mode'] == 'off') {
            $arQ[] = 'UPDATE `' . gw_get_tbl_name('abbr') . '`
									SET `is_active` = "0"
									WHERE `id_abbr` = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"';
            $strR .= postQuery(
                $arQ,
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->gw_this['vars'][GW_TARGET], [
                    'w2' => $this->gw_this['vars']['w2'],
                ]),
                $this->sys['isDebugQ'],
                $this->sys['isPause']
            );
            return;
        } elseif ($this->gw_this['vars']['mode'] == 'on') {
            $arQ[] = 'UPDATE `' . gw_get_tbl_name('abbr') . '`
									SET `is_active` = "1"
									WHERE `id_abbr` = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"';
            $strR .= postQuery(
                $arQ,
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->gw_this['vars'][GW_TARGET], [
                    'w2' => $this->gw_this['vars']['w2'],
                ]),
                $this->sys['isDebugQ'],
                $this->sys['isPause']
            );

            return;
        }
        if ($this->gw_this['vars']['post'] == '') {
            $id_abbr = (int) $this->gw_this['vars'][GW_TARGET_ID];
            $arBase = $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-base-info', $id_abbr), $this->addon_name);
            $arBase = isset($arBase[0]) ? $arBase[0] : [];
            if (empty($arBase)) {
                return;
            }
            $rawPhrases = (array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-all-phrases', $id_abbr), $this->addon_name);
            $existing = [];
            foreach ($rawPhrases as $row) {
                $existing[(int) $row['id_lang']] = $row;
            }
            $arPhrases = [];
            $cnt = 0;
            foreach (gw_admin_active_languages_by_id() as $id_lang => $label) {
                $id_lang = (int) $id_lang;
                $arPhrases[$cnt] = isset($existing[$id_lang]) ? $existing[$id_lang] : [
                    'id_abbr_phrase' => '',
                    'id_lang'        => $id_lang,
                    'abbr_short'     => '',
                    'abbr_long'      => '',
                ];
                $cnt++;
            }
            $this->str .= $this->get_form_abbr(['base' => $arBase, 'phrase' => $arPhrases], 0, 0, $ar_req_fields);
        } else {
            $arPost =& $this->gw_this['vars']['arPost'];
            $arPost['flag_code'] = (int) ($arPost['id_group'] ?? 0) === self::LANGUAGE_NAMES_GROUP
                ? gw_normalize_flag_code((string) ($arPost['flag_code'] ?? ''))
                : '';
            $arPost['is_active'] = isset($arPost['is_active']) ? $arPost['is_active'] : 0;
            $ar_broken = validatePostWalk($arPost, $ar_req_fields);
            if (empty($ar_broken)) {
                $ar_query = [];
                $ar_query[] = gw_sql_update([
                    'is_active' => $arPost['is_active'],
                    'id_group'  => $arPost['id_group'],
                    'id_dict'   => $arPost['id_dict'],
                    'flag_code' => $arPost['flag_code'],
                ], gw_get_tbl_name('abbr'), 'id_abbr = "' . (int) $arPost['id_abbr'] . '"');

                /* A phrase added by the previous Quick save has no id in the form */
                $phrase_ids = array_column((array) $this->oDb->sqlExec(
                    $this->oSqlQ->getQ('get-abbr-all-phrases', (int) $arPost['id_abbr'])
                ), 'id_abbr_phrase', 'id_lang');
                foreach ((array) ($arPost['phrase'] ?? []) as $arV) {
                    $id_lang = (int) ($arV['id_lang'] ?? 0);
                    $id_abbr_phrase = (int) ($arV['id_abbr_phrase'] ?? 0) ?: (int) ($phrase_ids[$id_lang] ?? 0);
                    if ($id_abbr_phrase > 0) {
                        $ar_query[] = gw_sql_update([
                            'abbr_short' => $arV['abbr_short'],
                            'abbr_long'  => $arV['abbr_long'],
                        ], gw_get_tbl_name('abbr_phrase'), 'id_abbr_phrase = "' . $id_abbr_phrase . '"');
                    } elseif ($id_lang > 0) {
                        $ar_query[] = gw_sql_insert([
                            'id_abbr'    => (int) $arPost['id_abbr'],
                            'id_lang'    => $id_lang,
                            'abbr_short' => $arV['abbr_short'],
                            'abbr_long'  => $arV['abbr_long'],
                        ], gw_get_tbl_name('abbr_phrase'));
                    }
                }

                $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
                    'w2' => $arPost['id_group'],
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
                $this->str .= $this->get_form_abbr(['base' => $arPost, 'phrase' => $arPost['phrase'] ?? []], 1, $ar_broken, $ar_req_fields);
            }
        }
        $strR .= $this->str;
    }

    /** Add an abbreviation and return to the filtered list. Flags are saved only for language names. */
    public function add()
    {
        global $strR;
        $ar_req_fields = ['id_group'];
        if ($this->gw_this['vars']['post'] == '') {
            $arBase = [
                'is_active' => 1,
                'id_group'  => $this->oSess->user_get('abbr_id_group') ?: 5,
                'flag_code' => '',
                'id_dict'   => 0,
                'id_abbr'   => 0,
            ];
            $arPhrases = [];
            $cnt = 0;
            foreach (gw_admin_active_languages_by_id() as $id_lang => $label) {
                $arPhrases[$cnt] = [
                    'id_abbr_phrase' => '',
                    'id_lang'        => (int) $id_lang,
                    'abbr_short'     => '',
                    'abbr_long'      => '',
                ];
                $cnt++;
            }
            $this->str .= $this->get_form_abbr(['base' => $arBase, 'phrase' => $arPhrases], 0, 0, $ar_req_fields);

            $arHelpMap = [
                'flag_code' => 'flag_code_help',
                'dict'      => 'id_dict_help',
            ];
            $strHelp = '';
            $strHelp .= '<dl>';
            foreach ($arHelpMap as $k => $v) {
                $strHelp .= '<dt><b>' . $this->oL->m($k) . '</b></dt>';
                $strHelp .= '<dd>' . $this->oL->m($v) . '</dd>';
            }
            $strHelp .= '</dl>';
            $this->str .= '<br />' . kTbHelp($this->oL->m('2_tip'), $strHelp);
        } else {
            $arPost =& $this->gw_this['vars']['arPost'];
            $arPost['flag_code'] = (int) ($arPost['id_group'] ?? 0) === self::LANGUAGE_NAMES_GROUP
                ? gw_normalize_flag_code((string) ($arPost['flag_code'] ?? ''))
                : '';
            $arPost['is_active'] = isset($arPost['is_active']) ? $arPost['is_active'] : 0;
            $ar_broken = validatePostWalk($arPost, $ar_req_fields);
            if (empty($ar_broken)) {
                $ar_query = [];
                $ar_query[] = gw_sql_insert([
                    'is_active' => $arPost['is_active'],
                    'id_group'  => $arPost['id_group'],
                    'id_dict'   => $arPost['id_dict'],
                    'flag_code' => $arPost['flag_code'],
                ], gw_get_tbl_name('abbr'));

                $phrase_rows = [];
                foreach ((array) ($arPost['phrase'] ?? []) as $arV) {
                    $phrase_rows[] = '(LAST_INSERT_ID(), ' . implode(', ', array_map('gw_sql_format_insert_value', [
                        (int) $arV['id_lang'], $arV['abbr_short'], $arV['abbr_long']
                    ])) . ')';
                }
                if ($phrase_rows !== []) {
                    $ar_query[] = 'INSERT INTO `' . str_replace('`', '``', gw_get_tbl_name('abbr_phrase')) . '` '
                        . '(`id_abbr`, `id_lang`, `abbr_short`, `abbr_long`) VALUES ' . implode(', ', $phrase_rows);
                }
                $this->oSess->user_set('abbr_id_group', $arPost['id_group']);
                $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
                    'w2' => $arPost['id_group'],
                    'note_afterpost' => $this->oL->m('2_success'),
                ]);
                $this->str .= postQuery(
                    $ar_query,
                    $redirect_url,
                    $this->sys['isDebugQ'],
                    $this->sys['isPause']
                );
            } else {
                $this->str .= $this->get_form_abbr(['base' => $arPost, 'phrase' => $arPost['phrase'] ?? []], 1, $ar_broken, $ar_req_fields);
            }
        }
        $strR .= $this->str;
    }

    /* */
    public function update()
    {
        if ($this->gw_this['vars'][GW_TARGET_ID]) {
            $this->edit();
        } else {
            $this->add();
        }
    }

    /* */
    public function remove()
    {
        global $strR;
        $id_abbr = (int) $this->gw_this['vars'][GW_TARGET_ID];
        $arBase = $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-base-info', $id_abbr), $this->addon_name);
        $arBase = isset($arBase[0]) ? $arBase[0] : [];
        /* Abbreviation not found */
        if (empty($arBase)) {
            return;
        }
        $arPhrases = (array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-all-phrases', $id_abbr), $this->addon_name);
        $arPhrase = $arPhrases[0] ?? [];
        if (!$this->gw_this['vars']['isConfirm']) /* if not confirmed */ {
            /* */
            $str_question = '<p class="xr"><span class="s"><b>' . $this->oL->m('9_remove') . '</b></span></p>' .
                '<p class="xt">' . ($arPhrase['abbr_short'] ?? '') . '<br />' . ($arPhrase['abbr_long'] ?? '') . '</p>';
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
            $oConfirm->setField('hidden', GW_TARGET_ID, $this->gw_this['vars'][GW_TARGET_ID]);
            $oConfirm->setField('hidden', 'w2', $this->gw_this['vars']['w2']);
            $oConfirm->setField('hidden', 'arPost[id_abbr]', $arBase['id_abbr']);
            $strR .= $oConfirm->Form();
        } else {
            $ar_query[] = 'DELETE FROM `' . gw_get_tbl_name('abbr') . '` WHERE id_abbr = "' . $arBase['id_abbr'] . '"';
            $ar_query[] = 'DELETE FROM `' . gw_get_tbl_name('abbr_phrase') . '` WHERE id_abbr = "' . $arBase['id_abbr'] . '"';
            $strR .= postQuery(
                $ar_query,
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
                    'w2' => $this->gw_this['vars']['w2'],
                    'note_afterpost' => $this->oL->m('2_success'),
                ]),
                $this->sys['isDebugQ'],
                $this->sys['isPause']
            );
        }
    }

    /* 1.8.6.5 */
    public function alpha()
    {
        global $strR;
        if (!empty($this->gw_this['vars']['arControl'])) {
            $arControl = array_keys($this->gw_this['vars']['arControl']);
            $this->gw_this['vars'][GW_ACTION] = $arControl[0];
            $this->gw_this['vars'][GW_TARGET_ID] = $this->gw_this['vars']['arPost']['id_abbr'];
        }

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

            if (in_array(strtolower($this->gw_this['vars'][GW_ACTION]), get_class_methods($this))) {
                $this->{$this->gw_this['vars'][GW_ACTION]}();
            }
        } else {
            $this->sys['id_current_status'] = '';
            $strR .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
            $strR .= '<p class="xt">' . $this->gw_this['vars'][GW_TARGET] . ': ' . $this->gw_this['vars'][GW_ACTION] . '</p>';
        }
    }
}

/* */
$oAbbrAdm = new gw_addon_abbr_admin;
$oAbbrAdm->alpha();
/* Do not load old components */
$pathAction = '';
