---
name: pro-release
description: Release readiness and release for a Pro (commercial, non-WordPress.org) WordPress plugin, with the rules this user works by. A developer hands over a work branch; the skill reviews the code, tests the changed features (AI in the browser plus a manual checklist), writes the changelog, merges branch → develop → master/main, builds a build-files-only zip (no source, no package.json/composer.json), verifies the zip works on its own, tags and publishes a GitHub release with the zip attached, and writes the hand-off message with the release link for the manager. Use when the user says "pro release", "review the developer's branch", "release readiness for pro", "test and release the pro plugin", "tag and publish the release", "send the zip to sir", "zip with changelog link", or names a Pro plugin branch to release.
version: 1.0.0
---

# Pro Plugin Release

Run the steps in this order and stop at the user's checkpoints:

**0 Intake → 1 Review → 2 Test → 3 Changelog → 4 Merge → 5 Build zip → 6 Verify zip → 7 Tag + GitHub release → 8 Hand-off → 9 Report**

The plugin's own `CLAUDE.md` wins over this file where they differ (branch names, commit style, version locations, build/package scripts).

## Hard rules

- **Never add `Co-Authored-By:` or any AI attribution** to commits, tags, release notes or PR bodies.
- **Branch flow:** developer branch → `develop` → `master`/`main` → tag. Never merge a work branch straight into master.
- **Ask before outward actions** (push, tag, publishing the GitHub release) unless the user's message already asked for them. "Merge, tag and release" counts as the go-ahead.
- **Never move or delete a published tag or release.** If a fix comes after publishing, release the next version.
- **The zip ships build files only.** No JS/SCSS source, no `package.json` / `composer.json` / lock files, no dev tooling. The plugin must work perfectly from that zip alone — verify it (step 6), never assume.
- **Zip naming:** the folder inside the zip is exactly the plugin slug, and the file is `<plugin-slug>-vX.Y.Z.zip`. Always, even when the repo's own script names it differently (rename after building).
- **Never send anything to the manager yourself.** Give the user the hand-off text to send.

## 0. Intake

- Plugin dir: the cwd or the path the user gave. Slug = folder name (e.g. `smart-post-show-pro`). Repo: `git remote get-url origin` (e.g. `ShapedPlugin/smart-post-show-pro`).
- Developer branch: the name the user gave. `git fetch origin` then `git checkout <branch> && git pull --ff-only`.
- Last release: `git tag | sort -V | tail -1` and `gh release list --repo <org/repo> -L 3`.
- Scope: `git log --oneline <last-tag>..<branch>` and `git diff --stat origin/develop...<branch>`. Note what the branch claims to do (new feature, fix, improvement).
- Next version: from the user, else propose one (patch for fixes, minor for features) and confirm.

## 1. Code review (release readiness)

- Run `/compare-code` (base = `master`/`main` or the last tag). Fix blockers, or list them for the developer if the user wants it sent back.
- Version consistency: plugin header `Version:`, the version constant, `readme.txt` Stable tag/changelog if the plugin has one, `package.json` if the build reads it.
- Pro-specific checks:
  - License / update-checker code changed only on purpose.
  - The free plugin dependency still holds, if Pro depends on it (Pro boots with free active, no fatal with free missing).
  - No debug code left: `console.log`, `var_dump`, `error_log`, `debugger`, test credentials.
  - Every new JS/SCSS source change has its built output rebuilt (build files are what ship).

## 2. Functionality testing (default: AI tests and a manual checklist)

- Build first: `npm ci && npm run build` (or the plugin's build script), and `composer install` if the plugin uses Composer.
- **AI tests** (Claude in Chrome, the local site the plugin is installed on), for each changed feature:
  - Admin: the settings screen loads, saves and reloads with the saved value.
  - Editor: the block/shortcode/widget works in the editor.
  - Frontend: the output renders and behaves (click, slide, filter, lightbox… whatever the change touches).
  - Browser console has no new errors; `wp-content/debug.log` has no new notices, warnings or fatals.
  - Regression spot-check of one unchanged main feature.
- **Manual checklist** for the user, generated from the diff and the changelog: one line per New / Improved / Fix item, with where to click and what to expect.
- Record results: passed, failed (with steps), not tested and why. Do not merge while a failure is open unless the user decides to.

## 3. Changelog

Draft from the diff in user terms, dated today, in the GitHub release format the team uses:

```
**Version X.Y.Z – Mon DD, YYYY**
- New: …
- Improved: …
- Fix: …
- Updated: …
- Tested: …
```

Write it to a notes file in the scratchpad for step 7. If the plugin keeps a changelog in `readme.txt` or `CHANGELOG.md`, update that too (in its own format) and bump the version in every place from step 1, committed on the branch before merging.

## 4. Merge

```bash
set -e
git checkout <branch> && git pull --ff-only origin <branch>
git checkout develop && git pull --ff-only origin develop
git merge --no-ff -m "Merge branch '<branch>' into develop" <branch> && git push origin develop
git checkout master && git pull --ff-only origin master      # or main
git merge --no-ff -m "Merge branch 'develop'" develop && git push origin master
```

Traps:
- **Filename case:** macOS is case-insensitive, git is not. Before `git add readme.txt`, check `git ls-files | grep -i readme`.
- If a local `develop` does not exist: `git checkout -b develop origin/develop`.
- Merge conflicts: stop and show them; do not resolve feature logic by guessing.

## 5. Build the Pro zip (build files only)

From master/main after the merge:

1. Build: `npm ci && npm run build` (or the plugin's release script), and for Composer plugins `composer install --no-dev --optimize-autoloader` so `vendor/` holds only runtime code.
2. Package with the plugin's own script (`npm run release` / `npm run package`) if it exists, then check it against the lists below. Otherwise stage with an rsync allowlist into `<scratchpad>/<slug>/` and zip from the scratchpad: `cd <scratchpad> && zip -rq <slug>-vX.Y.Z.zip <slug>`.

**Must NOT ship:**
- Source: JS/JSX/TS/SCSS sources (`src/` front-end sources, `blocks/` sources, `apps/`, `*.jsx`, `*.ts`, `*.tsx`, `*.scss`), source maps `*.map`.
- Package and tooling files: `package.json`, `package-lock.json`, `yarn.lock`, `pnpm-lock.yaml`, `composer.json`, `composer.lock`, `node_modules/`, `webpack.config.js`, `postcss.config.js`, `babel.config.js`, `jsconfig.json`, `tsconfig.json`, `.eslintrc*`, `.prettierrc*`, `.stylelintrc*`, `phpcs.xml*`, `phpunit.xml*`, `playwright.config.*`, `jest*.config.js`.
- Dev folders and files: `tests/`, `scripts/`, `tools/`, `docs/`, `.git*`, `.github/`, `.distignore`, `.editorconfig`, `.DS_Store`, `*.log`, `CLAUDE.md`, `.claude/`, `MASTER_PLAN.md`, `CHANGELOG.md`, `CODE_REVIEW_REPORT_*.md`.

**Must ship:**
- All PHP runtime code, including PHP inside `src/` that is required or autoloaded. **Never drop a folder because of its name** — check whether it holds PHP the plugin loads.
- Built assets: `build/`, `dist/`, `assets/` (the compiled CSS/JS the plugin enqueues), `block.json` files the PHP registers.
- `vendor/` (production only) when the plugin loads `vendor/autoload.php`.
- `languages/`, `readme.txt` (if any), `uninstall.php`, `index.php` guard files, images and fonts.

Zip root folder = exactly the slug; file name = `<plugin-slug>-vX.Y.Z.zip`.

## 6. Verify the zip ("must work perfectly")

- **Contents:** `unzip -l <zip>`; check the root folder is the slug and none of the must-not-ship files are in it. Use anchored patterns (`block.json` contains `lock`): `unzip -Z1 <zip> | grep -E '(^|/)(package(-lock)?\.json|composer\.(json|lock)|node_modules/|webpack\.config\.js)$|\.map$|\.scss$|\.jsx$|\.ts$'` must print nothing.
- **Version:** the header `Version:` inside the zip matches X.Y.Z.
- **References resolve:** for each `require` / `include` / `require_once` path, `register_block_type( __DIR__ … )`, and `wp_enqueue_script` / `wp_enqueue_style` / `plugins_url` asset path in the zip's PHP, confirm the target file is in the zip. Missing file = blocker.
- **Clean install:** install the zip on a local test site (free plugin active too if Pro needs it): `wp plugin install <zip> --force --activate`. Then: no fatal on activation, admin screen loads, one changed feature works in editor and frontend, `debug.log` clean. Reinstall the dev copy afterwards if the test site was using it.
- Record the zip's SHA-256 (`shasum -a 256 <zip>`).

## 7. Tag and GitHub release (zip attached)

Only after step 6 passes:

```bash
git checkout master && git pull --ff-only origin master
git tag X.Y.Z && git push origin X.Y.Z
gh release create X.Y.Z <path>/<slug>-vX.Y.Z.zip \
  --repo <org/repo> --title "Version X.Y.Z" --notes-file <notes.md> --latest
gh release view X.Y.Z --repo <org/repo> --json url,assets --jq '.url, .assets[].name'
```

- Title `Version X.Y.Z`, tag `X.Y.Z` (no `v`), notes from step 3, the build-only zip attached.
- GitHub always adds its own "Source code (zip)" and "Source code (tar.gz)" archives to every release, and they cannot be removed. Tell the user the attached `<slug>-vX.Y.Z.zip` is the build to install, not those.
- If the user wants a draft first, add `--draft`, then `gh release edit X.Y.Z --draft=false` after their OK.

## 8. Hand-off message (for the user to send to the manager)

Give ready-to-paste text, for example:

```
<Plugin Name> X.Y.Z is released.

Release and changelog: https://github.com/<org>/<repo>/releases/tag/X.Y.Z
Zip: <slug>-vX.Y.Z.zip (attached to the release; local copy: <path>)

Changelog:
- New: …
- Fix: …

Note: this is the Pro build, so it ships built files only (no source code, package.json or composer.json). Tested on WordPress <x.y> and WooCommerce <x.y> (if relevant).
```

## 9. Report

- What shipped: merges (hashes), tag, release URL, zip path + SHA-256, attached asset name.
- Testing: what passed, what failed or was not tested, and the manual checklist.
- Leftovers: untracked files, test-site changes, branches that can be deleted (only delete if the user asks).
