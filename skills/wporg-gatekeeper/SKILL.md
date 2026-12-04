---
name: wporg-gatekeeper
description: WordPress.org Plugin Directory pre-submission gate from this user's past review emails — static scan, Plugin Check, PHPCS/WPCS and a guideline pass, then a SUBMIT / FIX FIRST verdict; also drafts reviewer replies and checks release readiness. Use when the user says "before we submit", "submit to wordpress.org", "wp.org / plugin directory check", "will this pass plugin review", "Add your plugin", "the plugins team replied", "review in progress", "pended", "AUTOPREREVIEW", "have you read the guidelines", "common technical issues", "custom CSS/JS", "GPL-compatible", "restrict or lock functionality", "plugin name is too generic", "rename the plugin / change the slug", "reply to the reviewer", "prepare the release zip", or asks whether a plugin or its name is ready for the directory.
version: 1.3.0
---

# WordPress.org Submission Gatekeeper

The full rule list is in `rules.md`, next to this file. **Read it before reviewing.** It is organised as:
- **Part A**: issues reviewers *actually* flagged on this user's plugins. These have the highest priority.
- **Part B**: process rules from the review emails (slug, reply, 90 days, SVN).
- **Parts C–G**: security, compatibility, guideline, readme and block rules.
- **Part H**: commands and the reply template.

Three rules come from the review emails and are stricter than the handbook:
- **The name and slug must start with a distinctive identifier**: your brand or a coined word. A name built only from descriptive words ("Hotspot Product Explorer") is pended by the automated naming pre-review before any human sees the code (rules.md A6).
- **The prefix must be at least 4 characters**, and every name must use it, including admin menu and page slugs. `pmc-settings` failed against the prefix `pmcfw`.
- **Never write executable PHP anywhere**, even temporarily or opt-in.

And one from the automated pre-review (rules.md A5, Filtrova):
- **No locked features and only GPL-compatible code.** A free plugin that shows Pro fields disabled, has trials, quotas or license checks, or bundles a library under a non-GPL license (or minified code without its source) is pended before a human looks at it. Upsell code that is switched off counts too: keep Pro names, PRO labels, promo boxes and `pro` flags out of the free plugin, and let the add-on bring its own options through generic hooks.

And from the pre-review with technical issues (rules.md A7, Shaped Funnel, Dec 2026):
- **No saved custom CSS/JS/PHP**, no tracking that a setting can switch to "no consent", no `mysqli_*`, no `ABSPATH`/`WP_CONTENT_DIR` path checks, no unprefixed bundled libraries, and a `current_user_can()` visible in every REST `permission_callback`.
- **A general AI code review is not this gate.** Codex called Shaped Funnel "SUBMIT"-ready, but this kind of review checks for bugs, not these patterns. Always run the scan and the manual pass.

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
- Exit code 1 means BLOCKER findings. The report lists BLOCKER, WARN, VERIFY and PACKAGING, plus a **prefix inventory** that mimics the reviewers' tool ("This plugin is using the prefix X for N element(s)") and a **license inventory** (every bundled library and the license its header declares, plus composer packages).
- `A7 …` items mimic the pre-review's "common technical issues" list: custom code, tracking pixels and conversions APIs, library conflicts, `ABSPATH` path checks, direct `mysqli_*`, hidden REST permission checks and PHP source written to disk. `G11 admin notice` lists every notice hook to check.
- `G1`/`G4`/`G5`/`G6`/`G9` items mimic the automated pre-review: non-GPL or unknown licenses, GPLv2-only conflicts, obfuscated or source-less code, locked Pro controls (a Pro marker next to `disabled` is a BLOCKER), trial/quota text, license-key checks, Freemius premium code, "(Pro)" in the readme feature list.
- `--wp` defaults to 7.1. WordPress 7.2 is scheduled for 8 Dec 2026: from then on pass `--wp=7.2`, and update the default in `scan.php` and in rules.md B4.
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
- **A7**:
  - Nothing lets a user save CSS, JS, PHP or HTML that the plugin prints, including import files and block attributes.
  - Every pixel or conversions API waits for visitor consent, with no bypass setting.
  - Each REST route shows its `current_user_can()` where it is registered. Every `__return_true` route has a reason you can state in the reply.
  - Email links and webhooks use tokens or signatures.
  - Bundled PHP libraries are prefixed.
- **C1/C2**: inputs are unslashed, sanitized by type (JSON arrays may hold arrays), and validated. Every output is escaped late.
- **A5 / G1–G4 licensing**: go through the license inventory. Every bundled library has a GPL-compatible license for the exact version shipped (check dual-licensed ones such as Fancybox 4+/5, Metafizzy, GSAP), the plugin is `GPLv2 or later` if any library is GPLv3 or Apache-2.0, the readme credits each library, and every minified or built file has its readable source shipped or linked with build steps.
- **A5 / G5 locked features**: open the settings screens, blocks and widgets in the browser if possible. Nothing is shown disabled, greyed out, or behind an "Upgrade" modal; nothing stops after a trial or count; no license key turns features on. Upsells live in one dismissible place, not inside the free controls.
- **G5–G11**: no locked features or trialware. Every external call is listed in the readme's `== External services ==` section with what is sent, when, and ToS and privacy links. Tracking is opt-in. Front-end credits are off by default. Notices are dismissible and scoped.
- **Readme (F)**: Contributors are WordPress.org usernames, ≤ 5 tags, Stable tag = Version, Tested up to = current, license matches the header, short description ≤ 150 chars. Source/build notes are present if minified assets ship. No legal-compliance claims.
- **A6 / G17 name**:
  - The name and slug start with a brand or coined word.
  - They do not start with another brand ("X for WooCommerce", not "WooCommerce X") and contain no trademark blend ("PricesPress").
  - The readme title starts with the header name.
  - Search the name and each of its parts on a search engine and wordpress.org/plugins. The scanner can't check similarity, so report what you found or ask the user to check.
  - For an A6 BLOCKER, check the name before keeping it: drop it only if one of its words really is a brand or a coined word that the word list happens to treat as common.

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
- Read the email in full, using the Gmail connector or Chrome if the user asks. Also read the submission confirmation: it states the slug that was assigned.
- **Automated pre-review** (`Review ID: AUTOPREREVIEW …`, "Have you read the guidelines and this plugin complies with them?"): it lists guideline patterns, not lines. Run the scan and treat every `G1`/`G4`/`G5`/`G6`/`G9` item and the license inventory as the issue list (rules.md A5). Reply in the thread even when nothing needed fixing, with the A5 template in Part H: libraries and their licenses, and that no feature is locked.
- **Pre-review with "Have you checked for common technical issues?"** (rules.md A7): its `file:line` items are examples. Make a table with one row per item: reviewer's point, status in the new version (Fixed / Partly / Not fixed / Clarify), `file:line` evidence, and what is left. Use the scanner's `A7` and `C6` items to find the other occurrences. If the email was forwarded to the user, the reply must still come from the submitting account's address, in the original thread.
- **Naming pre-review** (`AUTOPREREVIEW TRM …`, "Is the name of this plugin descriptive and distinctive…"): follow the A6 steps. Propose 2–3 names that start with the user's brand or a coined word, and check each one with the scanner and a search. The user picks the name. Then rename the header, the readme title, the text domain in PHP, JS and `block.json`, and the folder and main file, and use the A6 reply template in Part H.
- Fix every listed issue **and every similar occurrence**. Bump the version, run steps 1–3 again, and test on a clean WordPress install with `WP_DEBUG` on.
- Draft the reply from rules.md Part H. **Don't list the changes** (the Dec 2026 email forbids it). Say that everything was fixed and tested, then add only the clarifications the reviewer needs, one line each. Include a permalink request only if the slug must change.
- **Never send email.** Hand the draft to the user. They reply in the **same thread**, after uploading via "Add your plugin".
- **Keep this skill current:** when a new review flags something not yet in rules.md Part A, add a row to the Part A table and a check to `scan.php` if it can be detected statically. Update the project's `WPORG_SUBMISSION_RULES.md` copy too, if there is one.
