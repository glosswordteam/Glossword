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
