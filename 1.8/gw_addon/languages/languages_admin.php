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

/** Administration of the interface language registry. */
class gw_addon_languages_admin extends gw_addon
{
    /** Maximum lengths; topics_phrase.id_lang and pages_phrase.id_lang hold 10 characters of a locale code. */
    private const TEXT_FIELDS = [
        'locale_code' => ['interface_language_code', 10],
        'lang_name' => ['interface_language_name', 128],
        'lang_native' => ['interface_language_native', 128],
        'region' => ['interface_language_region', 3],
    ];

    /** Dispatch a registered action using translation editing permissions only. */
    public function alpha(): string
    {
        $vars = $this->gw_this['vars'];
        $action = $vars[GW_ACTION];
        if (!$this->oSess->is('is-tvs')
            || !in_array($action, [GW_A_BROWSE, GW_A_ADD, GW_A_EDIT, GW_A_REMOVE], true)
        ) {
            return $this->_error('reason_13');
        }

        $component = $this->oDb->sqlRun($this->oSqlQ->getQ(
            'get-component-action-perm',
            'cmm.req_permission_map LIKE "%:is-tvs:%"',
            $action,
            GW_T_LANGUAGES
        ));
        if ($component === []) {
            return $this->_error('reason_13');
        }

        $this->sys['id_current_status'] = $this->oL->m('interface_languages') . ': '
            . $this->oL->m($component[0]['aname']);
        $nav = '<div class="actions-secondary">'
            . implode(' ', $this->gw_this['ar_actions_list'][GW_T_LANGUAGES]) . '</div>';
        if ($action === GW_A_BROWSE) {
            return $nav . $this->_browse();
        }

        $id_lang = 0;
        $row = ['locale_code' => '', 'lang_name' => '', 'lang_native' => '', 'region' => '',
            'direction' => 'ltr', 'is_active' => 1, 'is_default' => 0];
        if ($action !== GW_A_ADD) {
            $id_lang = filter_var($vars[GW_TARGET_ID], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 4294967295],
            ]);
            $row = $id_lang === false ? [] : $this->oDb->sqlExec(
                $this->oSqlQ->getQ('get-interface-language', $id_lang)
            );
            if (empty($row)) {
                return $nav . $this->_error('1233');
            }
            $row = $row[0];
        }

        $is_post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($action === GW_A_EDIT && ($vars['mode'] ?? '') === 'default') {
            $is_fully_translated = (int) $row['cnt_translated'] === (int) $row['phrase_total'] && (int) $row['phrase_total'] > 0;
            if ($is_fully_translated || $row['locale_code'] === $this->sys['locale_name']) {
                return $nav . $this->_set_default($id_lang, $row);
            }
            return $nav . $this->_error('1370'); // Reusing existing error key
        }
        $mode = $vars['mode'] ?? '';
        if ($action === GW_A_EDIT && in_array($mode, ['publish', 'unpublish', 'active'], true)) {
            $is_published = $mode === 'active' ? !(bool) $row['is_active'] : $mode === 'publish';
            return $nav . $this->_set_publication($id_lang, $row, $is_published);
        }
        if ($action === GW_A_REMOVE) {
            if (!$is_post || $vars['isConfirm'] !== '1') {
                return $nav . $this->_error('user_remove_confirmation_required');
            }
            return $nav . $this->_remove($id_lang, $row);
        }
        if ($action === GW_A_EDIT && !empty($vars['remove'])) {
            return $nav . $this->_confirm($id_lang, $row);
        }
        if ($is_post && !empty($vars['post'])) {
            return $nav . $this->_save($id_lang, $row, $vars['arPost']);
        }

        return $nav . $this->_form($id_lang, $row);
    }

    /** Render all registry rows with translation progress, including inactive languages. */
    private function _browse(): string
    {
        $rows = $this->oDb->sqlExec($this->oSqlQ->getQ('get-interface-languages'));
        $html = '<table class="tbl-browse" width="100%"><thead><tr>';
        foreach (array_column(self::TEXT_FIELDS, 0) as $label) {
            $html .= '<th>' . $this->oL->m($label) . '</th>';
        }
        $html .= '<th>' . $this->oL->m('interface_language_direction') . '</th><th>'
            . $this->oL->m('Default') . '</th><th class="col-published">'
            . $this->oL->m('status_published') . '</th><th class="col-action">' . $this->oL->m('action')
            . '</th></tr></thead><tbody>';
        $directions = $this->_directions();
        $decimal_separator = $this->oL->languagelist(LOCALE_LANG_RULES)['decimal_separator'] ?? '.';
        foreach ($rows as $index => $row) {
            $params = [GW_TARGET_ID => (int) $row['id_lang']];
            $edit_url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, GW_T_LANGUAGES, $params);
            $color = $this->ar_theme[$index % 2 ? 'color_2' : 'color_1'];
            $is_default = $row['locale_code'] === $this->sys['locale_name'];
            $html .= '<tr style="background:' . $color . '"><td class="xu">' . $this->oHtml->a(
                $edit_url,
                gw_htmlspecialchars_ltgt($row['locale_code'])
            ) . '</td>';
            $html .= '<td class="xu" dir="auto">' . gw_htmlspecialchars_ltgt($row['lang_name']) . ' '
                . gw_admin_translation_badge((int) $row['cnt_translated'], (int) $row['phrase_total'], $decimal_separator)
                . '</td>';
            foreach (['lang_native', 'region'] as $field) {
                $html .= '<td class="xu" dir="auto">' . gw_htmlspecialchars_ltgt((string) $row[$field]) . '</td>';
            }
            $direction = $row['direction'] === 'rtl' ? 'rtl' : 'ltr';
            $direction_icon = $direction === 'rtl' ? '&larr;' : '&rarr;';
            $direction_style = $direction === 'rtl' ? ' style="color:#c00"' : '';
            $html .= '<td class="xu"><span' . $direction_style . ' title="' . $directions[$direction] . '" aria-label="'
                . $directions[$direction] . '">' . $direction_icon . '</span></td>';

            $default_link_class = $is_default ? 'btn-default-on' : 'btn-default-off';
            $is_fully_translated = (int) $row['cnt_translated'] === (int) $row['phrase_total'] && (int) $row['phrase_total'] > 0;
            
            if ($is_fully_translated || $is_default) {
                $default_url = $this->oUrlBuilder->build_admin_url(GW_A_EDIT, GW_T_LANGUAGES, $params + ['mode' => 'default', GW_CSRF => $this->oSess->get_csrf_token()]);
                $this->oHtml->setTag('a', 'class', $default_link_class);
                $html .= '<td class="actions-third" style="text-align:center">'
                    . $this->oHtml->a($default_url, $this->oL->m('Default'))
                    . '</td>';
                $this->oHtml->setTag('a', 'class', '');
            } else {
                $html .= '<td class="actions-third" style="text-align:center"><span class="gray">---</span></td>';
            }

            $is_published = (bool) $row['is_active'];
            if ($is_default && $is_published) {
                $html .= '<td class="actions-third" style="text-align:center"><del title="'
                    . gw_htmlspecialchars_ltgt($this->oL->m('interface_language_default_must_stay_active')) . '">'
                    . gw_htmlspecialchars_ltgt($this->oL->m('is_1')) . '</del></td>';
            } else {
                $url_on = $this->oUrlBuilder->build_admin_url(
                    GW_A_EDIT,
                    GW_T_LANGUAGES,
                    $params + ['mode' => 'publish', GW_CSRF => $this->oSess->get_csrf_token()]
                );
                $url_off = $this->oUrlBuilder->build_admin_url(
                    GW_A_EDIT,
                    GW_T_LANGUAGES,
                    $params + ['mode' => 'unpublish', GW_CSRF => $this->oSess->get_csrf_token()]
                );
                $html .= gw_admin_published_cell(
                    $is_published,
                    $is_published ? $url_off : $url_on,
                    '',
                    gw_admin_published_ajax_attrs($is_published, $url_on, $url_off)
                );
            }
            $html .= '<td class="actions-third">'
                . $this->oHtml->a($edit_url, $this->oL->m('3_edit')) . ' ';
            $reason = $this->_removal_block($row);
            if ($reason === '') {
                $this->oHtml->setTag('a', 'class', 'submitdel');
                $html .= $this->oHtml->a(
                    $this->oUrlBuilder->build_admin_url(GW_A_EDIT, GW_T_LANGUAGES, $params + ['remove' => 1]),
                    $this->oL->m('3_remove')
                );
                $this->oHtml->setTag('a', 'class', '');
            } else {
                $html .= '<del title="' . gw_htmlspecialchars_ltgt($this->oL->m($reason)) . '">'
                    . $this->oL->m('3_remove') . '</del>';
            }
            $html .= '</td></tr>';
        }

        return $html . '</tbody></table>' . gw_admin_published_toggle_script();
    }

    /** Render the add or edit form with standard admin buttons. */
    private function _form(int $id_lang, array $row): string
    {
        $form = new gwForms();
        $form->Set('action', $this->sys['page_admin']);
        $form->Set('submitok', $this->oL->m('3_save'));
        $form->Set('submitcancel', $this->oL->m('3_cancel'));
        $form->Set('submitdel', $this->oL->m('3_remove'));
        $form->Set('formbgcolor', $this->ar_theme['color_2']);
        $form->Set('formbordercolor', $this->ar_theme['color_4']);
        $form->Set('formbordercolorL', $this->ar_theme['color_1']);
        $form->Set('align_buttons', $this->sys['css_align_right']);
        $form->Set('isButtonQuickSave', $id_lang > 0);
        $form->Set('isButtonDel', $id_lang > 0 && $this->_removal_block($row) === '');
        // The form helper skips automatic resizing of long values with input75.
        $form->setTag('input', 'class', 'input75');
        $form->setTag('input', 'style', 'width:50%');
        $form->setTag('select', 'class', 'input50');

        $html = gw_get_form_title_nav($this->oL->m('interface_languages'), $form->get_header_quick_save());
        $html .= '<fieldset class="admform"><legend class="xq">&#160;</legend>'
            . '<table class="gw2TableFieldset" width="100%"><tbody>';

        $is_default_language = $id_lang > 0 && $row['locale_code'] === $this->sys['locale_name'];
        if ($is_default_language) {
            $form->setTag('checkbox', 'disabled', 'disabled');
            $form->setTag('checkbox', 'title', $this->oL->m('interface_language_default_must_stay_active'));
        }
        $is_active_field = $form->field('checkbox', 'arPost[is_active]', $is_default_language ? 1 : $row['is_active']);
        if ($is_default_language) {
            $is_active_field .= '<input type="hidden" name="arPost[is_active]" value="1" />';
        }
        $html .= '<tr>' .
            '<td class="td1">' . $is_active_field . '</td>' .
            '<td class="td2"><label for="' . $form->text_field2id('arPost[is_active]') . '">' . $this->oL->m('1320') . '</label></td>' .
            '</tr>';
        
        $placeholders = [
            'locale_code' => 'en-utf8',
            'lang_name'   => 'English',
            'lang_native' => 'English',
            'region'      => 'US',
        ];

        foreach (self::TEXT_FIELDS as $field => [$label, $max_length]) {
            $name = 'arPost[' . $field . ']';
            $value = gw_htmlspecialchars_ltgt((string) $row[$field]);

            $form->setTag('input', 'maxlength', max($max_length, mb_strlen((string) $row[$field], 'UTF-8')));
            $form->setTag('input', 'required', in_array($field, ['locale_code', 'lang_name'], true) ? 'required' : '');
            $form->setTag('input', 'placeholder', $placeholders[$field] ?? '');
            $form->setTag('input', 'dir', $field === 'locale_code' ? 'ltr' : '');

            $html .= $this->_form_row($form, $name, $label, $form->field('input', $name, $value));
        }
        $html .= $this->_form_row($form, 'arPost[direction]', 'interface_language_direction', $form->field(
            'select',
            'arPost[direction]',
            $row['direction'],
            '50%',
            $this->_directions()
        ));
        $html .= '</tbody></table></fieldset>';
        // gw_admin.php injects the CSRF field into every POST form.
        $html .= $form->field('hidden', GW_TARGET, GW_T_LANGUAGES)
            . $form->field('hidden', GW_ACTION, $id_lang > 0 ? GW_A_EDIT : GW_A_ADD);
        if ($id_lang > 0) {
            $html .= $form->field('hidden', GW_TARGET_ID, $id_lang);
        }

        return $form->Output($html);
    }

    /** Pair a form control with its localized label. */
    private function _form_row(gwForms $form, string $name, string $label, string $input): string
    {
        return '<tr><td class="td1"><label for="' . $form->text_field2id($name) . '">'
            . $this->oL->m($label) . '</label></td><td class="td2">' . $input . '</td></tr>';
    }

    /** Localized labels for the two database direction values. */
    private function _directions(): array
    {
        return [
            'ltr' => $this->oL->m('interface_language_ltr'),
            'rtl' => $this->oL->m('interface_language_rtl'),
        ];
    }

    /** Validate and save the language without changing its ID or translation links. */
    private function _save(int $id_lang, array $row, array $posted): string
    {
        $old_code = $row['locale_code'];
        $valid = true;
        foreach (self::TEXT_FIELDS as $field => [$label, $max_length]) {
            $value = $posted[$field] ?? '';
            $stored = $id_lang > 0 ? (string) $row[$field] : null;
            $row[$field] = is_string($value) ? $value : '';
            $valid = $valid && is_string($value) && mb_check_encoding($value, 'UTF-8')
                && ($value === $stored || mb_strlen($value, 'UTF-8') <= $max_length);
        }
        $direction = $posted['direction'] ?? '';
        $active = $posted['is_active'] ?? '0';
        $row['direction'] = $direction === 'rtl' ? 'rtl' : 'ltr';
        $row['is_active'] = (int) ($active === '1');
        if (!$valid || $row['lang_name'] === '' || !in_array($direction, ['ltr', 'rtl'], true)
            || !in_array($active, ['0', '1'], true)
            || !preg_match('/\A(?:[a-zA-Z]{2,3}|[0-9]{3})?\z/', $row['region'])
            || ($row['locale_code'] !== $old_code
                && !preg_match('/\A[a-zA-Z][a-zA-Z0-9]*(?:-[a-zA-Z0-9]+)*-utf8\z/', $row['locale_code']))
        ) {
            return $this->_error('1370', $this->_form($id_lang, $row));
        }
        if ($id_lang > 0 && $row['locale_code'] !== $old_code
            && $this->oDb->sqlExec($this->oSqlQ->getQ(
                'get-locale-code-usage',
                ...array_fill(0, 4, gw_sql_escape($old_code))
            ))
        ) {
            return $this->_error('interface_language_code_in_use', $this->_form($id_lang, ['locale_code' => $old_code] + $row));
        }

        $is_default = $id_lang > 0 && $old_code === $this->sys['locale_name'];
        $rename_default = $is_default && $old_code !== $row['locale_code'];
        if ($is_default && !$row['is_active']) {
            return $this->_error('interface_language_default_must_stay_active', $this->_form($id_lang, $row));
        }
        if ($rename_default && !isset($this->gw_this['vars']['ar_languages'][$row['locale_code']])) {
            return $this->_error('interface_language_default_locale_not_installed', $this->_form($id_lang, $row));
        }

        $values = array_map('gw_sql_escape', [
            $row['locale_code'], $row['lang_name'], $row['lang_native'], $row['region'], $direction,
        ]);
        $values[] = $row['is_active'];
        if ($id_lang > 0) {
            $values[] = $id_lang;
            $query = $this->oSqlQ->getQ('update-interface-language', ...$values);
        } else {
            $query = $this->oSqlQ->getQ('add-interface-language', ...$values);
        }

        try {
            if ($rename_default && !$this->oDb->sqlExec('START TRANSACTION')) {
                return $this->_error('quick_save_error', $this->_form($id_lang, $row));
            }
            $saved = $this->oDb->sqlExec($query);
            if ($rename_default) {
                $saved = $saved && $this->oDb->affected_rows() === 1
                    && $this->oDb->sqlExec($this->oSqlQ->getQ('update-default-interface-locale', $values[0]));
                $closed = $this->oDb->sqlExec($saved ? 'COMMIT' : 'ROLLBACK');
                $saved = $saved && $closed;
            }
        } catch (mysqli_sql_exception $error) {
            if ($rename_default) {
                $this->oDb->sqlExec('ROLLBACK');
            }
            $key = $error->getCode() === 1062 ? 'interface_language_duplicate' : 'quick_save_error';
            return $this->_error($key, $this->_form($id_lang, $row));
        }
        if (!$saved) {
            return $this->_error('quick_save_error', $this->_form($id_lang, $row));
        }
        if ($rename_default) {
            gw_tmp_clear();
        }

        $this->_finish($id_lang > 0 ? '1332' : '2_success');
    }

    /** Explain why deletion would remove a required or referenced language. */
    private function _removal_block(array $row): string
    {
        if ($row['locale_code'] === $this->sys['locale_name']) {
            return 'interface_language_remove_default';
        }
        return $row['has_translations'] ? 'interface_language_remove_in_use' : '';
    }

    /** Render a confirmation form without modifying the language. */
    private function _confirm(int $id_lang, array $row): string
    {
        $reason = $this->_removal_block($row);
        if ($reason !== '') {
            return $this->_error($reason);
        }

        $this->sys['id_current_status'] = $this->oL->m('interface_languages') . ': ' . $this->oL->m('3_remove');
        $form = gwConfirmWindow::for_removal(
            $this->sys['page_admin'],
            $this->oL->m('3_remove'),
            gw_htmlspecialchars_ltgt($row['lang_name']),
            $this->oL,
            $this->ar_theme
        );
        $form->setField('hidden', GW_TARGET, GW_T_LANGUAGES);
        $form->setField('hidden', GW_ACTION, GW_A_REMOVE);
        $form->setField('hidden', GW_TARGET_ID, $id_lang);

        return $form->Form();
    }

    /** Remove an unreferenced language after confirmation. */
    private function _remove(int $id_lang, array $row): string
    {
        $reason = $this->_removal_block($row);
        if ($reason !== '') {
            return $this->_error($reason);
        }

        try {
            $removed = $this->oDb->sqlExec(gw_sql_delete(gw_get_tbl_name('languages'), ['id_lang' => $id_lang]));
        } catch (mysqli_sql_exception $error) {
            return $this->_error($error->getCode() === 1451 ? 'interface_language_remove_in_use' : 'quick_save_error');
        }
        if (!$removed) {
            return $this->_error('quick_save_error');
        }

        $this->_finish('2_success');
    }

    /** Set the publication state while keeping the configured default language published. */
    private function _set_publication(int $id_lang, array $row, bool $is_published): string
    {
        if (!$is_published && $row['locale_code'] === $this->sys['locale_name']) {
            return $this->_error('interface_language_default_must_stay_active');
        }

        try {
            $saved = $this->oDb->sqlExec(gw_sql_update(
                ['is_active' => (int) $is_published],
                gw_get_tbl_name('languages'),
                'id_lang = ' . $id_lang
            ));
        } catch (mysqli_sql_exception $error) {
            return $this->_error('quick_save_error');
        }
        if (!$saved) {
            return $this->_error('quick_save_error');
        }

        $this->_finish();
    }

    /** Set language as system default and activate it if inactive. */
    private function _set_default(int $id_lang, array $row): string
    {
        $queries = [];
        if (!(int) $row['is_active']) {
            $queries[] = gw_sql_update(
                ['is_active' => 1],
                gw_get_tbl_name('languages'),
                'id_lang = ' . $id_lang
            );
        }

        $queries[] = gw_sql_replace(
            [
                'settings_key' => 'locale_name',
                'settings_val' => $row['locale_code'],
            ],
            gw_get_tbl_name('settings')
        );

        $url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, GW_T_LANGUAGES);

        gw_tmp_clear();

        return postQuery(
            $queries,
            $url,
            $this->sys['isDebugQ'],
            $this->sys['isPause']
        );
    }

    /** Present an error as a toast or as the standard Quick save response. */
    private function _error(string $key, string $html = ''): string
    {
        $message = $this->oL->m($key);
        if (!empty($this->sys['is_ajax'])) {
            gw_admin_finish_request('', 'error', $message);
        }

        $this->oTpl->addVal('v:note_afterpost', gw_toast($message, false));
        return $html;
    }

    /** Redirect normal saves to the list; Quick save shows the same notice in place. */
    private function _finish(string $key = ''): never
    {
        $params = $key === '' ? [] : ['note_afterpost' => $this->oL->m($key)];
        $url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, GW_T_LANGUAGES, $params);
        $this->oSess->user_close();
        gw_admin_finish_request($url);
    }
}

$oAddonAdm = new gw_addon_languages_admin();
$oAddonAdm->init();
$strR .= $oAddonAdm->alpha();
$pathAction = '';
