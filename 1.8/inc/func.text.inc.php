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
 *  Functions for an HTML-code and text operations.
 */

/**
 * Constructs HTML for Virtual keyboard
 *
 * @required $oDb, $oSqlQ, $oL, $ar_theme
 * @param int $id_profile Virtual keyboard Profile
 * @param int $id_dict Dictionary ID.
 */
function gw_get_virtual_keyboard($id_profile = false, $id_dict = false)
{
    global $oDb, $oSqlQ, $oL, $ar_theme;

    $str        = '';
    $ar_letters = [];

    if ($id_dict && $id_profile) {
        /* Per dictionary */
        $arSql = $oDb->sqlRun($oSqlQ->getQ('get-vkbd-profile', $id_profile), $id_dict);
    } else {
        /* Default Virtual keyboard */
        $arSql = $oDb->sqlRun($oSqlQ->getQ('get-vkbd-default'), 'st');
    }

    foreach ($arSql as $arV) {
        $ar_letters = explode(',', $arV['vkbd_letters']);
    }

    if (!empty($ar_letters)) {
        array_walk($ar_letters, function (&$v) {
            $v = trim(addslashes($v));
        });

        /* "Virtual keyboard" button */
        $str .= '<a title="' . $oL->m('virtual_keyboard') . '" id="gwkbdcall" onclick="';
        $str .= 'return gwJS.showKbd(\'gw\', ['; // <form id="gw"><input id="gwq">
        $str .= "'" . implode('\',\'', $ar_letters) . "'";
        $str .= ']);"';
        $str .= ' class="plain">' . $ar_theme['txt_virtual_keyboard'] . '</a>';
        $str .= '<table style="position:absolute;top:-10;visibility:hidden" id="gwkbd" cellspacing="0"><tbody><tr><td></td></tr></tbody></table>';
    }

    return $str;
}

/* */
function gw_get_note_afterpost($text, $status = 0)
{
    $text = gw_note_afterpost_sanitize($text);
    $text = '<span class="' . ($status == true ? "green" : "red") . '">' . $text . '</span>';
    return '<div class="note-afterpost" id="note-afterpost">' .
        '<a href="#" onclick="gw_getElementById(\'note-afterpost\').style.display=\'none\';return false" style="font-size:120%;padding:0 5px;display:block;float:right">×</a>' .
        '<script type="text/javascript">/*<![CDATA[*/gwJS.FXfadeOpac(\'note-afterpost\');/*]]>*/</script>' .
        $text . '</div>';
}

/**
 * Escape a status message while keeping safe local links.
 *
 * @param mixed $text
 * @return string
 */
function gw_note_afterpost_sanitize($text)
{
    $text = is_scalar($text) ? (string) $text : '';
    if ($text === '') {
        return '';
    }
    if (strpos($text, '<') === false || !class_exists('DOMDocument')) {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $use_errors = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $text . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($use_errors);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
    return gw_note_afterpost_sanitize_nodes($body);
}

/**
 * Render only text nodes and safe local anchors from a status message.
 *
 * @param DOMNode $node
 * @return string
 */
function gw_note_afterpost_sanitize_nodes($node)
{
    $str = '';
    foreach ($node->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
            $str .= htmlspecialchars((string) $child->nodeValue, ENT_QUOTES, 'UTF-8');
            continue;
        }
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }
        $tag_name = strtolower($child->nodeName);
        if (in_array($tag_name, ['script', 'style', 'iframe', 'object', 'embed', 'form'], true)) {
            continue;
        }
        if ($tag_name === 'a') {
            $href = str_replace(["\r", "\n"], '', trim((string) $child->getAttribute('href')));
            $label = gw_note_afterpost_sanitize_nodes($child);
            if ($href !== '' && preg_match('~^(?:/|\./|\.\./|#)~', $href)) {
                $str .= '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
            } else {
                $str .= $label;
            }
            continue;
        }
        $str .= gw_note_afterpost_sanitize_nodes($child);
    }
    return $str;
}

/* */

class gw_restore_quotes
{
    /** @var int */
    public $is_strip_tags = 0;

    /** @var string */
    public $rule_proto;

    /** @var string */
    public $rule_ahref;

    /** @var string */
    public $rule_atext;

    /** @var string */
    public $rule_abracket;

    /** @var string */
    public $rule_attr;

    /** @var string */
    public $rule_spaces;

    /** @var string */
    public $rule_attr_regex;

    /* */
    public function init()
    {
        $this->is_strip_tags = 1;
        $this->rule_proto    = 'http:\/\/|https:\/\/';
        $this->rule_ahref    = '[^][<>"\\x00-\\x20\\x7F]';
        $this->rule_atext    = '[^\]\\x0a\\x0d]';
        $this->rule_abracket = '/\[(\b(' . ('http\:\/\/|https\:\/\/|ftp\:\/\/|mailto\:|news\:') . ')' . $this->rule_ahref . '+) *(' . $this->rule_atext . '*?)\]/S';
        $this->rule_attr     = '[A-Za-z0-9\:\-]';
        $this->rule_spaces   = '[\x09\x0a\x0d\x20]';
        /* */
        $this->rule_attr_regex = '/(?:^|' . $this->rule_spaces . ')(' . $this->rule_attr . '+)' .
            '(' . $this->rule_spaces . '*=)(.*?[\'"])(?=' . $this->rule_spaces . '|$)/xs';
    }

    /* */
    public function parse($s)
    {
        if ($this->is_strip_tags) {
            $s = $this->strip_tags($s);
        }
        $s = $this->_proc($s);
        return $s;
    }

    /* */
    private function _proc($s)
    {
        $ar = explode('<', $s);
        $s  = str_replace('>', '>', array_shift($ar));
        foreach ($ar as $k) {
            $regs = [];
            preg_match('/^(\\/?)([\w!\?]+)([^>]*?)(\/{0,1}>)([^<]*)$/', $k, $regs);
            @list(/* $qbar */, $slash, $tag, $attrlist, $brace, $rest) = $regs;
            $newattrlist = $this->_attr_fix($attrlist, $tag);
            $rest        = str_replace('>', '>', $rest);
            /* add space for non-pair XHTML tags */
            if ($brace == '/>') {
                $brace = ' ' . $brace;
            }
            $s .= '<' . $slash . $tag . $newattrlist . $brace . $rest;
        }
        /* fix for XHTML single tags */
        $s = str_replace('} />', '}/>', $s);
        return $s;
    }

    /* */
    private function _attr_fix($str_attr, $tag)
    {
        if (trim($tag) == '') {
            return '';
        }
        $str_attr = preg_replace('/' . $this->rule_spaces . '+/', ' ', $str_attr);
        $str_attr = str_replace('"', '"', $str_attr);
        $str_attr = str_replace('&#039;', '\'', $str_attr);
        /* keep untouched < ?xml ... ? >, < !DOCTYPE ... >, and comments */
        if ($tag == '?xml' || $tag == '!DOCTYPE' || $tag == '!') {
            return $str_attr;
        }
        /* keep HTML-variables in attributes */
        if (preg_match('/' . $this->rule_spaces . '{([a-zA-Z_\:\-]+)}/', $str_attr)) {
            return $str_attr;
        }
        $ar_attr    = $this->_attr_expand($str_attr);
        $ar_newattr = [];
        foreach ($ar_attr as $attr => $val) {
            if ($attr == 'a') {
                $ar_newattr[] = $val;
            } else {
                $ar_newattr[] = $attr . '="' . $val . '"';
            }
        }
        return sizeof($ar_newattr) ? ' ' . implode(' ', $ar_newattr) : '';
    }

    /* */
    private function _attr_expand($str_attr)
    {
        $ar_pairs = $ar = [];
        if (trim($str_attr) == '') {
            return $ar;
        }
        /* */
        if (!preg_match_all($this->rule_attr_regex, $str_attr, $ar_pairs, PREG_SET_ORDER)) {
            return $ar;
        }
        foreach ($ar_pairs as $v) {
            $attr    = strtolower($v[1]);
            $val     = trim($v[3]);
            $val     = preg_replace('/(^["\'])/', "", $val);
            $val     = preg_replace('/(["\']$)/', "", $val);
            $onclick = '';
            /* Fix target="_blank" */
            if ($attr == 'target') {
                $val  = 'window.open(this);return false;';
                $attr = 'onclick';
            }
            $val = str_replace('"', '"', $val);
            /* fix repeated attributes */
            if (isset($ar[$attr])) {
                $ar[$attr] .= $val;
            } else {
                $ar[$attr] = $val;
            }
        }
        ksort($ar);
        return $ar;
    }

    /* */
    public function strip_tags($s)
    {
        return strip_tags(
            $s,
            '<nowiki><stress><xref><abbr><acronym><address><blockquote><br><cite><code><dfn><div><em><h1><h2><h3><h4><h5><h6><kbd><p><pre><q><samp><span><strong><var><a><dl><dt><dd><ol><ul><li><object><param><b><big><hr><i><small><sub><sup><tt><del><ins><bdo><button><fieldset><form><input><label><legend><select><optgroup><option><textarea><caption><col><colgroup><table><tbody><td><tfoot><th><thead><tr><img><area><map><noscript><script><style>'
        );
    }
}

$gw_oW = new gw_restore_quotes;
$gw_oW->init();


/**
 * Encode protected tag body with Base64.
 *
 * @param array $matches
 *
 * @return string
 */
function gw_fix_input_to_db_encode_tag_body(array $matches)
{
    return $matches[1] . base64_encode($matches[2]) . $matches[3];
}

/**
 * Decode protected tag body from Base64.
 *
 * @param array $matches
 *
 * @return string
 */
function gw_fix_input_to_db_decode_tag_body(array $matches)
{
    return $matches[1] . base64_decode($matches[2]) . $matches[3];
}

/**
 * Prepare page content before saving to database.
 *
 * Protects script and nowiki blocks from parser modifications,
 * normalizes legacy tags and fixes HTML entities.
 *
 * @param string $text
 *
 * @return string
 */
function gw_fix_input_to_db($text)
{
    global $gw_oW;

    $text = (string)$text;

    if ($text === ' ') {
        $text = '&#032;';
    }

    /* Convert {%v:path_img%} => {v:path_img} */
    $text = str_replace(['{%', '%}'], ['{', '}'], $text);

    /* Protect contents of <script> from parser changes */
    $text = preg_replace_callback(
        '/(<script\b[^>]*>)(.*?)(<\/script>)/is',
        'gw_fix_input_to_db_encode_tag_body',
        $text
    );

    /* Protect contents of <nowiki> from parser changes */
    $text = preg_replace_callback(
        '/(<nowiki>)(.*?)(<\/nowiki>)/is',
        'gw_fix_input_to_db_encode_tag_body',
        $text
    );

    /* Replace old tags (HTML 4.01) with new ones */
    $text = gw_fix_tagnames(trim($text));

    /* Convert &&"\' => &&"&#039; */
    $text = gw_htmlspecials_amp(gw_unhtmlspecials_amp($text));

    /* Fix attributes, for example: title="123"" => title="123"" */
    $text = $gw_oW->parse($text);

    /* Restore contents of <script> */
    $text = preg_replace_callback(
        '/(<script\b[^>]*>)(.*?)(<\/script>)/is',
        'gw_fix_input_to_db_decode_tag_body',
        $text
    );

    /* Restore contents of <nowiki> */
    $text = preg_replace_callback(
        '/(<nowiki>)(.*?)(<\/nowiki>)/is',
        'gw_fix_input_to_db_decode_tag_body',
        $text
    );

    return $text;
}

/* */
function gw_fix_db_to_field($s)
{
    if (is_string($s)) {
        $s = preg_replace('/{(d [0-9a-zA-Z_\:\-]+|[0-9a-zA-Z_\:\-\/]+)}/', '{%\\1%}', $s);
        $s = gw_unhtmlspecials_amp($s);
        $s = str_replace('&', '&', $s);
        $s = str_replace('"', '"', $s);
        $s = str_replace('<', '<', $s);
        $s = str_replace('>', '>', $s);
    }
    return $s;
}

/* */
function gethtml_metarefresh($url, $time_refresh = 5)
{
    return '<meta http-equiv="Refresh" content="' . $time_refresh . ';url=' . $url . '" />';
}

/* */
function gw_bbcode_htmlspecialchars($t)
{
    global $sys;
    $t = stripslashes($t);
    $t = htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    return $t;
}

/**
 * Converts BBCode-safe HTML fragments.
 *
 * @param string $text
 * @return string
 */
function gw_bbcode_html($text)
{
    $text = str_replace('&', '&', $text);
    $text = str_replace('"', '"', $text);
    $text = str_replace('&039;', '\'', $text);

    $text = preg_replace_callback(
        '/\<(.+)\>/isU',
        'gw_bbcode_html_replace_tag_callback',
        $text
    );

    // $text = str_replace('&#', '&#', $text);
    $text = str_replace('![cdata', '![CDATA', $text);
    $text = str_replace('!doctype', '!DOCTYPE', $text);
    $text = str_replace("\t", '&#160;&#160;&#160;&#160;&#160;&#160;&#160;', $text);
    $text = str_replace("\n", '<br />', $text);
    $text = str_replace('  ', '&#160;&#160;', $text);

    return $text;
}

/**
 * Callback for escaped HTML-like tags.
 *
 * @param array $matches
 * @return string
 */
function gw_bbcode_html_replace_tag_callback(array $matches)
{
    return gw_bbcode_html_tag(
        gw_bbcode_htmlspecialchars($matches[1])
    );
}

/**
 * Formats escaped HTML-like tag for BBCode preview.
 *
 * @param string $t
 *
 * @return string
 */
function gw_bbcode_html_tag($t)
{
    $slash_s  = $slash_e = '';
    $spacepos = strpos($t, ' ');
    $attr     = '';
    $l        = strlen($t);
    if ($t !== '' && $t[0] == '/') {
        $slash_s = '/';
        $t       = substr($t, 1);
    }
    if (substr($t, -1) == '/') {
        $slash_e = '/';
        $t       = substr($t, 0, $l - 1);
    }
    if ($spacepos != false) {
        $attr = substr($t, $spacepos);
        $t    = substr($t, 0, $spacepos);
        $attr = preg_replace(
            '# ([a-z-:]+)="(.*)"#siU',
            ' <span style="color:#C00">\1</span>=<span style="color:#C6C">"\2"</span>',
            $attr
        );
    }
    $t = strtolower($t);
    switch ($t) {
        case 'form':
        case 'input':
        case 'select':
        case 'option':
        case 'textarea':
        case 'label':
        case 'fieldset':
        case 'legend':
        case 'meta':
        case 'head':
        case 'link':
        case 'body':
        case 'html':
        case 'img':
        case 'script':
            $c = '#880';
            break;
        default:
            $c = '#808';
            break;
    }
    $t = '<span style="color:' . $c . '">' . $t . '</span>';
    $t = '<span style="color:#00F"><' . $slash_s . '</span>' . $t . $attr . '<span style="color:#00F">' . $slash_e . '></span>';
    return $t;
}

/**
 * Draws progressbar in HTML+CSS
 *
 * @param int $percent
 * @param text $color_txt Progress bar text color
 * @param text $color_bg Progress bar Background color
 * @return    text    HTML-code
 */
function text_progressbar($percent = 100, $color_txt = '#000', $color_bg = '#6C3')
{
    return '<div style="text-align:center;background:#F6F6F6;margin:5px 0;width:100%;border:1px solid #CCC"><div style="font:90% sans-serif;color:' . $color_txt . ';background:' . $color_bg . ';width:' . $percent . '%">' . $percent . '%</div></div>';
}

/**
 * Converts string into decimal equivalent.
 *
 * @param string $s
 * @return    integer    A decimal numbers.
 */
function text_str2ord($s)
{
    $int_len = strlen($s);
    $t       = '';
    for ($i = 0; $i < $int_len; $i++) {
        $t .= ord(substr($s, $i, 1));
    }
    return $t;
}

/**
 * Converts string into hexademical.
 *
 * @param string $s
 * @return    integer    A decimal number.
 */
function text_hex2bin($s)
{
    return pack("H" . strlen($s), $s);
}

/** Split usage examples on any textarea line ending, ignoring blank lines. */
function gw_split_usage_lines(string $value): array
{
    return array_filter(preg_split('/\r\n|\n|\r/', $value), static fn ($line) => trim($line) !== '');
}

/** Expand legacy multiline usage elements without rewriting other definition content. */
function gw_normalize_usage_xml(string $xml): string
{
    return preg_replace_callback(
        '~<usg>(<!\[CDATA\[.*?\]\]>|.*?)</usg>|<!\[CDATA\[.*?\]\]>(*SKIP)(*F)~s',
        static function (array $match): string {
            $value = $match[1];
            if (!str_contains($value, "\n") && !str_contains($value, "\r")) {
                return $match[0];
            }
            $is_cdata = str_starts_with($value, '<![CDATA[') && str_ends_with($value, ']]>');
            if ($is_cdata) {
                $value = substr($value, 9, -3);
            }
            $result = '';
            foreach (gw_split_usage_lines($value) as $line) {
                $result .= '<usg>' . ($is_cdata ? '<![CDATA[' . $line . ']]>' : $line) . '</usg>';
            }
            return $result;
        },
        $xml,
    ) ?? $xml;
}

function text_normalize($t)
{
    $t = str_replace(['<![CDATA', ']]>'], ' ', $t);

    // Unicode normalization via PHP intl (ICU) for consistent search and indexing.
    // Handles compatibility forms and diacritics (e.g. ḥ → h after stripping marks).
    // Falls back silently if the intl extension is not available.
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($t, Normalizer::FORM_KD);
        if ($normalized !== false) {
            $t = $normalized;
            // Remove combining marks for diacritic-insensitive matching
            $t = preg_replace('/\p{M}/u', '', $t);
        }
    }

    global $oCase;
    return $oCase->nc($oCase->rm_($t));
}
