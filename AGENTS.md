# AGENTS.md — Glossword Developer Guide for AI Agents

This file provides context and working rules for AI coding assistants contributing to the Glossword project.

---

## Project Overview

Glossword is a PHP-based glossary/dictionary compiler.

- **Runtime target:** the latest PHP 8.5.x release line; all new code must run on PHP 8.5.x
- **Database target:** MariaDB 11.8 (local development stack), compatible with MySQL 8

The application release version is defined in `1.8/version.php`. Installer
metadata and update scripts must read it rather than duplicate the current
release number.

The version badge in `README.markdown` must show the release version of the
branch (for example, `1.8.15` on `1.8.15-dev`). Use a static Shields badge
and update it in the same change as `1.8/version.php`. Do not use the GitHub
latest-release badge for this purpose: it can show a different branch's release.

---

## Version Branch and Release Version Bump

When starting development of a new release, create a branch named
`1.8.<NN>-dev` (for example `1.8.18-dev`) from `master`, then bump the
release version to `1.8.<NN>` in the same commit. The full checklist:

1. `1.8/version.php` — set the new release version. This is the single
   source of truth; the installer reads it, do not duplicate the number
   anywhere else.
2. `1.8/gw_install/views/update_1.8.9-current.php` — append the previous
   release version (`1.8.<NN-1>`) to the `$sources` array. The update target
   is computed as the last source plus one patch and validated against
   `1.8/version.php`, so no other change is required in the updater. Its
   steps are idempotent; updating from the immediately previous release
   reuses the same flow.
3. `1.8/gw_install/xml/visual-themes_*.xml` — set `version="1.8.<NN>"` in
   every bundled visual theme file.
4. `README.markdown` and all translations `translations/README.{es,ka,lt,ru}.md`
   — update: the version badge, the "Latest release" and "Download source"
   links, the install step 1 download link, the update wizard paragraph (set
   the upper bound of the supported source version range to the previous
   release, e.g. "from 1.8.9 through 1.8.<NN-1>", and change "Update from
   1.8.9 to 1.8.<NN>"), the Intelligence theme import paragraph (set the
   upper bound of its source range to the previous release), and the release
   notes link. Write source versions as a range, not as a list of every
   release.

Do not change:

- Historical version comments in code (`// 1.8.<NN>: ...` in the updater,
  libraries, and add-ons) — they mark the release that introduced the change.
- Installer locale files (`1.8/gw_install/locale/*`) — they contain phrases
  only, never the release version.
- `1.8/gw_install/views/welcome_.php` — it discovers update views by globbing
  `views/update_1*.php`, so no registration is needed.

Validation before committing: `php -l` on `1.8/version.php` and
`1.8/gw_install/views/update_1.8.9-current.php`; a grep for the previous
version number must return only source-version lists and historical
comments. Commit with the `glosswordteam <team@glossword.biz>` identity
(see Agent Response Rules).

---

## Agent Response Rules

- Respond to the user in Russian unless explicitly asked otherwise.
- Keep code comments, commit messages, and Pull Request titles/descriptions in English.
- Do not track or commit files from `/docs/` into git (the directory is ignored for local notes).
- When analyzing code, explain risks, edge cases, and possible decomposition.
- Prefer minimal, localized, and backward-compatible changes over broad rewrites.
- Preserve existing project conventions unless the task explicitly requires changing them.
- For Glossword commits, use only `glosswordteam <team@glossword.biz>` as both author and committer. Verify both identities before pushing.
- Always run all available tests and checks independently before creating a Pull Request, including PHP syntax checks (`php -l`), functional/migration checks on the local Docker stack when relevant, and CI security checks (such as Semgrep from `.github/workflows/security.yml`). Do not open a PR until all checks pass.

---

## Code Style

- Follow **PER-CS 2.0.0** PHP coding standard.
- Use **short array syntax** `[]` instead of `array()`.
- Use `snake_case` for local variables and function/method arguments.
- Use `snake_case` with the `gw_` prefix for global functions and legacy-style global methods.
- Prefix private properties and methods with `_`, for example `_data`, `_build()`.
- Keep all code, SQL, and template comments strictly in **English**.
- Add or update brief PHPDoc blocks for methods that are changed or introduced.

## Localization Rules

- Never hardcode user-facing phrases (labels, buttons, notifications, status or error messages) in PHP, HTML, templates, or JavaScript.
- Always resolve UI text through the translation module:
  - In application code (`1.8/`): use `$oL->m('<key>')` / `$this->oL->m('<key>')` (or `{l:<key>}` in templates) and add the new phrase key to **all** supported locales in `1.8/gw_locale/{en,ru,es,ka,lt}-utf8/`.
  - In installer and updater views (`1.8/gw_install/`): use `$this->oTkit->_(<id>, ...)` and add the new phrase ID to **all** supported installer locales in `1.8/gw_install/locale/{english,russian,spanish,georgian,lithuanian}-gwinstall-global.php` (updating the phrase count in the matching `.txt` metadata files).

---

## Legacy Compatibility Rules

- All code must remain executable on the latest PHP 8.5.x release line.
- Do not use syntax or built-in functions unavailable in PHP 8.5.x.
- Prefer changes that stay compatible with the newest PHP 8.5.x patch releases.
- Do not replace project-specific legacy conventions with framework-style abstractions unless explicitly requested.
- Preserve backward compatibility in public behavior, URL parameters, request keys, and storage-related structures unless the task explicitly requires changing them.
---

## Domain Entities

The main domain entities used in Glossword include constants and targets for dictionaries, terms, topics, users, visual themes, virtual keyboards, custom pages, custom alphabetical indexes, abbreviations, and admin menu management.

| Entity | Project target/key |
|---|---|
| Dictionary topics | `topics` |
| Dictionaries | `dicts` |
| Terms | `terms` |
| Users | `users` |
| Virtual keyboards | `virtual-keyboards` |
| Visual themes | `visual-themes` |
| Alphabetical indexes | `custom-az` |
| Custom pages | `custom-pages` |
| Admin menu items | `menumanager` |
| Abbreviations | `abbr` |

---

## Directory Structure

The repository has a legacy-oriented layout, with the main application code in `1.8/` and environment/container files at repository root .

- `1.8/` — main application source code for the current Glossword branch.
    - This directory contains the legacy PHP application, business logic, admin/frontend handlers, libraries, templates, and feature-specific code.
    - Most application-level code changes should happen here.

- `docker/` — Docker-related helper files and environment-specific container assets .
- `Dockerfile` — base container definition for the project runtime .
- `entrypoint.sh` — container startup script .
- `docker-compose.yml` — main local development stack definition .
- `docker-compose.override.yml` — local override for development-specific adjustments .
- `README.markdown` — top-level repository notes .

### Structure inside `1.8/`

The internal structure of `1.8/` follows a legacy application layout. When documenting or changing code, use the following responsibility areas as guidance:

- bootstrap/config files — global constants, initialization, environment setup, backward-compatibility definitions
- libraries/core classes — reusable low-level classes and shared infrastructure
- feature-specific legacy handlers and modules — admin/frontend target-specific code
- templates/views — rendering layer and HTML output
- maintenance/import/export tools — technical scripts related to data processing and project maintenance

### Directory Conventions for AI Agents

- Prefer minimal and localized changes inside the existing directory layout.
- Do not move legacy files between directories unless the task explicitly requires restructuring.
- When adding new reusable code, place it near the existing responsibility area instead of creating a new top-level structure.
- If a directory has mixed responsibilities because of legacy history, preserve the current organization and improve it incrementally.

### Change Placement Rules

- PHP application logic usually belongs inside `1.8/`.
- Runtime and container changes usually belong in root files or `docker/`.
- Do not duplicate constants or routing identifiers across files; reuse existing central definitions.
- When new actions or targets are required, add them next to existing ones and keep naming consistent.
- Use existing URL helpers and constants instead of inventing new routing schemes unless the task explicitly requires routing redesign.
- Do not edit PHP files in `1.8/gw_install/temp/`; these are generated compiled-template output. Make changes in the original template/source files instead.
- The `gw_admin` JavaScript template is in `1.8/gw_temp/t/gw_admin/scripts.js` and is also embedded in `1.8/gw_install/xml/visual-themes_gw_admin_2012-09[Sep]-30.xml`. When changing this script, update both copies so the live template and installer remain in sync.

---

## Stability and "Handle with Care" Areas

This is an actively maintained legacy project. Almost everything can be changed, but some areas should be treated as stable protocol and modified only with a clear reason.

**Handle with care:**

- License headers and copyright notices.
- Core constants for actions, targets, and DB table names (`GWA*`, `GWT*`, `TBL_*`, etc.).
- Dictionary field definitions and their numeric keys, because they are part of a stable storage/import-export format.
- Existing URL parameter conventions such as `a`, `t`, `tid` / `GW_TARGET_ID`, `w1`, `w2`.
- Environment and Docker configuration files in repository root .
- Historical version markers and legacy comments tied to previous releases.

If these areas are changed, there must be a clear reason such as protocol redesign, migration work, or explicit human review.

**Usually safe to refactor in normal tasks:**

- Internal helper methods and private functions.
- Replacing old array syntax with `[]`.
- Replacing manual table prefix concatenation with `gw_get_tbl_name()`.
- Removing duplication by extracting private helper methods.
- Improving PHPDoc, comments, and local variable naming without changing external behavior.

---

## Architecture Conventions

- Use `gw_get_tbl_name('<table_name>')` instead of `$this->sys['tbl_prefix'].'<table_name>'`.
- `$this->gw_this['vars']` is already normalized, filtered, and validated; do **not** re-normalize it and do **not** re-apply defaults in business code.
- SQL queries must be compatible with MariaDB 11.8 and MySQL 8.
- Inside loops over DB result rows, do **not** add redundant key existence checks for columns that are already selected by the query.
- Preserve existing public API names, request keys, and protocol-level parameter names unless the task explicitly requires changing them.

### Included Add-on Action Files

- Action files in `1.8/gw_addon/<target>/` (for example `dicts_add.inc.php`) are included inside a method of the matching `gw_addon_*_admin` class declared in the same directory's `*_admin.php`.
- Every included file in that context (including nested includes such as `settings_maintenance_*.inc.php`, `terms/export-*/index.inc.php`, and `users_edit-own.inc.php`) must declare the type of `$this` at the top of the file, right after the `IN_GW` guard and the `Included from $oAddonAdm->alpha();` comment:
  ```php
  /** @var gw_addon_dicts_admin $this */
  ```
- Keep the annotation at the top of the file so code added later is also covered; do not place it in the middle of the file.
- Use the class declared in the matching `*_admin.php`. Some class names differ from the directory name: `topics` → `gw_addon_topic_admin`, `virtual-keyboards` → `gw_addon_vkbd_admin`, `visual-themes` → `gw_addon_visual_themes_admin`.

### `$this->gw_this` Structure

- `$gw_this` is a global associative array that stores project-wide runtime variables, settings, and internal structures.
- Inside classes, it is accessed through `$this->gw_this`.

Key points:

- `$gw_this['vars']` is a filtered and validated copy of `$_REQUEST`.
- In class code, request data must be read through `$this->gw_this['vars']`, not directly from `$_GET`, `$_POST`, or `$_REQUEST`.
- Values in `$this->gw_this['vars']` are already prepared for application use, including normalization and defaults where applicable.
- Other keys in `$gw_this` may contain routing context, user/session-related runtime state, language/theme-related values, and module/addon-specific structures.
- `$gw_this` is not a generic place for new ad-hoc data; new keys should be introduced only when justified at architecture level.

Guidelines:

- Treat `$this->gw_this` as read-only in most class-level code unless working on bootstrap/core initialization logic.
- When adding new request parameters, ensure validation and normalization happen before values are placed into `$gw_this['vars']`.
- Prefer reading shared per-request context from `$this->gw_this` instead of introducing new globals.

---

## Database Conventions

- SQL must be compatible with MariaDB 11.8 and MySQL 8.
- Avoid MySQL-8-only syntax unless the task explicitly requires it and compatibility impact is addressed.
- Reuse the project's existing DB helpers and query style instead of introducing a parallel DB access approach.
- Keep schema-related assumptions compatible with legacy import/export and dictionary field definitions.
- When adding a new database table, update **all** lifecycle touchpoints in the same change:
  - Fresh installation schema: `1.8/gw_install/sql/install-structure.sql` (and `install-data.sql` if seed rows are required).
  - Upgrade path: `1.8/gw_install/views/update_1.8.9-current.php`.
  - Uninstaller: add the table to `$ar_tables` in `1.8/gw_install/views/uninstall_.php`.
  - Database backup: add the table to `gw_backup()` in `1.8/gw_addon/settings/settings_maintenance_8.inc.php` (and handle special restore requirements such as `NO_AUTO_VALUE_ON_ZERO` in `gw_export_sqltable()` when needed).
  - Dictionary/term maintenance: if the table stores `id_dict` or `id_term` references, also update dictionary removal (`dicts_remove.inc.php`), cleanup (`dicts_clean.inc.php`), merge (`settings_maintenance_5.inc.php`), ID change (`settings_maintenance_10.inc.php`), and term move (`terms_edit.inc.php`).

---

## Naming and Refactoring Notes

- Preserve existing public API names, array keys, and request parameter names unless the task explicitly includes protocol refactoring.
- Prefer local cleanup and wrapper/helper methods over mass renaming in legacy code.
- Keep global helper naming consistent with existing `gw_` conventions.
- Do not perform broad stylistic rewrites in unrelated files.

---

## Security

- Always validate and sanitize user input before use.
- Use the project's existing SQL abstraction and proper escaping/parameter handling consistently.
- Be aware of XSS risks when outputting user-supplied data into HTML.
- Be careful with request parameters reused in URLs, SQL, HTML attributes, and JavaScript contexts.
- When refactoring legacy code, check whether the existing behavior relies on implicit trust boundaries and make such risks explicit.

### Disclosure in Public Texts

The repository is public. Commit messages, PR descriptions, release notes, changelogs and code comments must not explain how to exploit a vulnerability.

- Describe a security fix by what the code now does, for example "Accept only 32-char hex session IDs; escape the ID in SQL queries".
- Do not name the vulnerability class with its entry point or impact, for example "pre-auth SQL injection via `sid`" or "login without a password".
- Do not include payloads, proof-of-concept requests, or steps to reproduce an attack.
- Keep exploitation details in private channels only: chat with the maintainer, or local files that are not tracked.

---

## When Reviewing or Writing Code

- Suggest decomposition opportunities where they improve readability and maintenance.
- Note best-practice alternatives for similar tasks, but keep recommendations compatible with the current project architecture.
- Preserve existing comments where possible; fix inaccuracies, grammar, and outdated wording when editing nearby code.
- Flag potential security vulnerabilities and backward-compatibility risks.
- Prefer small, reviewable changes over large rewrites.

---

## Environment

The repository includes Docker-based local environment files at the top level, while the main application source code lives in `1.8/`.

- `docker-compose.yml` / `docker-compose.override.yml` — local development stack
- `Dockerfile` and `entrypoint.sh` — container runtime setup
- `docker/` — helper files for containerized environment
- `1.8/` — main legacy application source code
