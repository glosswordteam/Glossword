# Copilot code review

Brief and strict. List real defects only. No praise, no restatement of the pull request.

This is a legacy PHP 8.5 application (mysqli, no framework, no Composer, no Vue).
Do not ask for PDO, an ORM, prepared-statement rewrites, or a frontend framework.
`htmlspecialchars()` is not the project helper; `v-html` and Vue reactivity do not apply.

Write the review in Russian. If there is nothing to report, write only: "Критичных замечаний нет".

## Check, in order

1. **Security.** SQL values go through `gw_sql_escape()` and the existing query helpers, not a new concatenated query. HTML of user-supplied text uses `gw_htmlspecialchars_ltgt()`. A link or request that changes data includes `gw_csrf_url_param()` or `GW_CSRF`. A new mutating action checks `$this->oSess->is(...)` the same way the neighboring action does. No secrets in the diff (`db_config.php`, passwords).
2. **Schema.** A new or changed table updates install SQL, `update_1.8.9-current.php`, uninstall `$ar_tables`, and backup. Do not skip installer or migration files as "data migrations".
3. **Behavior.** Missing locale key (all five `1.8/gw_install/xml/tvs_*.xml` files, or all installer locales). Public URL parameters, request keys, or dictionary field ids changed without an explicit protocol task. `gw_admin` `scripts.js` and the matching theme XML out of sync.

## Ignore

- Formatting, renames, and PER-CS nits that do not change behavior.
- `1.8/db_config.php`, `1.8/gw_temp/` except `t/gw_admin/scripts.js`, and `docs/`.
- `1.9/` unless the pull request changes it. It is an archived Joomla module, not the application.
