---
name: glossword-security-review
description: Review Glossword changes against the project security checklist. Use when reviewing a diff, branch, or pull request in this repository, and before finishing a change that touches admin actions, request data, SQL, HTML output, uploads, file paths, XML import, unserialize, sign-in, redirects, or CI workflows.
---

# Glossword security review

Review only; do not edit files unless the user asked for fixes.

1. Read `.github/security-checklist.md` completely. It is the only source of the
   rules; do not work from memory.
2. Get the change. Use the target the user named. Otherwise review the branch
   and the working tree: `git diff $(git merge-base master HEAD)`, plus new files
   from `git status --short`.
3. Choose the checklist sections the change touches and skip the others.
4. For each suspicious place, trace the value from the request or file to the
   place where it is used. Read the caller and the helper, not only the diff:
   the check may already exist earlier (`gw_admin.php`, `lib/class.globals.php`,
   the `*_admin.php` class of the add-on).
5. Try to disprove each finding. Keep it only if you can name who can trigger
   it, with which permission, and what happens. Separate defects the change
   adds from those that were there before.

## Report

Write in Russian, the most severe first. For each finding give `file:line`, the
checklist section, the consequence, the permission needed, and the smallest fix
with an existing project helper. If there are none, say so and list the
sections you checked.

Do not suggest PDO, prepared-statement wrappers, or a framework.

The repository is public. Give the details of a vulnerability only in the reply
to the user. Do not put them in commits, pull requests, comments, or files.
