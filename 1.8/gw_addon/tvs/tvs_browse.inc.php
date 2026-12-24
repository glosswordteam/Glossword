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

$post = $this->gw_this['vars']['post'] ?? '';
$save_languages = $post === 'tvs_languages';
if ($save_languages && ($this->gw_this['vars']['_method'] ?? '') !== 'post') {
    gw_admin_reject_request();
}
if ($post !== '' && !$save_languages) {
    $this->str .= $this->_save_phrase();
    return;
}

$this->str .= $this->_get_nav();

[$default, $second] = $this->_phrase_columns();
$languages = (array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-languages'));
$all_count_rows = $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-total'));
$phrase_total = (int) ($all_count_rows[0]['cnt'] ?? 0);
$language_locale = static fn (string $code): string => preg_replace('/-(?:utf8|iso)\z/i', '', trim($code));
$interface_locale = $language_locale($this->oL->getLocale());
$localize_language = $interface_locale !== '' && extension_loaded('intl');

/**
 * Language name in the admin locale, with the native name when it differs.
 *
 * @param array $language Language row from gw_languages.
 * @return string
 */
$language_label = static function (array $language) use ($language_locale, $interface_locale, $localize_language): string {
    $label = (string) $language['lang_name'];
    if ($localize_language) {
        $locale = $language_locale((string) $language['locale_code']);
        // These Glossword codes omit the variant identified by the stored name.
        $locale = match ($locale) {
            'en' => 'en-US',
            'zh' => 'zh-Hans',
            default => $locale,
        };
        $primary = $locale === '' ? '' : (string) \Locale::getPrimaryLanguage($locale);
        if ($primary !== '') {
            $primary_name = (string) \Locale::getDisplayLanguage($primary, $interface_locale);
            // ICU returns the language code itself when it has no display name.
            if ($primary_name !== '' && $primary_name !== $primary) {
                $localized = (string) \Locale::getDisplayName($locale, $interface_locale);
                if ($localized !== '') {
                    $label = $localized;
                }
            }
        }
    }
    $native = (string) $language['lang_native'];
    if ($native !== '' && mb_strtolower($native, 'UTF-8') !== mb_strtolower($label, 'UTF-8')) {
        $label .= ' — ' . $native;
    }
    return mb_ucfirst($label, 'UTF-8');
};

$language_labels = [];
foreach ($languages as $language) {
    $language_labels[(int) $language['id_lang']] = $language_label($language);
}
$collator = $localize_language ? \Collator::create($interface_locale) : null;
usort($languages, static function (array $left, array $right) use ($language_labels, $collator): int {
    $active = (int) $right['is_active'] <=> (int) $left['is_active'];
    if ($active !== 0) {
        return $active;
    }
    $left_id = (int) $left['id_lang'];
    $right_id = (int) $right['id_lang'];
    $left_label = $language_labels[$left_id];
    $right_label = $language_labels[$right_id];
    $name_order = $collator?->compare($left_label, $right_label);
    if (!is_int($name_order)) {
        $name_order = strcasecmp($left_label, $right_label);
    }
    return $name_order !== 0 ? $name_order : ($left_id <=> $right_id);
});

$known = [];
$complete_sources = [];
foreach ($languages as $language) {
    $id_lang = (int) $language['id_lang'];
    $known[$id_lang] = true;
    if ($phrase_total > 0 && (int) $language['cnt_translated'] === $phrase_total) {
        $complete_sources[$id_lang] = true;
    }
}
$saved_languages = (array) $this->oSess->user_get('tvs_languages');
$requested_source = $this->gw_this['vars']['w2'] ?? '';
$requested_target = $this->gw_this['vars']['w3'] ?? '';
$id_lang1 = is_scalar($requested_source) && $requested_source !== ''
    ? (int) $requested_source
    : (int) ($saved_languages['w2'] ?? $default['id_lang'] ?? 0);
$id_lang2 = is_scalar($requested_target) && $requested_target !== ''
    ? (int) $requested_target
    : (int) ($saved_languages['w3'] ?? $second['id_lang'] ?? 0);
if (!isset($complete_sources[$id_lang1])) {
    $source_candidates = $complete_sources;
    // Keep the requested target when another complete language can be used as the source.
    if (count($source_candidates) > 1) {
        unset($source_candidates[$id_lang2]);
    }
    $id_lang1 = array_key_first($source_candidates) ?? 0;
}
if ($id_lang2 === $id_lang1 || !isset($known[$id_lang2])) {
    $target_candidates = $known;
    unset($target_candidates[$id_lang1]);
    $id_lang2 = array_key_first($target_candidates) ?? 0;
}
$edit_id = (int) ($this->gw_this['vars']['w1'] ?? 0);
$has_target = $id_lang2 > 0;
$default_edit_field = $has_target ? 'tv_value2' : ($id_lang1 > 0 ? 'tv_value1' : '');
/* w4=1 keeps only phrases whose translation column is empty. Needs a second language. */
$only_missing = $has_target && (string) ($this->gw_this['vars']['w4'] ?? '') === '1';
$missing_where = $only_missing
    ? 'WHERE (tv2.tv_value IS NULL OR TRIM(tv2.tv_value) = "")'
    : '';
$missing_and = $only_missing
    ? 'AND (tv2.tv_value IS NULL OR TRIM(tv2.tv_value) = "")'
    : '';
$per_page = 50;
$page = max(1, (int) $this->gw_this['vars']['p']);
$q_raw = $this->gw_this['vars']['q'] ?? '';
$search_query = is_scalar($q_raw) ? trim(mb_substr((string) $q_raw, 0, 255, 'UTF-8')) : '';
/* A single-character query is ignored and the full list is shown. */
if ($search_query !== '' && mb_strlen($search_query, 'UTF-8') < 2) {
    $search_query = '';
}

if ($save_languages) {
    $this->oSess->is_auth();
    $languages_to_save = ['w2' => $id_lang1, 'w3' => $id_lang2];
    if ($languages_to_save !== $saved_languages) {
        $this->oSess->user_set('tvs_languages', $languages_to_save);
        $this->oSess->user_close();
    }
    $redirect_params = ['q' => $search_query];
    if ($only_missing) {
        $redirect_params['w4'] = 1;
    }
    gw_admin_finish_request($this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $redirect_params));
}

if ($search_query !== '') {
    $regex_escape = static function ($value) {
        return preg_replace('/([\.\\\\+\*\?\[\]\^\$\(\)\{\}\|])/', '\\\\$1', (string) $value);
    };
    $search_lower = mb_strtolower($search_query, 'UTF-8');
    $legacy_lower = strtr($search_lower, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    $q_regex_raw = gw_sql_escape('(^|[^[:alnum:]])' . $regex_escape($search_lower));
    $q_regex_legacy = gw_sql_escape('(^|[^[:alnum:]])' . $regex_escape($legacy_lower));
    $count_rows = $this->oDb->sqlExec($this->oSqlQ->getQ(
        'get-tvs-count-search',
        $id_lang1,
        $id_lang2,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $missing_and
    ));
} elseif ($only_missing) {
    $count_rows = $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-count', $id_lang2, $missing_where));
} else {
    $count_rows = $all_count_rows;
}
$total = isset($count_rows[0]['cnt']) ? (int) $count_rows[0]['cnt'] : 0;
$pages = max(1, (int) ceil($total / $per_page));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $per_page;

if ($search_query !== '') {
    $rows = $this->oDb->sqlExec($this->oSqlQ->getQ(
        'get-tvs-list-search',
        $id_lang1,
        $id_lang2,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $q_regex_raw,
        $q_regex_legacy,
        $missing_and,
        $offset,
        $per_page
    ));
} else {
    $rows = $this->oDb->sqlExec($this->oSqlQ->getQ(
        'get-tvs-list',
        $id_lang1,
        $id_lang2,
        $missing_where,
        $offset,
        $per_page
    ));
}

/**
 * Language selector for a column heading. Changing it reloads the list.
 *
 * @param string $name Request key, w2 or w3.
 * @param int $selected Selected language id.
 * @param int $other Language already used by the other column.
 * @return string
 */
$language_select = function ($name, $selected, $other) use ($languages, $language_labels, $complete_sources, $phrase_total) {
    $is_target = $name === 'w3';
    if ($is_target && $selected === 0) {
        return '';
    }
    $decimal_separator = $this->oL->languagelist(LOCALE_LANG_RULES)['decimal_separator'] ?? '.';
    $no_source = !$is_target && $complete_sources === [];
    $html = '<select form="tvs-language-preferences" class="input tvs-language-select" name="' . $name . '"'
        . ' aria-labelledby="tvs-lang-label-' . $name . '"' . ($no_source ? ' disabled="disabled"' : '')
        . ' onchange="gw_tvs_select_language(this.form)">'
        . '<button><selectedcontent></selectedcontent></button>';
    if ($no_source) {
        return $html . '<option value="0"><span class="tvs-language-name">'
            . gw_htmlspecialchars_ltgt($this->oL->m('tvs_no_complete_source')) . '</span></option></select>';
    }
    $previous_active = null;
    foreach ($languages as $language) {
        $id_lang = (int) $language['id_lang'];
        if ($id_lang === $other || (!$is_target && !isset($complete_sources[$id_lang]))) {
            continue;
        }
        $active = (bool) $language['is_active'];
        if ($previous_active !== null && $previous_active !== $active) {
            $html .= '<hr />';
        }
        $previous_active = $active;
        $count = (int) $language['cnt_translated'];
        $percent = $phrase_total > 0 ? $count * 100 / $phrase_total : 0;
        $badge = $count < $phrase_total && round($percent, 1) === 100.0
            ? '>' . number_format(99.9, 1, $decimal_separator, '') . '%'
            : number_format($percent, 1, $decimal_separator, '') . '%';
        $html .= '<option value="' . $id_lang . '"' . ($id_lang === $selected ? ' selected="selected"' : '') . '>'
            . '<span class="tvs-language-name">' . gw_htmlspecialchars_ltgt($language_labels[$id_lang]) . '</span> '
            . '<span class="tvs-language-count' . ($count === 0 ? ' tvs-language-count-empty' : '') . '">'
            . '<span>(</span>' . gw_htmlspecialchars_ltgt($badge) . '<span>)</span></span></option>';
    }
    $html .= '</select>';
    return $html;
};

$language_form_route = '<input type="hidden" name="' . GW_ACTION . '" value="' . GW_A_BROWSE . '" />'
    . '<input type="hidden" name="' . GW_TARGET . '" value="' . GW_T_TVS . '" />';
$this->str .= '<form id="tvs-langs" action="' . $this->sys['page_admin'] . '" method="get" accept-charset="UTF-8">'
    . $language_form_route
    . '<input type="hidden" name="w2" value="' . $id_lang1 . '" />'
    . '<input type="hidden" name="w3" value="' . $id_lang2 . '" />'
    . '<input type="hidden" name="q" id="tvs-langs-q" value="' . gw_htmlspecialchars_ltgt($search_query) . '" />'
    . '</form>';
$this->str .= '<form id="tvs-language-preferences" action="' . $this->sys['page_admin'] . '" method="post" accept-charset="UTF-8">'
    . $language_form_route
    . '<input type="hidden" name="post" value="tvs_languages" />'
    . '<input type="hidden" name="q" value="' . gw_htmlspecialchars_ltgt($search_query) . '" />'
    . ($only_missing ? '<input type="hidden" name="w4" value="1" />' : '')
    . '</form>';
$search_params = ['w2' => $id_lang1, 'w3' => $id_lang2];
if ($only_missing) {
    $search_params['w4'] = 1;
}
$search_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $search_params);
$list_params_base = $search_params;
if ($search_query !== '') {
    $list_params_base['q'] = $search_query;
}
$page_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $list_params_base) . '&p=';
$pagination_pages = $pages > 1
    ? $this->oL->m('L_pages') . ': ' . gw_get_pagination($pages, $page, $page_url)
    : '';

$row_list_params = ['p' => $page, 'w2' => $id_lang1, 'w3' => $id_lang2];
if ($only_missing) {
    $row_list_params['w4'] = 1;
}
if ($search_query !== '') {
    $row_list_params['q'] = $search_query;
}
$csrf_token = $this->oSess->get_csrf_token();
$empty_key = $search_query !== '' ? 'tvs_no_match' : ($only_missing ? 'tvs_no_missing' : '1297');
$empty_html = '<tr><td class="xt" colspan="5">'
    . $this->oL->m($empty_key) . '</td></tr>';

/**
 * Render one phrase row for the list table.
 *
 * @param array $row Row from get-tvs-list or get-tvs-list-search.
 * @param int $number Row number in the list.
 * @param bool $include_csrf Include the form token inside the row form.
 * @return string
 */
$render_row = function (array $row, $number, $include_csrf = false) use (
    $edit_id,
    $has_target,
    $default_edit_field,
    $row_list_params,
    $id_lang2,
    $csrf_token
) {
    $html = '';
    $id_pid = (int) $row['id_pid'];
    $source_editable = $default_edit_field === 'tv_value1';
    $is_open = $default_edit_field !== '' && $id_pid === $edit_id;
    $is_open_source = $is_open && $source_editable;
    $is_open_target = $is_open && $has_target;
    $bgcolor = $number % 2 ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];
    $topic = (string) ($row['topic'] ?? '');
    $key = (string) $row['phrase_key'];
    $value1 = (string) ($row['tv_value1'] ?? '');
    $value2 = (string) ($row['tv_value2'] ?? '');

    $list_params = $row_list_params;
    $form_action = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $list_params);
    $edit_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $list_params + ['w1' => $id_pid]);
    $cancel_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $list_params);

    $html .= '<tr id="row-' . $id_pid . '" class="tvs-row" style="background:' . $bgcolor . '">';
    $html .= '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $number . '</td>';

    /* The form stays outside the table cells; controls point at it with the form attribute.
       Languages, page number and search query travel in the action URL. */
    $form_id = 'tvs-' . $id_pid;
    $html .= '<form id="' . $form_id . '" class="tvs-save-form" action="' . $form_action
        . '" method="post" accept-charset="UTF-8" data-error="'
        . gw_htmlspecialchars_ltgt($this->oL->m('quick_save_error'))
        . '" onsubmit="return gw_tvs_save(this)"></form>';
    if ($include_csrf) {
        $html .= '<input form="' . $form_id . '" type="hidden" name="' . GW_CSRF . '" value="'
            . gw_htmlspecialchars_ltgt($csrf_token) . '" />';
    }
    $html .= '<input form="' . $form_id . '" type="hidden" name="post" value="1" />';
    $html .= '<input form="' . $form_id . '" type="hidden" name="arPost[id_pid]" value="' . $id_pid . '" />';

    $html .= '<td class="xt tvs-cell' . ($source_editable ? ' tvs-editable' : '')
        . ($source_editable && trim($value1) === '' ? ' tvs-empty' : '') . '" data-field="tv_value1"'
        . ($source_editable ? ' onclick="return gw_tvs_edit_cell(event,this)"' : '') . '>';
    $html .= '<div class="gw-tvs-text"' . ($is_open_source ? ' style="display:none"' : '') . '>'
        . nl2br(gw_htmlspecialchars_ltgt($value1)) . '</div>';
    $html .= '<textarea form="' . $form_id . '" class="tvs-active-field gw-tvs-field" name="arPost[tv_value1]" rows="'
        . max(1, substr_count($value1, "\n") + 1) . '" style="width:100%;overflow:hidden'
        . ($is_open_source ? '' : ';display:none') . '"'
        . ($is_open_source ? '' : ' disabled="disabled"')
        . ' oninput="gw_tvs_fit(this)" onkeydown="return gw_tvs_key(event,this)">'
        . gw_htmlspecialchars_ltgt($value1) . '</textarea>';
    $html .= '</td>';

    $html .= '<td class="xt tvs-cell' . ($has_target ? ' tvs-editable' : '')
        . ($has_target && trim($value2) === '' ? ' tvs-empty' : '') . '" data-field="tv_value2"'
        . ($has_target ? ' onclick="return gw_tvs_edit_cell(event,this)"' : '') . '>';
    if ($id_lang2 < 1) {
        $html .= '<span class="gray">' . $this->oL->m('tvs_no_second_language') . '</span>';
    } else {
        $html .= '<div class="gw-tvs-text"' . ($is_open_target ? ' style="display:none"' : '') . '>'
            . nl2br(gw_htmlspecialchars_ltgt($value2)) . '</div>';
        $html .= '<textarea form="' . $form_id . '" class="tvs-active-field gw-tvs-field" name="arPost[tv_value2]" rows="'
            . max(1, substr_count($value2, "\n") + 1) . '" style="width:100%;overflow:hidden'
            . ($is_open_target ? '' : ';display:none') . '"'
            . ($is_open_target ? '' : ' disabled="disabled"')
            . ' oninput="gw_tvs_fit(this)" onkeydown="return gw_tvs_key(event,this)">'
            . gw_htmlspecialchars_ltgt($value2) . '</textarea>';
    }
    $html .= '</td>';

    $html .= '<td class="actions-third" style="text-align:center"><div class="btn-group">';
    if (!$is_open && $default_edit_field !== '') {
        $html .= '<button type="button" class="btn" data-field="' . $default_edit_field . '" onclick="return gw_tvs_edit(this)">'
            . $this->oL->m('3_edit') . '</button>';
        $html .= '<noscript>' . $this->oHtml->a($edit_url, $this->oL->m('3_edit')) . '</noscript>';
    }
    if ($is_open) {
        $html .= '<a class="btn submitcancel" href="' . $cancel_url . '">' . $this->oL->m('3_cancel') . '</a>';
    } else {
        $html .= '<button type="button" class="btn submitcancel" style="display:none" onclick="return gw_tvs_cancel(this)">'
            . $this->oL->m('3_cancel') . '</button>';
    }
    $html .= '<button form="' . $form_id . '" type="submit" class="btn submitok"'
        . ($is_open ? '' : ' style="display:none"') . '>' . $this->oL->m('3_save') . '</button>';
    $html .= '</div></td>';
    $html .= '<td class="xq"><tt>' . gw_htmlspecialchars_ltgt($key) . '</tt>';
    if ($topic !== '') {
        $html .= '<div class="gray xt tvs-topic">' . $this->oL->m('tvs_topic') . ': ' . gw_htmlspecialchars_ltgt($topic) . '</div>';
    }
    $html .= '</td></tr>';

    return $html;
};

if (!empty($this->sys['is_ajax'])) {
    $rows_json = [];
    $number = $offset;
    foreach ((array) $rows as $row) {
        $number++;
        $rows_json[] = [
            'id_pid' => (int) $row['id_pid'],
            'phrase_key' => (string) ($row['phrase_key'] ?? ''),
            'topic' => (string) ($row['topic'] ?? ''),
            'tv_value1' => (string) ($row['tv_value1'] ?? ''),
            'tv_value2' => (string) ($row['tv_value2'] ?? ''),
            'html' => $render_row($row, $number, true),
        ];
    }
    gw_admin_json_response([
        'status' => 'ok',
        'query' => $search_query,
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
        'per_page' => $per_page,
        'rows' => $rows_json,
        'pagination' => $pagination_pages,
        'empty' => $empty_html,
    ]);
}

$rows_html = '';
$number = $offset;
foreach ((array) $rows as $row) {
    $number++;
    $rows_html .= $render_row($row, $number, false);
}
if ($rows_html === '') {
    $rows_html = $empty_html;
}

$search_label = gw_htmlspecialchars_ltgt($this->oL->m('tvs_search'));
$this->str .= '<div class="srch-toolbar actions-third gray">'
    . '<div class="srch-toolbar-row">'
    . '<div class="tvs-search">'
    . '<input type="search" id="tvs-search" class="input tvs-search-input"'
    . ' data-url="' . gw_htmlspecialchars_ltgt($search_url) . '"'
    . ' value="' . gw_htmlspecialchars_ltgt($search_query) . '"'
    . ' aria-label="' . $search_label . '" placeholder="' . $search_label . '"'
    . ' autocomplete="off" oninput="gw_tvs_search(this.value)" />'
    . '</div>'
    . '<span class="srch-toolbar-sep"></span>'
    . '<label class="srch-toolbar-label" for="tvs-missing">'
    . '<input form="tvs-langs" type="checkbox" id="tvs-missing" name="w4" value="1"'
    . ($only_missing ? ' checked="checked"' : '')
    . ($has_target ? '' : ' disabled="disabled"')
    . ' onchange="gw_tvs_missing(this)" />&#160;'
    . gw_htmlspecialchars_ltgt($this->oL->m('tvs_untranslated'))
    . '</label>'
    . '<div class="srch-toolbar-pages tvs-pagination" id="tvs-pagination">' . $pagination_pages . '</div>'
    . '</div></div>';
$this->str .= '<table id="tvs-table" class="tbl-browse tvs-table" cellspacing="1" cellpadding="0" border="0" width="100%">';
$this->str .= '<thead><tr>';
$this->str .= '<th style="width:4%">N</th>';
$this->str .= '<th style="width:32%"><div class="tvs-col-head"><span id="tvs-lang-label-w2" class="xt tvs-col-role">' . $this->oL->m('tvs_source') . '</span>' . $language_select('w2', $id_lang1, $id_lang2) . '</div></th>';
$this->str .= '<th style="width:32%"><div class="tvs-col-head"><span id="tvs-lang-label-w3" class="xt tvs-col-role">' . $this->oL->m('tvs_translation') . '</span>' . $language_select('w3', $id_lang2, $id_lang1) . '</div></th>';
$this->str .= '<th style="width:18%">' . $this->oL->m('action') . '</th>';
$this->str .= '<th style="width:14%">' . $this->oL->m('tvs_phrase') . '</th>';
$this->str .= '</tr></thead><tbody id="tvs-tbody">';
$this->str .= $rows_html;
$this->str .= '</tbody></table>';
$this->str .= '<div class="tvs-pagination tvs-pagination-bottom" id="tvs-pagination-bottom">' . $pagination_pages . '</div>';


$this->str .= '<script type="text/javascript">/*<![CDATA[*/'
    . 'function gw_tvs_row(node){'
    . 'var row=node;'
    . 'while(row&&row.tagName!="TR"){row=row.parentNode;}'
    . 'return row;'
    . '}'
    . 'function gw_tvs_show(row,fieldName){'
    . 'var cells=row.getElementsByClassName("tvs-cell");'
    . 'var i,active,text,field;'
    . 'for(i=0;i<cells.length;i++){'
    . 'active=fieldName!==""&&cells[i].getAttribute("data-field")===fieldName;'
    . 'text=cells[i].getElementsByClassName("gw-tvs-text")[0];'
    . 'field=cells[i].getElementsByClassName("gw-tvs-field")[0];'
    . 'if(active&&text&&field){field.setAttribute("data-text-h",String(text.offsetHeight));}'
    . 'if(text){text.style.display=active?"none":"";}'
    . 'if(field){'
    . 'field.style.display=active?"":"none";'
    . 'field.disabled=!active;'
    . 'if(active){gw_tvs_fit(field);}'
    . '}'
    . '}'

    . 'var save=row.getElementsByClassName("submitok")[0];'
    . 'if(save){save.style.display=fieldName!==""?"":"none";}'
    . 'var cancel=row.getElementsByClassName("submitcancel")[0];'
    . 'if(cancel){cancel.style.display=fieldName!==""?"":"none";}'
    . 'var buttons=row.getElementsByClassName("btn");'
    . 'for(i=0;i<buttons.length;i++){'
    . 'if(buttons[i].getAttribute("data-field")){buttons[i].style.display=fieldName!==""?"none":"";}'
    . '}'
    . '}'
    . 'function gw_tvs_focus(row,fieldName){'
    . 'var fields=row.getElementsByClassName("gw-tvs-field");'
    . 'var i;'
    . 'for(i=0;i<fields.length;i++){'
    . 'if(fields[i].style.display!="none"&&fields[i].name.indexOf("["+fieldName+"]")!==-1){fields[i].focus();return;}'
    . '}'
    . '}'
    . 'function gw_tvs_edit(button){'
    . 'var row=gw_tvs_row(button);'
    . 'if(!row){return false;}'
    . 'var fieldName=button.getAttribute("data-field")||"";'
    . 'if(!fieldName){return false;}'
    . 'gw_tvs_show(row,fieldName);'
    . 'gw_tvs_focus(row,fieldName);'
    . 'return false;'
    . '}'
    . 'function gw_tvs_edit_cell(event,cell){'
    . 'if(gw_tvs_skip_cell&&gw_tvs_skip_cell===cell){gw_tvs_skip_cell=null;return false;}'
    . 'var target=event?event.target:null;'
    . 'if(target){'
    . 'var tag=target.tagName;'
    . 'if(tag==="TEXTAREA"||tag==="BUTTON"||tag==="A"||tag==="INPUT"||tag==="SELECT"){return false;}'
    . '}'
    . 'if(!cell||String(cell.className).indexOf("tvs-editable")===-1){return false;}'
    . 'var row=gw_tvs_row(cell);'
    . 'if(!row){return false;}'
    . 'var fieldName=cell.getAttribute("data-field")||"";'
    . 'if(!fieldName){return false;}'
    . 'gw_tvs_show(row,fieldName);'
    . 'gw_tvs_focus(row,fieldName);'
    . 'return false;'
    . '}'
    . 'function gw_tvs_key(event,field){'
    . 'if(!event){return true;}'
    . 'var row=gw_tvs_row(field);'
    . 'if(!row){return true;}'
    . 'if(event.keyCode===27){'
    . 'event.preventDefault();'
    . 'var cancel=row.getElementsByClassName("submitcancel")[0];'
    . 'if(cancel&&cancel.tagName==="A"){window.location=cancel.href;return false;}'
    . 'gw_tvs_cancel(field);'
    . 'return false;'
    . '}'
    . 'if(event.keyCode===13&&(event.ctrlKey||event.metaKey)){'
    . 'event.preventDefault();'
    . 'var form=document.getElementById(field.getAttribute("form")||"");'
    . 'if(form){gw_tvs_save(form);}'
    . 'return false;'
    . '}'
    . 'return true;'
    . '}'
    . 'function gw_tvs_open_next_empty(row,fieldName){'
    . 'if(!row||fieldName!=="tv_value2"){return;}'
    . 'var next=row.nextSibling;'
    . 'while(next){'
    . 'if(next.tagName==="TR"&&String(next.className).indexOf("tvs-row")!==-1){'
    . 'var cells=next.getElementsByClassName("tvs-cell");'
    . 'var i,field;'
    . 'for(i=0;i<cells.length;i++){'
    . 'if(cells[i].getAttribute("data-field")!==fieldName){continue;}'
    . 'if(String(cells[i].className).indexOf("tvs-editable")===-1){return;}'
    . 'field=cells[i].getElementsByClassName("gw-tvs-field")[0];'
    . 'if(field&&String(field.value).replace(/^\s+|\s+$/g,"")===""){'
    . 'gw_tvs_show(next,fieldName);'
    . 'gw_tvs_focus(next,fieldName);'
    . 'if(next.scrollIntoView){next.scrollIntoView({block:"nearest"});}'
    . 'return;'
    . '}'
    . 'break;'
    . '}'
    . '}'
    . 'next=next.nextSibling;'
    . '}'
    . '}'
    . 'function gw_tvs_cancel(button){'
    . 'var row=gw_tvs_row(button);'
    . 'if(!row){return false;}'
    . 'var fields=row.getElementsByClassName("gw-tvs-field");'
    . 'var i;'
    . 'for(i=0;i<fields.length;i++){fields[i].value=fields[i].defaultValue;}'
    . 'gw_tvs_show(row,"");'
    . 'return false;'
    . '}'
    . 'var gw_tvs_skip_cell=null;'
    . 'document.addEventListener("mousedown",function(event){'
    . 'gw_tvs_skip_cell=null;'
    . 'var fields=document.getElementsByClassName("gw-tvs-field");'
    . 'var i,field,row,node,isSave;'
    . 'for(i=0;i<fields.length;i++){'
    . 'field=fields[i];'
    . 'if(field.style.display==="none"||field.disabled){continue;}'
    . 'if(field.contains(event.target)){continue;}'
    . 'row=gw_tvs_row(field);'
    . 'if(!row){continue;}'
    . 'isSave=false;'
    . 'node=event.target;'
    . 'while(node&&node!==row){'
    . 'if(node.tagName==="BUTTON"&&String(node.className).indexOf("submitok")!==-1){isSave=true;break;}'
    . 'node=node.parentNode;'
    . '}'
    . 'if(isSave){continue;}'
    . 'node=event.target;'
    . 'while(node&&node!==row){'
    . 'if(node.className&&String(node.className).indexOf("tvs-cell")!==-1&&node.getElementsByClassName("gw-tvs-field")[0]===field){gw_tvs_skip_cell=node;break;}'
    . 'node=node.parentNode;'
    . '}'
    . 'gw_tvs_cancel(field);'
    . '}'
    . 'if(gw_tvs_skip_cell){window.setTimeout(function(){gw_tvs_skip_cell=null;},0);}'
    . '},true);'
    . 'function gw_tvs_fit(field){'
    . 'if(!field){return;}'
    . 'field.style.height="auto";'
    . 'var h=field.scrollHeight;'
    . 'var textH=parseInt(field.getAttribute("data-text-h")||"0",10);'
    . 'if(textH&&h-textH<6){h=textH;}'
    . 'field.style.height=h+"px";'
    . '}'
    . 'var openFields=document.getElementsByClassName("gw-tvs-field");'
    . 'for(var n=0;n<openFields.length;n++){if(openFields[n].style.display!="none"){gw_tvs_fit(openFields[n]);}}'
    . 'function gw_tvs_normalize_query(query){'
    . 'var q=String(query||"").replace(/^\s+|\s+$/g,"");'
    . 'return q.length<2?"":q;'
    . '}'
    . 'var gw_tvs_search_timer=null;'
    . 'var gw_tvs_search_seq=0;'
    . 'var gw_tvs_search_input=document.getElementById("tvs-search");'
    . 'var gw_tvs_applied=gw_tvs_normalize_query(gw_tvs_search_input?gw_tvs_search_input.value:"");'
    . 'function gw_tvs_search(query){'
    . 'var q=gw_tvs_normalize_query(query);'
    . 'var qhidden=document.getElementById("tvs-langs-q");'
    . 'if(qhidden){qhidden.value=q;}'
    . 'if(gw_tvs_search_timer){window.clearTimeout(gw_tvs_search_timer);}'
    . 'if(q===gw_tvs_applied){gw_tvs_search_timer=null;return;}'
    . 'gw_tvs_search_timer=window.setTimeout(function(){gw_tvs_search_page(q,1);},250);'
    . '}'
    . 'function gw_tvs_select_language(form){'
    . 'var input=document.getElementById("tvs-search");'
    . 'if(input){form.elements.q.value=gw_tvs_normalize_query(input.value);}'
    . 'form.submit();'
    . '}'
    . 'function gw_tvs_missing(box){'
    . 'var form=document.getElementById("tvs-langs");'
    . 'var qhidden=document.getElementById("tvs-langs-q");'
    . 'var input=document.getElementById("tvs-search");'
    . 'if(qhidden&&input){qhidden.value=gw_tvs_normalize_query(input.value);}'
    . 'if(!box.checked){box.disabled=true;}'
    . 'if(form){form.submit();}'
    . '}'
    . 'function gw_tvs_search_page(query,page){'
    . 'query=gw_tvs_normalize_query(query);'
    . 'var input=document.getElementById("tvs-search");'
    . 'var table=document.getElementById("tvs-table");'
    . 'if(!input||!table){return;}'
    . 'var qhidden=document.getElementById("tvs-langs-q");'
    . 'if(qhidden){qhidden.value=query;}'
    . 'var base=input.getAttribute("data-url")||"";'
    . 'if(!base||!window.fetch||typeof FormData==="undefined"){return;}'
    . 'var url=base+(base.indexOf("?")===-1?"?":"&")+"q="+encodeURIComponent(query||"")+"&p="+encodeURIComponent(String(page||1));'
    . 'var seq=++gw_tvs_search_seq;'
    . 'fetch(url,{credentials:"same-origin",headers:{"X-Requested-With":"XMLHttpRequest"}}).then(function(response){'
    . 'var type=response.headers.get("Content-Type")||"";'
    . 'if(type.indexOf("application/json")===-1){throw new Error("not json");}'
    . 'return response.json();'
    . '}).then(function(data){'
    . 'if(seq!==gw_tvs_search_seq){return;}'
    . 'if(!data||data.status!=="ok"){'
    . 'if(data&&data.message&&typeof gw_toast==="function"){gw_toast(data.message,true);}'
    . 'return;'
    . '}'
    . 'gw_tvs_applied=query;'
    . 'var tbody=document.getElementById("tvs-tbody");'
    . 'if(!tbody){return;}'
    . 'var html=data.empty||"";'
    . 'if(data.rows&&data.rows.length){'
    . 'var parts=[];'
    . 'var i;'
    . 'for(i=0;i<data.rows.length;i++){parts.push(data.rows[i].html||"");}'
    . 'html=parts.join("");'
    . '}'
    . 'tbody.innerHTML=html;'
    . 'var pageTop=document.getElementById("tvs-pagination");'
    . 'var pageBottom=document.getElementById("tvs-pagination-bottom");'
    . 'if(pageTop){pageTop.innerHTML=data.pagination||"";}'
    . 'if(pageBottom){pageBottom.innerHTML=data.pagination||"";}'
    . '}).catch(function(){});'
    . '}'
    . 'document.addEventListener("click",function(event){'
    . 'var link=event.target;'
    . 'while(link&&link.tagName!=="A"){link=link.parentNode;}'
    . 'if(!link){return;}'
    . 'var node=link;'
    . 'var inPagination=false;'
    . 'while(node&&node!==document){'
    . 'if(node.className&&String(node.className).indexOf("tvs-pagination")!==-1){inPagination=true;break;}'
    . 'node=node.parentNode;'
    . '}'
    . 'if(!inPagination){return;}'
    . 'var input=document.getElementById("tvs-search");'
    . 'if(!input){return;}'
    . 'var query=gw_tvs_normalize_query(input.value);'
    . 'if(query===""){return;}'
    . 'var href=link.getAttribute("href")||"";'
    . 'var match=href.match(/[?&]p=(\d+)/);'
    . 'if(!match){return;}'
    . 'event.preventDefault();'
    . 'gw_tvs_search_page(query,parseInt(match[1],10));'
    . 'return false;'
    . '},false);'
    . 'function gw_tvs_set_text(node,value){'
    . 'while(node.firstChild){node.removeChild(node.firstChild);}'
    . 'var lines=String(value).split("\\n");'
    . 'var i;'
    . 'for(i=0;i<lines.length;i++){'
    . 'if(i>0){node.appendChild(document.createElement("br"));}'
    . 'node.appendChild(document.createTextNode(lines[i]));'
    . '}'
    . '}'
    . 'function gw_tvs_save(form){'
    . 'if(!window.fetch||typeof FormData==="undefined"||typeof gw_admin_ajax_form!=="function"){return true;}'
    . 'if(form.getAttribute("data-tvs-saving")){return false;}'
    . 'var row=gw_tvs_row(form);'
    . 'if(!row){return true;}'
    . 'form.setAttribute("data-tvs-saving","1");'
    . 'var buttons=row.getElementsByClassName("submitok");'
    . 'var i;'
    . 'for(i=0;i<buttons.length;i++){buttons[i].disabled=true;}'
    . 'gw_admin_ajax_form(form).then(function(result){'
    . 'if(!result.json){'
    . 'form.removeAttribute("data-tvs-saving");'
    . 'for(i=0;i<buttons.length;i++){buttons[i].disabled=false;}'
    . 'form.submit();'
    . 'return;'
    . '}'
    . 'var data=result.data||{};'
    . 'if(data.status==="ok"){'
    . 'var savedField="";'
    . 'var cells=row.getElementsByClassName("tvs-cell");'
    . 'for(i=0;i<cells.length;i++){'
    . 'var field=cells[i].getElementsByClassName("gw-tvs-field")[0];'
    . 'var text=cells[i].getElementsByClassName("gw-tvs-text")[0];'
    . 'if(field&&field.style.display!="none"){savedField=cells[i].getAttribute("data-field")||"";}'
    . 'if(field&&text){gw_tvs_set_text(text,field.value);field.defaultValue=field.value;}'
    . 'if(field&&cells[i].getAttribute("data-field")==="tv_value2"){'
    . 'var empty=String(field.value).replace(/^\s+|\s+$/g,"")==="";'
    . 'var cls=String(cells[i].className).replace(/\s*tvs-empty/g,"");'
    . 'cells[i].className=empty?cls+" tvs-empty":cls;'
    . '}'
    . '}'
    . 'gw_tvs_show(row,"");'
    . 'gw_tvs_open_next_empty(row,savedField);'
    . 'if(data.message&&typeof gw_toast==="function"){gw_toast(data.message,false);}'
    . '}else{'
    . 'if(!data.message){data.message=form.getAttribute("data-error")||"";}'
    . 'if(data.message&&typeof gw_toast==="function"){gw_toast(data.message,true);}'
    . '}'
    . 'form.removeAttribute("data-tvs-saving");'
    . 'for(i=0;i<buttons.length;i++){buttons[i].disabled=false;}'
    . '}).catch(function(){'
    . 'form.removeAttribute("data-tvs-saving");'
    . 'for(i=0;i<buttons.length;i++){buttons[i].disabled=false;}'
    . 'var message=form.getAttribute("data-error")||"";'
    . 'if(message&&typeof gw_toast==="function"){gw_toast(message,true);}'
    . '});'
    . 'return false;'
    . '}'
    . '/*]]>*/</script>';
