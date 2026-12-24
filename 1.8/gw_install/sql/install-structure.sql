
DROP TABLE IF EXISTS `{prefix}abbr`;
CREATE TABLE IF NOT EXISTS `{prefix}abbr` (
  `id_abbr` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `id_dict` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `id_group` tinyint(3) unsigned NOT NULL DEFAULT '1',
  `flag_code` varchar(16) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_abbr`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}abbr_phrase`
--

DROP TABLE IF EXISTS `{prefix}abbr_phrase`;
CREATE TABLE IF NOT EXISTS `{prefix}abbr_phrase` (
  `id_abbr_phrase` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_abbr` int(10) unsigned NOT NULL DEFAULT '0',
  `id_lang` varchar(32) NOT NULL DEFAULT 'en-utf8',
  `abbr_short` tinyblob NOT NULL,
  `abbr_long` tinyblob NOT NULL,
  PRIMARY KEY (`id_abbr_phrase`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}auth_restore`
--

DROP TABLE IF EXISTS `{prefix}auth_restore`;
CREATE TABLE IF NOT EXISTS `{prefix}auth_restore` (
  `id_user` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `auth_key` int(10) unsigned NOT NULL,
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id_user`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}captcha`
--

DROP TABLE IF EXISTS `{prefix}captcha`;
CREATE TABLE IF NOT EXISTS `{prefix}captcha` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `date_created` int(10) unsigned NOT NULL,
  `captcha` varchar(5) NOT NULL,
  `token` char(32) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `captcha` (`captcha`),
  KEY `token` (`token`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}component`
--

DROP TABLE IF EXISTS `{prefix}component`;
CREATE TABLE IF NOT EXISTS `{prefix}component` (
  `id_component` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_component_name` varchar(64) NOT NULL,
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `int_sort` mediumint(8) unsigned NOT NULL DEFAULT '10',
  `vv1` tinyint(3) unsigned NOT NULL DEFAULT '1',
  `vv2` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `vv3` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `cname` varchar(128) NOT NULL,
  PRIMARY KEY (`id_component`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}component_actions`
--

DROP TABLE IF EXISTS `{prefix}component_actions`;
CREATE TABLE IF NOT EXISTS `{prefix}component_actions` (
  `id_action` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aname` varchar(64) NOT NULL,
  `aname_sys` varchar(64) NOT NULL,
  `icon` varchar(64) NOT NULL,
  PRIMARY KEY (`id_action`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}component_map`
--

DROP TABLE IF EXISTS `{prefix}component_map`;
CREATE TABLE IF NOT EXISTS `{prefix}component_map` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_component` tinyint(2) unsigned NOT NULL DEFAULT '1',
  `id_action` tinyint(2) unsigned NOT NULL DEFAULT '1',
  `is_active_map` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `is_in_menu` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `int_sort` smallint(5) unsigned NOT NULL DEFAULT '10',
  `req_permission_map` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_component` (`id_action`,`id_component`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}custom_az`
--

DROP TABLE IF EXISTS `{prefix}custom_az`;
CREATE TABLE IF NOT EXISTS `{prefix}custom_az` (
  `id_letter` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_profile` smallint(5) unsigned NOT NULL DEFAULT '1',
  `int_sort` int(10) unsigned NOT NULL DEFAULT '10',
  `az_value` varbinary(8) NOT NULL,
  `az_value_lc` varbinary(8) NOT NULL,
  `az_int` int(9) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id_letter`),
  KEY `az_value` (`id_profile`,`int_sort`,`az_int`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}custom_az_profiles`
--

DROP TABLE IF EXISTS `{prefix}custom_az_profiles`;
CREATE TABLE IF NOT EXISTS `{prefix}custom_az_profiles` (
  `id_profile` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `profile_name` tinyblob NOT NULL,
  PRIMARY KEY (`id_profile`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}dict`
--

DROP TABLE IF EXISTS `{prefix}dict`;
CREATE TABLE IF NOT EXISTS `{prefix}dict` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_topic` tinyint(3) unsigned NOT NULL DEFAULT '1',
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `id_user` int(10) unsigned NOT NULL DEFAULT '1',
  `id_custom_az` mediumint(8) unsigned NOT NULL DEFAULT '1',
  `id_vkbd` smallint(5) unsigned NOT NULL DEFAULT '0',
  `lang` varchar(12) NOT NULL DEFAULT 'en-utf8',
  `date_modified` int(10) unsigned NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  `int_terms` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `int_terms_total` int(10) unsigned NOT NULL DEFAULT '0',
  `int_bytes` int(10) unsigned NOT NULL DEFAULT '0',
  `tablename` varchar(32) NOT NULL DEFAULT '',
  `visualtheme` varchar(64) NOT NULL DEFAULT '0',
  `title` varbinary(255) NOT NULL DEFAULT '',
  `dict_uri` varbinary(255) NOT NULL DEFAULT '',
  `announce` varbinary(255) NOT NULL DEFAULT '',
  `description` blob NOT NULL,
  `keywords` varbinary(255) NOT NULL DEFAULT '',
  `dict_settings` blob NOT NULL,
  PRIMARY KEY (`id`),
  KEY `date_created` (`date_created`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}history_terms`
--

DROP TABLE IF EXISTS `{prefix}history_terms`;
CREATE TABLE IF NOT EXISTS `{prefix}history_terms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int(10) unsigned NOT NULL DEFAULT '0',
  `id_dict` int(10) unsigned NOT NULL DEFAULT '0',
  `id_term` int(10) unsigned NOT NULL DEFAULT '0',
  `id_status` tinyint(3) unsigned NOT NULL DEFAULT '1',
  `date_modified` int(10) unsigned NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  `int_bytes` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `crc32u` int(10) NOT NULL DEFAULT '0',
  `term_a` int(9) unsigned NOT NULL DEFAULT '0',
  `term_b` int(9) unsigned NOT NULL DEFAULT '0',
  `term_c` int(9) unsigned NOT NULL DEFAULT '0',
  `term_d` int(9) unsigned NOT NULL DEFAULT '0',
  `term_e` int(9) unsigned NOT NULL DEFAULT '0',
  `term_f` int(9) unsigned NOT NULL DEFAULT '0',
  `term_1` varbinary(16) NOT NULL,
  `term_2` varbinary(16) NOT NULL,
  `term_3` varbinary(16) NOT NULL,
  `term` tinyblob NOT NULL,
  `term_uri` varchar(255) NOT NULL DEFAULT '',
  `term_order` varchar(255) NOT NULL,
  `defn` mediumblob NOT NULL,
  `keywords` mediumblob NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}import_sessions`
--

DROP TABLE IF EXISTS `{prefix}import_sessions`;
CREATE TABLE IF NOT EXISTS `{prefix}import_sessions` (
  `id_session` varchar(32) NOT NULL,
  `id_user` int(10) unsigned NOT NULL DEFAULT '0',
  `id_dict` smallint(5) unsigned NOT NULL DEFAULT '0',
  `date_start` int(10) unsigned NOT NULL DEFAULT '0',
  `date_end` int(10) unsigned NOT NULL DEFAULT '0',
  `int_items_total` int(10) unsigned NOT NULL DEFAULT '0',
  `int_items_passed` int(10) unsigned NOT NULL DEFAULT '0',
  `int_bytes` int(10) unsigned NOT NULL DEFAULT '0',
  `filename` varbinary(255) NOT NULL,
  `settings` blob NOT NULL,
  PRIMARY KEY (`id_session`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}map_user_to_dict`
--

DROP TABLE IF EXISTS `{prefix}map_user_to_dict`;
CREATE TABLE IF NOT EXISTS `{prefix}map_user_to_dict` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL DEFAULT '1',
  `dict_id` smallint(5) unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}map_user_to_term`
--

DROP TABLE IF EXISTS `{prefix}map_user_to_term`;
CREATE TABLE IF NOT EXISTS `{prefix}map_user_to_term` (
  `user_id` int(10) unsigned NOT NULL DEFAULT '0',
  `term_id` int(10) unsigned NOT NULL DEFAULT '0',
  `dict_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  UNIQUE KEY `utd` (`user_id`,`term_id`,`dict_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}pages`
--

DROP TABLE IF EXISTS `{prefix}pages`;
CREATE TABLE IF NOT EXISTS `{prefix}pages` (
  `id_page` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int(10) unsigned NOT NULL DEFAULT '2',
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `int_sort` smallint(5) unsigned NOT NULL DEFAULT '10',
  `id_parent` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  `date_modified` int(10) unsigned NOT NULL DEFAULT '0',
  `page_icon` varchar(64) NOT NULL DEFAULT '',
  `page_uri` varchar(255) NOT NULL DEFAULT '',
  `page_handler` varchar(32) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_page`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}pages_legacy_php`
--

DROP TABLE IF EXISTS `{prefix}pages_legacy_php`;
CREATE TABLE IF NOT EXISTS `{prefix}pages_legacy_php` (
  `id_page` int(10) unsigned NOT NULL,
  `page_php_1` blob NOT NULL,
  `page_php_2` blob NOT NULL,
  PRIMARY KEY (`id_page`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}pages_phrase`
--

DROP TABLE IF EXISTS `{prefix}pages_phrase`;
CREATE TABLE IF NOT EXISTS `{prefix}pages_phrase` (
  `id_page_phrase` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_page` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `id_lang` varchar(10) NOT NULL DEFAULT 'en-utf8',
  `page_title` varbinary(255) NOT NULL DEFAULT '',
  `page_keywords` blob NOT NULL,
  `page_descr` mediumblob NOT NULL,
  `page_content` mediumblob NOT NULL,
  PRIMARY KEY (`id_page_phrase`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}search_results`
--

DROP TABLE IF EXISTS `{prefix}search_results`;
CREATE TABLE IF NOT EXISTS `{prefix}search_results` (
  `id_srch` varchar(32) NOT NULL DEFAULT '',
  `id_d` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `srch_date` int(10) unsigned NOT NULL DEFAULT '0',
  `found` int(10) unsigned NOT NULL DEFAULT '1',
  `hits` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `q` tinyblob NOT NULL,
  `srch_settings` mediumblob NOT NULL,
  PRIMARY KEY (`id_srch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}sessions`
--

DROP TABLE IF EXISTS `{prefix}sessions`;
CREATE TABLE IF NOT EXISTS `{prefix}sessions` (
  `id_sess` char(32) NOT NULL,
  `id_user` int(10) unsigned NOT NULL DEFAULT '1',
  `is_remember` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `date_changed` int(10) unsigned NOT NULL DEFAULT '0',
  `ip` int(10) unsigned NOT NULL DEFAULT '0',
  `ua` varchar(255) NOT NULL,
  PRIMARY KEY (`id_sess`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}settings`
--

DROP TABLE IF EXISTS `{prefix}settings`;
CREATE TABLE IF NOT EXISTS `{prefix}settings` (
  `settings_key` varchar(127) NOT NULL DEFAULT '',
  `settings_val` mediumblob NOT NULL,
  PRIMARY KEY (`settings_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}stat_dict`
--

DROP TABLE IF EXISTS `{prefix}stat_dict`;
CREATE TABLE IF NOT EXISTS `{prefix}stat_dict` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `hits` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}stat_search`
--

DROP TABLE IF EXISTS `{prefix}stat_search`;
CREATE TABLE IF NOT EXISTS `{prefix}stat_search` (
  `id_stat_search` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_dict` int(10) unsigned NOT NULL DEFAULT '0',
  `id_field` smallint(3) NOT NULL DEFAULT '-1',
  `found` smallint(3) unsigned NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  `ip_long` int(10) unsigned NOT NULL DEFAULT '0',
  `q` blob,
  PRIMARY KEY (`id_stat_search`),
  KEY `date_created` (`date_created`),
  KEY `id_dict` (`id_dict`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}theme`
--

DROP TABLE IF EXISTS `{prefix}theme`;
CREATE TABLE IF NOT EXISTS `{prefix}theme` (
  `id_theme` varchar(128) NOT NULL DEFAULT '',
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `v1` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `v2` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `v3` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `theme_name` varbinary(128) NOT NULL DEFAULT '',
  `theme_author` varbinary(128) NOT NULL DEFAULT '',
  `theme_email` varchar(128) NOT NULL DEFAULT '',
  `theme_url` varchar(128) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_theme`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}theme_group`
--

DROP TABLE IF EXISTS `{prefix}theme_group`;
CREATE TABLE IF NOT EXISTS `{prefix}theme_group` (
  `settings_key` varchar(128) NOT NULL DEFAULT '',
  `id_group` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `int_sort` mediumint(8) unsigned NOT NULL DEFAULT '0',
  KEY `settings_key` (`settings_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}theme_settings`
--

DROP TABLE IF EXISTS `{prefix}theme_settings`;
CREATE TABLE IF NOT EXISTS `{prefix}theme_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_theme` varchar(128) NOT NULL DEFAULT '',
  `date_modified` int(10) unsigned NOT NULL DEFAULT '0',
  `date_compiled` int(10) unsigned NOT NULL DEFAULT '0',
  `settings_key` varchar(128) NOT NULL DEFAULT '',
  `settings_value` blob NOT NULL,
  `code` blob NOT NULL,
  `code_i` blob NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_theme` (`id_theme`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}topics`
--

DROP TABLE IF EXISTS `{prefix}topics`;
CREATE TABLE IF NOT EXISTS `{prefix}topics` (
  `id_topic` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int(10) unsigned NOT NULL DEFAULT '2',
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `int_sort` smallint(5) unsigned NOT NULL DEFAULT '10',
  `int_items` int(10) unsigned NOT NULL DEFAULT '0',
  `id_parent` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  `date_modified` int(10) unsigned NOT NULL DEFAULT '0',
  `topic_icon` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_topic`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}topics_phrase`
--

DROP TABLE IF EXISTS `{prefix}topics_phrase`;
CREATE TABLE IF NOT EXISTS `{prefix}topics_phrase` (
  `id_topic_phrase` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_topic` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `id_lang` varchar(10) NOT NULL DEFAULT 'en-utf8',
  `topic_title` varbinary(255) NOT NULL DEFAULT '',
  `topic_descr` mediumblob NOT NULL,
  PRIMARY KEY (`id_topic_phrase`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}users`
--

DROP TABLE IF EXISTS `{prefix}users`;
CREATE TABLE IF NOT EXISTS `{prefix}users` (
  `id_user` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `login` varbinary(128) NOT NULL,
  `password` varchar(255) NOT NULL,
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `is_multiple` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `is_show_contact` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `date_reg` int(10) unsigned NOT NULL DEFAULT '0',
  `date_login` int(10) unsigned NOT NULL DEFAULT '0',
  `int_items` int(10) unsigned NOT NULL DEFAULT '0',
  `user_fname` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_sname` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_email` varchar(255) NOT NULL,
  `user_perm` JSON NOT NULL,
  `user_settings` JSON NOT NULL,
  PRIMARY KEY (`id_user`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}virtual_keyboard`
--

DROP TABLE IF EXISTS `{prefix}virtual_keyboard`;
CREATE TABLE IF NOT EXISTS `{prefix}virtual_keyboard` (
  `id_profile` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `is_index_page` tinyint(1) unsigned NOT NULL DEFAULT '1',
  `vkbd_name` tinyblob NOT NULL,
  `vkbd_letters` tinyblob NOT NULL,
  PRIMARY KEY (`id_profile`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}wordlist`
--

DROP TABLE IF EXISTS `{prefix}wordlist`;
CREATE TABLE IF NOT EXISTS `{prefix}wordlist` (
  `word_text` varbinary(100) NOT NULL DEFAULT '',
  `word_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`word_text`),
  UNIQUE KEY `word_id` (`word_id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}wordmap`
--

DROP TABLE IF EXISTS `{prefix}wordmap`;
CREATE TABLE IF NOT EXISTS `{prefix}wordmap` (
  `word_id` int(10) unsigned NOT NULL DEFAULT '0',
  `term_id` int(10) unsigned NOT NULL DEFAULT '0',
  `dict_id` smallint(5) unsigned NOT NULL DEFAULT '0',
  `term_match` tinyint(2) NOT NULL DEFAULT '0',
  `date_created` int(10) unsigned NOT NULL DEFAULT '0',
  KEY `word_id` (`word_id`),
  KEY `term_id` (`term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Table structure for `{prefix}statuses`
--

DROP TABLE IF EXISTS `{prefix}statuses`;
CREATE TABLE IF NOT EXISTS `{prefix}statuses` (
  `id_status` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `status_code` varchar(32) NOT NULL,
  `is_public` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `is_system` tinyint(1) unsigned NOT NULL DEFAULT '0',
  `int_sort` smallint(5) unsigned NOT NULL DEFAULT '10',
  `color` varchar(7) DEFAULT NULL,
  PRIMARY KEY (`id_status`),
  UNIQUE KEY `status_code` (`status_code`),
  KEY `is_public` (`is_public`,`int_sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for `{prefix}status_history`
--

DROP TABLE IF EXISTS `{prefix}status_history`;
CREATE TABLE IF NOT EXISTS `{prefix}status_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_dict` smallint(5) unsigned NOT NULL DEFAULT '0',
  `id_term` int(10) unsigned NOT NULL DEFAULT '0',
  `id_status` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `id_user` int(10) unsigned NOT NULL DEFAULT '0',
  `date_changed` int(10) unsigned NOT NULL DEFAULT '0',
  `comment` text,
  PRIMARY KEY (`id`),
  KEY `term` (`id_dict`,`id_term`,`date_changed`),
  KEY `status` (`id_status`,`date_changed`),
  KEY `user` (`id_user`,`date_changed`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, ',NO_AUTO_VALUE_ON_ZERO');
INSERT INTO `{prefix}statuses` (`id_status`, `status_code`, `is_public`, `is_system`, `int_sort`, `color`) VALUES
(0, 'draft', 0, 1, 10, '#6c757d'),
(2, 'in_review', 0, 1, 20, '#ffc107'),
(4, 'approved', 0, 1, 30, '#17a2b8'),
(1, 'published', 1, 1, 40, '#28a745'),
(3, 'removed', 0, 1, 90, '#dc3545');
