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

class gw_addon_users_admin extends gw_addon
{
    private const LOGIN_AS_MODE = 'login-as';

    public $str;
    public $ar           = [];
    public $ar_component = [];
    /* Current component name */
    public $component;
    /** @var array */
    public $ar_state = [];

    /* Autoexec */
    public function __construct()
    {
        $this->init();

        /* Edit own settings by default */
        if ($this->gw_this['vars']['w1'] == '') {
            $this->gw_this['vars']['w1'] = $this->oSess->id_user;
        }
        /* Check permissions on editing other user`s profile */
        if (($this->gw_this['vars']['w1'] != $this->oSess->id_user) && !$this->oSess->is('is-users')) {
            $this->gw_this['vars']['w1'] = $this->oSess->id_user;
        }
        /* Set special attribute for editing further options */
        $this->sys['is_profile_owner'] = 0;
        if ($this->gw_this['vars']['w1'] == $this->oSess->id_user) {
            $this->sys['is_profile_owner'] = 1;
        }
        /* All statements */
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_ADD) {
            $this->gw_this['vars']['w1'] = '';
        }
        $this->ar_state = ['is_user_add' => 0, 'is_user_edit' => 0, 'is_profile' => $this->sys['is_profile_owner']];
        if (!$this->sys['is_profile_owner']
            && $this->oSess->is('is-users')
            && $this->gw_this['vars']['w1']
        ) {
            $this->ar_state['is_user_edit'] = 1;
        }
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_ADD) {
            $this->ar_state['is_user_add'] = 1;
            $this->ar_state['is_profile'] = 0;
            $this->gw_this['vars']['w1'] = '';
        }
    }

    /* */
    public function _get_nav()
    {
        return '<div class="actions-secondary">' .
            implode(' ', $this->gw_this['ar_actions_list'][$this->component]) .
            '</div>';
    }

    /**
     * Render registration, dictionary assignments, and other user settings.
     */
    public function get_form_user($vars, $runtime = 0, $ar_broken = [], $ar_req = [])
    {
        $str_hidden = '';
        $login_as_form = '';
        $str_form = '';
        $str_js = '';
        $v_class_1 = 'td1';
        $v_class_2 = 'td2';
        $v_td1_width = '25%';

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

        $oForm->arLtr = [
            'arPost[visualtheme]',
            'arPost[user_settings][locale_name]',
            'arPost[login]',
            'arPost[gmt_offset]',
            'arPost[pass_new]',
            'arPost[pass_confirm]',
            'arPost[user_email]',
        ];

        if ($this->sys['is_upload']) {
            $oForm->Set('enctype', 'multipart/form-data');
        }

        if ($this->ar_state['is_user_add']) {
            $oForm->Set('submitok', $this->oL->m('3_add'));
        }

        $oForm->Set('isButtonCancel', 1);
        $oForm->Set('isButtonSubmit', 1);
        if (!$this->ar_state['is_user_add']) {
            $oForm->Set('isButtonQuickSave', 1);
        }
        $ar_req = array_flip($ar_req);
#		unset($vars['user_settings']);
#prn_r( $vars );
        /* mark fields as "Required" and display error message */
        foreach ($vars as $k => $v) {
            $ar_req_msg[$k] = $ar_broken_msg[$k] = '';
            if (isset($ar_req[$k])) {
                $ar_req_msg[$k] = '&#160;<span class="red"><strong>*</strong></span>';
            }
            if (isset($ar_broken[$k])) {
                $ar_broken_msg[$k] = '<span class="red"><strong>' . $this->oL->m('reason_9') . '</strong></span><br />';
            }
        }

        /* */
        $oForm->setTag('input', 'class', 'input75');
        $oForm->setTag('select', 'class', 'input75');
        /* */
        $ar_timezones = ['-12'   => 'UTC -12',
                         '-11'   => 'UTC -11',
                         '-10'   => 'UTC -10',
                         '-9.5'  => 'UTC -9:30',
                         '-9'    => 'UTC -9',
                         '-8'    => 'UTC -8',
                         '-7'    => 'UTC -7',
                         '-6'    => 'UTC -6',
                         '-5'    => 'UTC -5',
                         '-4'    => 'UTC -4',
                         '-3.5'  => 'UTC -3:30',
                         '-3'    => 'UTC -3',
                         '-2.5'  => 'UTC -2:30',
                         '-2'    => 'UTC -2',
                         '-1'    => 'UTC -1',
                         '0'     => $this->oL->m('1356'),
                         '0.5'   => 'UTC +0:30',
                         '1'     => 'UTC +1',
                         '2'     => 'UTC +2',
                         '3'     => 'UTC +3',
                         '3.5'   => 'UTC +3:30',
                         '4'     => 'UTC +4',
                         '4.5'   => 'UTC +4:30',
                         '5'     => 'UTC +5',
                         '5.5'   => 'UTC +5:30',
                         '5.75'  => 'UTC +5:45',
                         '6'     => 'UTC +6',
                         '6.5'   => 'UTC +6:30',
                         '7'     => 'UTC +7',
                         '7.5'   => 'UTC +7:30',
                         '8'     => 'UTC +8',
                         '9'     => 'UTC +9',
                         '9.5'   => 'UTC +9:30',
                         '10'    => 'UTC +10',
                         '10.5'  => 'UTC +10:30',
                         '11'    => 'UTC +11',
                         '11.5'  => 'UTC +11:30',
                         '12'    => 'UTC +12',
                         '12.75' => 'UTC +12:45',
                         '13'    => 'UTC +13',
                         '13.75' => 'UTC +13:45',
                         '14'    => 'UTC +14',
        ];
        /* */
        $str_form .= gw_get_form_title_nav($this->oL->m('user_reginfo'), $oForm->get_header_quick_save());
        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';

        if ($this->ar_state['is_user_edit'] || $this->oSess->is('is-login')) {
            /* allow edit username */
            $oForm->setTag('input', 'maxlength', '32');
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('login') . ':' . $ar_req_msg['login'] . '</td>' .
                '<td class="' . $v_class_2 . '">' . $ar_broken_msg['login'] . $oForm->field('input', 'arPost[login]', textcodetoform($vars['login'])) . '<div class="gray">' . $this->oL->m('tip025') . '</div></td>' .
                '</tr>';
            $oForm->setTag('input', 'maxlength', '');
        } else {
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('login') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div class="form-value75 disabled">' . $vars['login'] . '</div></td>' .
                '</tr>';
        }
        if ($this->ar_state['is_user_edit'] || $this->oSess->is('is-password')) {
            /* allow edit username */
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('pass_new') . ':' . $ar_req_msg['pass_new'] . '</td>' .
                '<td class="' . $v_class_2 . '">' . $ar_broken_msg['pass_new'] . $oForm->field("pass", "arPost[pass_new]", textcodetoform($vars['pass_new']), gw_session_1_9::PASSWORD_MAX_LENGTH) .
                ($this->ar_state['is_user_add'] ? '' : '<div class="gray">' . $this->oL->m('tip023') . '</div>') . '</td>' .
                '</tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('pass_confirm') . ':' . $ar_req_msg['pass_confirm'] . '</td>' .
                '<td class="' . $v_class_2 . '">' . $ar_broken_msg['pass_confirm'] . $oForm->field('pass', 'arPost[pass_confirm]', textcodetoform($vars['pass_confirm']), gw_session_1_9::PASSWORD_MAX_LENGTH) .
                ($this->ar_state['is_user_add'] ? '' : '<div class="gray">' . $this->oL->m('tip024') . '</div>') . '</td>' .
                '</tr>';
        }
        if ($this->ar_state['is_user_edit'] || $this->oSess->is('is-email')) {
            /* allow edit e-mail */
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('contact_email') . ': </td>' .
                '<td class="' . $v_class_2 . '">' . $ar_broken_msg['user_email'] . $oForm->field('input', 'arPost[user_email]', textcodetoform($vars['user_email']), 16) . '</td>' .
                '</tr>';
        } else {
            $email_display = trim($vars['user_email']) === '' ? '&#160;' : gw_htmlspecialchars_ltgt($vars['user_email']);
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('y_email') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div class="form-value75 disabled">' . $email_display . '</div></td>' .
                '</tr>';
        }
        /* Send notice */
        if ($this->ar_state['is_user_add']) {
            // The checkbox is always clickable; an empty e-mail is reported on submit.
            $str_form .= '<tr>';
            $str_form .= '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_send_notice]', $vars['is_send_notice']) . '</td>';
            $str_form .= '<td class="' . $v_class_2 . '"><label for="arPost_is_send_notice_">' . $this->oL->m('user_notice') . '</label>';
            $str_form .= '</td>';
            $str_form .= '</tr>';
        }
        /* */
        if ($this->ar_state['is_user_edit']) {
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('date_register') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div class="form-value75 disabled">' . date_extract_int($vars['date_reg'] + ($this->oSess->user_get_time_seconds()), "%d %FL %Y %H:%i:%s") . '</div></td>' .
                '</tr>';
            $str_form .= '<tr class="dict-readonly-row">' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('date_logged') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div class="form-value75 disabled">' . ((($vars['date_login'] / 1) != 0) ? date_extract_int($vars['date_login'] + ($this->oSess->user_get_time_seconds()), "%d %FL %Y %H:%i:%s") : '&#160;') . '</div></td>' .
                '</tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('termsamount') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div class="form-value75 disabled">' . $this->oFunc->number_format($vars['int_items'], 0, $this->oL->languagelist(LOCALE_LANG_RULES)) . '</div></td>' .
                '</tr>';
            $str_form .= '<tr>';
            $str_form .= '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_active]', $vars['is_active']) . '</td>';
            $str_form .= '<td class="' . $v_class_2 . '"><label for="arPost_is_active_">' . $this->oL->m('allow_user') . '</label>';
            $user_id = (int) $this->gw_this['vars']['w1'];
            if ($user_id > $this->oSess->id_guest) {
                $actions = ['sessions' => 'user_remove_sessions'];
                if ($user_id !== 2) {
                    $actions[1] = 'user_remove_account';
                }
                $title = htmlspecialchars($this->oL->m('user_remove_confirmation_required'), ENT_QUOTES, 'UTF-8');
                $str_form .= '<div class="actions-third user-access-actions">';
                foreach ($actions as $mode => $label) {
                    $url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, GW_T_USERS, ['w1' => $user_id, 'remove' => $mode]);
                    $str_form .= '<a class="submitdel" href="' . append_url($url) . '" title="' . $title . '">'
                        . $this->oL->m($label) . '</a>';
                }
                $token = $this->oSess->get_login_as_token($vars);
                if ($token !== '') {
                    $str_form .= '<button type="submit" form="gw-login-as" name="submit" value="' . $token . '">'
                        . $this->oL->m('user_login_as') . '</button>';
                    // Submit independently of the profile form so switching users never saves pending edits.
                    $login_as_form = '<form id="gw-login-as" method="post" action="' . gw_htmlspecialchars_ltgt($this->sys['page_admin']) . '">'
                        . $oForm->field('hidden', GW_ACTION, GW_A_EDIT)
                        . $oForm->field('hidden', GW_TARGET, GW_T_USERS)
                        . $oForm->field('hidden', 'w1', $user_id)
                        . $oForm->field('hidden', 'mode', self::LOGIN_AS_MODE)
                        . '</form>';
                }
                $str_form .= '</div>';
            }
            $str_form .= '</td>';
            $str_form .= '</tr>';
        }
        if ($this->_can_edit_simultaneous_access()
            && in_array($this->gw_this['vars'][GW_ACTION], [GW_A_EDIT, 'edit-own'], true)
        ) {
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_multiple]', $vars['is_multiple']) . '</td>' .
                '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[is_multiple]') . '">' . $this->oL->m('1361') . '</label><div class="gray">' . $this->oL->m('tip_is_multiple') . '</div></td>' .
                '</tr>';
        }
        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        /* Assigned dictionaries */
        $str_form .= gw_get_form_title_nav($this->oL->m('user_dictionaries'));
        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';

        /* Per each dictionary */
        $cnt = 0;
        $ar_dict_ids = [];

        foreach ($this->gw_this['ar_dict_list'] as $k => $arDictParam) {
            $is_assigned = 0;
            /* $vars['dictionaries'] is flipped */
            if (isset($vars['dictionaries'][$arDictParam['id']])) {
                $is_assigned = 1;
            }
            /* show the list of assigned dictionaries to user */
            if ($this->ar_state['is_profile'] && !$is_assigned) {
                continue;
            }
            $str_external_link = $arDictParam['is_active']
                ? '<a href="' . $this->sys['page_index'] . '?a=index&amp;d=' . $arDictParam['dict_uri'] . '" onclick="window.open(this.href);return false;">&gt;&gt;&gt;</a> '
                : '<span class="gray">&gt;&gt;&gt; </span>';
            $str_checkbox = '';
            $str_label = $arDictParam['title'];
            if (($this->ar_state['is_user_add'] || $this->ar_state['is_user_edit'])) {
                $str_checkbox = $oForm->field('checkbox', 'arPost[dictionaries][' . $arDictParam['id'] . ']', $is_assigned);
                $str_label = '<label for="arPost_dictionaries_' . $arDictParam['id'] . '_">' . $arDictParam['title'] . '</label>';
            }
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $str_checkbox . '</td><td class="td2 actions-third">' . $str_external_link . $str_label . '</td>' .
                '</tr>';
            $cnt++;
            $ar_dict_ids[] = $arDictParam['id'];
        }

#prn_r( $this->ar_state );
        if (!$this->ar_state['is_profile'] && $cnt) {
            /* Check/Uncheck All */
            $str_form .= '<tr><td></td><td class="td2 gray">
					<a href="#" onclick="return setCheckboxesDict(true, \'' . implode(',', $ar_dict_ids) . '\')">' . $this->oL->m('select_on') . '</a>
					&#8226;
					<a href="#" onclick="return setCheckboxesDict(false, \'' . implode(',', $ar_dict_ids) . '\')">' . $this->oL->m('select_off') . '</a>
				</td>
				</tr>';
        }

        /* No assigned dictionaries */
        if (!$cnt) {
            if ($this->oSess->is('is-sys-settings')) {
                /* Admin user */
                $msg_no_dict = $this->oL->m('1400');
            } else {
                /* Other users */
                $msg_no_dict = $this->oL->m('reason_4');
            }
            $str_form .= '<tr><td></td><td class="' . $v_class_2 . '">' . $msg_no_dict . '</td></tr>';
        }

#prn_r( $this->oSess->user_get('dictionaries') );

        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';


        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('1338') . ': </td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['user_fname'] . $oForm->field('input', 'arPost[user_fname]', textcodetoform($vars['user_fname'])) . '</td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('1339') . ': </td>' .
            '<td class="' . $v_class_2 . '">' . $ar_broken_msg['user_sname'] . $oForm->field('input', 'arPost[user_sname]', textcodetoform($vars['user_sname'])) . '</td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('user_location') . ':</td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('input', 'arPost[user_settings][location]', textcodetoform($vars['user_settings']['location'])) . '</td>' .
            '</tr>';
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('user_affiliation') . ':</td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('input', 'arPost[user_settings][affiliation]', textcodetoform($vars['user_settings']['affiliation'])) . '</td>' .
            '</tr>';

        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';

        /* Options */
        $str_form .= gw_get_form_title_nav($this->oL->m('options'));
        $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
        $str_form .= '<table class="gw2TableFieldset" width="100%">';
        $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';


        $oForm->setTag('select', 'style', 'width:75%');
#		$str_form .= '<tr>'.
#					'<td style="width:'.$v_td1_width.'" class="'.$v_class_1.'">' . $this->oL->m('visual_theme') . ':</td>'.
#					'<td class="'.$v_class_2.' gray">' . $oForm->field('select', 'arPost[user_settings][visualtheme]', $vars['user_settings']['visualtheme'], 0, $this->gw_this['ar_themes_select']);
#		if ($this->oSess->is('is-sys-settings'))
#		{
#			$str_form .= ' ['.$this->oHtml->a($this->sys['page_admin'].'?'.GW_ACTION.'='.GW_A_BROWSE.'&'.GW_TARGET.'=visual-themes', $this->oL->m('3_edit')).']';
#		}
#		$str_form .= '</td>'.
#					'</tr>';
        /* Interface language: only active languages, named in the interface locale */
        $ar_active_languages = gw_admin_active_languages();
        $ar_language_options = $ar_active_languages !== []
            ? $ar_active_languages
            : $this->gw_this['vars']['ar_languages'];
        $str_form .= '<tr>' .
            '<td class="' . $v_class_1 . '">' . $this->oL->m('lang') . ':</td>' .
            '<td class="' . $v_class_2 . '">' . $oForm->field('select', 'arPost[user_settings][locale_name]', $vars['user_settings']['locale_name'], 0, $ar_language_options) . gw_admin_languages_edit_button($this->oSess->is('is-tvs')) . '</td>' .
            '</tr>';
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT || $this->gw_this['vars'][GW_ACTION] == 'edit-own') {
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('1104') . ':</td>' .
                '<td class="' . $v_class_2 . '"><div style="margin-bottom:4px">' . $this->oL->m('1103') . ': <strong>' .
                date_extract_int($this->oSess->user_get_time(), "%H:%i %d %FL %Y") .
                '</strong></div>' .
                $oForm->field('select', 'arPost[user_settings][gmt_offset]', $vars['user_settings']['gmt_offset'], 0, $ar_timezones) . '</td>' .
                '</tr>';
            /* Summer Time/DST is in effect */
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[user_settings][is_dst]', $vars['user_settings']['is_dst']) . '</td>' .
                '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[user_settings][is_dst]') . '">' . $this->oL->m('1340') . '</label></td>' .
                '</tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[is_show_contact]', $vars['is_show_contact']) . '</td>' .
                '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[is_show_contact]') . '">' . $this->oL->m('allow_showcontact') . '</label></td>' .
                '</tr>';
            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[user_settings][is_htmled]', $vars['user_settings']['is_htmled']) . '</td>' .
                '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[user_settings][is_htmled]') . '">' . $this->oL->m('allow_htmleditor') . '</label></td>' .
                '</tr>';
        }

        $str_form .= '</tbody></table>';
        $str_form .= '</fieldset>';


        /* Avatar */
        if ($this->gw_this['vars'][GW_ACTION] == GW_A_EDIT || $this->gw_this['vars'][GW_ACTION] == 'edit-own') {
            /* No avatar: an empty frame of the maximum avatar size */
            $vars['avatar_img_html'] = '<div class="user-avatar-empty" style="width:' . (int) $this->sys['avatar_max_x'] . 'px;height:' . (int) $this->sys['avatar_max_y'] . 'px"></div>';
            if ($vars['user_settings']['avatar_img']) {
                $vars['avatar_img_html'] = '<div id="user-avatar"><img width="' . $vars['user_settings']['avatar_img_x'] . '" height="' . $vars['user_settings']['avatar_img_y'] . '" src="' . $this->sys['path_temporary'] . '/a/' . $vars['user_settings']['avatar_img'] . '" alt="" /></div>';
            }
            $str_form .= gw_get_form_title_nav($this->oL->m('1116'));
            $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
            $str_form .= '<table class="gw2TableFieldset" width="100%">';
            $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';

            $str_form .= '<tr>' .
                '<td class="' . $v_class_1 . '">' . $this->oL->m('1111') . ':</td>' .
                '<td class="' . $v_class_2 . '">' . $vars['avatar_img_html'];
            if ($vars['user_settings']['avatar_img'] != '') {
                $str_form .= '<span class="actions-third">';
                $str_form .= '<script type="text/javascript">';
                $str_form .= 'function USER_remove_avatar() {
gw_getElementById("user-avatar").innerHTML = "";
gw_getElementById("arPost_is_remove_avatar_").value = 1;
gw_getElementById("arPost_user_settings_is_use_avatar_").value = "";
gw_getElementById("arPost_user_settings_is_use_avatar_").checked = false;
document.forms[\'vbform\'][\'submit1\'].click();
}';
                $str_form .= '</script>';
                $this->oHtml->setTag('a', 'onclick', 'return confirm(\'' . $this->oL->m('3_remove') . ': &quot;' . htmlspecialchars($vars['user_settings']['avatar_img']) . '&quot;. ' . $this->oL->m('9_remove') . '\' )');
                $str_form .= $this->oHtml->a('javascript:USER_remove_avatar();', $this->oL->m('3_remove'));
                $this->oHtml->setTag('a', 'onclick', '');
                $str_form .= '</span>';
            }
            $str_form .= '</td>';
            $str_form .= '</tr>';

            if ($this->sys['is_upload']) {
                $str_form .= '<tr>' .
                    '<td class="' . $v_class_1 . '">' . $this->oL->m('1108') . ':</td>' .
                    '<td class="' . $v_class_2 . '">' .
                    $oForm->field('file', 'file_location') .
                    '<p>' . $this->oL->m('1109', $this->sys['avatar_max_x'], $this->sys['avatar_max_y'], $this->sys['avatar_max_kb']) . '</p>' .
                    '<p>' . $this->oL->m('1110') . ': <strong>jpg, png</strong></p>' .
                    '<p>' . $this->oL->m('1117') . '</p>' .
                    '</td>' .
                    '</tr>';
                $str_form .= '<tr>' .
                    '<td class="' . $v_class_1 . '">' . $oForm->field('checkbox', 'arPost[user_settings][is_use_avatar]', $vars['user_settings']['is_use_avatar']) . '</td>' .
                    '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[user_settings][is_use_avatar]') . '">' . $this->oL->m('is_use_avatar') . '</label></td>' .
                    '</tr>';
            }
            $str_form .= '</tbody></table>';
            $str_form .= '</fieldset>';
        }

        /* Permissions  */
        /* See also class.session-1.9.php, menumanager_admin.php */
        $ar_permissions_list = [
            [
                'is-email'    => '1314',
                'is-login'    => '1315',
                'is-password' => '1316',
                'is-profile'  => '1355',
                'is-users'    => '1262',
            ],
            [
                'is-topics-own' => '1257',
                'is-topics'     => '1312',
            ],
            [
                'is-dicts-own' => '1258',
                'is-dicts'     => '1260',
            ],
            [
                'is-terms-own'    => '1261',
                'is-terms'        => '1259',
                'is-terms-import' => '1263',
                'is-terms-export' => '1264',
            ],
            [
                'is-sys-settings' => '1265',
                'is-sys-mnt'      => '1313',
                'is-tvs'          => 'permission_tvs',
            ],
        ];
        $str_form .= gw_get_form_title_nav($this->oL->m('1037'));
        $ar_permissions_user = gw_user_permissions_decode($vars['user_perm']);
        $ar_permissions_ids = [];
        if ($this->ar_state['is_profile']) {
            $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
            $str_form .= '<table class="gw2TableFieldset" width="100%">';
            $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';
        }
        foreach ($ar_permissions_list as $k => $arV) {
            if (!$this->ar_state['is_profile']) {
                $str_form .= '<fieldset class="admform"><legend class="xq">&#160;</legend>';
                $str_form .= '<table class="gw2TableFieldset" width="100%">';
                $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';
            }
            foreach ($arV as $fieldname => $caption) {
                $str_checked = ((isset($ar_permissions_user[strtoupper($fieldname)]) && $ar_permissions_user[strtoupper($fieldname)])
                    ? 'checked="checked" '
                    : '');
                if ($this->ar_state['is_profile']) {
                    /* Show permission info when enabled */
                    if ($str_checked) {
                        $str_form .= '<tr>' .
                            '<td class="' . $v_class_1 . '"></td>' .
                            '<td class="' . $v_class_2 . '">' . $this->oL->m($caption) . '</td>' .
                            '</tr>';
                    }
                } else {
                    /* Allow to check */
                    $str_form .= '<tr>' .
                        '<td class="' . $v_class_1 . '"><input id="' . $oForm->text_field2id('arPost[' . $fieldname . ']') . '" ' . $str_checked . ' value="' . $fieldname . '" name="arPost[is_permissions][]" type="checkbox" /></td>' .
                        '<td class="' . $v_class_2 . '"><label for="' . $oForm->text_field2id('arPost[' . $fieldname . ']') . '">' . $this->oL->m($caption) . '</label></td>' .
                        '</tr>';
                }
                $ar_permissions_ids[] = $fieldname;
                $cnt++;
            }
            if (!$this->ar_state['is_profile']) {
                $str_form .= '</tbody></table></fieldset>';
            }
        }
        if ($this->ar_state['is_profile']) {
            $str_form .= '</tbody></table></fieldset>';
        } else {
            $str_form .= '<script type="text/javascript">/*<![CDATA[*/var arPerm = new Array("' . implode('","', $ar_permissions_ids) . '"); /*]]>*/</script>';
            $str_form .= '<table class="gw2TableFieldset" width="100%">';
            $str_form .= '<thead><tr><td style="width:' . $v_td1_width . '"></td><td></td></tr></thead><tbody>';
            $str_form .= '<tr><td></td><td class="td2 gray">
					<a href="#" onclick="return setCheckboxesPerm(1)">' . $this->oL->m('role_editor') . '</a>
					&#8226;
					<a href="#" onclick="return setCheckboxesPerm(2)">' . $this->oL->m('role_dict_editor') . '</a>
					&#8226;
					<a href="#" onclick="return setCheckboxesPerm(3)">' . $this->oL->m('role_moderator') . '</a>
					&#8226;
					<a href="#" onclick="return setCheckboxesPerm(4)">' . $this->oL->m('role_administrator') . '</a>
					&#8226;
					<a href="#" onclick="return setCheckboxesPerm(false)">' . $this->oL->m('select_off') . '</a>
				</td>
				</tr>';
            $str_form .= '</tbody></table>';
        }
        $str_form .= $oForm->field('hidden', 'arPost[is_remove_avatar]', 0);
        $str_form .= $oForm->field('hidden', GW_ACTION, $this->gw_this['vars'][GW_ACTION]);
        $str_form .= $oForm->field('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
        $str_form .= $oForm->field('hidden', 'w1', $this->gw_this['vars']['w1']);
        $str_form .= $str_hidden;
        return $oForm->Output($str_form) . $login_as_form;
    }

    /**
     * Delete an avatar image. Only a plain file inside the avatar directory is deleted.
     *
     * @param mixed $filename File name saved in the user settings.
     */
    private function _remove_avatar_file($filename): void
    {
        if (!is_string($filename) || basename($filename) !== $filename || !preg_match('/\.(?:gif|jpe?g|png)\z/i', $filename)) {
            return;
        }
        $this->oFunc->file_remove_f($this->sys['path_temporary'] . '/a/' . $filename);
    }

    /** Check whether the current user can change the simultaneous-access setting. */
    private function _can_edit_simultaneous_access(): bool
    {
        return $this->oSess->is('is-sys-settings') || $this->oSess->is('is-users');
    }

    /** Handle the dedicated POST without entering the profile save path. */
    private function _login_as(): void
    {
        $vars = $this->gw_this['vars'];
        $user_id = filter_var($vars['w1'], FILTER_VALIDATE_INT);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !$this->ar_state['is_user_edit']
            || !$this->oSess->is('is-users')
            || $user_id === false
            || !$this->oSess->login_by_token($user_id, $vars['submit'] ?? '')
        ) {
            http_response_code(403);
            $this->str .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
            return;
        }

        /* Apply the interface language saved in the target user profile */
        $profile = $this->oSess->user_load_values($user_id);
        gw_sync_profile_interface_locale(
            $this->gw_this['vars'],
            gw_filter_active_interface_languages($this->gw_this['vars']['ar_languages']),
            $profile['user_settings']['locale_name'] ?? '',
            $this->sys['locale_name']
        );

        gwtk_header($this->sys['page_admin']);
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
}

/* */
$oAddonAdm = new gw_addon_users_admin;
$oAddonAdm->alpha();
/* */
/* Do not load old components */
$pathAction = '';
