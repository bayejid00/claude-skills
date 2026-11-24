---
name: wporg-gatekeeper
description: Pre-submission gate for the WordPress.org Plugin Directory, built from the real plugins@wordpress.org review emails this user has received plus the official guidelines. Runs a static scan for the exact issues reviewers flagged before (prefix outliers such as admin menu slugs, unclosed ob_start, writing files or PHP to disallowed locations), then Plugin Check and PHPCS/WPCS, then a manual guideline pass, and gives a SUBMIT / FIX FIRST verdict. Also drafts the short reply to a "Review in Progress" email and checks release readiness (Stable tag, Tested up to, packaging). Use when the user says "before we submit", "submit to wordpress.org", "wp.org / plugin directory check", "will this pass plugin review", "Add your plugin", "the plugins team replied", "review in progress", "pended", "reply to the reviewer", "prepare the release zip", or asks whether a plugin is ready for the directory.
version: 1.0.0
---

# WordPress.org Submission Gatekeeper

The full rule list is in `rules.md`, next to this file. **Read it before reviewing.** It is organised as:
- **Part A**: issues reviewers *actually* flagged on this user's plugins. These have the highest priority.
- **Part B**: process rules from the review emails (slug, reply, 90 days, SVN).
- **Parts C–G**: security, compatibility, guideline, readme and block rules.
- **Part H**: commands and the reply template.

Two rules come from the review emails and are stricter than the handbook:
- **The prefix must be at least 4 characters**, and every name must use it, including admin menu and page slugs. `pmc-settings` failed against the prefix `pmcfw`.
- **Never write executable PHP anywhere**, even temporarily or opt-in.

## Workflow

### 0. Resolve the target (do not ask unless blocked)
- Plugin dir: the argument, else the cwd if it contains `<folder>.php` with a `Plugin Name:` header.
- Slug = folder name.
- WP root: walk up from the plugin dir to the folder that holds `wp-config.php` (e.g. `/Applications/MAMP/htdocs/wpdevs`).
- If the user gave the prefix, pass it with `--prefix`. Otherwise the scanner infers it.

### 1. Static scan (always)
```bash
php ~/.claude/skills/wporg-gatekeeper/scripts/scan.php <plugin-dir> [--prefix=abcd] [--wp=<current WP major>]
```
- Exit code 1 means BLOCKER findings. The report lists BLOCKER, WARN, VERIFY and PACKAGING, plus a **prefix inventory** that mimics the reviewers' tool ("This plugin is using the prefix X for N element(s)").
- `--wp` defaults to 7.1. If a newer major is out, pass it, and update the default in `scan.php` and in rules.md B4.
- The scanner ignores comments and string literals for function-call rules. It still reads strings for path, URL and asset rules. A security or scanner plugin can still produce VERIFY noise, so judge each item.

### 2. Plugin Check (always, if wp-cli works)
```bash
wp --path=<WP root> plugin check <slug>                  # new-submission rules
wp --path=<WP root> plugin check <slug> --mode=update    # what wp.org runs on updates
```
- If wp-cli can't reach the DB, say so and continue. Don't spend more than one retry on it.
- Plugin Check must report **0 errors**. Explain every warning or fix it.

### 3. PHPCS + WPCS (if `phpcs -i` lists WordPress)
```bash
phpcs --standard=WordPress --extensions=php --ignore='*/vendor/*,*/node_modules/*,*/build/*' --report=summary <plugin-dir>
phpcs --standard=WordPress --extensions=php --ignore='*/vendor/*,*/node_modules/*,*/build/*' --report=source <plugin-dir>
```
Focus on the `WordPress.Security.*`, `WordPress.WP.I18n.*`, `WordPress.NamingConventions.PrefixAllGlobals.*`, `WordPress.DB.*` and `WordPress.WP.AlternativeFunctions.*` sniffs. Pure formatting sniffs never block a review.

### 4. Manual pass (static tools miss these; reviewers do not)
Read the code behind every VERIFY item. Then go through rules.md:
- **A2 storage**: every file write goes to `wp_upload_dir()/<slug>/` (protected if private), or a `wp_tempnam()` file that is deleted afterwards. Never the plugin dir, core dirs, the wp-content root, or a `.php` file.
- **A3 buffers**: every `ob_start()` is closed in the same function, and no path skips the close.
- **A4**: every form, AJAX, admin-post and REST handler has a nonce plus `current_user_can()`, and the REST routes have real `permission_callback`s. Paths are resolved with functions, not hard-coded.
- **C1/C2**: inputs are unslashed, sanitized by type (JSON arrays may hold arrays), and validated. Every output is escaped late.
- **G5–G11**: no locked features or trialware. Every external call is listed in the readme's `== External services ==` section with what is sent, when, and ToS and privacy links. Tracking is opt-in. Front-end credits are off by default. Notices are dismissible and scoped.
- **Readme (F)**: Contributors are WordPress.org usernames, ≤ 5 tags, Stable tag = Version, Tested up to = current, license matches the header, short description ≤ 150 chars. Source/build notes are present if minified assets ship. No legal-compliance claims.
- **G17**: the name and slug do not start with another brand ("X for WooCommerce", not "WooCommerce X").

### 5. Verify before reporting
Open each finding's file and line and confirm it. Drop false positives, and list what you dropped in one line so the user can see why. Never report an unverified finding as a blocker.

### 6. Report (terminal, concise)
1. **Verdict**: `SUBMIT` (no known blockers) or `FIX FIRST` (N blockers). Never promise approval; reviewers find more in the second, deeper pass.
2. **Blockers** table: rule (rules.md id) | `file:line` | what's wrong | exact fix.
3. **Warnings / to verify**: short list.
4. **Packaging**: the files to exclude from the zip.
5. **Next step**: the build-zip command (below), then upload via "Add your plugin".

Don't change code unless the user asks. When asked to fix something, fix **every occurrence**, not only the line shown. Then run steps 1–3 again.

### 7. Build and check the release zip
```bash
SLUG=<slug>; SRC=<plugin-dir>; OUT=$(mktemp -d)
rsync -a --exclude-from=<(printf '%s\n' .git .github .gitignore .gitattributes .distignore .editorconfig .DS_Store node_modules tests test 'phpunit.xml*' 'phpcs.xml*' '.phpcs.xml*' 'phpstan.neon*' .wordpress-org .claude CLAUDE.md AGENTS.md '*.zip' '*.log' '/*.md' ) "$SRC/" "$OUT/$SLUG/"
cp "$SRC/readme.md" "$OUT/$SLUG/" 2>/dev/null || true   # only if the project really ships one
php ~/.claude/skills/wporg-gatekeeper/scripts/scan.php "$OUT/$SLUG"   # PACKAGING should now be empty
(cd "$OUT" && zip -qr "$SLUG.zip" "$SLUG") && echo "$OUT/$SLUG.zip"
```
- If the project has a `.distignore`, respect it.
- If `vendor/` ships, run `composer install --no-dev` first, and keep `composer.json`.
- The zip's top folder must be the slug.

### 8. Replying to a review email
- Read the email in full, using the Gmail connector or Chrome if the user asks.
- Fix every listed issue **and every similar occurrence**. Bump the version, run steps 1–3 again, and test on a clean WordPress install with `WP_DEBUG` on.
- Draft the reply from rules.md Part H. Keep it to one line per issue plus a testing line, with no changelog and no filler. Include a permalink request only if the slug must change.
- **Never send email.** Hand the draft to the user. They reply in the **same thread**, after uploading via "Add your plugin".
- **Keep this skill current:** when a new review flags something not yet in rules.md Part A, add a row to the Part A table and a check to `scan.php` if it can be detected statically. Update the project's `WPORG_SUBMISSION_RULES.md` copy too, if there is one.
