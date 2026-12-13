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
 * Autolinks for Glossword
 */
class gw_autolinks
{
    public $arLinks              = [];
    public $path_to_file         = 'gw_xml/autolinks/words.txt';
    public $is_abbr              = 1;
    public $is_url               = 1;
    public $str_splitter         = ' = ';
    public $str_abbreviation_tag = 'acronym';
    /* for <html> or [bbcode] tags */
    public $regexp_no = [
        'html' => <<<'REGEXP'
<!--.*?-->|</?[a-zA-Z][a-zA-Z0-9:-]*(?=[\s/>])(?:[^<>"']|"[^"]*"|'[^']*')*>
REGEXP,
        'bbcode' => '\[[^\]]*\]',
    ];
    public $regexp_id = 'html';

    /* */
    public function init($filename = '')
    {
        $this->load_file($filename);
    }

    /* */
    public function load_file($filename = '')
    {
        $filename = ($filename == '') ? $this->path_to_file : $filename;
        $arLines = [];
        if (file_exists($filename)) {
            $arLines = file($filename);
        }
        foreach ($arLines as $k => $v) {
            $arKV = explode($this->str_splitter, $v);
            if (isset($arKV[0]) && isset($arKV[1])) {
                $arKV[0] = trim($arKV[0]);
                $arKV[1] = trim($arKV[1]);
                $arKV[1] = preg_replace("/^'/", '', $arKV[1]);
                $arKV[1] = preg_replace("/'$/", '', $arKV[1]);
                if ($this->is_url && preg_match("/^([a-zA-Z]+):\/\//", $arKV[1])) {
                    $arKV[1] = '<a href="' . $arKV[1] . '" onclick="window.open(this);return false">' . $arKV[0] . '</a>';
                } else {
                    if ($this->is_abbr) {
                        $title = ($arKV[1] == '') ? '' : ' title="' . $arKV[1] . '"';
                        $arKV[1] = '<' . $this->str_abbreviation_tag . $title . '>' . $arKV[0] . '</' . $this->str_abbreviation_tag . '>';
                    }
                }
                $this->arLinks[sprintf("%02d", strlen($arKV[0])) . ' ' . $arKV[0]] = $arKV[1];
            }
        }
        krsort($this->arLinks);
    }

    /** Apply autolinks to text without changing markup or existing links. */
    public function autolink($t)
    {
        $links = [];
        foreach ($this->arLinks as $key => $replacement) {
            $term = substr($key, strpos($key, ' ') + 1);
            if ($term !== '') {
                $links[$term] = $replacement;
            }
        }
        if (!$links) {
            return $t;
        }

        $parts = preg_split('~(' . $this->regexp_no[$this->regexp_id] . ')~s', $t, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $t;
        }

        $terms = array_map(static fn ($term) => preg_quote((string) $term, '~'), array_keys($links));
        $regexp_l = "(?<![^ \"',.;(\[\]/\n])";
        $regexp_r = "(?=[ \"',.\-!?&</;:)\]\[]|s|ed|es|$)";
        $pattern = '~' . $regexp_l . '(?:' . implode('|', $terms) . ')' . $regexp_r . '~u';
        $protected_tag = null;

        foreach ($parts as $index => $part) {
            if ($index % 2 !== 0) {
                if (
                    $this->regexp_id === 'html'
                    && preg_match('~^<(/?)(a|abbr|acronym)(?=[\s/>])~i', $part, $tag)
                ) {
                    $name = strtolower($tag[2]);
                    if ($tag[1] === '/' && $name === $protected_tag) {
                        $protected_tag = null;
                    } elseif ($tag[1] === '' && $protected_tag === null) {
                        $protected_tag = $name;
                    }
                }
                continue;
            }
            if ($protected_tag === null && $part !== '') {
                $parts[$index] = preg_replace_callback($pattern, static fn ($match) => $links[$match[0]], $part) ?? $part;
            }
        }

        return implode('', $parts);
    }
}
