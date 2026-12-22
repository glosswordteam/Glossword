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
        $this->oL->applyCustomPhrases(
            'addon_' . $this->addon_name,
            $this->gw_this['vars'][GW_LANG_I] . '-' . $this->gw_this['vars']['lang_enc']
        );
        $this->ar_groups = [
            '1' => $this->oL->m('speech'),
            '2' => $this->oL->m('science'),
            '3' => $this->oL->m('linguistics'),
            self::LANGUAGE_NAMES_GROUP => $this->oL->m('languages'),
            '5' => $this->oL->m('custom'),
        ];
    }

    public function _get_nav()
    {
        /* The list of profiles */
        $sql = $this->oSqlQ->getQ('get-abbr-lang');
        if (!$sql) {
            $this->oDb->haltmsg('Query storage error get-abbr-lang');
            return '';
        }

        $arSql = $this->oDb->sqlRun($sql, $this->addon_name);

        $ar_languages = [];
        $id_lang = 'en-utf8';
        foreach ($arSql as $k => $arV) {
            if ($k == 0) {
                $id_lang = $arV['id_lang'];
            }
            $str_lang = isset($this->gw_this['vars']['ar_languages'][$arV['id_lang']]) ? $this->gw_this['vars']['ar_languages'][$arV['id_lang']] : $arV['id_lang'];
            if ($arV['id_lang'] != $this->gw_this['vars']['w1'] && ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT)) {
                $ar_languages[$arV['id_lang']] = $this->oHtml->a(
                    $this->oUrlBuilder->build_admin_url(GW_A_EDIT, $this->addon_name, [
                        'w1' => $arV['id_lang'],
                        GW_TARGET_ID => $this->gw_this['vars'][GW_TARGET_ID],
                    ]),
                    $str_lang
                );
            } else {
                $ar_languages[$arV['id_lang']] = $this->oHtml->a(
                    $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, ['w1' => $arV['id_lang'], 'w2' => $this->gw_this['vars']['w2']]),
                    $str_lang
                );
            }
        }
        $ar_topics = [];
        foreach ($this->ar_groups as $k => $v) {
            $ar_topics[] = $this->oHtml->a(
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, ['w1' => $this->gw_this['vars']['w1'], 'w2' => $k]),
                $v
            );
        }
        /* Set default language when language ID is not defined */
        $this->gw_this['vars']['w1'] = ($this->gw_this['vars']['w1']) ? $this->gw_this['vars']['w1'] : $id_lang;

        /* Set default topic when Topic ID is not defined */
        $this->gw_this['vars']['w2'] = ($this->gw_this['vars']['w2']) ? $this->gw_this['vars']['w2'] : 1;

        return sprintf(
            '<p class="xt gray">%s: %s</p><p class="xt gray">%s: %s</p>',
            $this->oL->m('lang'),
            implode(' | ', $ar_languages),
            $this->oL->m('topic'),
            implode(' | ', $ar_topics)
        );
    }

    /** Render abbreviation forms with edit-only controls and a flag picker for language names. */
    public function get_form_abbr($vars, $runtime = 0, $ar_broken = [], $ar_req = [])
    {
        $str_hidden = '';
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
        $oForm->Set('isButtonQuickSave', 0);
        $oForm->setTag('textarea', 'class', 'input50');
        $oForm->setTag('select', 'class', 'input50');
        $oForm->setTag('select', 'style', '');
        if ($is_edit) {
            $oForm->isButtonDel = 1;
            $oForm->Set('submitdelname', 'arControl[remove]');
            $oForm->Set('submitdel', $this->oL->m('3_remove'));
        }
        $ar_req = array_flip($ar_req);
        if (is_array($vars)) {
            $vars['flag_code'] = gw_normalize_flag_code((string) ($vars['flag_code'] ?? ''));
        }
        /* mark fields as "Required" and display error message */
        foreach ((is_array($vars) ? $vars : []) as $k => $v) {
            $ar_req_msg[$k] = $ar_broken_msg[$k] = '';
            if (isset($ar_req[$k])) {
                $ar_req_msg[$k] = '&#160;<span class="red"><b>*</b></span>';
            }
            if (isset($ar_broken[$k])) {
                $ar_broken_msg[$k] = '<span class="red"><b>' . $this->oL->m('reason_9') . '</b></span><br />';
            }
        }
        $header_action = $is_edit ? '<span style="float:right">' . $oForm->get_button('quicksave', 'submitok') . '</span>' : '';
        $str_form .= gw_get_form_title_nav($this->oL->m('1137'), $header_action);

        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<tbody><tr><td style="width:' . $v_td1_width . '"></td><td>';
        $str_form .= '</td></tr>';

        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_active]', $vars['is_active']) . '</td>' .
            '<td class="' . $v_class_2 . '">' . '<label for="' . $oForm->text_field2id('arPost[is_active]') . '">' . $this->oL->m('1320') . '</label></td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('abbr_short') . $ar_req_msg['abbr_short'] . '</td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['abbr_short'] . $oForm->field('textarea', 'arPost[abbr_short]', $vars['abbr_short']) . '</td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('abbr_long') . $ar_req_msg['abbr_long'] . '</td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['abbr_long'] . $oForm->field('textarea', 'arPost[abbr_long]', $vars['abbr_long']) . '</td>' .
            '</tr>';
        if ($is_edit) {
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '"><label for="abbr_id_display">' . $this->oL->m('id_abbr') . '</label></td>' .
                '<td class="' . $v_class_2 . '"><input type="text" id="abbr_id_display" class="input50" disabled="disabled" value="' .
                sprintf('%03d', $vars['id_abbr']) . '" /></td>' .
                '</tr>';
        }
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('id_group') . $ar_req_msg['id_group'] . '</td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['id_group'] . $oForm->field('select', 'arPost[id_group]', $vars['id_group'], 0, $this->ar_groups) . '</td>' .
            '</tr>';

        $ar_flags = gw_get_flag_options($this->oL->m('flag_none'), $vars['flag_code']);
        $show_flag = (int) $vars['id_group'] === self::LANGUAGE_NAMES_GROUP;
        $group_select_id = $oForm->text_field2id('arPost[id_group]');
        $flag_select_id = $oForm->text_field2id('arPost[flag_code]');
        $flag_preview_html = str_replace(
            '<img ',
            '<img id="abbr_flag_preview" ',
            gw_render_trns_flag($vars['flag_code'], 'abbr-flag-preview')
        );
        $oForm->setTag('select', 'disabled', $show_flag ? '' : 'disabled');
        $str_form .= '<tr id="abbr_flag_row"' . ($show_flag ? '' : ' hidden="hidden"') . '>' .
            '<td class="' . $v_class_1 . '"><label for="' . htmlspecialchars($flag_select_id, ENT_QUOTES, 'UTF-8') . '">' .
            $this->oL->m('flag_code') . $flag_preview_html . '</label></td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('select', 'arPost[flag_code]', $vars['flag_code'], 0, $ar_flags) . '</td>' .
            '</tr>';
        $oForm->unsetTag('select', 'disabled');

        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('lang') . $ar_req_msg['id_lang'] . '</td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['id_lang'] . $oForm->field('select', 'arPost[id_lang]', $vars['id_lang'], 0, $this->gw_this['vars']['ar_languages']) . '</td>' .
            '</tr>';

        $ar_dict = [0 => $this->oL->m('1113')];
        /* Per each dictionary */
        foreach ($this->gw_this['ar_dict_list'] as $k => $arDictParam) {
            $ar_dict[$arDictParam['id']] = $arDictParam['title'];
        }
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('dict') . $ar_req_msg['id_dict'] . '</td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['id_dict'] . $oForm->field('select', 'arPost[id_dict]', $vars['id_dict'], 0, $ar_dict) . '</td>' .
            '</tr>';

        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        $str_form .= $oForm->field('hidden', GW_ACTION, $this->gw_this['vars'][GW_ACTION]);
        $str_form .= $oForm->field("hidden", GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        if ($is_edit) {
            $str_form .= $oForm->field('hidden', 'arPost[id_abbr]', $vars['id_abbr']);
            $str_form .= $oForm->field('hidden', 'arPost[id_abbr_phrase]', $vars['id_abbr_phrase']);
            $str_form .= $oForm->field('hidden', 'w1', $this->gw_this['vars']['w1']);
            $str_form .= $oForm->field('hidden', 'w3', $vars['id_abbr']);
        }
        $str_form .= $oForm->field('hidden', GW_TARGET_ID, $vars['id_abbr_phrase']);
        $str_form .= $oForm->field('hidden', 'p', $this->gw_this['vars']['p']);
        $str_form .= $str_hidden;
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

    /* */
    public function browse()
    {
        global $strR;

        /* Show the post-save notice as a floating toast; the yellow banner stays elsewhere. */
        $toast_notice = trim((string) ($this->gw_this['vars']['note_afterpost'] ?? ''));
        $toast_error = trim((string) ($this->gw_this['vars']['error_afterpost'] ?? ''));
        if ($toast_notice !== '' || $toast_error !== '') {
            $this->oTpl->addVal('v:note_afterpost', '');
            if ($toast_notice !== '') {
                $strR .= gw_toast($toast_notice, true);
            }
            if ($toast_error !== '') {
                $strR .= gw_toast($toast_error, false);
            }
        }

        $strR .= $this->_get_nav();
        $is_languages_group = (int) $this->gw_this['vars']['w2'] === self::LANGUAGE_NAMES_GROUP;

        $strR .= '<table class="tbl-browse gray" cellspacing="1" cellpadding="0" border="0" width="100%">';
        $strR .= '<thead><tr style="color:' . $this->ar_theme['color_1'] . ';background:' . $this->ar_theme['color_6'] . '">';
        $strR .= '<th style="width:1%">N</th>';
        $strR .= '<th style="width:1%">ID</th>';
        if ($is_languages_group) {
            $strR .= '<th style="width:1%">' . $this->oL->m('flag_code') . '</th>';
        }
        $strR .= '<th>' . $this->oL->m('abbr_short') . '</th>';
        $strR .= '<th style="width:46%">' . $this->oL->m('abbr_long') . '</th>';
        $strR .= '<th style="width:22%">' . $this->oL->m('action') . '</th>';
        $strR .= '<th style="width:5%">' . $this->oL->m('1320') . '</th>';
        $strR .= '</tr></thead><tbody>';

        $isDn = $isUp = 1;
        $isReset = 0;

        /* The list of line feeds */
        $sql = $this->oSqlQ->getQ('get-abbr-adm', $this->gw_this['vars']['w1'], $this->gw_this['vars']['w2']);
        if (!$sql) {
            $this->oDb->haltmsg('Query storage error get-abbr-adm');
            return '';
        }
        $arSql = $this->oDb->sqlExec($sql, $this->addon_name);
        $cnt_row = 1;

        $edit_url_params = [
            'w1' => $this->gw_this['vars']['w1'],
        ];

        $remove_url_params = [
            'w1' => $this->gw_this['vars']['w1'],
            'w2' => $this->gw_this['vars']['w2'],
            GW_CSRF => $this->oSess->get_csrf_token(),
        ];

        $toggle_url_params = [
            'w1' => $this->gw_this['vars']['w1'],
            'w2' => $this->gw_this['vars']['w2'],
            GW_CSRF => $this->oSess->get_csrf_token(),
        ];

        foreach ($arSql as $k => $arV) {
            $isReset = 0;
            if ($k == 0) {
                $isReset = 1;
            }
            if (!$isUp && !$isDn) {
                $isReset = 0;
            }

            $bgcolor = $cnt_row % 2 ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];

            $href_edit = $this->oUrlBuilder->build_admin_url(
                GW_A_EDIT,
                $this->addon_name,
                $edit_url_params + [
                    GW_TARGET_ID => $arV['id_abbr'],
                ]
            );

            $href_remove = $this->oUrlBuilder->build_admin_url(
                GW_A_REMOVE,
                $this->addon_name,
                $remove_url_params + [
                    GW_TARGET_ID => $arV['id_abbr'],
                ]
            );

            $href_on = $this->oUrlBuilder->build_admin_url(
                GW_A_EDIT,
                $this->addon_name,
                $toggle_url_params + [
                    GW_TARGET_ID => $arV['id_abbr'],
                    'mode' => 'on',
                ]
            );

            $href_off = $this->oUrlBuilder->build_admin_url(
                GW_A_EDIT,
                $this->addon_name,
                $toggle_url_params + [
                    GW_TARGET_ID => $arV['id_abbr'],
                    'mode' => 'off',
                ]
            );

            $strR .= '<tr id="abbr' . $arV['id_abbr'] . '" style="background:' . $bgcolor . '">';
            $strR .= '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $cnt_row . '</td>';
            $strR .= '<td class="xt">' . sprintf('%03d', $arV['id_abbr']) . '</td>';
            if ($is_languages_group) {
                $flag_code = gw_normalize_flag_code((string) $arV['flag_code']);
                $flag_label = $flag_code !== ''
                    ? htmlspecialchars(strtoupper($flag_code), ENT_QUOTES, 'UTF-8')
                    : '<span class="gray">—</span>';
                $strR .= '<td class="xt nobr" style="text-align:center">' . gw_render_trns_flag($flag_code) . $flag_label . '</td>';
            }
            $strR .= '<td class="xu"><table><tbody><tr><td>';

            $strR .= $this->oHtml->a($href_edit, $arV['abbr_short'], '', '', $this->oL->m('3_edit'));

            $strR .= '&#160;</td></tr></tbody></table></td>';
            $strR .= '<td class="xu">';

            $strR .= $this->oHtml->a($href_edit, $arV['abbr_long'], '', '', $this->oL->m('3_edit'));

            $strR .= '</td>';
            $strR .= '<td class="actions-third" style="text-align:center">';

            $strR .= $this->oHtml->a($href_edit, $this->oL->m('3_edit'));

            $strR .= ' ';

            $this->oHtml->setTag('a', 'class', 'submitdel');
            $strR .= $this->oHtml->a($href_remove, $this->oL->m('3_remove'));
            $this->oHtml->setTag('a', 'class', '');
            $strR .= '</td>';

            $strR .= '<td class="actions-third" style="width:1%;text-align:center">';
            $strR .= $arV['is_active']
                ? $this->oHtml->a($href_off, '<span class="green">' . $this->oL->m('is_1') . '</span>')
                : $this->oHtml->a($href_on, '<span class="red">' . $this->oL->m('is_0') . '</span>', $this->oL->m('1057'));
            $strR .= '</td>';

            $strR .= '</tr>';
            $cnt_row++;
        }

        $strR .= '</tbody></table>';
        $strR .= PHP_EOL . '<script type="text/javascript">/*<![CDATA[*/';
        $strR .= 'window.scrollTo(0, jsUtils.GetRealPos(gw_getElementById("abbr' . $this->gw_this['vars']['w3'] . '")).top );';
        $strR .= '/*]]>*/</script>';
    }

    /** Edit an abbreviation, allowing a saved flag only for language names. */
    public function edit()
    {
        global $strR;
        $ar_req_fields = ['abbr_short', 'abbr_long', 'id_group', 'id_lang'];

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
                    'w1' => $this->gw_this['vars']['w1'],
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
                    'w1' => $this->gw_this['vars']['w1'],
                    'w2' => $this->gw_this['vars']['w2'],
                ]),
                $this->sys['isDebugQ'],
                $this->sys['isPause']
            );

            return;
        }
        if ($this->gw_this['vars']['post'] == '') {
            /* Get Abbr settings */
            $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-by-id', $this->gw_this['vars'][GW_TARGET_ID], $this->gw_this['vars']['w1']), $this->addon_name);
            $arSql = isset($arSql[0]) ? $arSql[0] : [];
            /* Abbreviation not found */
            if (empty($arSql)) {
                return;
            }
            /* Not submitted */
            $this->str .= $this->get_form_abbr($arSql, 0, 0, $ar_req_fields);
        } else {
            $arPost =& $this->gw_this['vars']['arPost'];
            $arPost['abbr_short'] = trim($arPost['abbr_short']);
            $arPost['abbr_long'] = trim($arPost['abbr_long']);
            $arPost['flag_code'] = (int) ($arPost['id_group'] ?? 0) === self::LANGUAGE_NAMES_GROUP
                ? gw_normalize_flag_code((string) ($arPost['flag_code'] ?? ''))
                : '';
            /* Fix on/off options */
            $arIsV = ['is_active'];
            foreach ($arIsV as $k => $v) {
                $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
            }
            /* Checking posted vars */
            $errorStr = '';
            $ar_broken = validatePostWalk($arPost, $ar_req_fields);
            if (empty($ar_broken)) {
                $q1 =& $arPost;
                $q2['is_active'] = $q1['is_active'];
                $q2['id_group'] = $q1['id_group'];
                $q2['id_dict'] = $q1['id_dict'];
                $q2['flag_code'] = $q1['flag_code'];
                $ar_query[] = gw_sql_update($q2, gw_get_tbl_name('abbr'), 'id_abbr = "' . $q1['id_abbr'] . '"');
                unset($q1['is_active']);
                unset($q1['id_abbr']);
                unset($q1['id_group']);
                unset($q1['id_dict']);
                unset($q1['flag_code']);
                $ar_query[] = gw_sql_update($q1, gw_get_tbl_name('abbr_phrase'), 'id_abbr_phrase = "' . $this->gw_this['vars'][GW_TARGET_ID] . '"');
                $this->str .= postQuery(
                    $ar_query,
                    $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name,
                        [
                            'w1' => $q1['id_lang'],
                            'w2' => $q2['id_group'],
                            'r'  => time(),
                            'w3' => $this->gw_this['vars']['w3'],
                            'note_afterpost' => $this->oL->m('1332'),
                        ]
                    ),
                    $this->sys['isDebugQ'],
                    $this->sys['isPause']
                );
            } else {
                $this->oTpl->addVal('v:note_afterpost', gw_get_note_afterpost($this->oL->m(1370)));
                $this->str .= $this->get_form_abbr($arPost, 1, $ar_broken, $ar_req_fields);
            }
        }
        $strR .= $this->str;
    }

    /** Add an abbreviation and its language entries, saving flags only for language names. */
    public function add()
    {
        global $strR;
        $ar_req_fields = ['abbr_short', 'abbr_long', 'id_group', 'id_lang'];
        if ($this->gw_this['vars']['post'] == '') {
            $arPost['abbr_long'] = '';
            $arPost['abbr_short'] = '';
            $arPost['id_abbr_phrase'] = '';
            $arPost['id_lang'] = $this->sys['locale_name'];
            $arPost['id_group'] = $this->oSess->user_get('abbr_id_group');
            /* 23 may 2006: select "Custom" on first run */
            if ($arPost['id_group'] == '') {
                $arPost['id_group'] = 5;
            }
            $arPost['id_dict'] = 0;
            $arPost['is_active'] = 1;
            $arPost['flag_code'] = '';
            $this->str .= $this->get_form_abbr($arPost, 0, 0, $ar_req_fields);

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
            /* Fix on/off options */
            $arIsV = ['is_active'];
            foreach ($arIsV as $k => $v) {
                $arPost[$v] = isset($arPost[$v]) ? $arPost[$v] : 0;
            }
            /* Checking posted vars */
            $errorStr = '';
            $ar_broken = validatePostWalk($arPost, $ar_req_fields);
            if (empty($ar_broken)) {
                $id_lang = $arPost['id_lang'];
                $ar_query[] = gw_sql_insert([
                    'is_active' => $arPost['is_active'],
                    'id_group' => $arPost['id_group'],
                    'id_dict' => $arPost['id_dict'],
                    'flag_code' => $arPost['flag_code'],
                ], gw_get_tbl_name('abbr'));

                // Insert all phrases in one statement so LAST_INSERT_ID() refers to the parent for every row.
                $other_languages = $this->gw_this['vars']['ar_languages'];
                unset($other_languages[$id_lang]);
                $languages = array_merge([$id_lang], array_keys($other_languages));
                $phrase_rows = [];
                foreach ($languages as $language) {
                    $phrase = [
                        $language,
                        $language === $id_lang ? $arPost['abbr_short'] : '',
                        $language === $id_lang ? $arPost['abbr_long'] : '',
                    ];
                    $phrase_rows[] = '(LAST_INSERT_ID(), ' . implode(', ', array_map('gw_sql_format_insert_value', $phrase)) . ')';
                }
                $phrase_table = gw_get_tbl_name('abbr_phrase');
                $ar_query[] = 'INSERT INTO `' . str_replace('`', '``', $phrase_table) . '` '
                    . '(`id_abbr`, `id_lang`, `abbr_short`, `abbr_long`) VALUES ' . implode(', ', $phrase_rows);
                $this->oSess->user_set('abbr_id_group', $arPost['id_group']);
                $this->str .= postQuery(
                    $ar_query,
                    $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
                        'w1' => $id_lang,
                        'w2' => $arPost['id_group'],
                        'note_afterpost' => $this->oL->m('abbr_created'),
                    ]),
                    $this->sys['isDebugQ'],
                    $this->sys['isPause']
                );
            } else {
                $arPost['id_abbr_phrase'] = '';
                $this->str .= $this->get_form_abbr($arPost, 1, $ar_broken, $ar_req_fields);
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
        /* Get Abbr settings */
        $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ('get-abbr-by-id', $this->gw_this['vars'][GW_TARGET_ID], $this->gw_this['vars']['w1']), $this->addon_name);
        $arSql = isset($arSql[0]) ? $arSql[0] : [];
        /* Abbreviation not found */
        if (empty($arSql)) {
            return;
        }
        if (!$this->gw_this['vars']['isConfirm']) /* if not confirmed */ {
            /* */
            $str_question = '<p class="xr"><span class="s"><b>' . $this->oL->m('9_remove') . '</b></span></p>' .
                '<p class="xt">' . $arSql['abbr_short'] . '<br />' . $arSql['abbr_long'] . '</p>';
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
            $oConfirm->setField('hidden', 'w1', $this->gw_this['vars']['w1']);
            $oConfirm->setField('hidden', 'w2', $this->gw_this['vars']['w2']);
            $oConfirm->setField('hidden', 'arPost[id_abbr]', $arSql['id_abbr']);
            $strR .= $oConfirm->Form();
        } else {
            $ar_query[] = 'DELETE FROM `' . gw_get_tbl_name('abbr') . '` WHERE id_abbr = "' . $arSql['id_abbr'] . '"';
            $ar_query[] = 'DELETE FROM `' . gw_get_tbl_name('abbr_phrase') . '` WHERE id_abbr = "' . $arSql['id_abbr'] . '"';
            $strR .= postQuery(
                $ar_query,
                $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, [
                    'w1' => $this->gw_this['vars']['w1'],
                    'w2' => $this->gw_this['vars']['w2'],
                    'note_afterpost' => $this->oL->m('abbr_deleted'),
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
