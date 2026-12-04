# WordPress.org Plugin Submission Rules: Pre-Submit Checklist

Compiled 2026-11-22, updated 2026-12-04. Sources:

- **[EMAIL]**: every message from `plugins@wordpress.org` in the infinitytechcare and bayejid00 inboxes, read one by one:
  - *Profit Margin Calculator for WooCommerce*: submitted 11 Dec 2025, reviewed 17 Dec 2025 (Review ID `F1 profit-margin-calculator/infinitytechcare/17Dec25/T1`), approved 24 Dec 2025.
  - *ShieldXen*: submitted 9 Nov 2026, reviewed 13 Nov 2026 (Review ID `F1 shieldxen/infinitytechcare/13Nov26/T3`), approved 16 Nov 2026.
  - *Hotspot Product Explorer*: submitted about 22 Nov 2026. Automated naming pre-review on 24 Nov 2026 (Review ID `AUTOPREREVIEW TRM hotspot-product-explorer/infinitytechcare/24Nov26/T2`), pended for a generic name. See A6. Renamed to *Calloutix – Interactive Product Hotspots* and approved on 25 Nov 2026.
  - *Filtrova – Filterable Post Show* (bayejid00): submitted 25 Nov 2026, automated pre-review pended it 26 Nov 2026 (Review ID `AUTOPREREVIEW filtrova-filterable-post-show/bayejid00/26Nov26/T1`). See A5.
  - *Shaped Funnel* (shapedplugin): 1.0.0 submitted about 1 Dec 2026, automated pre-review pended it 4 Dec 2026 (Review ID `AUTOPREREVIEW shaped-funnel/shapedplugin/3Dec26/T1 3Dec26/4.5A1`). The first pre-review that also listed **technical issues with file:line examples**. See A7. 1.0.1 fixed all of them (upload and reply pending).
  - Submission confirmations, approval/SVN emails, and the "WordPress 7.0 / 7.1 / 7.2 is imminent" emails.
- **[COMMON]**: Plugin Review Team "Common issues" page, https://developer.wordpress.org/plugins/wordpress-org/common-issues/ (last modified 20 Mar 2026). The team builds it from excerpts of its review emails.
- **[G#n]**: Detailed Plugin Guidelines, https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ (last modified 11 Mar 2026).
- **[BLOCK]**: Block-Specific Plugin Guidelines (applies only to single-block plugins submitted to the Block Directory).

When an email is stricter than the handbook, follow the email. Reviewers judge submissions by what they write in emails. Example: the handbook only rules out 2–3 letter prefixes, but the review email says **at least 4**.

---

## Part A. What the reviewers actually flagged on your plugins (check these first)

Profit Margin and ShieldXen were approved after **exactly one** fix round, and Calloutix after one rename. That happened because every issue was fixed, similar code was searched for and fixed too, and the reply was short. Do the same again.

| # | Plugin | Issue title (as emailed) | Exact code flagged | What fixed it |
|---|---|---|---|---|
| A1 | Profit Margin Calculator | **Generic function/class/define/namespace/option names** | `includes/class-pmcfw-admin.php:486`: `add_submenu_page('woocommerce', …, 'manage_options', 'pmc-settings', …)`. The reviewer tool reported *"This plugin is using the prefix "pmcfw" for 11 element(s)"* and *"Detected name: pmc-settings"*. | One prefix everywhere, including the **admin menu/page slug**. |
| A2 | ShieldXen | **Writing data to disallowed or incorrect locations** | `src/Checks/Hardening/PhpInUploads.php:55`: `file_put_contents($file, self::probe(...))` wrote an executable PHP probe into uploads. It was rejected *"even though it is a temporary opt-in probe"*. | Removed the probe and its setting. The only remaining write is a `wp_tempnam()` temp zip that is deleted right after use, and that was **accepted**. |
| A3 | ShieldXen | **Unclosed ob_start()** | `src/Admin/Admin.php:83`: `ob_start(static function ($html) use ($nonce) {… preg_replace('/<script…/', …)})`. The buffer was never closed for the rest of the admin request. | Removed output buffering. A static Content-Security-Policy header is sent instead. |
| A5 | Filtrova – Filterable Post Show | **Have you read the guidelines and this plugin complies with them?** (automated pre-review, no file:line given) | The tool "detected patterns" for two guidelines: *"Any included code must be GPL-compatible"* (G1 & G4: the four freedoms, including studying the **source**) and *"Plugins must not restrict or lock functionality"* (G1, G5 & G9, SaaS clarified in G6). The scanner had no check for either, so it passed. | Fixed 26 Nov 2026 (upload and reply pending). All code was already original, GPLv2 or later and unminified. The locked-functionality match was dormant upsell code in the block editor, switched off by an empty Pro URL: options tagged `pro`, `isPro` / `proUrl` flags, variables named `locked`, PRO labels, an "… is part of Filtrova Pro" note, a promo box and Pro-only CSS. All of it was removed from the free plugin. The Pro add-on now adds its own options through a generic `wp.hooks` filter (`fpshow.editor.options`) and its controls through `fpshow.editor.slot`. |
| A6 | Hotspot Product Explorer | **Is the name of this plugin descriptive and distinctive, and does it respect the trademarks and project names of others?** (automated pre-review, before any human review) | Display name "Hotspot Product Explorer", slug `hotspot-product-explorer`. The AI said it is *"a generic descriptive name that begins with a functional term and does not include a distinctive identifier"*, and suggested "InfinityTechCare Product Hotspot Explorer" / `infinitytechcare-product-hotspot-explorer`. | Renamed to "Calloutix – Interactive Product Hotspots" (a coined word first) and replied with the new permalink; approved 25 Nov 2026. |
| A7 | Shaped Funnel | **Have you read the guidelines…** (G7/G9 tracking, G11 admin) **+ Have you checked for common technical issues?** (automated pre-review with AI file:line examples) | Custom JS/CSS saved per funnel and step and printed by a `CustomCode` class; Meta Conversions API sending hashed email/phone when "Consent Handling" was set to Off; `src/Offers/Adapters/Stripe.php` (library conflict); `src/Analytics/ReportCsv.php:239` `array( ABSPATH, WP_CONTENT_DIR )`; `src/Data/SchemaValidator.php:685` `mysqli_errno($dbh)`; 28 REST routes whose `permission_callback` was `$this->permission( self::ROUTE_X )`. Also a generic "nonces and permissions" item. | 1.0.1: custom code removed (old keys only stripped on import), Meta CAPI removed, `Stripe.php` removed (own namespaced adapters over `wp_remote_request()`), CSV temp file under `wp_upload_dir()/<slug>/` and deleted after use, no `mysqli_*`, every route's `permission_callback` calls `current_user_can()` inline. See A7. |

### A1. Prefix rules, in detail [EMAIL] [COMMON]

- [ ] Choose **one** prefix of **≥ 4 characters** that is unique to the plugin. The reviewer's suggestion was built from the plugin name: `profmaca_` for "**Prof**it **Ma**rgin **Ca**lculator". Do not use 2–3 letter prefixes.
- [ ] The reviewer's tool **infers your dominant prefix and flags every name that doesn't use it**. A single outlier fails the review, even when the outlier is a shortened form of your own prefix (`pmc-` against `pmcfw`).
- [ ] Prefix **all** of these (items marked ★ appear in the email; the rest are the same rule applied to other names):
  - ★ functions: `function profmaca_save_post()`
  - ★ classes: `class PROFMACA_Admin`, or a namespace: `namespace infinitytechcare\profitmargincalculator;`
  - ★ constants/defines: `define( 'PROFMACA_PLUGIN_DIR', … )`
  - ★ options: `update_option( 'profmaca_options', … )`
  - ★ settings: `register_setting( 'profmaca_settings', 'profmaca_user_id', … )` (both group and name)
  - ★ globals: `global $profmaca_options;`
  - ★ AJAX actions: `add_action( 'wp_ajax_profmaca_save_data', … )`
  - ★ **admin menu / submenu page slugs** (this was the A1 failure)
  - `admin_post_*` actions, nonce actions, transients, post/user/term meta keys, cron hook names, custom `do_action`/`apply_filters` hook names, shortcodes, CPT/taxonomy names, REST namespaces, script/style handles, `wp_localize_script` JS object names, DB table names (`$wpdb->prefix . 'profmaca_…'`), block namespaces, cookie names, `add_image_size` names, WP-CLI commands.
- [ ] Never start a standalone function with `__`, `wp_`, or `_`. Those are reserved for WordPress. They are fine as method names inside your classes.
- [ ] Do not wrap your own functions/classes in `if ( ! function_exists() )` or `class_exists()`. If another plugin loads first, your plugin silently breaks. Use these guards only for shared libraries.
- [ ] Core i18n functions (`__()`, `_n()`) are fine. The rule applies to names *you* create.

### A2. Where a plugin may write data [EMAIL]

- [ ] **Never write** to WordPress core dirs (`wp-admin`, `wp-includes`), other plugins'/themes' folders, **your own plugin folder**, the site root (only under specific exceptions), `wp-content` itself, or paths outside the WordPress install.
  - Reasons: plugin and core folders are wiped on upgrade, many hosts are read-only or use non-default paths, and multisite breaks.
- [ ] Order of preference:
  1. **Database**, via the Settings API or options. This is preferred, especially for privileged data.
  2. **Media uploader** for media (`media_handle_upload()`, `wp_handle_upload()`).
  3. **Uploads dir, resolved at runtime**: `wp_upload_dir()` (never a hard-coded path), inside a folder **named after your slug**. If the data is not public, **protect it from direct access**.
  4. Writing to `wp-content/…` is allowed only when the plugin's nature genuinely needs it (caching drop-ins, backup/migration storage).
- [ ] **Never write executable PHP** anywhere, not even temporarily, opt-in, or "just to test". This was A2.
- [ ] A temp file from `wp_tempnam()` that is deleted immediately after use was accepted (ShieldXen 0.1.2).
- [ ] Never tell users to edit plugin files in order to make the plugin work.

### A3. Output buffering [EMAIL]

- [ ] Every `ob_start()` must be closed by `ob_get_clean()`, `ob_end_clean()`, `ob_end_flush()` or `ob_get_flush()` **in the same function scope**.
- [ ] No hook, early `return`, `exit` or exception may be able to bypass the close.
- [ ] Do not start a buffer on one hook and expect to close it on another, or never close it at all.
- [ ] To modify the **whole page output**, use the core **template enhancement output buffer** (WordPress 6.9+) instead of your own buffer.

### A4. Things reviewers told you to "get ahead of" [EMAIL]

The first review is deliberately basic. After you fix those issues, a **full in-depth review of the entire plugin** follows, so fix the following before that second pass:
- [ ] **Nonces**: on every form, AJAX handler, `admin-post` handler and state-changing link, together with a **capability check** (`current_user_can()`). Sanitize the nonce: `wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['profmaca_nonce'] ) ), 'profmaca_action' )`.
- [ ] **Determine plugin and content directories correctly**: use `plugin_dir_path( __FILE__ )`, `plugin_dir_url( __FILE__ )`, `plugins_url()`, `plugin_basename()`, `wp_upload_dir()`, `content_url()`, `admin_url()`, `rest_url()`. Never hard-code `wp-content`, `wp-content/plugins/<slug>`, or `ABSPATH . 'wp-…'`, and never `require` `wp-load.php` or `wp-config.php`.

### A5. Automated pre-review: GPL and locked functionality [EMAIL]

Since Nov 2026 the first email can come from an **automated pre-review** (`Review ID: AUTOPREREVIEW …`), written by "humans, algorithms, and AI". Items the AI wrote carry an emoji, and the email says those are "quite accurate". It names **patterns**, not lines, so search the whole plugin yourself. The scanner's `G1`, `G4`, `G5`, `G6` and `G9` rules and its **License inventory** mimic it.

**GPL-compatible code (G1, G2, G4).** Every file that ships (PHP, JS, CSS, images, fonts, JSON, vendor/) must give the user the four freedoms: run, **study and change the source**, redistribute, distribute changes.
- [ ] Make a license inventory: every bundled library, its version, its license and where it came from. Put it in a readme credits section (library, version, license, link). Keep each library's license header in the unminified file.
- [ ] GPL-compatible: GPLv2/GPLv2+, LGPL, MIT, BSD, ISC, MPL-2.0, Apache-2.0 and GPLv3 (the last two only if the plugin is **GPLv2 or later**), OFL for fonts, CC0 / public domain, CC-BY 4.0 for images.
- [ ] **Not** compatible, replace them: Creative Commons NC or ND, Envato / CodeCanyon / ThemeForest items (Regular or Extended License), "proprietary", "All rights reserved" with no open license, "do not redistribute", BUSL / SSPL / Elastic / Commons Clause, the JSON License ("Good, not Evil"), **Font Awesome Pro**, Highcharts and amCharts (non-free), Slider Revolution / LayerSlider.
- [ ] Dual-licensed libraries: check the exact version. **Fancybox 4+/5** (fancyapps) is GPLv3 or commercial, so the plugin must be GPLv2 **or later**. Isotope, Flickity and Packery (Metafizzy) are GPLv3 or commercial. GSAP: read its current license.
- [ ] Plugin license `GPLv2` (no "or later") plus bundled GPLv3 or Apache-2.0 code is a conflict. Use `GPLv2 or later` in the header **and** the readme.
- [ ] No obfuscated, packed or encoded code: packer `eval(function(p,a,c,k,e,d)`, `_0x…` names, ionCube / SourceGuardian / Zend Guard, large encoded blobs.
- [ ] Minified or compiled files need their human-readable source: ship it, or link the public repo in the readme, and document the build (npm scripts, `@wordpress/scripts`, composer). This includes bundles not named `.min` (`build/index.js`, `assets/admin/index.js`).

**Do not restrict or lock functionality (G1, G5, G9; G6 for SaaS).**
- [ ] The free plugin must not show a feature and then block it until the user pays. This is the pattern the tool looks for:
  - settings fields, select options, toggles, buttons or blocks marked `pro_only` / `only_pro` / `pro-feature` / `(Pro)` that are **disabled**, read-only, greyed out (`pointer-events: none`) or open an "Upgrade" modal instead of working
  - a feature that works until a limit ("3 carousels in the free version", "Limit reached, upgrade") or a trial ("trial ended", "days left")
  - a license-key check in the free plugin (`activate_license`, `license_key`, `edd_action`, purchase codes) that turns features on. A service that only validates a license is not SaaS (G6).
  - Freemius premium code in the free build: `*__premium_only()` functions or `'is_premium' => true`
- [ ] **Switched-off code counts too.** The tool reads the code, not the screen. Filtrova was pended with its upsell turned off (an empty Pro URL), because the free block still held options tagged `pro: '…'`, `isPro` / `proUrl` flags, variables named `locked`, PRO labels, an "… is part of Pro" note, a promo box and Pro-only CSS. Remove all of it, comments included.
- [ ] **The add-on brings its own options.** The free plugin offers only generic, documented hooks that any developer could use: PHP filters and actions, `wp.hooks` JS filters (for example one that adds options to a choice control) and JS events. The Pro add-on adds its labels, option definitions, drawings, CSS and controls through them. No free code path should exist that only the paid add-on switches on, such as a `pro` flag that turns labels into controls.
- [ ] Allowed instead (G11): describe the Pro add-on in **one** settings page, dismissible notice or menu item, **without** showing its controls inside the free settings. The Pro add-on is a separate plugin, hosted off WordPress.org, and adds its own fields when active. For a first submission the safest choice is no upsell at all: promote Pro on your website.
- [ ] Readme (G9): describe what *this* plugin does. Don't mark list items "(Pro)" in the feature list, and don't say the free version is "limited". A separate `== Pro version ==` paragraph is fine.
- [ ] Older approved plugins (e.g. logo-carousel-free) still have locked Pro fields. They are grandfathered, **not** a template for a new submission.

**Reply.** The email asks you to reply in the same thread even if you decide nothing needed changing; that is how the plugin goes back into the queue. If nothing is changed within three months, the submission is rejected. Template in Part H.

### A6. The name and slug must be distinctive [EMAIL]

This check now runs **automatically, before the human review**. Hotspot Product Explorer got it about 1 day 17 hours after submission, as a "Review in Progress" email whose Review ID starts with `AUTOPREREVIEW TRM`. The submission stays pended until you fix the name and reply. Only then does the code review start.

- [ ] **No generic, descriptive-only names.** A name made only of functional words is flagged even when it contains no trademark. Examples: "Hotspot Product Explorer", "Filterable Post Show", "Profit Margin Calculator".
- [ ] **Put a distinctive identifier at the beginning**: your brand (`InfinityTechCare …`) or a coined word (`ShieldXen`, `Priconix`). At the end it doesn't count: "Prices for WooCommerce by infinitytechcare" fails.
- [ ] These do **not** make a name distinctive:
  - a few extra letters ("AB Prices for WooCommerce")
  - a generic word such as Easy, Simple, Advanced, Smart, Ultimate, Pro or Lite
  - a portmanteau with a trademark ("PricesPress", "WooPrices")
- [ ] **No similarity with other plugins.** "Similar" also means similar naming patterns, lookalike names and similar meanings, not only the same words.
  - Before submitting, search the name and each part of it on Google, DuckDuckGo, Bing, ChatGPT and wordpress.org/plugins.
  - If something similar exists, rename and search again.
- [ ] **Trademarks** go at the end, after "for" or "with". A safe pattern is `<Brand or coined word> <What it does> for <Trademark>`. The email's examples, for a plugin that integrates with WooCommerce:

| Name | Verdict |
|---|---|
| WooCommerce Prices Updater | Fails: implies affiliation |
| Prices Updater WooCommerce | Fails: no "for"/"with" structure to show no affiliation |
| Prices for WooCommerce | Fails: too generic |
| Prices for WooCommerce by infinitytechcare | Fails: the identifier must be at the start |
| AB Prices for WooCommerce | Fails: a few letters are not distinctive |
| PricesPress for WooCommerce | Fails: portmanteau with the WordPress trademark |
| Prices Updater for WooCommerce | Fails: similar to existing plugins |
| Easy Prices Updater for WooCommerce | Fails: a generic word does not fix similarity |
| Priconix Sync for WooCommerce | OK: original and unique |
| infinitytechcare Prices Updater for WooCommerce | OK: unique identifier, and "for" shows there is no affiliation |

- [ ] The same trademark rules apply to:
  - your WordPress.org username and display name
  - every contributor's username and display name
  - the plugin's URLs
  - its icons and banners
- [ ] **Built for a client?** The client must own the plugin on WordPress.org, and they can add you as a committer. Their permission to use the name is not enough.
- [ ] **When the name check flags you:**
  1. Choose a new name and slug, and run the similarity search again.
  2. Change the display name in the plugin header **and** in the readme title (`=== Name ===`).
  3. Change the slug everywhere in the code: the `Text Domain` header, every i18n call (PHP and JS), `block.json` `textdomain`, and the folder and main file names. The prefix can stay as it is.
  4. Upload the new zip via "Add your plugin". A Text Domain warning is expected until the team changes the slug on their side.
  5. Reply in the same thread and state the new permalink explicitly (template in Part H). You don't need to wait for the slug confirmation before uploading.
- [ ] The AI's suggested name is only a suggestion; a human may still object to it. Renaming without understanding the issue usually fails again. If you ignore the issue, the submission is rejected.
- [ ] `scan.php` flags generic names (the A6 checks) using the system word list. It can't check similarity with other plugins: always do the search by hand.
- [ ] **Vet a coined name before using it.** When Hotspot Product Explorer was renamed (Nov 2026), 22 candidates were tested before "Calloutix" passed. What failed:
  - **Run an exact-quote Google search (`"name"`), not only a WordPress.org search.** Reject the name if a company, app, agency or Instagram brand already uses it, especially in e-commerce, web or software. Pinvora (decor blog and a Pinterest app), InfinityPointer (web agency), Dotvora (e-commerce designer), Hovira (online shop) and Lumaqi (tech company) all failed this way.
  - **Reject it if Google says "Did you mean …"** and corrects it to an existing brand: Tagvora became Tavora, and Glimvo became Glimbo®.
  - **Search WordPress.org for lookalikes, not only the exact slug.** The slug `pointifier` was free, but "Pointify – Interactive Hotspot for Elementor" exists.
  - **Avoid stems that hint at another brand or a crowded category:**
    - Pin (Pinterest)
    - Shield (security)
    - Cart ("Add to Cart")
    - point, spot, map and dot, for hotspot plugins
    - Short "-ora" and "-vora" words are mostly taken.
  - **Your own brand works only if nobody else owns it.** infinitytechcare.com belongs to an unrelated Odoo ERP company, so "InfinityTechCare …" would imply affiliation.
  - **The brand must lead the slug too.** Brand only (`calloutix`) and brand plus descriptor both pass. The plugin ended up as `calloutix-interactive-product-hotspots`, which matches the slug WordPress.org derives from the display name "Calloutix – Interactive Product Hotspots". The descriptor is then fixed in the URL forever, and the text domain gets long. Keep the prefix short (`calloutix`) whichever slug you pick.

### A7. Automated pre-review with technical issues (Shaped Funnel, Dec 2026) [EMAIL]

From Dec 2026 the `AUTOPREREVIEW …/T1` email has **two** checklists: "Have you read the guidelines…" (guideline patterns, as in A5) and **"Have you checked for common technical issues?"**, where the AI quotes `file:line` examples. Each quoted line is only an example: the email says to search the whole codebase for the same class of problem. The scanner's `A7 …` rules mimic these.

- [ ] **No arbitrary custom CSS, JavaScript or PHP.** New hard rule: a plugin may not let users save custom CSS/JS/PHP and print it, not even admins, not even with a CSS filter ("CSS filtering does not prevent arbitrary CSS").
  - Flagged: funnel and step settings with custom JS and CSS, stored verbatim and printed on step pages by a `CustomCode` class.
  - Fix: remove the fields, the meta/options, the output code and the import/export members. Ask for values (a colour, a pixel ID, a selector) and generate the code. Core already has Additional CSS in the Customizer and Site Editor.
  - Keep a list of the retired keys only to strip them from old export files, and never store or print them.
  - Block `supports.customCSS: false` is fine.
- [ ] **No tracking without explicit consent, and no switch that bypasses it (G7, G9).**
  - Flagged: "Setting Consent Handling to Off bypasses visitor consent, allowing the configured Meta Conversions API to send hashed customer email and phone data." Hashing does not make it anonymous.
  - Any pixel or server-side conversions API (Meta, Google, TikTok, LinkedIn, …) must wait for the visitor's explicit consent, be off by default, and have **no** "consent off / always send" option. Otherwise remove the integration (Shaped Funnel 1.0.1 removed it).
  - **Google Analytics may not track wp-admin usage in any form, even opt-in.**
  - First-party measurement stored in the site's own database is fine: say so in the readme and in the reply (no IP, no cookies, nothing sent out, can be switched off).
- [ ] **Bundled PHP libraries must not clash with another plugin's copy.**
  - Flagged: `src/Offers/Adapters/Stripe.php`. A file named after a well-known library looks like a bundled SDK.
  - Fix: load third-party libraries with Composer and prefix their namespaces (Strauss, Mozart or PHP-Scoper into `vendor-prefixed/`), or guard stable ones with `class_exists()`. For your own adapter, use a distinct name inside your namespace (`StripeGateway.php`) and call the service through `wp_remote_request()`.
- [ ] **No `ABSPATH` or `WP_CONTENT_DIR` to find or compare paths**, not even in a read-only check.
  - Flagged: `foreach ( array( ABSPATH, WP_CONTENT_DIR ) as $root )` in a temp-directory reachability check. The AI also explained the bug it caused: valid temp dirs inside the install were rejected and CSV attachments dropped.
  - Fix: write to `wp_upload_dir()['basedir'] . '/<slug>/…'`, protect the folder, use an unguessable file name, and delete the file after use (`wp_delete_file()`).
  - `require_once ABSPATH . 'wp-admin/includes/…'` for core admin files is still the normal pattern.
- [ ] **No direct `mysqli_*` / `mysql_*` calls**, even only to read an error code. `mysqli_errno( $dbh )` was flagged as "Unsafe SQL calls". Use `$wpdb` only (`$wpdb->last_error`, `$wpdb->prepare()`).
- [ ] **Make every REST permission check visible where the route is registered.**
  - Flagged: 28 routes whose `permission_callback` was `$this->permission( self::ROUTE_X )`, a helper that returns a closure. The tool cannot see what it checks, so it reports them all.
  - Fix: `'permission_callback' => static fn( WP_REST_Request $r ) => Permissions::authorize( current_user_can( 'manage_x' ), self::ROUTE, $r )`. The `current_user_can()` is now in the registration, and the helper can still do the rest.
  - Intentionally public routes use `'__return_true'` (the email says so explicitly), with a code comment saying why and what protects them (order key, rate limit, spam check, published-only). Explain them in one line in the reply.
- [ ] **Nonces and permissions** (generic item): every `$_GET`/`$_POST`/`$_REQUEST` handler that changes data has a nonce **and** `current_user_can()`. Email links and payment webhooks can't carry nonces: use a single-use token or a provider signature compared with `hash_equals()`, and mention it in the reply.
- [ ] **Guideline 11** was listed as a pattern to check: notices limited to your screens and the Plugins screen, capability-gated and dismissible. The activation redirect skips bulk, network, AJAX, cron and WP-CLI activations.
- [ ] **Don't write PHP files, not even guards.** An `index.php` containing `<?php // Silence is golden.` written into uploads is writing PHP (A2). Use an empty `index.html` plus a deny-all `.htaccess`.
- [ ] **A general AI code review is not enough.** It reads for bugs; the pre-review reads for these patterns. Run `scan.php` and check every A5 and A7 item yourself.

---

## Part B. Process rules from the review emails

### B1. Before you click "Add your plugin"
- [ ] **Plugin Check** (PCP) passes with **no errors**: `wp plugin check <slug>`. Automated tools have false positives and can miss issues, and passing them does not guarantee approval.
- [ ] **PHPCS + WPCS** is clean (`phpcs --standard=WordPress`).
- [ ] Tested on a **clean WordPress install with `WP_DEBUG` true**:
  - no fatals, notices or deprecations on activation, use, deactivation or uninstall
  - also tested on **WordPress Playground**, which every review email links
- [ ] The plugin is **complete**. You can't "reserve" a name [G#16].
- [ ] **Name check (A6)**: the name and slug start with your brand or a coined word, and searching the name and each part of it finds no similar plugin. This is checked automatically within about two days of submitting.
- [ ] **Slug/permalink**: WordPress.org builds the slug from the display name. If you want a different one, write the exact slug in the **Additional Information** field of the submission form. Read the confirmation email, because it states the slug that was assigned.
  - Profit Margin was auto-assigned `profit-margin-calculator-for-woocommerce` and needed a change request to get `profit-margin-calculator`.
  - The slug is built from the **whole display name**, tagline included: "Filtrova – Filterable Post Show" became `filtrova-filterable-post-show`. If you want `filtrova`, set it on the submission page before the review, or state it in the reply.
  - **The slug can't be changed after approval.**
- [ ] Contact email:
  - it must keep working, with **no autoresponder** and no routing into a support/helpdesk system [G Developer Expectations]
  - add `plugins@wordpress.org` to your contacts or allow list, including on any forwarder or alias
  - never mark their emails as spam
- [ ] Reviews are in **English only**.
- [ ] You may upload a new zip from the submission page before the review starts.

### B2. When the review email arrives
- [ ] Know which stage you are in. Reviews come in stages, and each one is a separate "Review in Progress" email in the same thread:
  1. **Automated naming pre-review**: Review ID starts with `AUTOPREREVIEW TRM`, about two days after submitting, and only when the name looks generic. It is partly AI-written, and the AI parts are marked with ✨. It covers only the name, slug and trademarks (A6).
  2. **Automated guideline pre-review**: Review ID `AUTOPREREVIEW <slug>/<user>/<date>/T1 …`, one to three days after submitting. It lists the guideline patterns its tools matched (A5) and, since Dec 2026, a "common technical issues" section with AI-written `file:line` examples (A7). AI items carry an emoji, and the email says they are "quite accurate".
  3. **First human review**: the Review ID started with `F1` for Profit Margin and ShieldXen. It covers code, security and guidelines, and is deliberately basic.
  4. **Full in-depth review** of the whole plugin after your first fixes (A4).
- [ ] Read the whole email and **every linked doc**. Then **search your whole codebase for other occurrences** of each issue. Reviewers show examples, not every case.
- [ ] Fix **everything**. If you doubt one item, fix all the others and ask about that one alongside the update, clearly and with an example.
- [ ] **Bump the version**, test on a clean WP with `WP_DEBUG` on, and run Plugin Check again.
- [ ] Upload the fixed zip via **"Add your plugin"**. You can re-upload during the review, and the team always checks the latest upload.
- [ ] **Reply in the same review thread.** Not a new email, and not a reply to the submission confirmation.
- [ ] Keep the reply **short**: no AI filler and **do not list the changes**. The Dec 2026 email says: "Do not list the changes made, we don't need that, we will review the entire plugin again". Give only context or clarifications that help the reviewer (why a route is public, why a link uses a token instead of a nonce, that data stays on the site). Template in Part H.
- [ ] To change the slug, **state the exact desired permalink in the reply body**. Changing the display name does not change the slug.
- [ ] Make real progress each round. If only a few issues are fixed, or the update fatals on activation, the plugin **may be rejected and never re-reviewed**.
- [ ] Don't ask for a status update unless you have waited **a month or more**. If you replied, you are in the queue.
- [ ] If the corrections are not done within **90 days** (three months), the submission is rejected.
- [ ] An automated pre-review (A5) that ends with "if you think everything is fine, do not worry" still needs a reply in the thread. Without one, the plugin is not put back in a reviewer's queue.

### B3. The checklist reviewers ask you to confirm before replying [EMAIL]
- [ ] I fixed all issues, based on the feedback and my own review, knowing that not every case was listed. I used Plugin Check, PHPCS + WPCS and similar tools.
- [ ] I tested the updated plugin on a clean WordPress install with `WP_DEBUG` set to true.
- [ ] I understand the review will be rejected if I overlook issues or fail to test.
- [ ] I uploaded the updated version via "Add your plugin".
- [ ] I replied to the review email concisely, with only the clarifications or context the team needs.
- [ ] I did not list every change.

### B4. After approval [EMAIL] [G#14] [G#15]
- [ ] Commit access arrives within ~1 hour.
  - SVN username = your WordPress.org username (`infinitytechcare`). It is **case-sensitive**, and an email address will not work.
  - The SVN password is separate; set it in *Profile → Account & Security*. One password covers all your repos.
- [ ] SVN is a **release** system, not git. Commit only deploy-ready code.
- [ ] Use descriptive commit messages ("update" and "cleanup" are not), and avoid many small rapid commits. Readme-only "Tested up to" bumps are the exception.
- [ ] Use `trunk/` plus `tags/<version>/`. Every release increments the version.
  - **Stable tag** = the version and the tag folder. Never `trunk`.
  - The trunk readme always reflects the current version.
- [ ] Banners, icons and screenshots go in the SVN **`/assets`** folder, not inside the plugin.
- [ ] Search and your profile can take up to **72 h** to update.
- [ ] Keep **"Tested up to"** current. The plugin page warns when the plugin isn't marked compatible with one of the **last three majors**. Current: **7.1**, released 19 Aug 2026. **7.2 is scheduled for 8 Dec 2026**: from then on, use 7.2 (pass `--wp=7.2` to the scanner and change its default).
- [ ] WordPress.org runs **Plugin Check on plugin updates** and emails you about issues, so run it before every SVN release.
- [ ] Ongoing compliance is required, and violations can mean permanent removal:
  - GPL code only
  - source code maintained
  - **no tracking without consent**
  - **no restricting included functionality** (trialware)
  - no review manipulation

### B5. Core changes the "imminent release" emails called out [EMAIL]
- [ ] **WP 7.0**:
  - PHP 7.2/7.3 support dropped, so `Requires PHP` must be ≥ 7.4 (8.3 is recommended)
  - new default admin theme "Modern", so check how your admin UI looks
  - AI Client API
  - Connectors API, a central screen for API keys
  - PHP-only block registration
- [ ] **WP 7.1**:
  - the post editor is **always iframed**, so editor JS/CSS must not assume the canvas shares the admin `document`/`window`
  - client-side media processing
  - `@wordpress/components`: 40px default control height, and `Navigation` was removed in favour of `Navigator`
  - persistent toolbar in the editors
  - SVG Icon API
  - jQuery UI 1.14.2
  - Abilities API changes
- [ ] **WP 7.2** (scheduled 8 Dec 2026):
  - client-side media processing in the Media Library and media modal, so check plugins that customize upload handling or rely on server-side image processing
  - `@wordpress/components` finished moving from Emotion to SCSS Modules and deprecated several components
  - Abilities API: declarative capability requirements, standardized input preparation, JSON serialization
  - REST API: revision metadata responses, comment status parameters, CORS handling
  - core admin menu and toolbar icons are inline SVGs, so check custom icon styling
  - Interactivity API: new HTML rendering and navigation; some deprecated directive behaviours removed
  - jQuery Migrate 3.6.0, ahead of jQuery 4, so clear its deprecation warnings
  - `__experimentalGroup` removed from `InspectorControls`, and stylesheet locations changed
  - PHP 8.6 support: MIME type handling, stream wrappers, image processing, deprecated functions

---

## Part C. Security rules [COMMON]

**Mantra: sanitize early, escape late, always validate.**

### C1. Input
- [ ] Sanitize **and** validate every `$_POST`, `$_GET`, `$_REQUEST`, `$_FILES`, `$_SERVER` and `$_COOKIE` value: `wp_unslash()` first, then a context-specific sanitizer.
  - `sanitize_text_field`, `sanitize_textarea_field`, `sanitize_email`, `sanitize_key`, `sanitize_file_name`, `absint`, `intval`, `esc_url_raw`, `wp_kses_post`
  - an allow-list check for enums
- [ ] **Never process the whole superglobal** (`foreach ( $_POST … )`, `wp_unslash( $_POST )`, `array_map( …, $_GET )`). Read only the keys you need.
- [ ] Check the type before sanitizing: a JSON field may be an array, and `esc_url_raw( array )` is a fatal on PHP 8.
- [ ] `filter_input`, `filter_var` and their `_array` variants **must** pass a sanitizing filter, e.g. `FILTER_SANITIZE_NUMBER_INT`. Leaving it out means `FILTER_DEFAULT`, which does not sanitize.
- [ ] Nonces: `wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['x'] ) ), 'action' )`, combined with `current_user_can()`.
- [ ] Don't use escaping functions to sanitize, or sanitizing functions to escape.

### C2. Output
- [ ] Escape **every** echoed variable, option, meta value, translated string and generated value **at the point of output**. Sanitizing on save is not enough.
  - `esc_html`, `esc_attr`, `esc_url`, `esc_textarea`, `esc_js`
  - `wp_kses_post` or `wp_kses( $html, $allowed )` for HTML. `esc_html` is wrong for HTML because it strips the tags.
- [ ] `esc_url_raw` is **not** an output escaper. Use `esc_url` to echo a URL.
- [ ] Use `esc_html__`, `esc_attr__`, `esc_html_e` and `esc_attr_e` instead of a bare `__()`, `_e()` or `_ex()`. For `_ex`, use `echo esc_html( _x( … ) )`.
- [ ] Use `wp_json_encode()` instead of `json_encode()`, and don't weaken escaping through its flags.
- [ ] **No HEREDOC or NOWDOC**: sniffers can't see missing escaping inside them.
- [ ] Return data instead of echoing it where possible, e.g. in REST or AJAX JSON.

### C3. Database
- [ ] Every query with variable data goes through `$wpdb->prepare()`.
- [ ] Never call `mysqli_*` or `mysql_*` directly, even to read an error code (A7). Use `$wpdb->last_error`.
- [ ] For `IN ( … )` lists, build one placeholder per item: `implode( ', ', array_fill( 0, count( $ids ), '%d' ) )`.
- [ ] Use `%i` for identifiers on WordPress 6.2+.

### C4. Files and uploads
- [ ] Don't use `move_uploaded_file()`; use `wp_handle_upload()` or `media_handle_upload()`.
- [ ] Never use or reference `ALLOW_UNFILTERED_UPLOADS`, not even in a conditional. Add MIME types with the `upload_mimes` filter, and check them with `wp_get_mime_types()`.
- [ ] Locations are covered in A2.

### C5. Direct file access
- [ ] Put `if ( ! defined( 'ABSPATH' ) ) { exit; }` at the top of every PHP file that can run code. Add it to class-only files too: the reviewers treat it as the standard fix.
- [ ] Never load `wp-load.php`, `wp-config.php` or `wp-blog-header.php` directly. Use `admin-ajax.php`, `admin-post.php` or the REST API.

### C6. REST and AJAX
- [ ] Every `register_rest_route()` has a real `permission_callback`, and the `current_user_can()` is visible in the registration, not hidden behind a helper that returns a callback (A7).
- [ ] `__return_true` is for intentionally public endpoints only (public data, or shopper actions protected some other way such as an order key, rate limit or spam check). Comment why in the code and explain it in the reply.
- [ ] Every `wp_ajax_*` and `admin_post_*` handler checks a capability and a nonce.
- [ ] `wp_ajax_nopriv_*` handlers expose nothing privileged.
- [ ] Use `wp_safe_redirect()` followed by `exit`.

---

## Part D. Compatibility and code-standard rules [COMMON] [G#13]

- [ ] Prefixes: see **A1**.
- [ ] No short open tags: no `<?`, and the reviewers say `<?=` is "not worth it" either. Use `<?php` everywhere.
- [ ] Don't change PHP settings globally:
  - no `ini_set()` on `init` or in a constructor; if a setting is truly needed, scope it to the one function that needs it
  - no `error_reporting()`
  - no `date_default_timezone_set()`, because WordPress expects UTC and changing it breaks the GMT functions
- [ ] **HTTP API, not cURL**: use `wp_remote_get`, `wp_remote_post`, `wp_safe_remote_*`. For cURL options, use the `http_api_curl` hook. cURL inside third-party vendor libraries is OK.
- [ ] **No arbitrary custom CSS/JS/PHP fields** (A7): users may not save code that the plugin prints. Ask for values and generate the code.
- [ ] **Bundled PHP libraries are prefixed** (Strauss, Mozart, PHP-Scoper) so they can't clash with another plugin's copy (A7).
- [ ] **Enqueue everything**: no raw `<script>`, `<style>` or `<link rel="stylesheet">` in PHP output.
  - `wp_register_script` / `wp_enqueue_script` and `wp_register_style` / `wp_enqueue_style`
  - inline code via `wp_add_inline_script` and `wp_add_inline_style`
  - admin assets via `admin_enqueue_scripts`
  - script attributes (async, defer, nonce, type) via core functions and filters (5.7+)
- [ ] **Use the libraries bundled with core**; never ship your own copy of jQuery, jQuery UI, SimplePie, PHPMailer, PHPass, Atom Lib, React/ReactDOM, Lodash, Moment, Underscore, Backbone, etc. See the "Default Scripts" list on the `wp_enqueue_script` reference. Bundle only add-on files that core doesn't ship, and only those files, never a whole library for one file.
- [ ] **Load nothing remotely**: no JS, CSS or images from CDNs (Google, cdnjs, jsDelivr, unpkg, code.jquery.com) or from your own domain. Bundle them locally.
  - Allowed exceptions: Google Fonts (GPL-compatible), and calls to a real documented service (an API, oEmbed).
  - Iframing a help page into the admin is **not** allowed [G#8].
- [ ] **Libraries**:
  - stable releases only, no alpha/beta/dev builds (unless a required feature needs one, and then explain why)
  - no unmaintained libraries
  - keep them up to date
- [ ] **i18n**:
  - text, context and text domain are **literal strings**, never variables or constants
  - text domain = **slug**
  - dynamic values go through `printf`/`sprintf` with placeholders and a `/* translators: %s: … */` comment
- [ ] Plugin dependencies: use the `Requires Plugins:` header (6.5+).
  - **Never activate or deactivate other plugins.** You may deactivate *your own* plugin only to prevent errors when a dependency is missing.
- [ ] **No update checker**: no custom update calls, no phoning home for updates, and no interfering with core updates (`pre_set_site_transient_update_plugins`, `plugins_api`, …). WordPress.org hosts your updates.

---

## Part E. Guideline compliance [G#1–18] [COMMON]

- [ ] **G1 GPL**: all code, data and images are GPLv2-or-later compatible, including third-party code. Compatible and incompatible licenses, and the license inventory, are in **A5**.
  - "GPLv2 or later" is recommended.
  - Declare the **same license** in the readme and in the plugin header.
- [ ] **G2 Responsibility**: verify the license of every included file before uploading.
  - Follow every third-party service's or API's terms.
  - If a license or terms can't be verified, the code or service can't be used.
  - Never restore code you were told to remove.
- [ ] **G3 Stable version**: the directory copy must be the real, current version. Don't distribute a newer one elsewhere while the hosted copy goes stale.
- [ ] **G4 Human-readable code**: no obfuscation and no packer/mangler output; avoid names like `$z12sdf813d`.
  - Minified or compiled JS/CSS needs **public source**: ship `src/` in the zip, **or** link the public repo in the readme.
  - **Document the build tools** (npm, webpack, `@wordpress/scripts`, composer) in the readme.
  - Using Composer means `composer.json` must be in the zip.
- [ ] **G5 No trialware**: nothing locked behind payment, no features disabled after a trial or quota, no sandbox-only API access. Disabled "Pro" fields in the free settings count as locked features (A5).
  - Premium code belongs in a separate add-on hosted **off** WordPress.org.
  - Upsells are OK if they follow G11, but upsell or Pro code in the free plugin triggers the automated pre-review (A5), even when it is switched off.
- [ ] **G6 SaaS is OK** if the service provides functionality of substance and is documented in the readme, ideally with a ToS link.
  - Not OK: a "service" that only validates license keys, or code moved off-site just to look like a service.
  - Not OK: a plugin that is only a storefront.
- [ ] **G7 No tracking without consent**: contacting any external server requires an explicit **opt-in**, such as registration or a settings checkbox.
  - Document what data is collected and why in the readme, with a privacy policy link.
  - Not OK: auto-collecting data, tricking users into submitting data, offloading assets unrelated to a service, undocumented external data (blocklists), or ad networks that track.
  - Visitor tracking (pixels, conversions APIs) needs the **visitor's** explicit consent before anything is sent, off by default, with no setting that bypasses consent. Google Analytics in wp-admin is not allowed at all (A7).
- [ ] **G8 No remote executable code**:
  - no updates or plugin/theme installs from non-WordPress.org servers
  - no installing a premium version of the same plugin
  - no third-party CDN except for fonts
  - no iframes for admin pages (use APIs instead)
- [ ] **G9 Nothing illegal, dishonest or offensive**: keyword stuffing and black-hat SEO, paid or fake reviews, sockpuppets, implying users must pay for included features, **claiming to guarantee legal compliance**, using server resources (botnets, mining), passing off other people's code as your own.
- [ ] **G10 No front-end credits or links** ("Powered by") unless the user opts in. The default must be **off**, and the plugin must work without them.
- [ ] **G11 Don't hijack the admin**:
  - notices are contextual or limited to your settings page
  - site-wide notices and dashboard widgets are **dismissible**, or go away once the issue is resolved
  - error notices explain the fix
  - keep ads to a minimum, with no referral tracking
- [ ] **G12 No readme spam**:
  - **≤ 5 tags**
  - no competitors' names as tags (a WooCommerce extension *may* use `woocommerce`)
  - no keyword stuffing or repeated terms
  - affiliate links must be disclosed and direct (no cloaking or redirects)
  - write for humans
- [ ] **G13 Core libraries only**: see Part D.
- [ ] **G14 SVN is for releases**: see B4.
- [ ] **G15 Bump the version for every release**: see B4.
- [ ] **G16 Complete plugin at submission**: unused approved slugs can be reassigned.
- [ ] **G17 Trademarks**: the name or slug must **not start with** another brand or project name ("WordPress", "WooCommerce", "Woo", "Elementor", "Google", "Stripe", "OpenAI"/"ChatGPT", …) unless you own or represent it.
  - Use **"X for Brand"** instead, and make X distinctive (A6): "infinitytechcare Prices Updater **for WooCommerce**". "Profit Margin Calculator for WooCommerce" was approved in Dec 2025, but the automated name check now flags names like it as too generic.
  - No portmanteaus with a trademark ("PricesPress", "WooPrices").
  - Never put "wordpress" in a slug or domain.
- [ ] **G18**: the team may change the guidelines, close plugins, or patch plugins for safety at any time.
- [ ] **Unneeded files**:
  - remove dev tools and folders (`node_modules`, bower, grunt), demos, unit tests, `.git`, `.github`, `.DS_Store`, logs, zips, and dev-only `vendor/` packages (`composer install --no-dev`)
  - **keep** `composer.json` and `package.json`
  - typical allowed file types: php, js, css, txt, md, png, svg, jpg, json, xml (plus translations and fonts); anything else must be justified
- [ ] **No "premium" or paid-source libraries** inside a free plugin.

---

## Part F. Main file, headers and readme.txt [COMMON] [G#12] [G#15]

- [ ] Main file name = **folder name = slug**: `hotspot-product-explorer/hotspot-product-explorer.php`. Avoid generic names like `plugin.php` or `main.php`.
- [ ] The plugin header block is **only in the main file**, and complete:
  - `Plugin Name`, `Plugin URI` (optional), `Description`, `Version`, `Requires at least`, `Requires PHP`, `Author`, `Author URI`, `License`, `License URI`, `Text Domain` (= slug), `Domain Path` (if you ship `/languages`), `Requires Plugins` (if there are dependencies)
  - WooCommerce extras: `WC requires at least`, `WC tested up to`
- [ ] `readme.txt` exists (not only README.md) and passes the **readme validator**: https://wordpress.org/plugins/developers/readme-validator/
- [ ] The readme title (`=== Name ===`) starts with the header `Plugin Name`. A tagline after it is fine: "ShieldXen – Malware Scanner & Site Security Audit" was approved. When you rename, change both.
- [ ] `Contributors:` lists **WordPress.org usernames** (`infinitytechcare`).
- [ ] `Tags:` has **≤ 5** relevant, non-competitor tags.
- [ ] `Requires at least` and `Requires PHP` (≥ 7.4) **match** the plugin header.
- [ ] `Tested up to:` = current major (7.1).
- [ ] `Stable tag:` = the header `Version` exactly; SemVer; never `trunk`.
- [ ] `License:` and `License URI:` are identical to the header.
- [ ] The short description (the line under the headers) is ≤ 150 characters.
- [ ] Sections:
  - `== Description ==` explains clearly what the plugin does and how
  - `== Installation ==`, `== Frequently Asked Questions ==`, `== Screenshots ==` (if you have any)
  - `== Changelog ==`, `== Upgrade Notice ==`
- [ ] An **`== External services ==`** section is **mandatory** if the plugin contacts *any* remote server, including your own. For each service, say:
  - what the service is and what it's used for
  - **what data is sent and when**
  - a link to the service, its **Terms of Use** and its **Privacy Policy**
- [ ] A **source code / build** note is needed if you ship minified or compiled assets: a public repo link plus build commands.
- [ ] Credits for third-party libraries and assets, with their licenses.
- [ ] Don't claim the plugin makes a site "GDPR compliant" or otherwise **legally compliant** [G#9].

---

## Part G. Block plugins [BLOCK] (only for a single-block plugin aimed at the Block Directory)

A plugin that includes blocks alongside other features only needs Parts A–F. Block-name namespaces must still be unique and prefixed, and never `core/` or `wordpress/`.

For a Block-Directory "Block Plugin":
- [ ] It contains one top-level block. Parent/child pairs are allowed, such as list and list item.
- [ ] No UI outside the editor: no options pages and no wp-admin menus.
- [ ] Minimal PHP; prefer the REST API.
- [ ] A valid `block.json` with `name`, `title`, `script` or `editorScript`, and `style` or `editorStyle`.
- [ ] Unique namespace (author or slug).
- [ ] The title describes what the block does and is not confusable with core blocks.
- [ ] It works on its own: no required plugin or theme, no account, no login, no API key, no payment.
- [ ] It doesn't use a cloud service for anything that can be done locally.
- [ ] No ads, upsells or promotional notices.
- [ ] Plugins that only style or extend existing blocks are not eligible for the Block Directory.

---

## Part H. Final commands and the reply template

```bash
SLUG=hotspot-product-explorer
WP=/Applications/MAMP/htdocs/wpdevs

# 1. Plugin Check: run both modes (new submission, and update scans)
wp --path=$WP plugin check $SLUG
wp --path=$WP plugin check $SLUG --mode=update

# 2. WPCS
phpcs --standard=WordPress --extensions=php --ignore=vendor/*,node_modules/*,build/* .

# 3. Red-flag and prefix scan (global skill script)
php ~/.claude/skills/wporg-gatekeeper/scripts/scan.php . 

# 4. Clean-install test: WP_DEBUG + WP_DEBUG_LOG on, activate, use every screen, deactivate, uninstall, check debug.log
# 5. Build the zip: the top folder must be the slug, and it must leave out dev files
```

**Reply template.** Short. Since the Dec 2026 emails the team says **"Do not list the changes made"**: state that everything was fixed and tested, then give only the clarifications a reviewer needs. (ShieldXen's one-line-per-issue reply in Nov 2026 was approved, but don't do it any more.)

```
Hi,

Thanks for the review. I've uploaded version X.Y.Z, which addresses all the reported issues and the similar cases I found in the rest of the code. Tested on a clean install with WP_DEBUG on, and Plugin Check reports no errors.

[Only clarifications the reviewer needs, one line each, for example:]
- The REST routes left with __return_true are public on purpose: <what they are, and what protects them>.
- <Endpoint> is opened from an email link / called by <provider>, so it is verified with a single-use token / the provider's signature instead of a nonce.
- <Feature> stores its data only in the site's own database and sends nothing to external services.

[Only if needed: Please change the permalink to: <desired-slug>]

Thanks,
<Name>
```

**Reply to an automated pre-review (A5).** Short. Name what you checked, give the facts a reviewer would otherwise have to dig for, and stop:

```
Hi,

Thanks for the review. I've uploaded version X.Y.Z.

- [For an A7 email, use the main template above instead, with its clarification lines.]
- GPL: all included code is GPL-compatible. Bundled libraries: <Library> <version> (<license>), <Library> <version> (<license>). They are credited in the readme. Minified files ship with their source [or: source and build steps are in <public repo URL>].
- Locked functionality: no feature is restricted. [If you removed something: I removed the disabled Pro options from the settings.] The Pro version is a separate plugin that is not hosted on WordPress.org.

Tested on a clean install with WP_DEBUG on, and Plugin Check reports no errors.

Thanks,
<Name>
```

**Reply to the automated naming pre-review (A6).** Upload the renamed version first, then reply in the same thread:

```
Hi,

Thanks for the review. I've renamed the plugin to "<New Name>" and uploaded the new version.

Please change the permalink to: <new-slug>

I searched for the new name and its parts and found no similar plugins. The plugin header, readme title and text domain all use the new name and slug.

Thanks,
<Name>
```
