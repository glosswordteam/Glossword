Glossword
=========

Glossword is the software to create and publish online multilingual dictionary, glossary, or encyclopedia.

<http://glossword.biz/>

Stand-alone version with the latest updates.

Upgrading
---------

To update from 1.8.13:

1. Back up the database and the files.
2. Upload the 1.8.14 files.
3. Delete `gw_temp/install_lock.txt`, open `gw_install/index.php` and run
   **Update from 1.8.13 to 1.8.14**. It does not change the database
   structure or the visual themes.

To update from 1.8.12, run **Update from 1.8.12 to 1.8.13** first, then
delete `install_lock.txt` again and run **Update from 1.8.13 to 1.8.14**.
The 1.8.12 → 1.8.13 update imports the visual themes again.

The setup wizard of 1.8.14 updates only from 1.8.12 and 1.8.13. An
installation of 1.8.9, 1.8.10 or 1.8.11 must be updated to 1.8.12 first,
with the update scripts of the previous setup wizard. They are kept in the
Git history:

- [update_1.8.9-1.8.10.php](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.9-1.8.10.php)
- [update_1.8.10-1.8.11.php](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.10-1.8.11.php)
- [update_1.8.11-1.8.12.php](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.11-1.8.12.php)

To update from one of these versions:

1. Back up the database and the files.
2. Upload the 1.8.14 files.
3. Copy the update scripts you need, starting with your current version,
   into `gw_install/views/`. The setup wizard lists them on its first page.
4. Delete `gw_temp/install_lock.txt`, open `gw_install/index.php` and run
   the next update. Every update creates `install_lock.txt` again when it
   finishes, so delete the file before each next update.
5. When the installation is at 1.8.12, run **Update from 1.8.12 to 1.8.13**
   and then **Update from 1.8.13 to 1.8.14**.
6. Delete the copied update scripts from `gw_install/views/`.

Until `install_lock.txt` is created again, the site and the administration
panel redirect to the setup wizard.

Local development with Docker
-----------------------------

The repository includes a Docker Compose stack for local development.
It runs the application from the `1.8/` directory on PHP 8.5 with Apache,
with MySQL 5.7 and phpMyAdmin.

> **Development only.** The stack uses fixed passwords, opens phpMyAdmin
> without a login and makes the writable directories world-writable. Do not
> expose it to the internet or use it in production.

### Requirements

- Docker Engine with the Compose plugin (`docker compose`), or Docker Desktop.
- Free ports `8082` and `8182` on the host.
- An x86-64 host or emulation: the `mysql:5.7` image is published for
  `linux/amd64` only. On Apple silicon, Docker Desktop runs it through
  emulation.

### Services

| Service      | Container              | Address                 | Purpose                                   |
|--------------|------------------------|-------------------------|-------------------------------------------|
| `php`        | `glossword-php`        | <http://localhost:8082> | Glossword (PHP 8.5 + Apache)              |
| `mysql`      | `glossword-mysql`      | not published           | MySQL 5.7; data in volume `glossword_mysql_data` |
| `phpmyadmin` | `glossword-phpmyadmin` | <http://localhost:8182> | phpMyAdmin, signed in as `glossword`      |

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

1. Build the image and start the stack from the repository root:

   ```sh
   docker compose up -d --build
   ```

   The `php` and `phpmyadmin` services wait until MySQL reports healthy;
   on the first start this takes up to a minute.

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

### Everyday commands

Run them from the repository root.

```sh
docker compose up -d                 # start the stack
docker compose stop                  # stop the containers, keep the data
docker compose logs -f php           # Apache access and error log
docker compose exec php bash         # shell in the PHP container
docker compose exec mysql mysql -uglossword -pglossword glossword18   # MySQL client
docker compose up -d --build php     # rebuild after changing Dockerfile or docker/php.ini
```

Back up and restore the database:

```sh
docker compose exec -T mysql mysqldump -uglossword -pglossword --no-tablespaces glossword18 > backup.sql
docker compose exec -T mysql mysql -uglossword -pglossword glossword18 < backup.sql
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
| `docker-compose.yml`          | Services, ports, credentials and the MySQL volume                       |
| `Dockerfile`                  | PHP image: `php:8.5.13-apache` with `mysqli`, `gd`, `mbstring`, `xmlreader` |
| `entrypoint.sh`               | Makes `gw_temp/`, `gw_install/temp/` and `db_config.php` writable, then starts Apache |
| `docker/php.ini`              | PHP settings, copied into the image (rebuild after changes)             |
| `docker/000-default.conf`     | Apache virtual host; denies HTTP access to logs, SQL cache and backups  |
| `docker/config.user.inc.php`  | phpMyAdmin settings                                                     |
| `1.8/db_config.php`           | Glossword database and URL settings, written by the setup wizard        |

MySQL runs with the default settings of the `mysql:5.7` image, as most
hosting providers do. The default `sql_mode` includes `ONLY_FULL_GROUP_BY`
and `STRICT_TRANS_TABLES`, so queries that fail on a typical production
server also fail locally. Do not relax `sql_mode` to make a query work; fix
the query instead.

To use other host ports, change the `ports` entries in `docker-compose.yml`.
If you change the port of the `php` service after installation, also update
`$sys['server_host']` in `1.8/db_config.php`, because the application builds
absolute URLs from it.
