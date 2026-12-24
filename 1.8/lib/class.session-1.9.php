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
class gw_session_1_9
{
    /**
     * Maximum password length in bytes.
     * password_hash() with bcrypt uses only the first 72 bytes of a password.
     */
    public const PASSWORD_MAX_LENGTH = 72;
    public const PASSWORD_DISABLED = '!';
    public const GUEST_USER_ID = 1;
    private const USER_AGENT_MAX_LENGTH = 255;
    private const PRIMARY_ADMIN_USER_ID = 2;
    private const LOGIN_AS_TOKEN_TTL = 300;
    private const LOGIN_AS_SESSION_TTL = 30 * 60;
    // Password sign-in stores 1; only sign-in as another user stores 0 in an authenticated session.
    private const LOGIN_AS_SESSION_FLAG = 0;

    public $oDb;
    public $oL;
    public $sys;

    /* Field name */
    public $db_user_settings = 'user_settings';

    /* Guest User ID */
    public $id_guest       = self::GUEST_USER_ID;
    public $ar_permissions = [];
    /* User settings */
    public $is_changed = 0;
    public $is_closed  = 0;

    /* Kept for backward compatibility; Session ID is now built by random_bytes() */
    public $is_use_remote_ip = 0;
    public $is_use_remote_ua = 0;
    public $str_secret;

    public $ar_sess = [];
    public $ar_user = [];
    public $id_user;
    public $id_sess;
    public $sid;
    public $url_login;
    public $uri;
    /* Garbage collect probability in percent */
    public $gc_probability = 4;
    /* Session will be expired in `n` seconds (3600 = 1 hour) */
    public $int_timeout = 3600;
    public $time_changed;
    public $time_now_gmt_unix;
    /* Times used in META tag */
    public $time_refresh = 2;
    /* Messages */
    public $msg_1             = 'Session expired in case of inactivity.';
    public $msg_2             = 'Authorization required. Session does not exist.';
    public $msg_3             = 'You have logged out.';
    public $msg_4             = 'Authorization required. Session expired or does not exist.';
    public $msg_5             = 'Passed: %s minutes';
    public $msg_6             = 'Time to idle: %s minutes';
    public $db_table_users    = '';
    public $db_table_sessions = '';

    /** Fixed start time of a session opened by an administrator on behalf of another user. */
    private ?int $_login_as_started_at = null;

    /** @var bool|null Cached result of is_password_storage_ready() */
    private $_is_password_storage_ready = null;

    /** @var int Whether the session is marked as remember-me */
    public $is_remember = 0;

    /** @var string Remote client IP, populated from REMOTE_IP */
    public $remote_ip = '';

    /** @var string Remote client User-Agent, populated from REMOTE_UA */
    public $remote_ua = '';

    /** @var int Current request time, populated from $sys['time_now'] */
    public $time_now = 0;

    /** Keep printable ASCII, including quotes and slashes, within the session column limit. */
    public static function sanitize_user_agent(string $user_agent): string
    {
        $user_agent = preg_replace('/[^\x20-\x7E]/', '', $user_agent);

        return trim(substr($user_agent, 0, self::USER_AGENT_MAX_LENGTH));
    }

    /** Load session settings and capture request metadata. */
    public function load_settings()
	{
		$vars = array(
			'msg_1' => $this->oL->m('1342'),
			'msg_2' => $this->oL->m('1343'),
			'msg_3' => $this->oL->m('1344'),
			'msg_4' => $this->oL->m('1345'),
			'msg_5' => $this->oL->m('1346'),
			'msg_6' => $this->oL->m('1347'),
			'db_table_users' => $this->sys['tbl_prefix'].'users',
			'db_table_sessions' => $this->sys['tbl_prefix'].'sessions',
			'time_refresh' => 1,
			'url_login' => $this->sys['server_url'].'/'.$this->sys['file_login'],
			'uri' => $this->sys['uri'],
			'remote_ip' => REMOTE_IP,
			'remote_ua' => self::sanitize_user_agent(REMOTE_UA),
			'sid' => GW_SID,
			'time_now' => $this->sys['time_now'],
			'time_now_gmt_unix' => $this->sys['time_now_gmt_unix'],
			'int_timeout' => 3600 * 6,
		);
		foreach ($vars as $k => $v)
		{
			$this->$k = $v;
		}
	}
	/* Access map per action */
	/* See also users_admin.php */
	public function get_access_names()
	{
		return array(
			'is-email' => 0,
			'is-login' => 0,
			'is-password' => 0,
			'is-profile' => 0,
			'is-users' => 0,
			'is-topics-own' => 0,
			'is-topics' => 0,
			'is-dicts-own' => 0,
			'is-dicts' => 0,
			'is-terms-own' => 0,
			'is-terms' => 0,
			'is-terms-import' => 0,
			'is-terms-export' => 0,
			'is-cpages-own' => 0,
			'is-cpages' => 0,
			'is-tvs' => 0,
			'is-sys-settings' => 0,
			'is-sys-mnt' => 0
		);
	}
	
	/* */
	public function is_auth()
	{
		if (!$this->id_user || $this->id_user == $this->id_guest)
		{
			/* Authorization required */
			$this->error();
		}
	}
	/* */
	public function is_perm($access_name)
	{
		if (isset($this->ar_permissions[strtoupper($access_name)]) 
			&& $this->ar_permissions[strtoupper($access_name)])
		{
			return true;
		}
		else
		{
			/* Authorization required */
			$this->error();
		}
		/* Permission not found */
		return false;
	}
	/* */
	public function is($access_name)
	{
		if (isset($this->ar_permissions[strtoupper($access_name)]) 
			&& $this->ar_permissions[strtoupper($access_name)])
		{
			return true;
		}
		/* Permission not found */
		return false;
	}

	/**
	 * Check whether a value has the session cookie format: 64 lowercase hex characters.
	 *
	 * Older cookies use a different format and must not be accepted.
	 *
	 * @param mixed $id_sess
	 * @return bool
	 */
	public function is_valid_session_id($id_sess)
	{
		return is_string($id_sess) && preg_match('/\A[a-f0-9]{64}\z/', $id_sess) === 1;
	}

	/** Derive a non-bearer lookup key that fits the existing CHAR(32) column. */
	public function get_session_key(): ?string
	{
		return $this->is_valid_session_id($this->id_sess) ? substr(hash('sha256', $this->id_sess), 0, 32) : null;
	}

	/**
	 * Get the form token of the current session.
	 *
	 * Forms and action links in the administration interface send this token
	 * back, so the server accepts changes only from pages it has generated
	 * for this session. The token is derived from the Session ID and changes
	 * with every new login.
	 *
	 * @return string 64 lowercase hex characters, or an empty string without a session.
	 */
	public function get_csrf_token()
	{
		if (!$this->is_valid_session_id($this->id_sess))
		{
			return '';
		}
		return hash_hmac('sha256', 'gw-csrf', $this->id_sess);
	}

	/**
	 * Check a form token against the token of the current session.
	 *
	 * @param mixed $token Token from a request parameter.
	 * @return bool
	 */
	public function is_valid_csrf_token($token)
	{
		$token_expected = $this->get_csrf_token();
		return $token_expected !== '' && is_string($token) && hash_equals($token_expected, $token);
	}

    /** Issue a short-lived sign-in token for an eligible account, bound to this session. */
    public function get_login_as_token(array $user): string
    {
        $user_id = (int) $user['id_user'];
        if (!$this->_can_login_as($user_id)
            || (int) $user['is_active'] !== 1
            || in_array($user['password'], ['', self::PASSWORD_DISABLED], true)
        ) {
            return '';
        }

        $expires = $this->time_now + self::LOGIN_AS_TOKEN_TTL;
        return $expires . '.' . $this->_sign_login_as_token($user_id, $expires);
    }

    /** Authenticate the browser as the selected user for its next request. */
    public function login_by_token(int $user_id, mixed $token): bool
    {
        if (!$this->_can_login_as($user_id)
            || !is_string($token)
            || preg_match('/\A([0-9]{1,12})\.([a-f0-9]{64})\z/', $token, $parts) !== 1
            || (int) $parts[1] <= $this->time_now
            || !hash_equals($this->_sign_login_as_token($user_id, (int) $parts[1]), $parts[2])
            || headers_sent()
        ) {
            return false;
        }

        $new_id = $this->make_session_id();
        $users_table = gw_get_tbl_name('users');
        $disabled_password = gw_sql_escape(self::PASSWORD_DISABLED);
        $current_key = gw_sql_escape($this->get_session_key());
        // Rotate the current row atomically: a second submission no longer matches the old key.
        $sql = gw_sql_update(
            [
                'id_sess' => substr(hash('sha256', $new_id), 0, 32),
                'id_user' => $user_id,
                'date_changed' => $this->time_now_gmt_unix,
                'is_remember' => self::LOGIN_AS_SESSION_FLAG,
            ],
            gw_get_tbl_name('sessions'),
            "`id_sess` = '$current_key' AND `id_user` = " . self::PRIMARY_ADMIN_USER_ID
            . " AND EXISTS (SELECT 1 FROM `$users_table` WHERE `id_user` = $user_id"
            . " AND `is_active` = 1 AND `password` NOT IN ('', '$disabled_password'))",
            plain_columns: ['id_sess']
        );
        if (!$this->oDb->sqlExec($sql) || $this->oDb->affected_rows() !== 1) {
            return false;
        }

        return gw_setcookie(
            $this->sid . $this->sys['token'],
            $new_id,
            $this->time_now + self::LOGIN_AS_SESSION_TTL,
            $this->sys['server_dir']
        );
    }

    /** Only the primary administrator may switch to another non-system account. */
    private function _can_login_as(int $user_id): bool
    {
        return (int) $this->id_user === self::PRIMARY_ADMIN_USER_ID
            && $user_id > self::PRIMARY_ADMIN_USER_ID
            && (int) $this->ar_user['is_active'] === 1
            && $this->is('is-users')
            && $this->is_valid_session_id($this->id_sess);
    }

    /** Keep sign-in tokens separate from CSRF tokens, even for the same session. */
    private function _sign_login_as_token(int $user_id, int $expires): string
    {
        return hash_hmac('sha256', "gw-login-as:$user_id:$expires", $this->id_sess);
    }

	/**
	 * Start the session: load an existing one by its ID or start a guest session.
	 *
	 * A malformed Session ID is treated as a missing one: the cookie is removed
	 * and a guest session is started.
	 *
	 * @param mixed $id_sess Session ID from the session cookie.
	 * @return void
	 */
	public function sess_init($id_sess = 0)
	{
		if ($id_sess && !$this->is_valid_session_id($id_sess))
		{
			/* Malformed Session ID, remove cookie */
			gw_setcookie( $this->sid.$this->sys['token'], '', $this->time_now - 2, $this->sys['server_dir'] );
			$id_sess = 0;
		}
		if ($id_sess)
		{
			/* Search Session ID in database. Load user settings also */
			$this->id_sess = $id_sess;
			$sql = 'SELECT s.*, u.*, CAST(u.user_settings AS BINARY) AS user_settings, '
				. 'CAST(u.user_perm AS BINARY) AS user_perm, HEX(s.ua) AS ua_hex ';
			$sql .= 'FROM `'.$this->db_table_sessions.'` AS s, `'.$this->db_table_users.'` AS u ';
			$sql .= 'WHERE u.id_user = s.id_user AND s.id_sess = "'.$this->get_session_key().'" ';
			$sql .= 'LIMIT 1';
			$arSql = $this->oDb->sqlExec($sql);
			$arSql = isset($arSql[0]) ? $arSql[0] : [];
			if (empty($arSql) || strtolower($arSql['ua_hex']) !== bin2hex($this->remote_ua))
			{
				/* Unknown session or different User-Agent */
				/* Remove cookie */
				gw_setcookie( $this->sid.$this->sys['token'], $this->id_sess, $this->time_now - 2, $this->sys['server_dir'] );
				/* Start Guest session then */
				$this->sess_insert($this->id_guest);
			}
			else
			{
				if ((int) $arSql['is_remember'] === self::LOGIN_AS_SESSION_FLAG) {
					$this->_login_as_started_at = (int) $arSql['date_changed'];
					$elapsed = $this->time_now_gmt_unix - $this->_login_as_started_at;
					if ($elapsed < 0 || $elapsed >= self::LOGIN_AS_SESSION_TTL) {
						$this->error();
					}
				}
				/* Session expired in case of inactivity */
				if ($this->_login_as_started_at === null && ($this->time_now_gmt_unix - $arSql['date_changed']) > $this->int_timeout)
				{
					$this->time_changed = $arSql['date_changed'];
					$this->error(1);
				}
				$this->id_user = $arSql['id_user'];
				$this->ar_sess['date_changed'] = $arSql['date_changed'];
				$this->ar_sess['ip'] = $this->remote_ip;
				unset($arSql['id_sess'], $arSql['date_changed'], $arSql['ip'], $arSql['ua_hex']);
				$arSql[$this->db_user_settings] = gw_user_settings_decode($arSql[$this->db_user_settings]);
				$this->ar_user =& $arSql;
				/* Load user permissions */
				$this->user_start($this->id_user);
			}
		}
		else
		{
			/* Start Guest session */
			$this->sess_insert($this->id_guest);
		}
	}
	/** Start a guest session or persist a new authenticated session. */
	public function sess_insert($id_user)
	{
		if ($id_user == $this->id_guest)
		{
			/* Do not start real session, use virtual session instead */
			$this->id_sess = 0;
			$this->ar_sess['ip'] = $this->remote_ip;
			$this->ar_sess['date_changed'] = $this->time_now_gmt_unix;
			/* Load Guest user settings */
			$this->user_start($id_user);
		}
		else
		{
			/* On login */
			$this->id_sess = $this->make_session_id();
			$ar['id_sess'] = $this->get_session_key();
			$ar['ip'] = sprintf( "%u", ip2long($this->remote_ip) );
			$ar['id_user'] = $id_user;
			$ar['is_remember'] = $this->is_remember;
			$ar['date_changed'] = $this->time_now_gmt_unix;
			/* Pass encoded bytes as a SQL literal, not the header itself. */
			$ar['ua'] = $this->remote_ua === '' ? '' : '0x'.bin2hex($this->remote_ua);
			$sql = gw_sql_insert($ar, $this->db_table_sessions, 1);
			if (!$this->oDb->sqlExec($sql))
			{
				$this->error(2);
			}
		}
	}
	/**
	 * Construct a unique Session ID.
	 *
	 * Uses a CSPRNG. Only the derived lookup key is persisted.
	 *
	 * @return string
	 */
	public function make_session_id()
	{
		return bin2hex(random_bytes(32));
	}

	/**
	 * Check whether the `users`.`password` column can store password_hash() results.
	 *
	 * Old installations have a char(32) column which only fits MD5 hashes.
	 * The installer widens the column when it updates an installation of 1.8.12 or earlier.
	 * The result is cached for the request.
	 *
	 * @return bool
	 */
	public function is_password_storage_ready()
	{
		if ($this->_is_password_storage_ready === null)
		{
			$this->_is_password_storage_ready = false;
			$arSql = $this->oDb->sqlExec('SHOW COLUMNS FROM `'.$this->db_table_users.'` LIKE \'password\'');
			if (isset($arSql[0]['Type']) && preg_match('/^(?:var)?char\((\d+)\)/i', $arSql[0]['Type'], $ar_match))
			{
				$this->_is_password_storage_ready = ((int)$ar_match[1] >= 255);
			}
		}
		return $this->_is_password_storage_ready;
	}

	/**
	 * Create a password hash for the `users`.`password` column.
	 *
	 * Falls back to a legacy MD5 hash until the column is widened,
	 * because a longer hash would be truncated by a char(32) column.
	 *
	 * @param string $password Plain text password.
	 * @return string
	 */
	public function user_password_hash($password)
	{
		if (!$this->is_password_storage_ready())
		{
			return md5((string)$password);
		}
		return password_hash((string)$password, PASSWORD_DEFAULT);
	}

	/**
	 * Check a plain text password against a stored hash.
	 *
	 * Legacy MD5 hashes were created from the password escaped in different ways:
	 * as is (user editor, installer, password reset), with the current
	 * gw_text_sql() (log in form since 1.8.13), and with the gw_text_sql()
	 * of 1.8.12 and earlier. All variants are accepted.
	 *
	 * @param string $password Plain text password.
	 * @param string $hash Stored hash.
	 * @return bool
	 */
	public function user_password_verify($password, $hash)
	{
		$password = (string)$password;
		$hash = (string)$hash;
		if ($password === '' || $hash === '' || $hash === self::PASSWORD_DISABLED)
		{
			return false;
		}
		if (!$this->_is_legacy_password_hash($hash))
		{
			return password_verify($password, $hash);
		}
		$hash = strtolower($hash);
		$ar_variants = [
			$password,
			gw_text_sql($password),
			str_replace(['_', '%'], ['\\_', '\\%'], addslashes($password)),
		];
		foreach (array_unique($ar_variants) as $str_variant)
		{
			if (hash_equals($hash, md5($str_variant)))
			{
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether a stored hash should be replaced with a new one.
	 *
	 * Legacy MD5 hashes are upgraded only when the column can store
	 * password_hash() results.
	 *
	 * @param string $hash Stored hash.
	 * @return bool
	 */
	public function user_password_needs_rehash($hash)
	{
		if (!$this->is_password_storage_ready())
		{
			return false;
		}
		if ($this->_is_legacy_password_hash($hash))
		{
			return true;
		}
		return password_needs_rehash((string)$hash, PASSWORD_DEFAULT);
	}

	/**
	 * Check whether a stored hash is a legacy MD5 hash.
	 *
	 * @param string $hash
	 * @return bool
	 */
	private function _is_legacy_password_hash($hash)
	{
		return preg_match('/^[a-f0-9]{32}$/Di', (string)$hash) === 1;
	}
	/** Normalize a session URL without appending credentials. */
	public function url($url)
	{
		$url = preg_replace("/".$this->sid."=[0-9A-Za-z]/", "", $url);
		return preg_replace("/[&?]+$/", "", $url);
	}
	
    /** Elapsed time since the browser signed in, without changing the account's last sign-in. */
    public function get_online_seconds(): int
    {
        $started_at = $this->_login_as_started_at ?? (int) $this->user_get('date_login');
        return $started_at > 0 ? max(0, $this->time_now_gmt_unix - $started_at) : 0;
    }

	/** Persist settings and refresh only ordinary sessions. */
	public function sess_close()
	{
		if ($this->is_closed) { return; }
		$this->is_closed = 1;
		$this->user_close();
		if ($this->_login_as_started_at !== null) {
			// The row's date_changed remains the start time, not the last activity.
			return;
		}
		$this->ar_sess['date_changed'] = $this->time_now_gmt_unix;
		/* Continue cookie */
		@gw_setcookie( $this->sid.$this->sys['token'], $this->id_sess, $this->time_now + ($this->int_timeout * 2), $this->sys['server_dir'] );
		/* User ID could not be changed during session! */
		$session_key = $this->get_session_key();
		if ($session_key !== null)
		{
			$this->ar_sess['ip'] = sprintf( "%u", ip2long($this->ar_sess['ip']) );
			$sql = gw_sql_update($this->ar_sess, $this->db_table_sessions, '`id_sess` = "'.$session_key.'"');
			$this->oDb->sqlExec($sql);
		}
	}
	/* */
	public function user_start($id_user)
	{
		$this->id_user = $id_user;
		/* No session or guest user */
		if (empty($this->ar_user))
		{
			$this->user_load_values($this->id_user, 'merge');
		}
		/* $this->ar_user should exist now */
		$this->user_register_permissions($this->ar_user['user_perm'] ?? '');
#prn_r( $this->ar_sess, 'ar_sess' );
#prn_r( $this->ar_user, 'ar_user'  );
#prn_r( $this->id_user, 'id_user'  );
	}
	/* */
	public function user_load_values($id_user, $mode = 'single')
	{
		$sql = 'SELECT u.*, CAST(u.user_settings AS BINARY) AS user_settings, CAST(u.user_perm AS BINARY) AS user_perm ';
		$sql .= 'FROM `'.$this->db_table_users.'` AS u ';
		$sql .= 'WHERE u.id_user = "'.gw_text_sql($id_user).'" ';
		$sql .= 'LIMIT 1';
		$arSql = $this->oDb->sqlExec( $sql );
		$arSql = isset($arSql[0]) ? $arSql[0] : [];
		/* No valid user found */
		if (empty($arSql) && $mode == 'merge')
		{
			/* No settings found. Protect againsts endless loop `!= 1`*/
			if ($id_user != $this->id_guest)
			{
				$this->user_load_values($this->id_guest, 'merge');
			}
		}
		else if (!empty($arSql))
		{
			if ($mode == 'merge')
			{
				/* Merge received settings into the class */
				$this->id_user = $arSql['id_user'];
				$this->ar_sess['date_changed'] = $this->time_now_gmt_unix;
				$this->ar_sess['ip'] = $this->remote_ip;
				unset($arSql['id_sess'], $arSql['date_changed'], $arSql['ip']);
				$arSql[$this->db_user_settings] = gw_user_settings_decode($arSql[$this->db_user_settings]);
				$this->ar_user =& $arSql;
			}
			else
			{
				/* Return only an array with settings */
				$arSql[$this->db_user_settings] = gw_user_settings_decode($arSql[$this->db_user_settings]);
				return $arSql;
			}
		}
	}
	/** Load JSON permissions over the default map that denies access. */
	public function user_register_permissions($sp)
	{
		$this->ar_permissions = array_replace(
			array_change_key_case($this->get_access_names(), CASE_UPPER),
			gw_user_permissions_decode($sp)
		);
	}
	/**
	 * Adds a variable to secondary user settings.
	 */
	public function user_set($varname, $value = '')
	{
		$this->is_changed = 1;
		$this->ar_user[$this->db_user_settings][$varname] = $value;
	}
	/**
	 * Adds a variable to primary user settings.
	 */
	public function user_set_val($varname, $value = '')
	{
		$this->is_changed = 1;
		$this->ar_user[$varname] = $value;
	}
	/**
	 * Gets user settings.
	 */
	public function user_get($varname = '')
	{
		if ($varname == '')
		{
			return $this->ar_user;
		}
		else
		{
			if (empty($this->ar_user) || is_string($this->ar_user)){ return; }
			foreach ($this->ar_user as $k => $v)
			{
				if ($k == $varname)
				{
					return $v;
				}
			}
			foreach ($this->ar_user['user_settings'] as $k => $v)
			{
				if ($k == $varname)
				{
					return $v;
				}
			}
		}
		return false;
	}
	/**
	 * Removes a variable from user settings.
	 */
	public function user_unset($varname = '')
	{
		$this->is_changed = 1;
		if ($varname == '')
		{
			/* no variable defined, clean all custom variables */
			$this->ar_user['user_settings'] = [];
		}
		else
		{
			/* remove a defined variable only */
			foreach ($this->ar_user['user_settings'] as $k => $v)
			{
				if ($k == $varname)
				{
					unset($this->ar_user['user_settings'][$varname]);
				}
			}
		}
		return true;
	}
	/* Close user session. Save user settings if needed */
	public function user_close()
	{
		if ($this->is_changed)
		{
			$this->_user_update();
		}
	}
	/** Persist session settings without overwriting access controls changed by an administrator. */
	public function _user_update()
	{
		$this->ar_user['user_settings'] = gw_user_settings_encode($this->ar_user['user_settings']);
		unset(
			$this->ar_user['is_remember'],
			$this->ar_user['ua'],
			$this->ar_user['user_perm'],
			$this->ar_user['is_active'],
			$this->ar_user['is_multiple']
		);
		$sql = gw_sql_update($this->ar_user, $this->db_table_users, '`id_user` = "'.$this->id_user.'"', plain_columns: ['user_settings']);
		$this->oDb->sqlExec($sql);
		$this->ar_user = [];
	}
	
	/**
	 * Remove session.
	 */
	public function logout()
	{
		$sql = 'DELETE ';
		$sql .= 'FROM `'.$this->db_table_sessions.'` ';
		$sql .= 'WHERE `id_sess` = "'.$this->get_session_key().'" ';
		$sql .= 'LIMIT 1';
		$this->oDb->sqlExec($sql);
		/* "You have logged out" */
		$this->error(3); 
	}

	/* */
	public function user_get_time_seconds()
	{
		$t = ($this->user_get('gmt_offset') * 3600);
		if ($this->user_get('is_dst'))
		{
			$t += 3600;
		}
		return $t;
	}
	public function user_get_time()
	{
		$t = $this->sys['time_now_gmt_unix'] + ($this->user_get('gmt_offset') * 3600);
		if ($this->user_get('is_dst'))
		{
			$t += 3600;
		}
		return $t;
	}
	/* */
	public function auth_info($id_user = '', $username = '', $email = '', $password = '')
	{
		$sql = '';
		if ($id_user)
		{
			/* Select by id_user */
			$sql = sprintf('SELECT `id_user` FROM `%s` WHERE `id_user` = "%s"',
							$this->db_table_users, gw_text_sql($id_user)
					);
		}
		elseif ($username)
		{
			/* Select by login */
			$sql = sprintf('SELECT `id_user` FROM `%s` WHERE login = "%s"',
							$this->db_table_users, gw_text_sql($username)
					);
		}
		elseif ($email)
		{
			/* Select by email */
			$sql = sprintf('SELECT `id_user` FROM `%s` WHERE `user_email` = "%s"',
							$this->db_table_users, gw_text_sql($email)
					);
		}
		elseif ($password)
		{
			/* Select by password */
			$sql = sprintf('SELECT `id_user` FROM `%s` WHERE `password` = "%s"',
							$this->db_table_users, gw_text_sql($password)
					);
		}
		if ($sql != '')
		{
			return $this->oDb->sqlExec($sql);
		}
		return [];
	}

	/* Error handing */
	public function error($error_code = 0)
	{
		
		/* Remove cookies on eny error */
		gw_setcookie( $this->sid.$this->sys['token'], $this->id_sess, $this->time_now - 2, $this->sys['server_dir'] );
		gw_setcookie( $this->sid.'r'.$this->sys['token'], 1, $this->time_now - 2, $this->sys['server_dir'] );
		$msg = '';
		switch ($error_code)
		{
			case 1:
				/* Session expired */
				$msg = $this->msg_1;
				$msg .= '<br />';
				$msg .= sprintf( $this->msg_5, '<strong>'.intval(($this->time_now_gmt_unix - $this->time_changed) / 60).'</strong>.' );
				$msg .= ' ';
				$msg .= sprintf( $this->msg_6, '<strong>'.intval($this->int_timeout / 60).'</strong>.' );
				$this->uri = base64_encode(isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '');
			break;
			case 2:
				$msg = $this->msg_2;
				$this->id_sess = '';
			break;
			case 3:
				/* Logged out */
				$msg = $this->msg_3;
				$this->id_sess = '';
			break;
			default:
				/* Authorization required. Session expired or does not exist. */
				$msg = $this->msg_4;
				$this->id_sess = '';
				$this->uri = base64_encode(isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '');
			break;
		}
		/* Display HTML */
		$url = $this->url( $this->url_login. ($this->uri ? '?uri='.$this->uri : '') );
		@header('Content-Type: text/html; charset=utf-8');
		print '<html><head>';
		print '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />';
		print '<meta http-equiv="Refresh" content="'.$this->time_refresh.';url='.$url.'" />';
		print '</head><body>';
		print '<div><div style="font: 100% sans-serif; margin: 1em">';
		print $msg;
		print '<p><a href="'.$url.'">'.$this->oL->m('2_continue').'</a></p>';
		print '</div></div>';
		print '</body></html>';
		$this->user_close();
		exit;
	}
	
}
$sys['class_session'] = 'gw_session_1_9';
