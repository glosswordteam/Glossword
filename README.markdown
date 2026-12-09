<p align="center">
  English | <a href="translations/README.es.md">Español</a> | <a href="translations/README.ka.md">ქართული</a> | <a href="translations/README.lt.md">Lietuvių</a> | <a href="translations/README.ru.md">Русский</a>
</p>

Glossword
=========

[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white&style=flat-square)](#requirements)
[![Latest release](https://img.shields.io/github/v/release/glosswordteam/Glossword?label=release&style=flat-square)](https://github.com/glosswordteam/Glossword/releases/latest)
[![Docker Compose](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white&style=flat-square)](docker-compose.yml)

Glossword is a free, self-hosted application for creating and publishing
multilingual dictionaries, glossaries, and encyclopedias. Its web-based
administration panel lets you manage terms, topics, and translations, and
customize the site's appearance with visual themes.

- Latest release: [1.8.15](https://github.com/glosswordteam/Glossword/releases/tag/1.8.15)
- Download source: [1.8.15 ZIP archive](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.15.zip)

The source archive contains the full repository. The standalone application
is in `1.8/`; upload the **contents** of that directory to your website's
document root.

Requirements
------------

- PHP 8.5.x, with `mbstring`, `mysqli`, `xml`, and `gd` extensions.
- MySQL 5.7 or MySQL 8.0. The local development stack uses MariaDB 11.8.
- A web server configured to run PHP, plus permission for the installer and
  application to write their configuration and temporary files.

Install
-------

1. Download and extract the [latest source archive](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.15.zip).
2. Upload the contents of its `1.8/` directory to your website's document
   root. Do not expose the repository root as the website.
3. Create an empty database and a database user with permission to
   create and update tables in it.
4. Open `https://your-domain.example/gw_install/index.php` and follow the
   setup wizard. Enter the database details and create the administrator
   account when prompted.
5. When setup completes, check that `gw_temp/install_lock.txt` exists. It
   prevents the setup wizard from being run again.

Update
------

Before unpacking the release, put the site in maintenance mode at the web
server. Keep the installer accessible only to the operator while it is
unlocked. Glossword does not create or require a backup. The operator manages
backups and recovery outside the application using tools of their choice.

The 1.8.15 setup wizard updates **1.8.12**, **1.8.13**, and **1.8.14**
directly. It checks the database schema and applies only any missing changes,
so existing installations can update straight to 1.8.15:

1. Upload the 1.8.15 files, preserving `db_config.php` and your custom files.
2. Delete `gw_temp/install_lock.txt`.
3. Open `gw_install/index.php` and run **Update from 1.8.12 to 1.8.15**.
   Continue until the updater reports completion. If interrupted, reopen
   the same updater and continue from its saved progress. Until completion,
   the database version stays unchanged and the application refuses to start.
4. When the update completes, confirm that `gw_temp/install_lock.txt` has
   been created again, then disable web server maintenance mode. To roll
   back a partially applied upgrade, restore both the database and files.

When updating from **1.8.12**, the updater imports visual themes again, so
custom changes to those themes are overwritten. When updating from **1.8.13**
or **1.8.14**, themes are kept.

Older versions need an intermediate update to 1.8.12 first. The 1.8.9,
1.8.10, and 1.8.11 update scripts are available in the
[Git history](https://github.com/glosswordteam/Glossword/tree/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views):

- [1.8.9 to 1.8.10](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.9-1.8.10.php)
- [1.8.10 to 1.8.11](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.10-1.8.11.php)
- [1.8.11 to 1.8.12](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.11-1.8.12.php)

Copy the required scripts, in order, into `gw_install/views/`. For each
update, remove `gw_temp/install_lock.txt`, open `gw_install/index.php`, and
run the next update. Remove the copied scripts after reaching 1.8.12, then
run the 1.8.12 to 1.8.15 update.

Help and customization
----------------------

For installation help, customization questions, or to report a problem,
open an [issue](https://github.com/glosswordteam/Glossword/issues). Include
your Glossword, PHP, and database versions, the steps to reproduce the
problem, and any relevant error message. Do not post passwords, database
credentials, or other private information.

See the [1.8.15 release notes](https://github.com/glosswordteam/Glossword/releases/tag/1.8.15)
for changes in this version.

Local development with Docker
-----------------------------

The repository includes two Docker Compose configurations for local
development: `docker-compose.yml` and `docker-compose.macos.yml`. Both run
the application from `1.8/` on PHP 8.5 with Apache and use `mariadb:11.8`
for the database service named `mysql`, alongside phpMyAdmin.

> **Development only.** The stack uses fixed passwords, opens phpMyAdmin
> without a login and makes the writable directories world-writable. Do not
> expose it to the internet or use it in production.

### Requirements

- Docker Engine with the Compose plugin (`docker compose`), or Docker Desktop.
- Free ports `8082` and `8182` on the host.
- The default stack supports both x86-64 and Apple silicon. The macOS Compose
  configuration is also available for installations already using it.

### Services

| Service      | Container              | Address                 | Purpose                                   |
|--------------|------------------------|-------------------------|-------------------------------------------|
| `php`        | `glossword-php`        | <http://localhost:8082> | Glossword (PHP 8.5 + Apache)              |
| `mysql`      | `glossword-mysql`      | not published           | MariaDB 11.8; data in volume `glossword_mariadb_data` |
| `mysql` (macOS) | `glossword-macos-mysql` | not published        | MariaDB 11.8; data in volume `glossword_macos_mysql_data` |
| `phpmyadmin` | `glossword-phpmyadmin` | <http://localhost:8182> | phpMyAdmin, signed in as `glossword`      |

The macOS stack also uses `glossword-macos-php` and
`glossword-macos-phpmyadmin` as container names. Run only one stack at a
time: both use the same host ports and application files.

Database credentials created by the stack:

| Setting       | Value         |
|---------------|---------------|
| Host          | `mysql`       |
| Database      | `glossword18` |
| User          | `glossword`   |
| Password      | `glossword`   |
| Root password | `root`        |

The `1.8/` directory is mounted into the container at `/var/www/html`, so
changes to PHP files and templates take effect without rebuilding the image.

### First start

1. Build the image and start **one** stack from the repository root:

   Standard stack:

   ```sh
   docker compose up -d --build
   ```

   Alternative macOS stack (with a separate database volume):

   ```sh
   docker compose -f docker-compose.macos.yml up -d --build
   ```

   The `php` and `phpmyadmin` services wait until the database reports
   healthy; on the first start this takes up to a minute.

2. Open <http://localhost:8082>. When the application is not installed yet,
   it redirects to the setup wizard (`/gw_install/index.php`).

3. Go through the setup wizard:

   - Choose **New installation** and accept the license.
   - **Database configuration:**
     - **Database host:** `mysql`. The wizard suggests `localhost`, which
       does not work in Docker.
     - **Database username / password:** `glossword` / `glossword`.
     - **Table prefix:** `gw_`.
     - **Install sample data:** optional; adds example terms.
     - **Database name:** keep **Use an existent database** with
       `glossword18`. The `glossword` user has no permission to create
       databases.
   - The wizard connects to the database and checks the PHP requirements
     and write permissions.
   - **Administrator account:** set the login, password and e-mail.
     Keep the server host (`localhost:8082`) and leave the path empty.

4. When the wizard finishes, it writes `1.8/db_config.php` and creates
   `1.8/gw_temp/install_lock.txt`, which disables the wizard. Both files
   belong to the local installation and are ignored by Git. Open
   <http://localhost:8082> for the site and
   <http://localhost:8082/gw_login.php> for the administration panel.

When using `docker-compose.macos.yml`, add `-f docker-compose.macos.yml`
after `docker compose` in the commands below as well. In `exec` commands,
also use the `mariadb` client instead of `mysql`, and `mariadb-dump` instead
of `mysqldump`; keep the Compose service name `mysql` unchanged.

### Everyday commands

Run them from the repository root.

```sh
docker compose up -d                 # start the stack
docker compose stop                  # stop the containers, keep the data
docker compose logs -f php           # Apache access and error log
docker compose exec php bash         # shell in the PHP container
docker compose exec mysql mariadb -uglossword -pglossword glossword18   # MariaDB client
docker compose up -d --build php     # rebuild after changing Dockerfile or docker/php.ini
```

Back up and restore the database:

```sh
docker compose exec -T mysql mariadb-dump -uglossword -pglossword --single-transaction --routines --events --triggers --hex-blob glossword18 > backup.sql
docker compose exec -T mysql mariadb -uglossword -pglossword glossword18 < backup.sql
```

### Migrating an existing MySQL 5.7 development database

The standard stack previously used the `glossword_mysql_data` volume. The
MariaDB stack uses a new, empty `glossword_mariadb_data` volume and does not
delete the old volume. Back up `1.8/db_config.php` and your application
files as well as the database.

Before switching to the new Compose file, dump the old database while the
MySQL 5.7 stack is running. Stop the application first to prevent changes
while the backup is being created:

```sh
docker compose stop php
docker compose exec -T mysql mysqldump -uglossword -pglossword --single-transaction --routines --events --triggers --hex-blob --no-tablespaces glossword18 > backup.sql
docker compose down
```

After updating the Compose file, start MariaDB, import the dump, and then
start the rest of the stack:

```sh
docker compose up -d --wait mysql
docker compose exec -T mysql mariadb -uglossword -pglossword glossword18 < backup.sql
docker compose up -d --build
```

Keep the old volume and backup until you have checked the imported site. If
the new Compose file is already in place, stop the new stack and temporarily
use the [previous MySQL 5.7 Compose file](https://github.com/glosswordteam/Glossword/blob/b98ca9aa836589814e43d0fe8da198a2aa4ae975/docker-compose.yml)
to start the old database and create the dump. Do not mount the old MySQL
data volume into MariaDB.

### Starting over

To remove the containers and the database volume and install again:

```sh
docker compose down -v
rm 1.8/gw_temp/install_lock.txt
docker compose up -d
```

Then run the setup wizard again as described in [First start](#first-start).

### Configuration files

| File                          | Purpose                                                                 |
|-------------------------------|-------------------------------------------------------------------------|
| `docker-compose.yml`          | Services, ports, credentials and the MariaDB volume                     |
| `docker-compose.macos.yml`    | Apple silicon stack using MariaDB 11.8                                   |
| `Dockerfile`                  | PHP image: `php:8.5.13-apache` with `mysqli`, `gd`, `mbstring`, `xmlreader` |
| `entrypoint.sh`               | Makes `gw_temp/`, `gw_install/temp/` and `db_config.php` writable, then starts Apache |
| `docker/php.ini`              | PHP settings, copied into the image (rebuild after changes)             |
| `docker/000-default.conf`     | Apache virtual host; denies HTTP access to logs, SQL cache and backups  |
| `docker/config.user.inc.php`  | phpMyAdmin settings                                                     |
| `1.8/db_config.php`           | Glossword database and URL settings, written by the setup wizard        |

MariaDB and MySQL have different SQL behavior and default `sql_mode`
settings. Test changes against MySQL 5.7 and MySQL 8 as well when MySQL
compatibility matters.

To use other host ports, change the `ports` entries in the Compose file you
use (`docker-compose.yml` or `docker-compose.macos.yml`).
If you change the port of the `php` service after installation, also update
`$sys['server_host']` in `1.8/db_config.php`, because the application builds
absolute URLs from it.
