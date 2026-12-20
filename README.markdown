<p align="center">
  English | <a href="translations/README.es.md">Español</a> | <a href="translations/README.ka.md">ქართული</a> | <a href="translations/README.lt.md">Lietuvių</a> | <a href="translations/README.ru.md">Русский</a>
</p>

Glossword
=========

[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white&style=flat-square)](#requirements)
[![Glossword 1.8.17](https://img.shields.io/badge/version-1.8.17-blue?style=flat-square)](1.8/version.php)
[![Docker Compose](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white&style=flat-square)](docker-compose.yml)

Glossword is a free, self-hosted application for creating and publishing
multilingual dictionaries, glossaries, and encyclopedias. Its web-based
administration panel lets you manage terms, topics, and translations, and
customize the site's appearance with visual themes.

- Latest release: [1.8.17](https://github.com/glosswordteam/Glossword/releases/tag/1.8.17)
- Download source: [1.8.17 ZIP archive](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.17.zip)

The source archive contains the full repository. The standalone application
is in `1.8/`; upload the **contents** of that directory to your website's
document root.

Screenshots
-----------

| Catalog Home | Term View | Control Panel | Term Editor |
|:---:|:---:|:---:|:---:|
| [![Catalog Home](assets/thumb-catalog-home.png)](assets/screenshot-catalog-home.png) | [![Term View](assets/thumb-term-view.png)](assets/screenshot-term-view.png) | [![Control Panel](assets/thumb-admin-dashboard.png)](assets/screenshot-admin-dashboard.png) | [![Term Editor](assets/thumb-admin-term-edit.png)](assets/screenshot-admin-term-edit.png) |

Requirements
------------

- PHP 8.5.x, with `mbstring`, `mysqli`, `xml`, and `gd` extensions.
  The optional `intl` extension is recommended for diacritic-insensitive search.
- MariaDB 11.8 (used by the local development stack) or MySQL 8.0.
- A web server configured to run PHP, plus permission for the installer and
  application to write their configuration and temporary files.

Install
-------

1. Download and extract the [latest source archive](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.17.zip).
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

The 1.8.17 setup wizard updates **1.8.12**, **1.8.13**, **1.8.14**,
**1.8.15**, and **1.8.16** directly. It checks the database schema and applies
only any missing changes, so existing installations can update straight to
1.8.17:

1. Upload the 1.8.17 files, preserving `db_config.php` and your custom files.
2. Delete `gw_temp/install_lock.txt`.
3. Open `gw_install/index.php` and run **Update from 1.8.12 to 1.8.17**.
   Sign in with an administrator account when prompted and continue until the
   updater reports completion. If interrupted, reopen the same updater and
   continue from its saved progress. Until completion, the database version
   stays unchanged and the application refuses to start.
4. When the update completes, confirm that `gw_temp/install_lock.txt` has
   been created again, then disable web server maintenance mode. To roll
   back a partially applied upgrade, restore both the database and files.

When updating from **1.8.12**, the updater imports visual themes again, so
custom changes to those themes are overwritten. When updating from **1.8.13**,
**1.8.14**, **1.8.15**, or **1.8.16**, the updater automatically imports the bundled
Intelligence theme (`intelligence`) if it is not already in the database.
It preserves existing public themes and does not change the active theme.
It also refreshes the bundled `gw_admin` templates and assets.

Older versions need an intermediate update to 1.8.12 first. The 1.8.9,
1.8.10, and 1.8.11 update scripts are available in the
[Git history](https://github.com/glosswordteam/Glossword/tree/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views):

- [1.8.9 to 1.8.10](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.9-1.8.10.php)
- [1.8.10 to 1.8.11](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.10-1.8.11.php)
- [1.8.11 to 1.8.12](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.11-1.8.12.php)

Copy the required scripts, in order, into `gw_install/views/`. For each
update, remove `gw_temp/install_lock.txt`, open `gw_install/index.php`, and
run the next update. Remove the copied scripts after reaching 1.8.12, then
run the 1.8.12 to 1.8.17 update.

Help and customization
----------------------

For installation help, customization questions, or to report a problem,
open an [issue](https://github.com/glosswordteam/Glossword/issues). Include
your Glossword, PHP, and database versions, the steps to reproduce the
problem, and any relevant error message. Do not post passwords, database
credentials, or other private information.

See the [1.8.17 release notes](https://github.com/glosswordteam/Glossword/releases/tag/1.8.17)
for changes in this version.

Local development with Docker
-----------------------------

`docker-compose.yml` runs the application from `1.8/` on PHP 8.5 with Apache,
with `mariadb:11.8` as the `db` service and phpMyAdmin for database administration.

> **Development only.** The stack uses fixed passwords, opens phpMyAdmin
> without a login and makes the writable directories world-writable. Do not
> expose it to the internet or use it in production.

### Requirements

- Docker Engine with the Compose plugin (`docker compose`), or Docker Desktop.
- Free ports `8082` and `8182` on the host.
- The same Compose file supports both x86-64 and Apple silicon.

### Services

| Service      | Container              | Address                 | Purpose                                   |
|--------------|------------------------|-------------------------|-------------------------------------------|
| `php`        | `glossword-php`        | <http://localhost:8082> | Glossword (PHP 8.5 + Apache)              |
| `db`         | `glossword-db`         | not published           | MariaDB 11.8; data in volume `glossword_mariadb_data` |
| `phpmyadmin` | `glossword-phpmyadmin` | <http://localhost:8182> | phpMyAdmin, signed in as `glossword`      |

The macOS stack also uses `glossword-macos-php` and
`glossword-macos-phpmyadmin` as container names. Run only one stack at a
time: both use the same host ports and application files.

Database credentials created by the stack:

| Setting       | Value         |
|---------------|---------------|
| Host          | `db`          |
| Database      | `glossword18` |
| User          | `glossword`   |
| Password      | `glossword`   |
| Root password | `root`        |

The `1.8/` directory is mounted into the container at `/var/www/html`, so
changes to PHP files and templates take effect without rebuilding the image.

### First start

1. Build the image and start **one** stack from the repository root:

   ```sh
   docker compose up -d --build
   ```

   The `php` and `phpmyadmin` services wait until the database reports
   healthy; on the first start this takes up to a minute.

2. Open <http://localhost:8082>. When the application is not installed yet,
   it redirects to the setup wizard (`/gw_install/index.php`).

3. Go through the setup wizard:

   - Choose **New installation** and accept the license.
   - **Database configuration:**
     - **Database host:** `db`. The wizard suggests `localhost`, which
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

**Migrating from the former macOS stack:** Before switching, export the database
using `docker compose -f docker-compose.macos.yml` with the old configuration
and the dump command below. Stop the old stack with `down` (without `-v`). Keep
`1.8/db_config.php` and the old volume `glossword_macos_mysql_data`. Start the
shared stack and restore the dump into an empty database in its volume
`glossword_mariadb_data` before opening the site. The volumes are separate;
the shared stack does not migrate data automatically.

### Everyday commands

Run them from the repository root.

```sh
docker compose up -d                 # start the stack
docker compose stop                  # stop the containers, keep the data
docker compose logs -f php           # Apache access and error log
docker compose exec php bash         # shell in the PHP container
docker compose exec db mariadb -uglossword -pglossword glossword18   # MariaDB client
docker compose up -d --build php     # rebuild after changing Dockerfile or docker/php.ini
```

Back up and restore the database:

```sh
docker compose exec -T db mariadb-dump -uglossword -pglossword --single-transaction --routines --events --triggers --hex-blob glossword18 > backup.sql
docker compose exec -T db mariadb -uglossword -pglossword glossword18 < backup.sql
```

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
| `Dockerfile`                  | PHP image: `php:8.5.14-apache` with `mysqli`, `gd`, `mbstring`, `xmlreader`, `intl` |
| `entrypoint.sh`               | Makes `gw_temp/`, `gw_install/temp/` and `db_config.php` writable, then starts Apache |
| `docker/php.ini`              | PHP settings, copied into the image (rebuild after changes)             |
| `docker/000-default.conf`     | Apache virtual host; denies HTTP access to logs, SQL cache and backups  |
| `docker/config.user.inc.php`  | phpMyAdmin settings                                                     |
| `1.8/db_config.php`           | Glossword database and URL settings, written by the setup wizard        |

MariaDB and MySQL have different SQL behavior and default `sql_mode`
settings. Test changes against MariaDB 11.8 and MySQL 8 as well when MySQL
compatibility matters.

To use other host ports, change the `ports` entries in `docker-compose.yml`.
If you change the port of the `php` service after installation, also update
`$sys['server_host']` in `1.8/db_config.php`, because the application builds
absolute URLs from it.
