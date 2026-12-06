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
if (!defined('IN_GW')){die();}

$str_version_from = '1.8.12';
$str_version_to = '1.8.13';

$this->oTpl->addVal( 'v:favicon', 'favicon_update.ico' );

$this->set_steps(3);
$ar_status = [];

/* */
switch($this->gv['step'])
{
	case 1:
		/* Visual themes to be imported again at step 2 */
		$ar_themes = [];
		foreach (glob('xml/visual-themes_*.xml') as $filename)
		{
			$ar_themes[] = '<strong>'.htmlspecialchars(preg_replace('/^visual-themes_(.+?)_\d{4}-.*$/', '$1', basename($filename)), ENT_QUOTES, 'UTF-8').'</strong>';
		}
		/* Heading */
		$this->oTpl->addVal( 'v:current_status', $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(10001).' '.$this->gv['step'] );
		/* */
		$this->oTpl->addVal( 'v:text_before', '<form accept-charset="utf-8" action="'.$this->g('file_index') .'" enctype="application/x-www-form-urlencoded" id="form-install" method="post">' );
		$this->oTpl->addVal( 'v:text_inside', 
				'<input type="hidden" name="arg[target]" value="'.$this->gv['target'].'" />'.
				'<input type="hidden" name="arg[action]" value="'.$this->gv['action'].'" />'.
				'<input type="hidden" name="arg[step]" value="'.$this->get_next_step($this->gv['step']).'" />'.
				'<input type="hidden" name="arg[il]" value="'.$this->gv['il'].'" />'.
				'<p>'.$this->oTkit->_(20009, '<strong>'.$str_version_from.'</strong>').'</p>'.
				'<p>'.$this->oTkit->_(20008).'</p>'.
				'<p class="state-warning">'.$this->oTkit->_(20083, implode(', ', $ar_themes)).'</p>'
		);
		$this->oTpl->addVal( 'v:text_after', '<div class="center">'.
				' <a href="#" class="submitcancel" onclick="history.back(-1);return false">'.$this->oTkit->_(20007).'</a>'.
				' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">'.$this->oTkit->_(10002).'</a>'.
				'</div></form>'
		);
	break;
	case 2:
		/* Heading */
		$this->oTpl->addVal( 'v:current_status', $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(10001).' '.$this->gv['step'] );

		/* Read database configuration file */
		include('../db_config.php');
		$ar_params['db_host'] = GW_DB_HOST;
		$ar_params['db_user'] = GW_DB_USER;
		$ar_params['db_name'] = str_replace('`', '', GW_DB_DATABASE);
		$ar_params['db_pass'] = GW_DB_PASSWORD;
		$ar_params['db_prefix'] = $sys['tbl_prefix'];
		$ar_params['db_type'] = $sys['db_type'];
		$ar_params['db_type'] = str_replace('410', '', $ar_params['db_type']);
		$this->oDb = $this->_init_db($ar_params);
		$this->oDb->db_debug_q = false;
		

		/* Check if not installed */
		if (!$this->oDb->table_exists('settings'))
		{
			$this->oTpl->addVal( 'v:text_inside',
				'<p>'.$this->oTkit->_(20020).'</p>'.
				'<p><a href="'.$this->g('file_index').'">'.$this->oTkit->_(20021).'</a></p>'
			);
			$this->oTpl->tmp['d']['if:install'] = true;
			return;
		}

		/* Import visual themes */
		$ar_status['themes'] = '<div>'.$this->oTkit->_(20010).': '.$this->oTkit->_(20011).'</div>';
		$ar_items = [];
		foreach (glob('xml/visual-themes_*.xml') as $filename)
		{
			$this->import_visual_themes_file($filename);
			$ar_items[] = str_replace('xml/', '', $filename);
		}
		$ar_status['themes'] .= '<p>('.sizeof($ar_items).') '.implode(', ', $ar_items).'</p>';

		/* == Update database structure == */
		
		/**
		 * Return the length of the `users`.`password` column, or 0 if it is unknown.
		 *
		 * @return int
		 */
		$get_password_column_length = function ()
		{
			$query = $this->oDb->query(
				'SHOW COLUMNS FROM '.$this->oDb->_protect_identifiers( $this->oDb->dbprefix( 'users' ) ).' LIKE \'password\''
			);
			$ar_row = $query ? $query->row_array() : [];
			if ( isset( $ar_row['Type'] ) && preg_match( '/^(?:var)?char\((\d+)\)/i', $ar_row['Type'], $ar_match ) )
			{
				return (int) $ar_match[1];
			}
			return 0;
		};

		/* Widen the password column for password_hash() results.
		   Skipped when the column is already wide enough, so the step can be run again. */
		if ( $get_password_column_length() >= 255 )
		{
			$ar_status['passwords'] = '<div>'.$this->oTkit->_(20080).': '.$this->oTkit->_(20081).'</div>';
		}
		else
		{
			$ar_fields = [
					'password' => [
							'name' => 'password',
							'type' => 'varchar',
							'constraint' => 255,
							'null' => FALSE,
					] ];
			$this->oDb->forge->modify_column( 'users', $ar_fields );
			$ar_status['passwords'] = ( $get_password_column_length() >= 255 )
				? '<div>'.$this->oTkit->_(20013).': '.$this->oTkit->_(20080).'</div>'
				: '<div class="state-warning">'.$this->oTkit->_(20080).': '.$this->oTkit->_(20082).'</div>';
		}

		/* Update topics */

		/* Update dictionaries */

		/* Update settings */
		$ar_status['settings'] = '<div>'.$this->oTkit->_(20013).': '.$this->oTkit->_(20015).'</div>';

		$this->oDb->update('settings', ['settings_val' => $str_version_to], ['settings_key' => 'version'] );

		/* Go to next step */
		$this->oTpl->addVal( 'v:text_before', '<form accept-charset="utf-8" action="'.$this->g('file_index') .'" enctype="application/x-www-form-urlencoded" id="form-install" method="post">' );
		$this->oTpl->addVal( 'v:text_after', '<div class="center">'.
				'<input type="hidden" name="arg[target]" value="'.$this->gv['target'].'" />'.
				'<input type="hidden" name="arg[action]" value="'.$this->gv['action'].'" />'.
				'<input type="hidden" name="arg[step]" value="'.$this->get_next_step($this->gv['step']).'" />'.
				'<input type="hidden" name="arg[il]" value="'.$this->gv['il'].'" />'.
				' <a href="#" class="submitcancel" onclick="history.back(-1);return false">'.$this->oTkit->_(20007).'</a>'.
				' <a href="#" class="submitok" onclick="document.forms[0].submit();return false">'.$this->oTkit->_(10002).'</a>'.
				'</div></form>'
		);
	break;
	case 3:
		/* Heading */
		$this->oTpl->addVal( 'v:current_status', $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(20003, $str_version_from, $str_version_to) );
		$this->oHtml->append_html_title( $this->oTkit->_(10001).' '.$this->gv['step'] );

		/* Lock the installer */
		$ar_status[] = $this->oTkit->_(20018);
		$this->oFunc->file_put_contents($this->g('file_lock'), 'When this file is here, installation script is disabled.', 'w');

		/* Update complete */
		$ar_status[] = $this->oTkit->_(20016);
		
		/* Go to title page */
		include('../db_config.php');
		$ar_status[] = $this->oTkit->_(20073) . '<a href="#" onclick="window.open(\''.$sys['server_url'].'/\');return false;">'.$sys['server_url'].'/</a>';

		$ar_status[] = $this->oTkit->_(20068) . '<a href="#" onclick="window.open(\''.$sys['server_url'].'/gw_login.php\');return false;">'.$sys['server_url'].'/gw_login.php</a>';

	break;
}

/* */
if (!empty($ar_status))
{
	$this->oTpl->addVal( 'v:text_inside', '<ul class="select-action"><li>'.implode('</li><li>', $ar_status).'</li></ul>' );
}

/* */
$this->oTpl->tmp['d']['if:install'] = true;

