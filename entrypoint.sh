#!/bin/bash
 set -e
 # The container runs as www-data; writable directories must be owned by the
 # same UID as the container user (see the WWW_UID build argument).
 # db_config.php is not in the repository: create an empty one for the setup wizard
 [ -e /var/www/html/db_config.php ] || touch /var/www/html/db_config.php 2>/dev/null || true
 exec apache2-foreground
