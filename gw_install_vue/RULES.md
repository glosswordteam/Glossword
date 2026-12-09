# Rules for the Vue installer (`gw_install_vue`)

These rules apply to the Vue-based installer only. They complement the root `AGENTS.md`; if they conflict, ask the maintainer.

## Architecture

- The frontend is Vue 3 with Tailwind CSS. Twig and other PHP template engines are not used.
- The backend is a simple REST API (JSON): steps, actions, progress.
- PHP owns installation logic, validation, and security. Vue is only the interface.
- The legacy installer in `1.8/gw_install/` stays untouched until the Vue installer replaces it. Reuse its SQL and XML data files instead of duplicating them.
- The Vue installer is a pilot for the main application: record every finding about hosting, size, and requirements, and decide the main application's stack from them.
- The backend is plain PHP with a small router. Do not use Symfony or another framework, and do not require Composer or a `vendor/` directory: clients often have only FTP and shared hosting. A full-framework rewrite is considered only if the whole application is rewritten.
- Build separate layers (router, request/response, database driver, action modules, state storage) with clear interfaces, so each layer can later be replaced by a framework component without changing the others.
- The installer must work from any directory without URL rewriting, a `public/` document root, or a writable cache directory.

## Security

- Every API request checks the installation lock on the server. Hiding the interface is not protection.
- The lock file is `1.8/gw_temp/install_lock.txt` (same as the legacy installer). It is created when the installation finishes successfully.
- Do not require users to delete the installer directory. Recommend deleting it as an extra measure only.
- Reinstallation is possible only after the lock is removed or through an explicit action.
- Intermediate state, including database credentials and the admin password, is stored on the server. Do not pass it between steps through the browser.
- Validate and sanitize all input on the server. Frontend validation is a convenience only.
- Do not describe how to exploit a vulnerability in commits, PRs, or comments (see `AGENTS.md`).

## Modular actions

- Installation actions are separate modules in a dedicated, trusted project directory. The list of actions is built automatically from that directory: adding a file adds the action without changes to the core installer.
- Load only trusted project files. Never load user-provided files.
- Including a module must not run anything. Execution happens only on an explicit API command.
- A module declares an identifier, title, description, phase, dependencies, a precondition check, and a run method.
- The action plan is deterministic: ordered by phase and dependencies, with a stable order for equal items.
- The API returns the plan (titles, order, dependencies, status) and Vue renders it from that response. Do not hardcode actions in the frontend.

## State and progress

- Execution status of every action is stored on the server.
- The progress bar shows real progress: actions run as separate short requests and Vue polls the status.
- The server checks step order and refuses to run an action twice at the same time.
- A failed installation can be retried or continued from the failed action.

## REST API

The API is a real REST API: resources, HTTP methods, and exact status codes. Version prefix: `/api/v1`.

| Request | Purpose | Success |
|---|---|---|
| `GET /status` | installed/locked state, current step | 200 |
| `GET /requirements` | environment checks | 200 |
| `POST /sessions` | start an installation, return the session and CSRF token | 201 |
| `PUT /sessions/current/settings/{database\|admin\|site}` | save settings of a step | 200 |
| `POST /database/checks` | check the database connection | 200 (`ok: true/false`) or 422 |
| `GET /plan` | actions, order, dependencies, statuses | 200 |
| `POST /actions/{id}/runs` | start an action | 202 |
| `GET /actions/{id}` | status and progress (polling) | 200 |
| `POST /finish` | create the lock and finish | 200 |

Status codes for errors:

- 400: malformed JSON or request.
- 403: wrong CSRF token or session.
- 404: unknown resource or action.
- 405: wrong method, with an `Allow` header.
- 409: wrong step order, action already running or done.
- 415: `Content-Type` is not `application/json`.
- 422: validation errors, with the list of fields.
- 423: installer is locked (checked on every request).
- 429: too many requests, especially database checks.
- 500/503: internal error or unavailable service; details only in the server log.

Rules:

- Errors use `application/problem+json` (RFC 9457): `type`, `title`, `status`, `detail`, and `errors[]` for 422. Never include SQL, file paths, or passwords.
- JSON only. The CSRF token is sent in a header. No CORS: same origin only.
- Send `Cache-Control: no-store` on all responses.
- Never return passwords in responses.
- Limit the request rate of database checks.
- Running an action is idempotent: a repeated request must not break the state.
- Routing goes through a single entry point (`api.php`). Take the path from `PATH_INFO`, and fall back to the `?route=` parameter. Pretty URLs must not be required.

## Themes

The installer is customized through themes. A theme changes the look only; Vue components, markup, texts, and logic are shared.

- Themes live in `themes/`. At first there is one theme, `default`. The format must allow more themes later.
- A theme folder contains `theme.json` (id, title, version, author, compatibility), `tokens.css` (CSS variables: colors, radii, fonts), optional `theme.css` (small extra styles), and `assets/` (logo, favicon, background).
- Tailwind colors and other tokens map to CSS variables (for example `primary: var(--gw-primary)`), so a theme changes `tokens.css` and the Vue classes stay the same.
- `GET /status` returns the active theme and the paths to its files. Vue loads `tokens.css` and `theme.css` and uses the theme logo and favicon.
- Fall back to the built-in `default` theme when the selected theme is missing or broken.
- A theme contains only CSS and images, never JavaScript (Content Security Policy and audit requirements).
- The server selects the theme from the trusted themes directory. Validate the theme name against `[A-Za-z0-9_-]`. Never take a path or a theme name from user input without this check.
- Themes must not override step logic, texts, or markup.
- The same `tokens.css` approach is intended for the main application. Migration of the legacy database/XML visual themes (`gw_silver`, `gw_brand`, etc.) is a separate task for the main application.

## Assets and offline use

- The release must not load scripts or styles from a CDN. Clients may have no internet access, and external scripts conflict with a Content Security Policy and with audits.
- Ship a prebuilt Tailwind CSS file and a local copy of Vue. The build runs only on the developer machine; clients do not need Node.js.
- The current prototype loads Vue and Tailwind from CDNs for demonstration only and must be replaced before real use.

## Prototype

- `actions.js` is mock data and not a module loader. The prototype does not call an API, validate fields, or change files or databases.
- Required-field validation is intentionally absent in the prototype; the real installer must validate on the server.

## Compatibility

- Code runs on PHP 8.5.x. The target database is MariaDB (the local stack uses MariaDB 11.8); this overrides the MySQL targets in `AGENTS.md` for the Vue installer. Do not rely on MySQL-only features.
- Connect through `mysqli`, which works with MariaDB. Requirement checks must compare MariaDB versions, not MySQL versions.
- MariaDB is the only supported database. PostgreSQL was considered and rejected: typical PHP hosting provides MariaDB/MySQL, and the whole application (SQL dialect, schema, import/export) depends on it.
- Keep database access in one place (a driver layer) and do not scatter SQL across action modules, so another driver can be added later if demand appears. Do not add other drivers now.

## Database driver and audit readiness

The application must pass a security audit in corporate networks. The legacy CodeIgniter-style layer builds SQL strings (`compile_binds()` with `mysqli_real_escape_string`) and has no native prepared statements or TLS, so the Vue installer gets a new driver layer.

- Pass values only through `mysqli::prepare` and `bind_param`. Never put values into SQL strings.
- Identifiers (database, table, prefix) cannot be bound: allow only `[A-Za-z0-9_]` from a strict whitelist and wrap them in backticks.
- Enable `mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)`. Log errors on the server and never show SQL or connection details to the user.
- Support optional TLS for the database connection (`mysqli::ssl_set`).
- Use only this driver for database access. Direct `mysqli_*` calls outside it are forbidden.
- Write `db_config.php` with restrictive permissions where possible (0600). Never put passwords in logs or API responses.
- Recommend a minimal-privilege database user for the application after installation (no `CREATE`/`DROP`).
- Do not replace the legacy driver in the main application until the new layer is proven in the installer.
- Preserve the stored data formats and the configuration file (`db_config.php`) produced by the legacy installer.
- Follow `AGENTS.md` code style. Keep code comments in English.

## Security baseline for the application

The Vue installer is a pilot for the main application, so these rules apply to both.

- Use OWASP ASVS level 2 as the security acceptance criterion.
- Never call `unserialize()` on untrusted data. Use JSON for data passed between requests and stored settings. Do not reproduce the legacy installer's `base64` + `serialize` transfer.
- When reading XML, disable external entities and network access. When extracting ZIP archives, verify that every output path remains inside the target directory (zip-slip). Do not fetch user-supplied URLs without an allow list.
- Send a strict Content Security Policy, `Strict-Transport-Security`, `X-Content-Type-Options`, `Referrer-Policy`, and a `frame-ancestors` directive.
- Session cookies use `HttpOnly`, `Secure`, and `SameSite`. Regenerate the session ID after login, protect against brute force, and enforce a password policy. Plan SSO (LDAP, OIDC, SAML) and MFA for corporate use.
- Keep secrets such as database credentials outside the web root or block direct access. Provide deny rules for Apache, nginx, and IIS.
- Module manifests declare version and compatibility. Use a checksum or signature and a stable events API. PHP does not sandbox module code; load only trusted modules.
- Version database migrations; take a backup before updates and define a rollback path.
- Centralize authorization, roles, and permissions.
- Behind a reverse proxy, trust `X-Forwarded-*` headers only from configured addresses.
- Record security events in an audit log without secrets, and rotate logs.
- Account for accessibility (WCAG) and privacy (GDPR), including data export/deletion and retention periods.
- Maintain a `SECURITY.md` with the vulnerability reporting process.

## Quality and delivery

- CI runs static analysis (PHPStan or Psalm), PHPCS for PER-CS, PHPUnit, secret scanning, `composer audit` and `npm audit` where applicable, and Playwright end-to-end tests.
- Specify the REST API in OpenAPI and test that the implementation matches the contract.
- Sign releases or publish checksums. Include lock files and a software bill of materials (SBOM).
