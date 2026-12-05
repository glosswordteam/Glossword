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
class gw_reqcheck
{
    public $phrase_status_true, $phrase_status_false;
    public $points = 0;
    public $ar_results, $ar_info;
    public $is_checked = 1;
    public $is_checked_total = 1;
    public $map = [];
	/* */
	public function SetVars($ar = [])
	{
		foreach ($ar as $k => $v)
		{
			$this->$k = $v;
		}
	}
	/* */
	public function SetCfg($map)
	{
		$this->map = $map;
	}
	/* */
    public function GetInfo()
	{
		$ar_info = [];
		foreach ( $this->map as $tag => $arV )
		{
			foreach ($arV as $k1 => $arParams )
			{
				if (!is_array($arParams['value']))
				{
					$ar_info[$arParams['tag']] = $arParams['value'];
					unset($this->map[$tag]);
				}
			}
		}
		return $ar_info;
	}
	/* */
	private function _Parse($map)
	{
		foreach ( $map as $tag => $arV )
		{
			foreach ( $arV as $k1 => $arParams )
			{
				if ( is_array($arParams['value']) )
				{
					if ( isset($arParams['attributes']['name']) )
					{
						$this->is_checked = $this->_Check($arParams['tag'], $arParams['attributes']);
#prn_r( $arParams['tag']  );
#prn_r( $arParams['attributes']  );
					}
					if ( $this->is_checked )
					{
						$this->_Parse( $arParams['value'] );
					}
				}
				else
				{
#prn_r( $arParams, __LINE__ );
					$this->is_checked = $this->_Check($arParams['tag'], $arParams['attributes']);
				}
			}
		}
	}
    public function GetResults()
	{
		$this->_Parse($this->map);
		return $this->ar_results;
	}
	private function _Check($tag, $p)
	{
		$return = false;
		$val_ini = $val_req = '-';
		$p['descr'] = '';

		$is_hidden = 0;
		if (isset($p['hidden']))
		{
			$is_hidden = $p['hidden'];
		}

		if (isset($p['value']))
		{
			$val_req = $p['value'];
		}
		/* */
		switch ($tag)
		{
			case 'ini':
				$val_ini = strtolower((string) ini_get($p['name']));
				$val_ini = ($val_ini == 'on' || $val_ini == '1') ? true : $val_ini;
				$val_ini = ($val_ini === 'off' || $val_ini === '0' || $val_ini === '') ? false : $val_ini;
				if (isset($p['value']))
				{
					/* Try to detect constants */
					/* Unstable */
					if ( preg_match( '/([A-Z_:]+)/', $p['value'] ) )
					{
						if (strpos($p['value'], '|') !== false)
						{
							/* Bitwise combination of constants, e.g. "E_ALL|E_STRICT".
							   Do not eval, because removed constants throw an Error. */
							$val_req = 0;
							foreach (explode('|', $p['value']) as $constant_name)
							{
								$constant_name = trim($constant_name);
								if ($constant_name !== '' && defined($constant_name))
								{
									$val_req |= (int) constant($constant_name);
								}
							}
						}
						else
						{
							$val_req = defined($p['value']) ? constant($p['value']) : strtolower($p['value']);
						}
					}
					else
					{
						$val_req = strtolower($p['value']);
					}
					$val_req = ($val_req == 'on' || $val_req == '1') ? true : $val_req;
					$val_req = ($val_req === 'off' || $val_req === '0' || $val_req === '') ? false : $val_req;
				}
				switch ($p['compare'])
				{
					case '-1':
						/* Ignore setting */
						$return = true;
						$val_req = -1;
					break;
					case 'eq':
					case '==':
						if ( $val_ini == $val_req )
						{
							if (isset($p['return']))
							{
								$return = $p['return'];
							}
							else
							{
								$return = true;
							}
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
					break;
					case '!=':
						if ( $val_ini != $val_req )
						{
							$return = isset($p['return']) ? $p['return'] : false;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
						else
						{
							$return = true;
						}
					break;
					case '&':
						if ( intval($val_ini) & $val_req )
						{
							$return = isset($p['return']) ? $p['return'] : false;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
						else
						{
							$return = true;
						}
					break;
				}
			break;
			case 'constant':
				switch ($p['compare'])
				{
					case '-1':
						$val_req = -1;
					break;
					case '>=':
						/* Special rule for PHP_VERSION */
						if (isset($p['name']) && $p['name'] == 'PHP_VERSION')
						{
							$return = version_compare(PHP_VERSION, $p['value'], '>=');
							$val_ini = PHP_VERSION;
						}
					break;
					case '>':
						/* Special rule for PHP_VERSION */
						if (isset($p['name']) && $p['name'] == 'PHP_VERSION')
						{
							/* the left is lower than the right */
							$return = version_compare(PHP_VERSION, $p['value']) > 0;
							$val_ini = PHP_VERSION;
						}
					break;
					case '==':
						if (isset($p['name']) && defined($p['name']) && constant($p['name']) == $p['value'])
						{
							$return = true;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
							$val_ini = constant($p['name']);
						}
					break;
				}
			break;
			case 'function':
				switch ($p['compare'])
				{
					case '-1':
						$val_req = -1;
					break;
					case '1':
						$val_req = true;
						$val_ini = false;
						if ( function_exists($p['name']) )
						{
							$return = true;
							$val_ini = true;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
					break;
				}
			break;
			case 'extension':
				switch ($p['compare'])
				{
					case '1':
						$val_req = true;
						$val_ini = false;
						if ( extension_loaded($p['name']) )
						{
							$return = true;
							$val_ini = true;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
					break;
				}
			break;
			case 'servervar':
				switch ($p['compare'])
				{
					case '1':
						$val_req = true;
						$val_ini = false;
						if ( isset($_SERVER[$p['name']]) )
						{
							$return = true;
							$val_ini = true;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
					break;
				}
			break;
			case 'set':
				$val_req = true;
				$val_ini = false;
				switch ($p['name'])
				{
					case 'PCRE_UTF8':
						if (@preg_match('//u', ''))
						{
							$return = true;
							$val_ini = true;
							if (isset($p['point']))
							{
								$this->points += $p['point'];
							}
						}
					break;
				}
			break;
		}
		/* */
		if (isset($p['return']) && $return !== false)
		{
			#$return = $p['return'];
			/* Make sure that return value is a boolean */
			#$p['return'] = ($p['return'] == 'true' || $p['return'] == 'on' || $p['return'] == '1') ? true : false;
		}

		if ( !is_bool($return) )
		{
			$return = ($return == 'true' || $return == 'on' || $return == '1') ? true : false;
		}

		if (!isset($p['point']))
		{
			$p['point'] = 0;
		}
		/* */
		if (!$is_hidden)
		{
			if (!$return && $this->is_checked_total)
			{
				$this->is_checked_total = 0;
			}
			$this->ar_results[] = array(
				'tag' => $tag,
				'name' => isset($p['name']) ? $p['name'] : '',
				'val_ini' => $val_ini,
				'val_req' => $val_req,
				'status' => $return,
				'point' => $p['point'],
				'descr' => $p['descr']
			);
		}

#prn_r( $p, $tag );
#prn_r( var_dump( $return ) );
#prn_r( $this->points );
		return $return;
		/* Debug purposes */
#		return false;
	}
	public function GetPoints()
	{
		return $this->points;
	}
	public function GetChecked()
	{
		return $this->is_checked_total;
	}

}
