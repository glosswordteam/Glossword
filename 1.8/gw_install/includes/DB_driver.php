<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/**
 * CodeIgniter
 *
 * An open source application development framework for PHP 4.3.2 or newer
 *
 * @package        CodeIgniter
 * @author        ExpressionEngine Dev Team
 * @copyright    Copyright (c) 2006, EllisLab, Inc.
 * @license        http://codeigniter.com/user_guide/license.html
 * @link        http://codeigniter.com
 * @since        Version 1.0
 * @filesource
 */
/**
 * @author        Dmitry N. Shilnikov
 * @changes        Better debugging mode, query()
 * @changes        Possibility to skip queries when in debug mode
 * @changes        renamed common `log_message` into uncommon `ci_log_message`.
 * @changes        CI_DB_driver(), function names
 * @changes        load_rdriver(), path names
 * @changes        display_error()
 */
// ------------------------------------------------------------------------

/**
 * Database Driver Class
 *
 * This is the platform-independent base DB implementation class.
 * This class will not be called directly. Rather, the adapter
 * class for the specific database will extend and instantiate it.
 *
 * @package        CodeIgniter
 * @subpackage    Drivers
 * @category    Database
 * @author        ExpressionEngine Dev Team
 * @link        http://codeigniter.com/user_guide/database/
 */
class CI_DB_driver
{

    public $username;
    public $password;
    public $hostname;
    public $database;
    public $dbdriver      = 'mysqli';
    public $dbprefix      = '';
    public $char_set      = 'utf8';
    public $dbcollat      = 'utf8_general_ci';
    public $autoinit      = true; // Whether to automatically initialize the DB
    public $swap_pre      = '';
    public $port          = 3306;
    public $pconnect      = false;
    public $conn_id       = false;
    public $result_id     = false;
    public $db_debug      = false;
    public $db_debug_q    = false; /* Do not run queries */
    public $benchmark     = 0;
    public $query_count   = 0;
    public $bind_marker   = '?';
    public $save_queries  = true;
    public $queries       = [];
    public $query_times   = [];
    public $data_cache    = [];
    public $trans_enabled = true;
    public $trans_strict  = true;
    public $_trans_depth  = 0;
    public $_trans_status = true; // Used with transactions to determine if a rollback should occur
    public $cache_on      = false;
    public $cachedir      = '';
    public $cache_autodel = false;
    public $CACHE; // The cache class object
    public $active_r = true;
    public $forge;


    // These are use with Oracle
    public $stmt_id;
    public $curs_id;
    public $limit_used;


    /**
     * Constructor.  Accepts one parameter containing the database
     * connection settings.
     *
     * @param array
     */
    public function __construct($params)
    {
        if (is_array($params)) {
            foreach ($params as $key => $val) {
                $this->$key = $val;
            }
        }

        ci_log_message('debug', 'Database Driver Class Initialized');
    }

    // --------------------------------------------------------------------

    /**
     * Initialize Database Settings
     *
     * @access    private Called by the constructor
     * @param mixed
     * @return    void
     */
    public function initialize($create_db = false)
    {
        // If an existing DB connection resource is supplied
        // there is no need to connect and select the database
        if (is_object($this->conn_id)) {
            return true;
        }

        // Connect to the database
        $this->conn_id = ($this->pconnect == false) ? $this->db_connect() : $this->db_pconnect();

        // No connection?  Throw an error
        if (!$this->conn_id) {
            ci_log_message('error', 'Unable to connect to the database');

            if ($this->db_debug) {
                $this->display_error('db_unable_to_connect');
            }
            return false;
        }

        // Select the database
        if ($this->database != '') {
            if (!$this->db_select()) {
                // Should we attempt to create the database?
                if ($create_db == true) {
                    // Load the DB utility class
                    $CI = get_instance();
                    $CI->load->dbutil();

                    // Create the DB
                    if (!$CI->dbutil->create_database($this->database)) {
                        ci_log_message('error', 'Unable to create database: ' . $this->database);

                        if ($this->db_debug) {
                            $this->display_error('db_unable_to_create', $this->database);
                        }
                        return false;
                    } else {
                        // In the event the DB was created we need to select it
                        if ($this->db_select()) {
                            if (!$this->db_set_charset($this->char_set, $this->dbcollat)) {
                                ci_log_message('error', 'Unable to set database connection charset: ' . $this->char_set);

                                if ($this->db_debug) {
                                    $this->display_error('db_unable_to_set_charset', $this->char_set);
                                }

                                return false;
                            }

                            return true;
                        }
                    }
                }

                ci_log_message('error', 'Unable to select database: ' . $this->database);

                if ($this->db_debug) {
                    $this->display_error('db_unable_to_select', $this->database);
                }
                return false;
            }

             if (!$this->db_set_charset($this->char_set, $this->dbcollat)) {
                ci_log_message('error', 'Unable to set database connection charset: ' . $this->char_set);

                if ($this->db_debug) {
                    $this->display_error('db_unable_to_set_charset', $this->char_set);
                }

                return false;
            }
        }

        return true;
    }

    // --------------------------------------------------------------------

    /**
     * The name of the platform in use (mysql, mssql, etc...)
     *
     * @access    public
     * @return    string
     */
    public function platform()
    {
        return $this->dbdriver;
    }

    // --------------------------------------------------------------------

    /**
     * Database Version Number.  Returns a string containing the
     * version of the database being used
     *
     * @access    public
     * @return    string
     */
    public function version()
    {
        if (false === ($sql = $this->_version())) {
            if ($this->db_debug) {
                return $this->display_error('db_unsupported_function');
            }
            return false;
        }

        if ($this->dbdriver == 'oci8') {
            return $sql;
        }

        $query = $this->query($sql);
        return $query->row('ver');
    }

    // --------------------------------------------------------------------

    /**
     * Execute the query
     *
     * Accepts an SQL string as input and returns a result object upon
     * successful execution of a "read" type query.  Returns boolean TRUE
     * upon successful execution of a "write" type query. Returns boolean
     * FALSE upon failure, and if the $db_debug variable is set to TRUE
     * will raise an error.
     *
     * @access    public
     * @param string    An SQL query string
     * @param array    An array of binding data
     * @return    mixed
     */
    public function query($sql, $binds = false, $return_object = true)
    {
        if ($sql == '') {
            if ($this->db_debug) {
                ci_log_message('error', 'Invalid query: ' . $sql);
                return $this->display_error('db_invalid_query');
            }
            return false;
        }

        // Verify table prefix and replace if necessary
        if (($this->dbprefix != '' and $this->swap_pre != '') and ($this->dbprefix != $this->swap_pre)) {
            $sql = preg_replace("/(\W)" . $this->swap_pre . "(\S+?)/", "\\1" . $this->dbprefix . "\\2", $sql);
        }

        // Is query caching enabled?  If the query is a "read type"
        // we will load the caching class and return the previously
        // cached query if it exists
        if ($this->cache_on == true and stristr($sql, 'SELECT')) {
            if ($this->_cache_init()) {
                $this->load_rdriver();
                if (false !== ($cache = $this->CACHE->read($sql))) {
                    return $cache;
                }
            }
        }

        // Compile binds if needed
        if ($binds !== false) {
            $sql = $this->compile_binds($sql, $binds);
        }

        // Do not run queries in debug mode
        if ($this->db_debug_q) {
            $this->queries[] = '<b>-.-----</b> db_debug_q=on ' . htmlspecialchars(substr($sql, 0, 2048)) . '... <i>' . strlen($sql) . ' bytes</i>';
            return;
        }

        // Start the Query Timer
        $time_start = list($sm, $ss) = explode(' ', microtime());

        // Run the Query
        if (false === ($this->result_id = $this->simple_query($sql))) {
            // This will trigger a rollback if transactions are being used
            $this->_trans_status = false;

            if ($this->db_debug) {
                // grab the error number and message now, as we might run some
                // additional queries before displaying the error
                $error_no = $this->_error_number();
                $error_msg = $this->_error_message();

                // We call this function in order to roll-back queries
                // if transactions are enabled.  If we don't call this here
                // the error message will trigger an exit, causing the
                // transactions to remain in limbo.
                $this->trans_complete();

                // Log and display errors
                ci_log_message('error', 'Query error: ' . $this->_error_message());
                return $this->display_error(
                    [
                        'Error Number: ' . $error_no,
                        $error_msg,
                        $sql,
                    ]
                );
            }

            return false;
        }

        // Stop and aggregate the query time results
        $time_end = list($em, $es) = explode(' ', microtime());
        $this->benchmark += ($em + $es) - ($sm + $ss);
        /* Save the query for debugging */
        /* 26 june 2008: Limit the number of queries for debugging */
        if ($this->db_debug && $this->query_count < 100) {
            $this->queries[] = '<b>' . sprintf("%1.5f ", (($em + $es) - ($sm + $ss))) . '</b>' . htmlspecialchars(substr($sql, 0, 2048)) . "...\n\n<i style=\"color:#888\" dir=\"ltr\"><b>" . strlen($sql) . '</b> bytes</i>';
        }

        // Increment the query counter
        $this->query_count++;

        // Was the query a "write" type?
        // If so we'll simply return true
        if ($this->is_write_type($sql) === true) {
            // If caching is enabled we'll auto-cleanup any
            // existing files related to this particular URI
            if ($this->cache_on == true and $this->cache_autodel == true and $this->_cache_init()) {
                $this->CACHE->delete();
            }

            return true;
        }

        // Return TRUE if we don't need to create a result object
        // Currently only the Oracle driver uses this when stored
        // procedures are used
        if ($return_object !== true) {
            return true;
        }

        // Load and instantiate the result driver

        $driver = $this->load_rdriver();
        $RES = new $driver();
        $RES->conn_id = $this->conn_id;
        $RES->result_id = $this->result_id;
        $RES->num_rows = $RES->num_rows();

        if ($this->dbdriver == 'oci8') {
            $RES->stmt_id = $this->stmt_id;
            $RES->curs_id = null;
            $RES->limit_used = $this->limit_used;
        }

        // Is query caching enabled?  If so, we'll serialize the
        // result object and save it to a cache file.
        if ($this->cache_on == true and $this->_cache_init()) {
            // We'll create a new instance of the result object
            // only without the platform specific driver since
            // we can't use it with cached data (the query result
            // resource ID won't be any good once we've cached the
            // result object, so we'll have to compile the data
            // and save it)
            $CR = new CI_DB_result();
            $CR->num_rows = $RES->num_rows();
            $CR->result_object = $RES->result_object();
            $CR->result_array = $RES->result_array();

            // Reset these since cached objects can not utilize resource IDs.
            $CR->conn_id = null;
            $CR->result_id = null;

            $this->CACHE->write($sql, $CR);
        }

        return $RES;
    }

    // --------------------------------------------------------------------

    /**
     * Load the result drivers
     *
     * @access    public
     * @return    string    the name of the result class
     */
    public function load_rdriver()
    {
        $driver = 'CI_DB_' . $this->dbdriver . '_result';

        if (!class_exists($driver)) {
            global $o;
            include_once($o->g('path_db') . '/DB_result.php');
            include_once($o->g('path_db') . '/' . $this->dbdriver . '/' . $this->dbdriver . '_result' . EXT);
#			include_once(BASEPATH.'database/DB_result'.EXT);
#			include_once(BASEPATH.'database/drivers/'.$this->dbdriver.'/'.$this->dbdriver.'_result'.EXT);
        }

        return $driver;
    }

    // --------------------------------------------------------------------

    /**
     * Simple Query
     * This is a simplified version of the query() function.  Internally
     * we only use it when running transaction commands since they do
     * not require all the features of the main query() function.
     *
     * @access    public
     * @param string    the sql query
     * @return    mixed
     */
    public function simple_query($sql)
    {
        if (!$this->conn_id) {
            $this->initialize();
        }

        return $this->_execute($sql);
    }

    // --------------------------------------------------------------------

    /**
     * Disable Transactions
     * This permits transactions to be disabled at run-time.
     *
     * @access    public
     * @return    void
     */
    public function trans_off()
    {
        $this->trans_enabled = false;
    }

    // --------------------------------------------------------------------

    /**
     * Enable/disable Transaction Strict Mode
     * When strict mode is enabled, if you are running multiple groups of
     * transactions, if one group fails all groups will be rolled back.
     * If strict mode is disabled, each group is treated autonomously, meaning
     * a failure of one group will not affect any others
     *
     * @access    public
     * @return    void
     */
    public function trans_strict($mode = true)
    {
        $this->trans_strict = is_bool($mode) ? $mode : true;
    }

    // --------------------------------------------------------------------

    /**
     * Start Transaction
     *
     * @access    public
     * @return    void
     */
    public function trans_start($test_mode = false)
    {
        if (!$this->trans_enabled) {
            return false;
        }

        // When transactions are nested we only begin/commit/rollback the outermost ones
        if ($this->_trans_depth > 0) {
            $this->_trans_depth += 1;
            return;
        }

        $this->trans_begin($test_mode);
    }

    // --------------------------------------------------------------------

    /**
     * Complete Transaction
     *
     * @access    public
     * @return    bool
     */
    public function trans_complete()
    {
        if (!$this->trans_enabled) {
            return false;
        }

        // When transactions are nested we only begin/commit/rollback the outermost ones
        if ($this->_trans_depth > 1) {
            $this->_trans_depth -= 1;
            return true;
        }

        // The query() function will set this flag to FALSE in the event that a query failed
        if ($this->_trans_status === false) {
            $this->trans_rollback();

            // If we are NOT running in strict mode, we will reset
            // the _trans_status flag so that subsequent groups of transactions
            // will be permitted.
            if ($this->trans_strict === false) {
                $this->_trans_status = true;
            }

            ci_log_message('debug', 'DB Transaction Failure');
            return false;
        }

        $this->trans_commit();
        return true;
    }

    // --------------------------------------------------------------------

    /**
     * Lets you retrieve the transaction flag to determine if it has failed
     *
     * @access    public
     * @return    bool
     */
    public function trans_status()
    {
        return $this->_trans_status;
    }

    // --------------------------------------------------------------------

    /**
     * Compile Bindings
     *
     * @access    public
     * @param string    the sql statement
     * @param array    an array of bind data
     * @return    string
     */
    public function compile_binds($sql, $binds)
    {
        if (strpos($sql, $this->bind_marker) === false) {
            return $sql;
        }

        if (!is_array($binds)) {
            $binds = [$binds];
        }

        // Get the sql segments around the bind markers
        $segments = explode($this->bind_marker, $sql);

        // The count of bind should be 1 less then the count of segments
        // If there are more bind arguments trim it down
        if (count($binds) >= count($segments)) {
            $binds = array_slice($binds, 0, count($segments) - 1);
        }

        // Construct the binded query
        $result = $segments[0];
        $i = 0;
        foreach ($binds as $bind) {
            $result .= $this->escape($bind);
            $result .= $segments[++$i];
        }

        return $result;
    }

    // --------------------------------------------------------------------

    /**
     * Determines if a query is a "write" type.
     *
     * @access    public
     * @param string    An SQL query string
     * @return    boolean
     */
    public function is_write_type($sql)
    {
        if (!preg_match('/^\s*"?(SET|INSERT|UPDATE|DELETE|REPLACE|CREATE|DROP|LOAD DATA|COPY|ALTER|GRANT|REVOKE|LOCK|UNLOCK|TRUNCATE|RENAME)\s+/i', $sql)) {
            return false;
        }
        return true;
    }

    // --------------------------------------------------------------------

    /**
     * Calculate the aggregate query elapsed time
     *
     * @access    public
     * @param integer    The number of decimal places
     * @return    integer
     */
    public function elapsed_time($decimals = 6)
    {
        return number_format($this->benchmark, $decimals);
    }

    // --------------------------------------------------------------------

    /**
     * Returns the total number of queries
     *
     * @access    public
     * @return    integer
     */
    public function total_queries()
    {
        return $this->query_count;
    }

    // --------------------------------------------------------------------

    /**
     * Returns the last query that was executed
     *
     * @access    public
     * @return    void
     */
    public function last_query()
    {
        return end($this->queries);
    }

    // --------------------------------------------------------------------

    /**
     * Protect Identifiers
     *
     * This function adds backticks if appropriate based on db type
     *
     * @access    private
     * @param mixed    the item to escape
     * @param boolean    only affect the first word
     * @return    mixed    the item with backticks
     */
    public function protect_identifiers($item, $first_word_only = false)
    {
        return $this->_protect_identifiers($item, $first_word_only);
    }

    // --------------------------------------------------------------------

    /**
     * "Smart" Escape String
     *
     * Escapes data based on type
     * Sets boolean and null types
     *
     * @access    public
     * @param string
     * @return    integer
     */
    public function escape($str)
    {
        switch (gettype($str)) {
            case 'string'    :
                $str = "'" . $this->escape_str($str) . "'";
                break;
            case 'boolean'    :
                $str = ($str === false) ? 0 : 1;
                break;
            default            :
                $str = ($str === null) ? 'NULL' : $str;
                break;
        }

        return $str;
    }

    // --------------------------------------------------------------------

    /**
     * Primary
     *
     * Retrieves the primary key.  It assumes that the row in the first
     * position is the primary key
     *
     * @access    public
     * @param string    the table name
     * @return    string
     */
    public function primary($table = '')
    {
        $fields = $this->list_fields($table);

        if (!is_array($fields)) {
            return false;
        }

        return current($fields);
    }

    // --------------------------------------------------------------------

    /**
     * Returns an array of table names
     *
     * @access    public
     * @return    array
     */
    public function list_tables($constrain_by_prefix = false)
    {
        // Is there a cached result?
        if (isset($this->data_cache['table_names'])) {
            return $this->data_cache['table_names'];
        }

        if (false === ($sql = $this->_list_tables($constrain_by_prefix))) {
            if ($this->db_debug) {
                return $this->display_error('db_unsupported_function');
            }
            return false;
        }

        $retval = [];
        $query = $this->query($sql);

        if (!$query) {
            return false;
        }

        if ($query->num_rows() > 0) {
            foreach ($query->result_array() as $row) {
                if (isset($row['TABLE_NAME'])) {
                    $retval[] = $row['TABLE_NAME'];
                } else {
                    $retval[] = array_shift($row);
                }
            }
        }

        $this->data_cache['table_names'] = $retval;
        return $this->data_cache['table_names'];
    }

    // --------------------------------------------------------------------

    /**
     * Determine if a particular table exists
     * @access    public
     * @return    boolean
     */
    public function table_exists($table_name)
    {
        $tables = $this->list_tables();
        return is_array($tables) && in_array($this->prep_tablename($table_name), $tables);
    }

    // --------------------------------------------------------------------

    /**
     * Fetch MySQL Field Names
     *
     * @access    public
     * @param string    the table name
     * @return    array
     */
    public function list_fields($table = '')
    {
        // Is there a cached result?
        if (isset($this->data_cache['field_names'][$table])) {
            return $this->data_cache['field_names'][$table];
        }

        if ($table == '') {
            if ($this->db_debug) {
                return $this->display_error('db_field_param_missing');
            }
            return false;
        }

        if (false === ($sql = $this->_list_columns($this->prep_tablename($table)))) {
            if ($this->db_debug) {
                return $this->display_error('db_unsupported_function');
            }
            return false;
        }

        $query = $this->query($sql);

        if (!$query) {
            return false;
        }

        $retval = [];
        foreach ($query->result_array() as $row) {
            if (isset($row['COLUMN_NAME'])) {
                $retval[] = $row['COLUMN_NAME'];
            } else {
                $retval[] = current($row);
            }
        }

        $this->data_cache['field_names'][$table] = $retval;
        return $this->data_cache['field_names'][$table];
    }

    // --------------------------------------------------------------------

    /**
     * Determine if a particular field exists
     * @access    public
     * @param string
     * @param string
     * @return    boolean
     */
    public function field_exists($field_name, $table_name)
    {
        $fields = $this->list_fields($table_name);
        return is_array($fields) && in_array($field_name, $fields);
    }

    // --------------------------------------------------------------------

    /**
     * DEPRECATED - use list_fields()
     */
    public function field_names($table = '')
    {
        return $this->list_fields($table);
    }

    // --------------------------------------------------------------------

    /**
     * Returns an object with field data
     *
     * @access    public
     * @param string    the table name
     * @return    object
     */
    public function field_data($table = '')
    {
        if ($table == '') {
            if ($this->db_debug) {
                return $this->display_error('db_field_param_missing');
            }
            return false;
        }

        $query = $this->query($this->_field_data($this->prep_tablename($table)));
        if (!$query) {
            return false;
        }
        return $query->field_data();
    }

    // --------------------------------------------------------------------

    /**
     * Generate an insert string
     *
     * @access    public
     * @param string    the table upon which the query will be performed
     * @param array    an associative array data of key/values
     * @return    string
     */
    public function insert_string($table, $data)
    {
        $fields = [];
        $values = [];

        foreach ($data as $key => $val) {
            $fields[] = $key;
            $values[] = $this->escape($val);
        }


        return $this->_insert($this->prep_tablename($table), $fields, $values);
    }

    // --------------------------------------------------------------------

    /**
     * Generate an update string
     *
     * @access    public
     * @param string    the table upon which the query will be performed
     * @param array    an associative array data of key/values
     * @param mixed    the "where" statement
     * @return    string
     */
    public function update_string($table, $data, $where)
    {
        if ($where == '') {
            return false;
        }

        $fields = [];
        foreach ($data as $key => $val) {
            $fields[$key] = $this->escape($val);
        }

        if (!is_array($where)) {
            $dest = [$where];
        } else {
            $dest = [];
            foreach ($where as $key => $val) {
                $prefix = (count($dest) == 0) ? '' : ' AND ';

                if ($val !== '') {
                    if (!$this->_has_operator($key)) {
                        $key .= ' =';
                    }

                    $val = ' ' . $this->escape($val);
                }

                $dest[] = $prefix . $key . $val;
            }
        }

        return $this->_update($this->prep_tablename($table), $fields, $dest);
    }

    // --------------------------------------------------------------------

    /**
     * Tests whether the string has an SQL operator
     *
     * @access    private
     * @param string
     * @return    bool
     */
    public function _has_operator($str)
    {
        $str = trim($str);
        if (!preg_match("/(\s|<|>|!|=|is null|is not null)/i", $str)) {
            return false;
        }

        return true;
    }

    // --------------------------------------------------------------------

    /**
     * Prep the table name - simply adds the table prefix if needed
     *
     * @access    public
     * @param string    the table name
     * @return    string
     */
    public function prep_tablename($table = '')
    {
        // Do we need to add the table prefix?
        if ($this->dbprefix != '') {
            if (substr($table, 0, strlen($this->dbprefix)) != $this->dbprefix) {
                $table = $this->dbprefix . $table;
            }
        }

        return $table;
    }

    // --------------------------------------------------------------------

    /**
     * Enables a native PHP function to be run, using a platform agnostic wrapper.
     *
     * @access    public
     * @param string    the function name
     * @param mixed    any parameters needed by the function
     * @return    mixed
     */
    public function call_function($function)
    {
        $driver = ($this->dbdriver == 'postgre') ? 'pg_' : $this->dbdriver . '_';

        if (false === strpos($driver, $function)) {
            $function = $driver . $function;
        }

        if (!function_exists($function)) {
            if ($this->db_debug) {
                return $this->display_error('db_unsupported_function');
            }
            return false;
        } else {
            $args = (func_num_args() > 1) ? array_splice(func_get_args(), 1) : null;

            return call_user_func_array($function, $args);
        }
    }

    // --------------------------------------------------------------------

    /**
     * Set Cache Directory Path
     *
     * @access    public
     * @param string    the path to the cache directory
     * @return    void
     */
    public function cache_set_path($path = '')
    {
        $this->cachedir = $path;
    }

    // --------------------------------------------------------------------

    /**
     * Enable Query Caching
     *
     * @access    public
     * @return    void
     */
    public function cache_on()
    {
        $this->cache_on = true;
        return true;
    }

    // --------------------------------------------------------------------

    /**
     * Disable Query Caching
     *
     * @access    public
     * @return    void
     */
    public function cache_off()
    {
        $this->cache_on = false;
        return false;
    }


    // --------------------------------------------------------------------

    /**
     * Delete the cache files associated with a particular URI
     *
     * @access    public
     * @return    void
     */
    public function cache_delete($segment_one = '', $segment_two = '')
    {
        if (!$this->_cache_init()) {
            return false;
        }
        return $this->CACHE->delete($segment_one, $segment_two);
    }

    // --------------------------------------------------------------------

    /**
     * Delete All cache files
     *
     * @access    public
     * @return    void
     */
    public function cache_delete_all()
    {
        if (!$this->_cache_init()) {
            return false;
        }

        return $this->CACHE->delete_all();
    }

    // --------------------------------------------------------------------

    /**
     * Initialize the Cache Class
     *
     * @access    private
     * @return    void
     */
    public function _cache_init()
    {
        if (is_object($this->CACHE) and class_exists('CI_DB_Cache')) {
            return true;
        }

        if (!@include(BASEPATH . 'database/DB_cache' . EXT)) {
            return $this->cache_off();
        }

        $this->CACHE = new CI_DB_Cache($this); // pass db object to support multiple db connections and returned db objects
        return true;
    }

    // --------------------------------------------------------------------

    /**
     * Close DB Connection
     *
     * @access    public
     * @return    void
     */
    public function close()
    {
        if (is_object($this->conn_id)) {
            $this->_close($this->conn_id);
        }
        $this->conn_id = false;
    }

    // --------------------------------------------------------------------

    /**
     * Display an error message
     *
     * @access    public
     * @param string    the error message
     * @param string    any "swap" values
     * @param boolean    whether to localize the message
     * @return    string    sends the application/error_db.php template
     */
    public function display_error($error = '', $swap = '', $native = false)
    {
        $oE = new CI_Exceptions();
        print $oE->show_error('MySQL Error', $error, 'error_db');
        exit;
    }

    /**
     * Legacy CodeIgniter error display, kept for backward compatibility.
     *
     * The original implementation relied on the CodeIgniter global $LANG and
     * load_class(), neither of which exists in Glossword, so it would end with
     * a fatal error. It now delegates to display_error().
     *
     * @deprecated Use display_error() instead.
     *
     * @param string  $error  The error message
     * @param string  $swap   Any "swap" values (unused)
     * @param boolean $native Whether to localize the message (unused)
     *
     * @return void
     */
    public function old_display_error($error = '', $swap = '', $native = false)
    {
        $this->display_error($error, $swap, $native);
    }

}
