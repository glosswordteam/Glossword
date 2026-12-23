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
 * HTML-Form constructor
 */
class gwForms {
    /** @var string */
    public $submithelp = '';
    /** @var string */
    public $submithelpname = '';
    /** @var array */
    public $tags                = [];
    public $title               = '';
    public $action              = 'post.php';
    public $align_buttons       = 'right';
    public $arReq               = [];
    public $enctype             = 'application/x-www-form-urlencoded';
    public $method              = 'post';
    public $formbgcolor         = 'DDD';
    public $formbordercolor     = '444';
    public $formbordercolorL    = '#FFF';
    public $formname            = 'vbform';
    public $formvalue           = 'none';
    public $formwidth           = '100%';
    public $text_align          = 'center';
    public $isButtonDel         = 0;
    public $isButtonHelp        = 0;
    public $isButtonCancel      = 1;
    public $isButtonSubmit      = 1;
    public $isButtonQuickSave   = 0;
    public $submitquicksave     = '';
    public $onclickCancel       = 'history.back(-1);document.getElementById(\'vbcontrol\').style.visibility=\'hidden\'';
    public $onclickSubmit       = 'document.getElementById(\'vbcontrol\').style.visibility=\'hidden\'';
    public $str                 = '';
    public $strNotes            = '&#160;';
    public $submitcancel        = ' Cancel ';
    public $submitdel           = ' Remove ';
    public $submitdelname       = 'remove';
    public $submitok            = ' OK ';
    public $arLtr               = [];
    public $charset             = 'utf-8';
    public $is_htmlspecialchars = 0;
    public $cnt_submit          = 0;
    public $cnt_cancel          = 0;
    public $cnt_delete          = 0;
    public $cnt_quicksave       = 0;

    /**
     *
     */
    public function setTag($tag, $var, $value)
    {
        if ($tag != '')
        {
            $this->tags[$tag][$var] = $value;
        }
    }
    public function unsetTag($tag, $var = '')
    {
        if (isset($this->tags[$tag][$var]))
        {
            unset($this->tags[$tag][$var]);
        }
        elseif (isset($this->tags[$tag]))
        {
            $this->tags[$tag] = [];
        }
    }
    /**
     *
     */
    public function htmlParamValue($ar)
    {
        $str = '';
        if (is_array($ar))
        {
            // Do sort attributes in a good manner.
            ksort($ar);
            foreach ($ar as $k => $v)
            {
                $str .= ($v != '') ? (' ' . $k . '="' . $v . '"') : '';
            }
        }
        return $str;
    } // end of htmlParamValue()
    /* */
    public function Set($varname, $value)
    {
        $this->$varname = $value;
    }
    public function text_field2id($t)
    {
        $t = preg_replace("/[^a-zA-Z0-9-_]/", "_", $t);
        $t = preg_replace("/_{2,}/" , "_", $t);
        return $t;
    }
    /**
     * Render a file field with a button and a file name in the interface language.
     *
     * The native control shows its text in the language of the operating system,
     * so it stays in the form for keyboard use but is hidden visually.
     *
     * @return string
     */
    private function _file_picker()
    {
        $oL = $GLOBALS['oL'] ?? null;
        $str_choose = is_object($oL) ? $oL->m('file_choose') : 'Choose file';
        $str_none = is_object($oL) ? $oL->m('file_none') : 'No file chosen';
        $tags = $this->tags['file'];
        $tags['class'] = trim(($tags['class'] ?? '') . ' file-picker-input');
        $tags['data-empty'] = $str_none;
        $tags['onchange'] = 'this.parentNode.querySelector(\'.file-picker-name\').textContent'
            . ' = this.files.length ? this.files[0].name : this.getAttribute(\'data-empty\')';
        $id = (string) ($tags['id'] ?? '');

        return '<span class="file-picker">'
            . sprintf('<input%s />', $this->htmlParamValue($tags))
            . '<label class="file-picker-button" for="' . gw_html_escape($id) . '">'
            . '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"'
            . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . '<path d="M8 10.5v-8M4.5 6 8 2.5 11.5 6M2.5 10v3.5h11V10"/></svg>'
            . '<span>' . $str_choose . '</span></label>'
            . '<span class="file-picker-name">' . $str_none . '</span>'
            . '</span>';
    }

    /** Render a form control using configured tag attributes. */
    public function field($formtype = 'input', $formname = '', $value = '', $textareaheight = 2, $array = '', $autofocus = 0)
    {
        $str = '';
        if ($autofocus) // TODO: add to attribute instead of replacing
        {
            $this->setTag($formtype, 'onmouseover', 'this.focus()');
        }
        $ar['type'] = $formtype;
        $ar['name'] = $formname;
        $formname_id = $this->text_field2id($formname);
        switch ($formtype)
        {
            case "input":
                $this->setTag($formtype, 'name',  $formname);
                $this->setTag($formtype, 'value', $value);
                $this->setTag($formtype, 'id',    $formname_id);
                if (!isset($this->tags['input']['style']))
                {
                    $this->setTag($formtype, 'style', '');
                }
                if (!isset($this->tags['input']['class']))
                {
                    $this->setTag($formtype, 'class', 'input');
                }
                if (!isset($this->tags['input']['type']))
                {
                    $this->setTag($formtype, 'type', 'text');
                }
                if (!isset($this->tags['input']['size']) || !$this->tags['input']['size'])
                {
                    $this->setTag('input', 'size', '20');
                }
                /* fix for too long strings */
                if ($this->tags['input']['class'] !== 'input75' && mb_strlen($value) > $this->tags['input']['size'])
                {
                    $this->setTag('input', 'style', 'width:'.intval($this->tags['input']['size']/1.2).'em');
                }
                if (in_array($formname, $this->arLtr))
                {
                    $this->setTag('input', 'dir', 'ltr');
                }
                $extras = $this->htmlParamValue($this->tags[$formtype]);
                $str = sprintf('<input%s />', $extras);
                break;
            case "file":
                $this->setTag($formtype, 'name',  $formname);
                $this->setTag($formtype, 'value', $value);
                $this->setTag($formtype, 'id', (isset($this->tags[$formtype]['id']) ? $this->tags[$formtype]['id'] : $formname_id) );
                $this->setTag($formtype, 'style', '');
                $this->setTag($formtype, 'type', 'file');
                if (!isset($this->tags['file']['class']))
                {
                    $this->setTag($formtype, 'class', 'input');
                }
                if ($textareaheight > 2)
                {
                    $this->setTag($formtype, 'maxlength', $textareaheight);
                }
                $str = $this->_file_picker();
                break;
            case "pass":
                $this->setTag('input', 'name',  $formname);
                $this->setTag('input', 'id',    $formname_id);
                if ($textareaheight > 2)
                {
                    $this->setTag('input', 'maxlength', $textareaheight);
                }
                if (isset($this->tags['input']['style']))
                {
                    $this->setTag('input', 'style', $this->tags['input']['style']);
                }
                if (in_array($formname, $this->arLtr))
                {
                    $this->setTag('input', 'dir', 'ltr');
                }
                $this->setTag('input', 'type', 'password');
                $this->setTag('input', 'value', $value);
                if (!isset($this->tags['input']['class']))
                {
                    $this->setTag('input', 'class', 'input');
                }
                $this->setTag('input', 'size', 20);
                $input_class = isset($this->tags['input']['class']) ? $this->tags['input']['class'] : null;
                $extras = $this->htmlParamValue($this->tags['input']);
                $str = sprintf('<input%s />', $extras);
                $this->unsetTag('input');
                if ($input_class !== null)
                {
                    $this->setTag('input', 'class', $input_class);
                }
                break;
            case "input90":
                $str .= sprintf(
                    '<input name="%s" value="%s" style="width:60px" class="input" />',
                    htmlspecialchars((string)$formname, ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8')
                );
                break;
            case "radio":
                if ($textareaheight)
                {
                    $ar['checked'] = "checked";
                }
                $ar['type']     = 'radio';
                $ar['value']    = $value;
                $str .= '<input';
                $str .= $this->htmlParamValue(array_merge($ar, $array));
                $str .= ' />';
                break;
            case "checkbox":
                $this->setTag($formtype, 'name',  $formname);
                $this->setTag($formtype, 'type',  $formtype);
                $this->setTag($formtype, 'id',    $formname_id);
                $this->setTag($formtype, 'value', 1);
                // sometimes value is not just `1' or `0'
                if ($value == 1)
                {
                    $this->setTag($formtype, 'checked', 'checked');
                }
                $extras = $this->htmlParamValue($this->tags[$formtype]);
                $str = sprintf('<input%s />', $extras);
                $this->unsetTag('checkbox');
                break;
            case "hidden":
                $str .= '<input id="'.$formname_id.'" name="'.$formname.'" value="'.$value.'" type="hidden" />';
                break;
            case "textarea":
                $this->setTag($formtype, 'name', $formname);
                $this->setTag($formtype, 'id', $formname_id);
                if (!isset($this->tags['textarea']['class']))
                {
                    $this->setTag($formtype, 'class', 'input');
                }
                $this->setTag($formtype, 'rows', $textareaheight);
                $this->setTag($formtype, 'cols', (isset($this->tags['textarea']['cols']) ? $this->tags['textarea']['cols'] : 25) );
                $extras = $this->htmlParamValue($this->tags[$formtype]);
                $str = sprintf('<textarea%s>%s</textarea>', $extras, $value);
                break;
            case "select":
                $this->setTag($formtype, 'name', $formname);
                $this->setTag($formtype, 'id',   $formname_id);
                if (!isset($this->tags['select']['style']))
                {
                    $this->setTag($formtype, 'style',  'width:50%');
                }
                if (in_array($formname, $this->arLtr))
                {
                    $this->setTag($formtype, 'dir', 'ltr');
                }
                if ($textareaheight && is_string($textareaheight))
                {
                    if (!preg_match("/%/", $textareaheight))
                    {
                        $textareaheight = $textareaheight. 'px';
                    }
                    $this->setTag($formtype, 'style', 'width:' . $textareaheight);
                }
                $extras = $this->htmlParamValue($this->tags[$formtype]);
                $str = sprintf('<select%s>', $extras);
                $option_list = is_array($array) ? $array : [];
                $is_multiple = is_array($value);
                $selected_value = $is_multiple ? '' : (string) $value;
                $title_list = is_array($textareaheight) ? $textareaheight : [];

                foreach ($option_list as $option_value => $option_text) {
                    $selected_attr = '';

                    if ($is_multiple) {
                        /* Multiple */
                        if (isset($value[$option_value])) {
                            $selected_attr = ' selected="selected"';
                        }
                    } elseif ((string) $option_value === $selected_value) {
                        /* Single */
                        $selected_attr = ' selected="selected"';
                    }

                    $title_attr = '';

                    if (isset($title_list[$option_value])) {
                        $title_attr = ' title="' . gw_html_escape((string) $title_list[$option_value]) . '"';
                    }

                    $str .= PHP_EOL . "\t" .
                        '<option value="' . gw_html_escape((string) $option_value) . '"' .
                        $title_attr .
                        $selected_attr .
                        '>' . gw_html_escape((string) $option_text) . '</option>';
                }
                $str .= '</select>';
                break;
            default:
                break; // should never be
        }
        if ($this->is_htmlspecialchars)
        {
            $str .= htmlspecialchars($str);
        }
        return $str;
    } // end of field();
    /* */
    public function Output($formedhtml = "")
    {
        $str = "";
        $ar = [];
        $ar['id']       = $this->formname;
        $ar['action']   = $this->action;
        $ar['enctype']  = $this->enctype;
        $ar['method']   = $this->method;
        $ar['style']    = 'margin:0;padding:0';
        $ar['accept-charset'] = $this->charset;
        $ar['onkeypress'] = 'gwctrlenter=function(e,o){e=(e)?e:window.event;if(((e.keyCode==13)||(e.keyCode==10))&amp;&amp;(e.ctrlKey==true)){document.forms[o].submit1.click()}};return gwctrlenter(event,\''.$this->formname.'\')';
        // HTML start here
        $str .= '<div style="text-align:' . $this->text_align . '">';
        $str .= '<form'. $this->htmlParamValue($ar) . '>';
        $str .= '<table width="'.$this->formwidth.'" border="0" cellspacing="1" cellpadding="1" style="margin: 0 auto;background:'.$this->formbordercolor.'">';
        $str .= '<tbody><tr><td style="background:'.$this->formbordercolorL.'">';
        $str .= '<table width="100%" border="0" cellspacing="0" cellpadding="3" style="background:'.$this->formbgcolor.'"><tbody>';
        if ($this->title != '')
        {
            $str .= '<tr style="vertical-align:top"><td colspan="2" style="background:'.$this->formbordercolor.'">';
            $str .= $this->title;
            $str .= "</td></tr>";
        }
        $str .= '<tr style="vertical-align:top"><td colspan="2" style="background:'.$this->formbgcolor.'">';
        $str .= $formedhtml;
        $str .= '</td></tr>';
        $str .= '<tr>';
        $str .= '<td style="text-align:left;background:'.$this->formbgcolor.'">';
        $str .= $this->strNotes;
        $str .= '</td>';
        $str .= '<td style="background:'.$this->formbgcolor.'">';
        $str .= '<table style="float:'.$this->align_buttons.'" width="1%" border="0" cellspacing="0" cellpadding="2" id="vbcontrol"><tbody><tr align="center">';
        if ($this->isButtonHelp)
        {
            $str .= '<td><input type="button" name="'.$this->submithelpname.'" value="'.$this->submithelp.'" class="submithelp" /></td>';
        }
        if ($this->isButtonCancel)
        {
            $str .= '<td>'.$this->get_button('cancel').'</td>';
        }
        if ($this->isButtonDel)
        {
            $str .= '<td>'.$this->get_button('delete').'</td>';
        }
        if ($this->isButtonSubmit)
        {
            $str .= '<td>'.$this->get_button('submit').'</td>';
        }
        $str .= '</tr></tbody></table>';
        $str .= '</td>';
        $str .= '</tr>';
        $str .= '</tbody></table>';
        $str .= '</td></tr></tbody></table>';
        $str .= '</form></div>';
        return $str;
    }
    /**
     * Build the header action with the Quick save button for edit forms.
     *
     * Edit forms set isButtonQuickSave to 1; the button is shown in the form
     * header only and never in the bottom button row.
     *
     * @return string
     */
    public function get_header_quick_save()
    {
        if (!$this->isButtonQuickSave)
        {
            return '';
        }
        $button = $this->get_button('quicksave', 'submitok');
        return $button === '' ? '' : '<span style="float:right">' . $button . '</span>';
    }
    /**
     * Build the HTML of a form button.
     *
     * @param string $b Button kind: submit, quicksave, cancel, delete.
     * @param string $class Optional extra CSS class added to the button.
     * @return string
     */
    public function get_button($b, $class = '')
    {
        switch ($b)
        {
            case 'submit':
                $this->cnt_submit++;
                return '<input id="submit'.$this->cnt_submit.'" accesskey="S" tabindex="1" onclick="'.$this->onclickSubmit.'" type="submit" name="post" title="'.$this->submitok.' (CTRL+Enter)" value="'.$this->submitok.'" class="submitok" />';
                break;
            case 'quicksave':
                $this->cnt_quicksave++;
                $oL = $GLOBALS['oL'] ?? null;
                $label = (string) $this->submitquicksave;
                $error_label = '';
                if (is_object($oL)) {
                    if ($label === '') {
                        $label = (string) $oL->m('quick_save');
                    }
                    $error_label = (string) $oL->m('quick_save_error');
                }
                if ($label === '') {
                    return '';
                }
                $button_class = 'btn' . ($class !== '' ? ' ' . $class : '') . ' btnsubmit';
                return '<button id="quicksave'.$this->cnt_quicksave.'" type="submit" name="post"'
                    . ' value="'.gw_html_escape($label).'"'
                    . ' data-quick-save="1" data-error="'.gw_html_escape($error_label).'"'
                    . ' title="'.gw_html_escape($label).'" class="'.gw_html_escape($button_class).'">'
                    . '<span class="gw-spinner" aria-hidden="true"></span>'
                    . gw_html_escape($label)
                    . '</button>';
                break;
            case 'cancel':
                $this->cnt_cancel++;
                return '<input id="cancel'.$this->cnt_cancel.'" onclick="'.$this->onclickCancel.'" type="reset" value="'.$this->submitcancel.'" class="submitcancel "/>';
                break;
            case 'delete':
                $this->cnt_delete++;
                return '<input id="delete'.$this->cnt_delete.'" onclick="document.getElementById(\'vbcontrol\').style.visibility=\'hidden\'" type="submit" name="'.$this->submitdelname.'" value="'.$this->submitdel.'" class="submitdel" />';
                break;
        }
    }
}
