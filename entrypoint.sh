#!/bin/bash
 set -e
 chmod -R 777 /var/www/html/gw_temp 2>/dev/null || true
 chmod -R 777 /var/www/html/gw_install/temp 2>/dev/null || true
 # db_config.php is not in the repository: create an empty one for the setup wizard
 [ -e /var/www/html/db_config.php ] || touch /var/www/html/db_config.php 2>/dev/null || true
 chmod 777 /var/www/html/db_config.php 2>/dev/null || true
 exec apache2-foreground
