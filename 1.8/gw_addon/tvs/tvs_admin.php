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

/**
 * Administration of interface phrases stored in gw_pid, gw_tvs and gw_pid_meta.
 */
class gw_addon_tvs_admin extends gw_addon
{
    public $addon_name = GW_T_TVS;
    /** @var array */
    public $ar_component = [];

    /** Load the add-on phrases and shared objects. */
    public function __construct()
    {
        $this->init();
        $this->oL->setHomeDir($this->sys['path_locale']);
        $this->oL->applyCustomPhrases(
            'addon_' . $this->addon_name,
            $this->gw_this['vars'][GW_LANG_I] . '-' . $this->gw_this['vars']['lang_enc']
        );
    }

    /**
     * Secondary navigation of the current component.
     *
     * @return string
     */
    public function _get_nav()
    {
        $actions = $this->gw_this['ar_actions_list'][$this->component] ?? [];

        return '<div class="actions-secondary">' . implode(' ', $actions) . '</div>';
    }

    /**
     * The two columns of the phrase list.
     *
     * First column is the default language from system settings. Second column
     * is the second active language in gw_languages, skipping the default when
     * it occupies that place.
     *
     * @return array{0:array,1:array}
     */
    public function _phrase_columns()
    {
        $rows = $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-languages'));
        $active = [];
        $default = [];

        foreach ((array) $rows as $row) {
            $row['id_lang'] = (int) $row['id_lang'];
            if ((int) $row['is_active'] === 1) {
                $active[] = $row;
            }
            if ($row['locale_code'] === (string) $this->sys['locale_name']) {
                $default = $row;
            }
        }

        if ($default === [] && $active !== []) {
            $default = $active[0];
        }

        $second = $active[1] ?? [];
        if ($second !== [] && $default !== [] && $second['id_lang'] === $default['id_lang']) {
            $second = $active[2] ?? ($active[0]['id_lang'] === $default['id_lang'] ? [] : $active[0]);
        }

        return [$default, $second];
    }

    /**
     * Save one phrase row posted from the Browse list.
     *
     * Only the language fields actually submitted are written, so editing
     * the translation does not touch the source text. An unknown phrase id
     * is rejected; an absent translation row is inserted.
     *
     * @return string HTML notice, or a JSON answer for an AJAX request.
     */
    public function _save_phrase()
    {
        if (!$this->oSess->is('is-sys-settings')) {
            return $this->_save_error($this->oL->m('reason_13'));
        }

        $posted = is_array($this->gw_this['vars']['arPost'] ?? null) ? $this->gw_this['vars']['arPost'] : [];
        $id_pid = isset($posted['id_pid']) && is_scalar($posted['id_pid']) ? (int) $posted['id_pid'] : 0;
        /* The column languages come from the list URL (w2, w3), not from the save body. */
        $lang1 = $this->gw_this['vars']['w2'] ?? 0;
        $lang2 = $this->gw_this['vars']['w3'] ?? 0;
        $id_lang1 = is_scalar($lang1) ? (int) $lang1 : 0;
        $id_lang2 = is_scalar($lang2) ? (int) $lang2 : 0;
        $allowed = [];
        if ($id_lang1 > 0 && isset($posted['tv_value1']) && is_scalar($posted['tv_value1'])) {
            $allowed[$id_lang1] = (string) $posted['tv_value1'];
        }
        if ($id_lang2 > 0 && $id_lang2 !== $id_lang1 && isset($posted['tv_value2']) && is_scalar($posted['tv_value2'])) {
            $allowed[$id_lang2] = (string) $posted['tv_value2'];
        }

        $phrase = $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-pid', $id_pid));
        if ($id_pid < 1 || empty($phrase) || !$this->_languages_are_known(array_keys($allowed))) {
            return $this->_save_error($this->oL->m('tvs_not_found'));
        }
        if ($allowed === []) {
            return $this->_save_error($this->oL->m('tvs_nothing_to_save'));
        }

        foreach ($allowed as $value) {
            if (strlen($value) > 65000) {
                return $this->_save_error($this->oL->m('tvs_too_long'));
            }
        }

        $queries = [];
        $table = gw_get_tbl_name('tvs');
        foreach ($allowed as $id_lang => $value) {
            $exists = $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-variant', $id_pid, $id_lang));
            if (empty($exists)) {
                /* Insert an empty row first: gw_sql_format_insert_value() treats a text
                   like 0x4142 as a raw hexadecimal literal, while phrase text must stay
                   a quoted string. The value is written by gw_sql_update() below. */
                $queries[] = gw_sql_insert([
                    'id_lang' => $id_lang,
                    'id_pid' => $id_pid,
                    'tv_value' => '',
                ], $table);
            }
            $queries[] = gw_sql_update(
                ['tv_value' => $value],
                $table,
                'id_pid = "' . $id_pid . '" AND id_lang = "' . $id_lang . '"'
            );
        }

        /* Phrase rows carry UTC timestamps; store them explicitly to avoid server time zone drift. */
        $queries[] = gw_sql_update(
            ['mdate' => gmdate('Y-m-d H:i:s')],
            gw_get_tbl_name('pid'),
            'id_pid = "' . $id_pid . '"'
        );

        $redirect_params = [
            'p' => (int) $this->gw_this['vars']['p'],
            'w2' => $id_lang1,
            'w3' => $id_lang2,
            'note_afterpost' => $this->oL->m('tvs_saved'),
        ];
        if ((string) ($this->gw_this['vars']['w4'] ?? '') === '1') {
            $redirect_params['w4'] = 1;
        }
        $q_raw = $this->gw_this['vars']['q'] ?? '';
        if (is_scalar($q_raw) && trim((string) $q_raw) !== '') {
            $redirect_params['q'] = trim((string) $q_raw);
        }

        return postQuery(
            $queries,
            $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->addon_name, $redirect_params),
            $this->sys['isDebugQ'],
            $this->sys['isPause']
        );
    }

    /**
     * Return a save error as JSON for an AJAX request or as HTML otherwise.
     *
     * @param string $message Localized error message.
     * @return string
     */
    private function _save_error($message)
    {
        if (!empty($this->sys['is_ajax'])) {
            gw_admin_finish_request('', 'error', $message);
        }

        return '<p class="xu">' . $message . '</p>';
    }

    /**
     * Whether every posted language id exists in gw_languages.
     *
     * @param array $language_ids Language ids from the current form.
     * @return bool
     */
    private function _languages_are_known(array $language_ids)
    {
        $known = [];
        foreach ((array) $this->oDb->sqlExec($this->oSqlQ->getQ('get-tvs-languages')) as $row) {
            $known[(int) $row['id_lang']] = true;
        }
        foreach ($language_ids as $id_lang) {
            if (!isset($known[(int) $id_lang])) {
                return false;
            }
        }

        return true;
    }

    /** Dispatch the component action after the same permission check as the menu. */
    public function alpha()
    {
        global $strR;

        if (!file_exists($this->sys['path_component_action'])) {
            return;
        }

        $permissions = $this->oSess->ar_permissions;
        foreach ($permissions as $permission => $is_allowed) {
            if (!$is_allowed) {
                unset($permissions[$permission]);
            }
        }
        $permission_like = 'cmm.req_permission_map LIKE "%:' . implode(
            ':%" OR cmm.req_permission_map LIKE "%:',
            array_keys($permissions)
        ) . ':%"';
        $rows = $this->oDb->sqlRun(
            $this->oSqlQ->getQ(
                'get-component-action-perm',
                $permission_like,
                $this->gw_this['vars'][GW_ACTION],
                $this->gw_this['vars'][GW_TARGET]
            )
        );
        $this->ar_component = isset($rows[0]) ? $rows[0] : [];

        if ($this->ar_component === []) {
            $this->sys['id_current_status'] = '';
            $strR .= '<p class="xu">' . $this->oL->m('reason_13') . '</p>';
            $strR .= '<p class="xt">' . $this->gw_this['vars'][GW_TARGET] . ': ' . $this->gw_this['vars'][GW_ACTION] . '</p>';
            return;
        }

        $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname']) . ': ' . $this->oL->m(
            '3_browse'
        );
        $this->component =& $this->ar_component['id_component_name'];
        include_once $this->sys['path_component_action'];
        $strR .= $this->str;
    }
}

$oAddonAdm = new gw_addon_tvs_admin();
$oAddonAdm->alpha();
$pathAction = '';
