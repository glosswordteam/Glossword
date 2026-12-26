# Release version bump

Read this only when starting a new Glossword release. Day-to-day edits do not
touch these files.

The release version lives in `1.8/version.php`. Installer metadata and the
updater must read that value. Do not copy the current release number into
installer PHP.

Create a branch named `1.8.<NN>-dev` (for example `1.8.18-dev`) from `master`,
then bump the release version to `1.8.<NN>` in the same commit.

1. `1.8/version.php` — set the new release version.
2. `1.8/gw_install/views/update_1.8.9-current.php` — append the previous
   release (`1.8.<NN-1>`) to the `$sources` array. The update target is the
   last source plus one patch, checked against `1.8/version.php`. Steps are
   idempotent; an update from the immediately previous release reuses the
   same flow. No other updater change is required.
3. `1.8/gw_install/xml/visual-themes_*.xml` — set `version="1.8.<NN>"` in
   every bundled visual theme file, and in the `<glossword>` element of every
   bundled translation `1.8/gw_install/xml/tvs_*.xml`.
4. `README.markdown` and `translations/README.{es,ka,lt,ru}.md` — update the
   version badge, the "Latest release" and "Download source" links, the
   install step 1 download link, the update-wizard paragraph (supported
   sources are "from 1.8.9 through 1.8.<NN-1>", and the action is "Update
   from 1.8.9 to 1.8.<NN>"), the visual-theme overwrite paragraph (all bundled
   themes are reimported on every update; do not limit it to a version range or
   an individual theme), and the release-notes link. Write source versions as a
   range, not as a list of every release. Use a static Shields badge for the
   branch release. Do not use the GitHub latest-release badge: it can show
   another branch.

Do not change:

- Historical version comments (`// 1.8.<NN>: ...`) in the updater, libraries,
  and add-ons. They mark the release that introduced the change.
- Installer locale files (`1.8/gw_install/locale/*`). They hold phrases only.
- `1.8/gw_install/views/welcome_.php`. It discovers update views by globbing
  `views/update_1*.php`.

Before committing: `php -l` on `1.8/version.php` and
`1.8/gw_install/views/update_1.8.9-current.php`. A search for the previous
version number must return only source-version lists and historical comments.
