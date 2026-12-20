# Copilot Code Review Instructions

Keep the review brief, strict, and focused on substance. Ignore cosmetic formatting changes and style issues unless they affect readability or behavior.

## Review priorities (in order of importance)
1. **Security (OWASP):**
   - SQL injection (check for use of prepared statements / ORM instead of string concatenation).
   - XSS (check output escaping; be careful with `v-html` in Vue and direct output in PHP).
   - CSRF, IDOR, token/password leaks, and permission checks before data modification.
2. **Logic and reliability:**
   - Edge cases (`null`, empty arrays, division by zero, unhandled exceptions).
   - Memory leaks, redundant queries inside loops (N+1 problem), and blocking operations.
   - Side effects in Vue reactivity (mutating props, infinite loops in `watch`).
3. **Architecture:**
   - Duplicated business logic and violations of the single responsibility principle.

## What to ignore (do not waste tokens or write comments)
- Dependency and build files: `composer.lock`, `package-lock.json`, `yarn.lock`, `pnpm-lock.yaml`, and the `vendor/`, `node_modules/`, `dist/`, `build/` directories.
- SQL dumps, data migrations, local configs, and static assets.
- Comments on obvious methods, local variable renames, and minor stylistic preferences.

## Response format
- Write in Russian, briefly and to the point.
- Do not praise the code or restate the PR's purpose — output only a list of real issues with a concrete suggested fix for each.
- If there are no critical issues or bugs, simply write: "Критичных замечаний нет".
