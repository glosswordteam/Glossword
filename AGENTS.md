# AGENTS.md — Glossword Developer Guide for AI Agents

Context and working rules for AI coding assistants. Rules below apply to every
task. The release-bump checklist is separate: read
`.github/release-version-bump.md` only when starting a new release.
Read `.github/security-checklist.md` before you write or review code that touches
a mutating action, request data, SQL, HTML output, uploads, file paths, XML,
serialized data, sign-in, redirects, or CI.

## Project

Glossword is a PHP glossary compiler. No framework, no Composer, no Node.

- Runtime: PHP 8.5. Do not use syntax or built-ins absent from that line.
- Database: MariaDB 11.8 in the local stack; SQL must also run on MySQL 8.
  No MySQL-8-only syntax unless the task requires it and says so.
- Release version: `1.8/version.php` only. Do not copy it into installer PHP.
- Application code is `1.8/`. Do not expose the repository root as the site.
- `1.9/` is the archived Joomla 1.6 module, not the next application version.
  Do not port 1.8 features there. CI still scans it.
- Local stack: `docker-compose.yml`, `Dockerfile`, `entrypoint.sh`, `docker/`.
  See `README.markdown`. Fixed passwords; development only.

## Working rules

- Reply to the user in Russian unless asked otherwise.
- Code comments, commit messages, and pull request titles and descriptions are English.
- Keep changes minimal, local, and backward-compatible. No drive-by renames,
  no moving legacy files, no new top-level directories.
- New and edited code follows PER-CS 2.0.0. Do not reformat unrelated legacy
  code in the same file to match it.
- New PHP files under `1.8/` copy the GPL header from a neighboring file and
  start with `if (!defined('IN_GW')) { die('<!-- Not in App -->'); }`.
- Do not commit `docs/`, `1.8/docs/`, `1.8/db_config.php`, `1.8/gw_temp/`
  (except already tracked files, such as the bundled themes in
  `1.8/gw_temp/t/<theme>/`), or
  `1.8/gw_temp/install_lock.txt`.
- Commits use `glosswordteam <team@glossword.biz>` as both author and
  committer. Check both before pushing.
- There is no automated test suite. Do not invent PHPUnit. Before a pull
  request, run `php -l` on changed PHP files and, when the change affects
  schema or behavior, check it on the local Docker stack. Semgrep, gitleaks,
  and Trivy live in `.github/workflows/security.yml`; run them locally only
  for a security change, and only if those tools are installed.

## Style

- Short array syntax `[]`.
- `snake_case` for locals and arguments.
- `gw_` prefix for global functions and legacy global methods.
- `_` prefix for private properties and methods (`_data`, `_build()`).
- Comments in code, SQL, and templates are English.
- Add or update a short PHPDoc block on methods you add or change.
- Fix inaccurate comments next to an edit. Do not rewrite unrelated ones.

Do not change public names, request keys, URL parameters, or storage formats
unless the task is a protocol change. Prefer a local helper over a mass rename.

## Localization

Never hardcode user-facing text in PHP, HTML, templates, or JavaScript.

- Application: `$oL->m('<key>')` / `$this->oL->m('<key>')`, or `{l:<key>}` in
  templates. The application reads phrases from the database (`pid`, `tvs`).
  Add, change, or remove a phrase in all five bundled translations
  `1.8/gw_install/xml/tvs_{en,ru,es,ka,lt}-utf8.xml`; entries are sorted by
  key and carry the topic of the neighboring phrases. New keys are descriptive
  strings (`term_publish`), not new numeric ids. After a change, run the
  updater on the local stack: it detects changed files and imports them.
- `1.8/gw_locale/<locale>/` holds only `stop_words.php` (search) and
  `custom.php` (phrases of the site owner for the public pages). Do not add
  phrase files there.
- Phrases are read from the database on every request, without a cache, so an
  edit or an import is visible at once. This is deliberate: reading all phrases
  of a language takes about 1.7 ms, and the former PHP files took 1.1 ms. Do
  not add a phrase cache unless the task asks for it.
- Installer (`1.8/gw_install/`): `$this->oTkit->_(<id>, ...)`. Add the id to
  every `1.8/gw_install/locale/{english,russian,spanish,georgian,lithuanian}-gwinstall-global.php`
  and update the phrase count in the matching `.txt` file.

## Routing and add-ons

Constants for actions, targets, and tables are in `1.8/inc/constants.inc.php`
(`GW_ACTION` / `GW_A_*`, `GW_TARGET` / `GW_T_*`, `TBL_*`). Add a new action or
target next to the existing ones. Do not invent a parallel router.

| Entity | Target |
|---|---|
| Topics | `topics` |
| Dictionaries | `dicts` |
| Terms | `terms` |
| Users | `users` |
| Virtual keyboards | `virtual-keyboards` |
| Visual themes | `visual-themes` |
| Alphabetical indexes | `custom-az` |
| Custom pages | `custom-pages` |
| Admin menu | `menumanager` |
| Abbreviations | `abbr` |
| Language translations | `tvs` |
| Interface languages | `languages` |

Also present: `settings`, `log-search`, `gw_feedback`, `maintenance`.

Included files in `1.8/gw_addon/<target>/` run inside a method of the
`gw_addon_*_admin` class in that directory's `*_admin.php`. After the `IN_GW`
guard and the `Included from $oAddonAdm->alpha();` comment, declare `$this`:

```php
/** @var gw_addon_dicts_admin $this */
```

Keep that annotation at the top of the file. Class names that do not match the
directory: `topics` → `gw_addon_topic_admin`, `virtual-keyboards` →
`gw_addon_vkbd_admin`, `visual-themes` → `gw_addon_visual_themes_admin`.

A new mutating action must repeat the permission check used by the neighboring
action in that add-on (`$this->oSess->is('is-...')` / `ar_permissions`).
Denial uses an existing locale phrase (`reason_13` and the add-on's own
messages), not a new hardcoded string. A mutating action with no permission
check is a defect.

## Addon screens

Edit, add, and browse screens share one behavior across add-ons.

- Edit form (`*_edit.inc.php` / add-on edit form): set
  `$oForm->Set('isButtonQuickSave', 1)` and pass
  `$oForm->get_header_quick_save()` as the header action to
  `gw_get_form_title_nav()`. It returns the yellow Quick save button
  (`$oForm->get_button('quicksave', 'submitok')`) wrapped for the header, or an
  empty string when the flag is off. Quick save is never rendered at the
  bottom of a form; `gwForms::Output()` does not add it. Bottom buttons are
  Cancel, Remove (edit), and Save.
- Add form: no header button and no Quick save. Leave `isButtonQuickSave` at
  its default `0` and call `gw_get_form_title_nav($title, '')`. Only the bottom
  Cancel and Save are shown.
- Bottom Save is a normal POST-redirect-GET. The save handler redirects to the
  list with `note_afterpost`: `3_save` / `1332` for edits, `2_success` for
  adds. Do not add per-entity created keys.
- Quick save is an AJAX submit marked with `data-quick-save="1"`. The button is
  a `<button class="btn submitok btnsubmit">` (top yellow Quick save) with a
  `<span class="gw-spinner">`. `gw_quick_save_wait()` adds `is-waiting`, the
  spinner shows, and the result appears as a floating toast. Do not add
  `.submitquicksave` styles. `.btn.btnsubmit` gives a button the width and
  padding of an input submit; `.btn.submitok` is the yellow variant.
- Admin notices: `gw_admin.php` renders `note_afterpost` / `error_afterpost`
  from the request as a floating toast. Add-ons put the notice text in the URL;
  do not add per-page toast code over `v:note_afterpost`. A validation error
  that re-renders the form sets `v:note_afterpost` with
  `gw_toast($text, false)`; never use the old `gw_get_note_afterpost()` banner.
- Row Remove links in lists (`gw_get_thread_pages()` in
  `1.8/inc/func.catalog.inc.php` for topics and custom pages) must not use
  JavaScript `confirm()` or `isConfirm=1`. Link to the edit screen
  confirmation (`a=edit&...&remove=1`), which renders the `gwConfirmWindow`
  Remove screen. If removal is unavailable (no permission, topic with
  dictionaries where `int_items > 0`), show `<del>Remove</del>`.
- Remove and clean handlers redirect to the list with `note_afterpost`: a
  specific deleted/cleared key when one exists, otherwise the universal
  `2_success` message. Add a new key in all five locales (see Localization).

## Request data, URLs, output

- Read request data from `$this->gw_this['vars']`. Not from `$_GET`, `$_POST`,
  or `$_REQUEST` in add-on or included-file code.
- Those values are already filtered. Do not normalize them again or re-apply
  defaults in business code.
- New request keys must be validated before they are stored in `vars`.
  Do not hang ad-hoc keys on `$gw_this`.
- Build admin URLs with `$this->oUrlBuilder` or the existing helpers that use
  `GW_*` constants. Do not invent a query scheme.
- A link that changes state (toggle, move, delete, start a task) includes
  `gw_csrf_url_param()` or `GW_CSRF => $this->oSess->get_csrf_token()`.

Use the project helpers. Do not introduce PDO, a prepared-statement wrapper,
or `htmlspecialchars()` as a replacement.

- SQL values: `gw_sql_escape()`. Queries go through the existing DB helpers
  and query-storage files. Names of tables: `gw_get_tbl_name('<table>')`, not
  `$this->sys['tbl_prefix'].'...'`.
- HTML text: `gw_htmlspecialchars_ltgt()`. It also escapes `{`, `[`, and `"`.
  A plain `htmlspecialchars()` call is not a substitute.
- In a loop over a result row, do not re-check keys the query already returns.

The repository is public. Commit messages, pull requests, release notes, and
code comments describe what the code now does. They do not name an exploit,
give a payload, or list steps to reproduce an attack.

## Database lifecycle

A new table is not done until all of these are updated in the same change:

- `1.8/gw_install/sql/install-structure.sql` (and `install-data.sql` if seed
  rows are required)
- `1.8/gw_install/views/update_1.8.9-current.php`
- `$ar_tables` in `1.8/gw_install/views/uninstall_.php`
- `gw_backup()` in `1.8/gw_addon/settings/settings_maintenance_8.inc.php`
  (and `gw_export_sqltable()` when restore needs `NO_AUTO_VALUE_ON_ZERO`)

If the table stores `id_dict` or `id_term`, also update
`dicts_remove.inc.php`, `dicts_clean.inc.php`,
`settings_maintenance_5.inc.php`, `settings_maintenance_10.inc.php`, and
`terms_edit.inc.php`.

Dictionary field numeric keys are a stable import/export format. Do not renumber them.

## Generated files and sync copies

- Do not edit generated PHP in `1.8/gw_install/temp/`. Edit the source template.
- Admin JavaScript lives in `1.8/gw_temp/t/gw_admin/scripts.js` and is embedded
  in `1.8/gw_install/xml/visual-themes_gw_admin_2012-09[Sep]-30.xml`. Change both.
- The bundled visual themes are `1.8/gw_install/xml/visual-themes_*.xml`. Keep
  their settings and binary files in sync with `1.8/gw_temp/t/<theme>/`.

## Interface translations on installation and update

- The installer, the updater, and the administration area import translations
  with `gw_tvs_import()` in `1.8/inc/func.tvs.inc.php`. Do not put phrases into
  `install-data.sql`; it holds only the language registry.
- `tvs.is_custom = 1` marks a text changed on the site, in the phrase editor or
  by an administrator's import. The updater replaces only rows with
  `is_custom = 0`. Do not set the flag when the text did not change.
- `gw_install_tvs_import()` stores a checksum of the bundled files in
  `settings`. The updater offers an update when the files differ from it.
- `gw_upgrade_tvs_directories()` moves the PHP phrases of a site's own language
  from `gw_locale/` to the database when that language has no translations yet.

## Visual themes on installation and update

- The installer imports every bundled visual theme from
  `1.8/gw_install/xml/visual-themes_*.xml`.
- The updater always reimports and overwrites every bundled visual theme for
  every supported source version. Do not make theme import conditional on the
  source version or on whether a theme already exists.
- The update form must warn before themes are overwritten (installer phrase
  `20083`) for every supported source version.

## Leave alone unless the task says otherwise

- `1.8/inc/constants.inc.php` action, target, and table constants.
- License headers.
- Historical `// 1.8.<NN>:` comments. They record when a behavior appeared;
  do not bump them to the current release.
- `1.8/version.php` and the README version badge, except during a release bump
  (see `.github/release-version-bump.md`).

Safe in a normal edit: private helpers, `array()` → `[]`, replacing a manual
table-prefix concatenation with `gw_get_tbl_name()`, PHPDoc on the code you touch.

## Review

Every code review includes the matching sections of
`.github/security-checklist.md`. Claude Code runs them with the
`glossword-security-review` skill.

When analyzing code, name the risk, the edge case, and a local split if one
removes duplication. Keep the alternative inside the current architecture.

Report real defects only: a mutating action without a permission or CSRF check,
SQL or HTML that bypasses the helpers above, another violation of the security
checklist with a real consequence, a missing schema touchpoint, a
missing locale key, or a public parameter change the task did not ask for.
Prefer a small fix over a rewrite proposal.
