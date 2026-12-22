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

#$this->sys['isDebugQ'] = 1;
$arQ = [];

/** @var gw_addon_visual_themes_admin $this */
switch ($this->gw_this['vars']['mode']) {
    case 'off':
        /* Prevent disabling admin theme */
        if ($this->gw_this['vars']['tid'] == 'gw_admin') {
            $this->gw_this['vars']['tid'] = '';
        }

        $arQ[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'theme`
						SET `is_active` = "0"
						WHERE `id_theme` = "' . gw_text_sql($this->gw_this['vars']['tid']) . '"';

        /* 28 Sep 2010: Redirect with anchor to theme */
        $this->str .= postQuery($arQ, GW_ACTION . '=' . GW_A_BROWSE . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET] . '#theme-' . $this->gw_this['vars']['tid'], $this->sys['isDebugQ'], 0);

        return;
        break;

    case 'on':

        /* Prevent changing admin theme */
        if ($this->gw_this['vars']['tid'] == 'gw_admin') {
            $this->gw_this['vars']['tid'] = '';
        }
        $arQ[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'theme`
						SET `is_active` = "1"
						WHERE `id_theme` = "' . gw_text_sql($this->gw_this['vars']['tid']) . '"';

        /* 28 Sep 2010: Redirect with anchor to theme */
        $this->str .= postQuery($arQ, GW_ACTION . '=' . GW_A_BROWSE . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET] . '#theme-' . $this->gw_this['vars']['tid'], $this->sys['isDebugQ'], 0);

        return;
        break;
    case 'copy':

        /* 5 Oct 2010: Copy Visual theme */

        /* Prevent copying admin theme */
        if ($this->gw_this['vars']['tid'] == 'gw_admin') {
            return;
            break;
        }

        /* Set a new Theme system name */
        $s_id_theme = 'copy_of_' . $this->gw_this['vars']['tid'];

        /* Prepare queries for a new Theme */
        $a_q = [];

        /* Read the current Theme settings */
        $s_sql = 'SELECT * FROM `' . $this->sys['tbl_prefix'] . 'theme` WHERE `id_theme` = "' . gw_text_sql($this->gw_this['vars']['tid']) . '"';
        $a_sql = $this->oDb->sqlExec($s_sql, $this->component);

        foreach ($a_sql as $i_row => $a_row) {
            unset($a_row['id']);
            $a_row['id_theme'] = $s_id_theme;
            $a_row['theme_name'] = 'Copy of ' . $a_row['theme_name'];
            $a_row['theme_author'] = '';
            $a_row['theme_email'] = '';
            $a_row['theme_url'] = '';
            $a_q[] = gw_sql_insert($a_row, $this->sys['tbl_prefix'] . 'theme');
        }

        /* Read the current templates settings */
        $s_sql = 'SELECT * FROM `' . $this->sys['tbl_prefix'] . 'theme_settings` WHERE `id_theme` = "' . gw_text_sql($this->gw_this['vars']['tid']) . '"';
        $a_sql = $this->oDb->sqlExec($s_sql, $this->component);

        foreach ($a_sql as $i_row => $a_row) {
            unset($a_row['id']);
            $a_row['id_theme'] = $s_id_theme;
            $a_q[] = gw_sql_insert($a_row, $this->sys['tbl_prefix'] . 'theme_settings');
        }

        /**
         * -------------------------
         * Copy Visual Theme files
         * -------------------------
         */
        /* Create directory */
        $s_path_target = $this->sys['path_temporary'] . '/t/' . $s_id_theme;
        $this->oFunc->file_put_contents($s_path_target . '/_', '');

        $this->str .= '<ul class="xt">';
        foreach (glob($this->sys['path_temporary'] . '/t/' . $this->gw_this['vars']['tid'] . '/*.*') as $file_src) {
            $file_target = $s_path_target . '/' . basename($file_src);
            $is_copy = copy($file_src, $file_target);
            $this->str .= '<li>' . $file_target . ' ' . ($is_copy ? 'ok' : $this->oL->m('error')) . '</li>';
        }
        $this->str .= '</ul>';

        /* Redirect to the list of themes and highlight copied theme */
        $this->str .= postQuery($a_q, GW_ACTION . '=' . GW_A_BROWSE . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET] . '#theme-' . $s_id_theme, $this->sys['isDebugQ'], 0);

        return;
        break;
    case 'default':

        /* Change cookie? */
        gw_set_cookie('gw_visualtheme', $this->gw_this['vars']['tid'], 0);

        /* 28 Sep 2010: Assign this theme as system */
        $arQ[] = 'UPDATE `' . $this->sys['tbl_prefix'] . 'settings`
						SET `settings_val` = "' . gw_text_sql($this->gw_this['vars']['tid']) . '"
						WHERE `settings_key` = "visualtheme"';
        $this->str .= postQuery($arQ, GW_ACTION . '=' . GW_A_BROWSE . '&' . GW_TARGET . '=' . $this->gw_this['vars'][GW_TARGET] . '#theme-' . $this->gw_this['vars']['tid'], $this->sys['isDebugQ'], 0);

        return;
        break;
}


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

/* */
$this->str .= $this->_get_nav();

$ar_req_fields = [];
if ($this->gw_this['vars']['post'] == '') {
    /* Removing */
    if ($this->gw_this['vars']['remove']) {
        /* Change heading */
        $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m('3_remove');
        $str_question = '<p class="xr red"><strong>' . $this->oL->m('9_remove') . '</strong></p>';
        $str_question .= $this->gw_this['vars']['tid'];
        if ($this->gw_this['vars']['w2']) {
            $str_question .= '<br />' . $this->gw_this['vars']['w2'];
        }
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
        $oConfirm->setField('hidden', 'tid', $this->gw_this['vars']['tid']);
        if ($this->gw_this['vars']['w2']) {
            $oConfirm->setField('hidden', 'w1', $this->gw_this['vars']['w1']);
            $oConfirm->setField('hidden', 'w2', $this->gw_this['vars']['w2']);
        }
        $this->str .= $oConfirm->Form();
        return;
    }

    /* Not submitted */
    if ($this->gw_this['vars']['w1']) {
        /* Read the group of settings &w1=id_group */
        $arSql = $this->oDb->sqlExec($this->oSqlQ->getQ(
            'get-settings-by-gp', gw_text_sql($this->gw_this['vars']['tid']), gw_text_sql($this->gw_this['vars']['w1']))
        );
        /* Edit CSS-files */
        if ($this->gw_this['vars']['w1'] == 'css') {
            $path_css = $this->sys['path_temporary'] . '/t/' . $this->gw_this['ar_themes'][$this->gw_this['vars']['tid']]['id_theme'];
            $arSql = [
                ['settings_key' => 'css_style', 'settings_value' => $this->oFunc->file_get_contents($path_css . '/style.css')],
                ['settings_key' => 'css_print', 'settings_value' => $this->oFunc->file_get_contents($path_css . '/style_print.css')],
            ];
        }
    } else {
        $this->gw_this['vars']['w1'] = 0;
        $arSql = $this->gw_this['ar_themes'][$this->gw_this['vars']['tid']];
        $arT = [];
        $i = 0;
        foreach ($arSql as $arK => $arV) {
            $arT[$i]['settings_key'] = $arK;
            $arT[$i]['settings_value'] = $arV;
            $i++;
        }
        $arSql = &$arT;
    }
    $ar_tpl_pages = $this->get_tpl_pages($this->gw_this['vars']['tid']);
    /* Table heading */
    $this->str .= '<div class="xt" style="padding-bottom:5px">' . implode(' - ', $ar_tpl_pages) . '</div>';
    /* The current template name */
    $this->cur_template = isset($ar_tpl_pages[$this->gw_this['vars']['w1']]) && ($this->gw_this['vars']['w1'] != 'css') ? strip_tags($ar_tpl_pages[$this->gw_this['vars']['w1']]) : $this->oL->m('1137');
    if ($this->gw_this['vars']['w1'] == 'css') {
        $this->cur_template = 'CSS';
    }
    /* */
    $this->sys['id_current_status'] = $this->sys['id_current_status'] . ': ' . $this->cur_template;
    /* */
    $this->str .= $this->get_form_theme($arSql, 0, 0, $ar_req_fields);
    /* Tips: where page templates are read from */
    foreach ($arSql as $arV) {
        if (preg_match('/^tpl_/', $arV['settings_key'])) {
            $str_path = htmlspecialchars($this->sys['path_tpl_files'] . '/' . $this->gw_this['vars']['tid'] . '/tpl_header.html', ENT_QUOTES);
            $str_help = '<dl>' .
                '<dt><b>[' . $this->oL->m('tpl_source_db') . ']</b></dt>' .
                '<dd>' . $this->oL->m('tpl_tip_db') . '</dd>' .
                '<dt><b>[' . $this->oL->m('tpl_source_file') . ']</b></dt>' .
                '<dd>' . sprintf($this->oL->m('tpl_tip_file'), '<code>' . $str_path . '</code>') .
                ' ' . sprintf(
                    $this->oL->m('tpl_tip_path'),
                    '<code>db_config.php</code>',
                    '<code>' . htmlspecialchars("\$sys['path_tpl_files'] = '../glossword_templates';", ENT_QUOTES) . '</code>'
                ) . '</dd>' .
                '</dl>';
            $this->str .= '<br />' . kTbHelp($this->oL->m('2_tip'), $str_help);
            break;
        }
    }
} else {
    global $gw_oW;
    $gw_oW->is_strip_tags = 0;
    /* Editing */
#$this->sys['isDebugQ'] = 1;
    $arQ = [];
    $vars = &$this->gw_this['vars']['arPost'];
    /* */
    if (is_numeric($this->gw_this['vars']['w1']) && ($this->gw_this['vars']['w1'] > 0)) {
#		if (preg_match("/^is_/", $arV['settings_key']))
        /* Group of theme settings */
        foreach ($vars as $k => $v) {
            /* A template stored as a file is edited in the file only */
            if (gw_get_template_file($this->gw_this['vars']['tid'], $k) !== '') {
                continue;
            }
            $q = [];
            $q['date_compiled'] = $this->sys['time_now_gmt_unix'] - 2;
            $q['date_modified'] = $this->sys['time_now_gmt_unix'];
            $q['settings_value'] = gw_fix_input_to_db($v);
            $arQ[] = gw_sql_update(
                $q,
                $this->sys['tbl_prefix'] . 'theme_settings',
                'id_theme="' . gw_text_sql($this->gw_this['vars']['tid']) . '" AND settings_key="' . gw_text_sql($k) . '"'
            );
        }
        /* Service task: check table theme_settings */
        $arQ[] = 'CHECK TABLE `' . $this->sys['tbl_prefix'] . 'theme_settings`';
    } elseif ($this->gw_this['vars']['w1'] == 'css') {
        foreach ($vars as $k => $v) {
            $vars[$k] = str_replace('&#032;', '&#32;', $vars[$k]);
            $vars[$k] = str_replace(['{%', '%}'], ['{', '}'], $vars[$k]);
        }
        $path_css = $this->sys['path_temporary'] . '/t/' . $this->gw_this['ar_themes'][$this->gw_this['vars']['tid']]['id_theme'];
        /* Form field => CSS file name */
        $ar_css_files = [
            'css_style' => 'style.css',
            'css_print' => 'style_print.css',
        ];
        $this->str .= '<ul class="xt">';
        foreach ($ar_css_files as $field_name => $file_name) {
            /* Do not overwrite a file whose field was not submitted */
            if (!isset($vars[$field_name])) {
                continue;
            }
            $is_write = $this->oFunc->file_put_contents($path_css . '/' . $file_name, $vars[$field_name], 'w');
            $this->str .= '<li><span class="gray">';
            $this->str .= $path_css . '/' . $file_name . '</span>&#8230; ';
            $this->str .= ($is_write ? 'ok (' . $this->oFunc->number_format(strlen($vars[$field_name]), 0, $this->oL->languagelist(LOCALE_LANG_RULES)) . " " . $this->oL->m('bytes') . ')' : $this->oL->m('error')) . '</li>';
        }
        $this->str .= '</ul>';
    } else {
        /* General theme settings (author, version etc.) */
        $q1 = [];
        if (!isset($vars['is_active'])) {
            $vars['is_active'] = 0;
        }
        /* 26 feb 2008: Admin theme is always on */
        if ($this->gw_this['vars']['tid'] == 'gw_admin') {
            $vars['is_active'] = 1;
        }
        foreach ($vars as $k => $v) {
            $q1[$k] = $v;
        }
        list($q1['v1'], $q1['v2'], $q1['v3']) = explode('.', $q1['theme_version']);
        unset($q1['theme_version']);
        $arQ[] = gw_sql_update(
            $q1,
            $this->sys['tbl_prefix'] . 'theme',
            'id_theme="' . gw_text_sql($this->gw_this['vars']['tid']) . '"'
        );
        /* Renamed visual theme theme */
        if (isset($q1['id_theme'])) {
            $arQ[] = gw_sql_update(
                ['id_theme' => $q1['id_theme']],
                $this->sys['tbl_prefix'] . 'theme_settings',
                'id_theme="' . gw_text_sql($this->gw_this['vars']['tid']) . '"'
            );
            $this->gw_this['vars']['tid'] = $q1['id_theme'];
        }
    }
    $this->str .= postQuery(
        $arQ,
        $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, [
            'note_afterpost' => $this->oL->m('1332'),
        ]),
        $this->sys['isDebugQ'],
        0
    );
}
