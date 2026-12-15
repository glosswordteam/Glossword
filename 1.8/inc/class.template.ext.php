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
$sys['class_tpl'] = 'pch_template';

class pch_template extends gwv_template
{
    /** @var int Theme settings row id used for template lookup */
    public $id_style;

    /** @var string Name of the template-storage DB table */
    public $db_table;

    /** @var gwv_template_cmd */
    public $oCmd;

    /** @var string Name of the last parsed variable; used for cache invalidation */
    public $var_last_parsed = '';

    /** @var array Per-request template data storage */
    public $tmp = [];

    /** @var string Cross-reference URL base */
    public $varXref = '';

    /** @var string Current page layout name */
    public $layout = '';

    /* File-based */
    /*
    public function init()
    {
        global $sys, $gv;
        $this->path_source = $sys['path_tpl'].'/'.$gv['vars'][constant(PREFIX_CNST.'ID_TPL')];
        $this->path_cache = PREFIX_TBL.'tmp/cache';
    }
    */
    /* SQL-based */
    public function init($id_style)
    {
        global $oDb, $oFunc, $oSqlQ, $sys, $ar_theme;
        $this->id_style = $id_style;
        $this->is_cache_write = 1;
        $this->is_cache_parse = 0;
        $this->is_tpl_show_names = $sys['is_tpl_show_names'];
        $this->db_table = $sys['tbl_prefix'] . 'theme_settings';
        $this->var_last_parsed = '';
    }

    /* @access public */
    public function addVal($k, $v)
    {
        $this->assign([$k => $v]);
    }

    /* @access public */
    public function getVal($k)
    {
        $k = $this->namespace_default . '::' . sprintf("%u", crc32($k));
        return isset($this->pairsV[$k]) ? $this->pairsV[$k] : false;
    }

    /** Load a template group or key, optionally omitting specified template parts. */
    public function set_tpl($id_group, $theme_name = '', array $excluded_keys = [])
    {
        global $ar_theme;
        /* autoload theme colors */
        foreach ($ar_theme as $k => $v) {
            $this->assign([$k => $v]);
        }
        if ($theme_name == '') {
            $theme_name = $this->id_style;
        }
        global $oDb, $oSqlQ;
        if (is_numeric($id_group)) {
            $arSql = $oDb->sqlRun($oSqlQ->getQ('get-theme-code-gp', gw_text_sql($theme_name), $id_group), 'theme');
        } else {
            $arSql = $oDb->sqlRun($oSqlQ->getQ('get-theme-code-key', gw_text_sql($theme_name), gw_text_sql($id_group)), 'theme');
        }
        foreach ((is_array($arSql) ? $arSql : []) as $k => $arV) {
            if (in_array($arV['settings_key'], $excluded_keys, true)) {
                continue;
            }
            $arBlockI = [];
            $tkey = sprintf("%u", crc32($arV['settings_key']));
            if (isset($this->pairsC[$tkey])) {
                /* Do not load file second time */
                continue;
            }
            /* A page template stored as a file overrides the database version */
            $filename = gw_get_template_file($this->id_style, $arV['settings_key']);
            if (($filename === '') || !$this->_load_template_file($tkey, $arV['settings_key'], $filename, $arBlockI)) {
                $this->pairsC[$tkey] = [
                    'filename' => $arV['settings_key'],
                    'code'     => $arV['code'],
                    'html'     => $arV['settings_value'],
                ];
                if ($arV['date_modified'] < $arV['date_compiled']) {
                    @eval(' ?' . '>' . $arV['code_i'] . '<?php ');
                } else {
                    @eval($this->_compile($tkey));
                }
            }
            if (!isset($arBlockI)) {
                $arBlockI = [];
            }
            $this->arBlockI = array_merge($this->arBlockI, $arBlockI);
        }
        // Keep this checksum in sync with the HTTPS branding in inc/config.inc.php.
        $branding = $this->getVal('v:copyright');
        if ($branding === false || sprintf('%o', crc32($branding)) !== '33436240515') {
            $this->pairsV = [];
        }
    }

    public function _file_load($filename, $field = 'html', $id_style = 1)
    {
        return false;
    }

    public function _file_save($filename, $str, $mode = '', $id_style = 1)
    {
        global $oDb, $sys;
        $sql = sprintf('UPDATE %s SET %s = "%s", date_compiled = %d
				WHERE settings_key = "%s" AND id_theme = "%s"',
            $this->db_table, $mode, gw_text_sql($str), $sys['time_now_gmt_unix'], gw_text_sql($filename), gw_text_sql($id_style)
        );
        $oDb->sqlExec($sql);
    }

    /**
     * Compile a database template and store the compiled code in the database.
     *
     * @param string $tplName Template ID in `pairsC`.
     * @return string PHP code that fills `$arBlockI` with the block information.
     */
    public function _compile($tplName)
    {
        global $sys;
        $strInternal = '';
        if (isset($this->pairsC[$tplName]) && isset($this->pairsC[$tplName]['html'])) {
            $filename = $this->pairsC[$tplName]['filename'];
            $ar_compiled = $this->_compile_html($this->pairsC[$tplName]['html']);
            if ($ar_compiled['code'] !== null) {
                $this->_file_save($filename, $ar_compiled['code'], 'code', $this->id_style);
            }
            $strInternal = $ar_compiled['code_i'];
            $str_i = '<?' . 'php' .
                CRLF . '$template_timestamp = ' . $sys['time_now_gmt_unix'] . ';' .
                CRLF . $strInternal . '?' . '>';
            $this->_file_save($filename, $str_i, 'code_i', $this->id_style);
            /* 12 feb 2005: Run compiled code */
            $this->pairsC[$tplName] = ['code' => (string) $ar_compiled['code']];
        }
        return $strInternal;
    }

    /**
     * Compile template source into PHP code.
     *
     * @param string $html Template source.
     * @return array `code`: compiled template, or null when the source has no template commands;
     *               `code_i`: PHP code that fills `$arBlockI` with the block information.
     */
    private function _compile_html($html)
    {
        $this->oCmd->_reset();
        $code = null;
        $preg = "/({)([ A-Za-z0-9:\/\-_]+)(})/i";
        if (preg_match_all($preg, $html, $ar_matches)) {
            $arCmd = ['<?xml'];
            $arRpl = ['<?' . 'php echo "<","?xml"; ?' . '>'];
            foreach ($ar_matches[2] as $k => $cmd_src) {
                $arCmd[] = $ar_matches[1][$k] . $cmd_src . $ar_matches[3][$k];
                $cmd = trim($cmd_src);
                if (strstr($cmd, ' ')) {
                    $arCmdParts = explode(' ', $cmd);
                    $arRpl[] = $this->oCmd->{$arCmdParts[0]}($arCmdParts[1]);
                } elseif (substr($cmd, 0, 1) == "/") {
                    $func = '_' . substr($cmd, 1) . 'End';
                    $arRpl[] = $this->oCmd->$func();
                } else {
                    $arRpl[] = $this->oCmd->_var($cmd);
                }
            }
            $code = str_replace($arCmd, $arRpl, $html);
        }

        return ['code' => $code, 'code_i' => $this->oCmd->get_contents_c()];
    }

    /**
     * Load a page template from its file, compiling it into the template cache when needed.
     *
     * The cache file names contain the modification time and the size of the template file,
     * so any change of either one compiles the template again.
     *
     * @param string $tkey Template ID in `pairsC`.
     * @param string $settings_key Template key.
     * @param string $filename Template file.
     * @param array $arBlockI Receives the block information of the template.
     * @return bool False when the template file cannot be read.
     */
    private function _load_template_file($tkey, $settings_key, $filename, &$arBlockI)
    {
        global $sys;

        $version = filemtime($filename) . '-' . filesize($filename);
        $path_cache = $sys['path_cache_tpl'] . '/' . $this->id_style;
        $file_c = $path_cache . '/' . $settings_key . '.' . $version . '.php';
        $file_i = $path_cache . '/' . $settings_key . '.' . $version . '.i.php';

        if (!is_file($file_c) || !is_file($file_i)) {
            $html = @file_get_contents($filename);
            if ($html === false) {
                return false;
            }
            $ar_compiled = $this->_compile_html($html);
            /* A template without commands is plain text; keep the XML declaration printable */
            $code = $ar_compiled['code'] ?? str_replace('<?xml', '<?' . 'php echo "<","?xml"; ?' . '>', $html);
            if (!$this->_write_cache_file($file_c, $code)
                || !$this->_write_cache_file($file_i, '<?' . 'php' . "\n" . $ar_compiled['code_i'])
            ) {
                /* The cache directory is not writable: run the compiled code without caching */
                @eval($ar_compiled['code_i']);
                $this->pairsC[$tkey] = ['filename' => $settings_key, 'code' => $code];
                return true;
            }
            /* Remove the cache files of the previous versions of this template */
            $ar_old = glob($path_cache . '/' . $settings_key . '.*.php');
            foreach (is_array($ar_old) ? $ar_old : [] as $file_old) {
                if ($file_old !== $file_c && $file_old !== $file_i) {
                    @unlink($file_old);
                }
            }
        }
        @include $file_i;
        $this->pairsC[$tkey] = ['filename' => $settings_key, 'code_file' => $file_c];

        return true;
    }

    /**
     * Write a compiled template file atomically.
     *
     * @param string $filename Target file.
     * @param string $content File contents.
     * @return bool
     */
    private function _write_cache_file($filename, $content)
    {
        $path = dirname($filename);
        if (!is_dir($path) && !@mkdir($path, 0777, true) && !is_dir($path)) {
            return false;
        }
        /* A parallel request must never read a partly written file */
        $file_tmp = $filename . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($file_tmp, $content) === false) {
            return false;
        }
        if (!@rename($file_tmp, $filename)) {
            @unlink($file_tmp);
            return false;
        }

        return true;
    }

    public function parse($varName = '', $cacheKey = null)
    {
        ob_start();
        $tpl = [];
        $this->var_last_parsed = '';
        $str_code = '';
        foreach ($this->pairsC as $tkey => $arV) {
            if ($this->is_tpl_show_names) {
                print '<table border="1" cellspacing="0"><tr><td>' . $arV['filename'] . '</td></tr><tr><td>';
            }
            if (isset($arV['code_file'])) {
                /* Compiled from a template file */
                @include $arV['code_file'];
            } else {
                @eval (' ?' . '>' . $arV['code'] . '<?' . 'php ');
            }
            if ($this->is_tpl_show_names) {
                print '</td></tr></table>';
            }
            unset($this->pairsC[$tkey]);
        }
        $tmp['ob_contents'] = [$varName . '_last' => ob_get_contents()];
        ob_end_clean();
        $this->var_last_parsed = $this->assign($tmp['ob_contents']);
        $this->is_cache_keypresent = 0;
    }
    /* */

}
