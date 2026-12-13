<p align="center">
  <a href="../README.markdown">English</a> | Español | <a href="README.ka.md">ქართული</a> | <a href="README.lt.md">Lietuvių</a> | <a href="README.ru.md">Русский</a>
</p>

Glossword
=========

Glossword es una aplicación gratuita y autoalojada para crear y publicar
diccionarios multilingües, glosarios y enciclopedias. Su panel de
administración web permite gestionar términos, temas y traducciones, además
de personalizar el aspecto del sitio con temas visuales.

- Última versión: [1.8.16](https://github.com/glosswordteam/Glossword/releases/tag/1.8.16)
- Descargar el código fuente: [archivo ZIP 1.8.16](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.16.zip)

El archivo de código fuente contiene todo el repositorio. La aplicación
independiente está en `1.8/`; sube el **contenido** de ese directorio a la
raíz de documentos de tu sitio web.

Requisitos
----------

- PHP 8.5.x con las extensiones `mbstring`, `mysqli`, `xml` y `gd`.
- MariaDB 11.8 (usado en el desarrollo local) o MySQL 8.0.
- Un servidor web configurado para ejecutar PHP y permisos para que el
  instalador y la aplicación escriban sus archivos de configuración y
  temporales.

Instalación
-----------

1. Descarga y extrae el [archivo de código fuente de la última versión](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.16.zip).
2. Sube el contenido del directorio `1.8/` a la raíz de documentos de tu sitio.
   No expongas la raíz del repositorio como sitio web.
3. Crea una base de datos MySQL vacía y un usuario con permisos para crear y
   actualizar tablas.
4. Abre `https://tu-dominio.example/gw_install/index.php` y sigue el asistente.
   Introduce los datos de la base de datos y crea la cuenta de administrador
   cuando se solicite.
5. Al terminar la instalación, comprueba que exista
   `gw_temp/install_lock.txt`. Este archivo impide volver a ejecutar el
   asistente de instalación.

Actualización
-------------

Antes de descomprimir la nueva versión, activa el modo de mantenimiento en el
servidor web. Restringe el acceso al asistente al operador mientras esté
desbloqueado. Glossword no crea ni exige copias de seguridad: el operador
gestiona las copias y la recuperación fuera de la aplicación con las
herramientas que prefiera.

El asistente de instalación de 1.8.16 actualiza directamente las versiones
**1.8.12**, **1.8.13**, **1.8.14** y **1.8.15**. Comprueba el esquema de la
base de datos y aplica solo los cambios que faltan, por lo que se puede
actualizar directamente a 1.8.16:

1. Sube los archivos de 1.8.16, conservando `db_config.php` y tus archivos
   personalizados.
2. Elimina `gw_temp/install_lock.txt`.
3. Abre `gw_install/index.php` y ejecuta **Update from 1.8.12 to 1.8.16**.
   Inicia sesión con una cuenta de administrador cuando se solicite y continúa
   hasta que el asistente indique que ha finalizado. Hasta que termine la
   actualización, la versión de la base de datos no cambia y la aplicación no
   se inicia. Si se interrumpe, vuelve a abrir el asistente para continuar
   desde el último paso guardado.
4. Cuando termine la actualización, confirma que se haya creado de nuevo
   `gw_temp/install_lock.txt`.

Al actualizar desde **1.8.12**, el asistente vuelve a importar los temas
visuales, por lo que se sobrescriben las personalizaciones de esos temas. Al
actualizar desde **1.8.13**, **1.8.14** o **1.8.15**, se conservan los temas
públicos y solo se actualizan las plantillas y recursos modificados de
`gw_admin`.

Las versiones anteriores deben actualizarse primero a 1.8.12. Los scripts de
actualización de 1.8.9, 1.8.10 y 1.8.11 están disponibles en el
[historial de Git](https://github.com/glosswordteam/Glossword/tree/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views):

- [De 1.8.9 a 1.8.10](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.9-1.8.10.php)
- [De 1.8.10 a 1.8.11](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.10-1.8.11.php)
- [De 1.8.11 a 1.8.12](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.11-1.8.12.php)

Copia los scripts necesarios, en orden, en `gw_install/views/`. Para cada
actualización, elimina `gw_temp/install_lock.txt`, abre `gw_install/index.php`
y ejecuta la siguiente actualización. Cuando llegues a 1.8.12, elimina los
scripts copiados y ejecuta la actualización de 1.8.12 a 1.8.16.

Ayuda y personalización
----------------------

Para obtener ayuda con la instalación o la personalización, o para informar
de un problema, abre un [issue](https://github.com/glosswordteam/Glossword/issues).
Incluye las versiones de Glossword, PHP y MySQL, los pasos para reproducir el
problema y cualquier mensaje de error pertinente. No publiques contraseñas,
credenciales de bases de datos ni otra información privada.

Consulta las [notas de la versión 1.8.16](https://github.com/glosswordteam/Glossword/releases/tag/1.8.16)
para ver los cambios de esta versión.

Desarrollo local con Docker
---------------------------

El repositorio incluye dos configuraciones de Docker Compose para el desarrollo
local: `docker-compose.yml` y `docker-compose.macos.yml`. Ambas ejecutan la
aplicación desde `1.8/` con PHP 8.5 y Apache, y usan `mariadb:11.8` para el
servicio de base de datos `db`, junto con phpMyAdmin.

> **Solo para desarrollo.** La configuración usa contraseñas fijas, abre
> phpMyAdmin sin iniciar sesión y permite escritura a todos en los
> directorios modificables. No la expongas a Internet ni la uses en producción.

### Requisitos

- Docker Engine con el complemento Compose (`docker compose`) o Docker Desktop.
- Puertos `8082` y `8182` disponibles en el equipo anfitrión.
- La configuración predeterminada funciona en x86-64 y Apple silicon. La
  configuración de macOS sigue disponible para las instalaciones que ya la usan.

### Servicios

| Servicio | Contenedor | Dirección | Propósito |
|---|---|---|---|
| `php` | `glossword-php` | <http://localhost:8082> | Glossword (PHP 8.5 + Apache) |
| `db` | `glossword-db` | no publicado | MariaDB 11.8; datos en el volumen `glossword_mariadb_data` |
| `db` (macOS) | `glossword-macos-db` | no publicado | MariaDB 11.8; datos en el volumen `glossword_macos_mysql_data` |
| `phpmyadmin` | `glossword-phpmyadmin` | <http://localhost:8182> | phpMyAdmin, con sesión iniciada como `glossword` |

Credenciales de base de datos creadas por la configuración:

| Parámetro | Valor |
|---|---|
| Host | `db` |
| Base de datos | `glossword18` |
| Usuario | `glossword` |
| Contraseña | `glossword` |
| Contraseña de root | `root` |

El directorio `1.8/` se monta en el contenedor en `/var/www/html`, por lo que
los cambios en archivos PHP y plantillas surten efecto sin reconstruir la
imagen.

### Primer inicio

1. Compila la imagen e inicia **una** configuración desde la raíz del
   repositorio:

   Configuración estándar:

   ```sh
   docker compose up -d --build
   ```

   Apple silicon (Mac con procesador M):

   ```sh
   docker compose -f docker-compose.macos.yml up -d --build
   ```

   Los servicios `php` y `phpmyadmin` esperan a que la base de datos esté
   disponible; el primer inicio puede tardar hasta un minuto.

2. Abre <http://localhost:8082>. Si la aplicación aún no está instalada, se
   te redirigirá al asistente (`/gw_install/index.php`).

3. Completa el asistente:

   - Elige **New installation** y acepta la licencia.
   - **Configuración de la base de datos:**
     - **Database host:** `db`. El asistente sugiere `localhost`, que no
       funciona en Docker.
     - **Database username / password:** `glossword` / `glossword`.
     - **Table prefix:** `gw_`.
     - **Install sample data:** opcional; añade términos de ejemplo.
     - **Database name:** conserva **Use an existent database** con
       `glossword18`. El usuario `glossword` no tiene permiso para crear bases
       de datos.
   - El asistente se conecta a la base de datos y comprueba los requisitos de
     PHP y los permisos de escritura.
   - **Cuenta de administrador:** establece el nombre de usuario, la
     contraseña y el correo electrónico. Conserva el host del servidor
     (`localhost:8082`) y deja la ruta vacía.

4. Al finalizar, el asistente escribe `1.8/db_config.php` y crea
   `1.8/gw_temp/install_lock.txt`, que desactiva el asistente. Ambos archivos
   pertenecen a la instalación local y Git los ignora. Abre
   <http://localhost:8082> para el sitio y
   <http://localhost:8082/gw_login.php> para el panel de administración.

Si usas `docker-compose.macos.yml`, añade `-f docker-compose.macos.yml`
después de `docker compose` también en los comandos siguientes.

### Comandos habituales

Ejecuta estos comandos desde la raíz del repositorio.

```sh
docker compose up -d                 # iniciar los contenedores
docker compose stop                  # detenerlos y conservar los datos
docker compose logs -f php           # registros de acceso y errores de Apache
docker compose exec php bash         # abrir una shell en el contenedor PHP
docker compose exec db mariadb -uglossword -pglossword glossword18   # cliente MariaDB
docker compose up -d --build php     # reconstruir tras cambiar Dockerfile o docker/php.ini
```

Crear y restaurar una copia de seguridad de la base de datos:

```sh
docker compose exec -T db mariadb-dump -uglossword -pglossword --no-tablespaces glossword18 > backup.sql
docker compose exec -T db mariadb -uglossword -pglossword glossword18 < backup.sql
```

### Empezar de cero

Para eliminar los contenedores y el volumen de la base de datos y volver a
instalar:

```sh
docker compose down -v
rm 1.8/gw_temp/install_lock.txt
docker compose up -d
```

Después, vuelve a ejecutar el asistente como se describe en [Primer inicio](#primer-inicio).

### Archivos de configuración

| Archivo | Propósito |
|---|---|
| `docker-compose.yml` | Servicios, puertos, credenciales y volumen MariaDB |
| `docker-compose.macos.yml` | Configuración para Apple silicon con MariaDB 11.8 |
| `Dockerfile` | Imagen PHP: `php:8.5.13-apache` con `mysqli`, `gd`, `mbstring`, `xmlreader` |
| `entrypoint.sh` | Permite escritura en `gw_temp/`, `gw_install/temp/` y `db_config.php`, luego inicia Apache |
| `docker/php.ini` | Configuración de PHP, copiada a la imagen (reconstruir tras cambios) |
| `docker/000-default.conf` | Host virtual de Apache; bloquea el acceso HTTP a registros, caché SQL y copias |
| `docker/config.user.inc.php` | Configuración de phpMyAdmin |
| `1.8/db_config.php` | Configuración de base de datos y URL de Glossword, escrita por el asistente |

MariaDB y MySQL difieren en el comportamiento de SQL y en los valores
predeterminados de `sql_mode`. Si necesitas compatibilidad con MySQL, prueba
también los cambios en MariaDB 11.8 y MySQL 8.

Para usar otros puertos del equipo anfitrión, cambia las entradas `ports` del
archivo Compose que utilices (`docker-compose.yml` o
`docker-compose.macos.yml`). Si cambias el puerto del servicio `php` después
de la instalación, actualiza también `$sys['server_host']` en
`1.8/db_config.php`, ya que la aplicación genera URL absolutas a partir de
ese valor.
