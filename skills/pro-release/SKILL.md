---
name: pro-release
description: Release a Pro (commercial, non-WordPress.org) plugin from a developer's branch — compare-code until RELEASE READY, browser and manual tests, the user's OK, merge branch → develop → master/main, build-only zip, tagged GitHub release with the zip, hand-off message for the manager. Use when the user says "pro release", "review the developer's branch", "release readiness for pro", "test and release the pro plugin", "tag and publish the release", "send the zip to sir", "zip with changelog link", or names a Pro plugin branch to release.
version: 1.5.0
---

# Pro Plugin Release

Run the steps in this order and stop at the user's checkpoints:

**0 Intake → 1 Review gate (compare-code until RELEASE READY) → 2 Test → 2b User approval → 3 Changelog + build once → 4 Behind check + conflict check + merge → 5 Build zip → 6 Verify zip → 7 Tag + GitHub release → 8 Hand-off → 9 Report**

Two gates stop the flow: **compare-code must say RELEASE READY** (step 1), and **the user must give a manual OK** (step 2b). Never merge before both.

The plugin's own `CLAUDE.md` wins over this file where they differ (branch names, commit style, version locations, build/package scripts).

## Hard rules

- **Never add `Co-Authored-By:` or any AI attribution** to commits, tags, release notes or PR bodies.
- **Branch flow:** developer branch → `develop` → `master`/`main` → tag. Never merge a work branch straight into master.
- **Ask before outward actions** (push, tag, publishing the GitHub release) unless the user's message already asked for them. "Merge, tag and release" counts as the go-ahead.
- **Build once, before the PR.** If the plugin has a build step (`npm run build` / `npm run release`), run it on the developer branch after the version bump and commit every generated file **before** the PR to `develop` (step 3). After the merges, the tag, zip and release must need no new build commit.
- **Never move or delete a pushed tag or a published release, except under "Replacing a version not yet shipped" below.** If a fix comes after tagging or publishing, release the next version.
- **The zip ships build files only.** No JS/SCSS source, no `package.json` / `composer.json` / lock files, no dev tooling. The plugin must work perfectly from that zip alone — verify it (step 6), never assume.
- **Zip naming:** the folder inside the zip is exactly the plugin slug, and the file is `<plugin-slug>-vX.Y.Z.zip`. Always, even when the repo's own script names it differently (rename after building).
- **Never send anything to the manager yourself.** Give the user the hand-off text to send.

## Replacing a version not yet shipped to customers

The GitHub release is the hand-off to the manager, not the customer release. Until the manager ships it, the user may find bugs or want improvements, and the developer adds commits to the **same** developer branch under the **same** version. When the user says the version is "not yet released" and the branch has new commits:

1. **Don't pull or touch the repo first.** Ask whether to re-run now or wait. Only the user's yes starts it.
2. Confirm the state: `git fetch origin --tags`, then the new commits (`git log --oneline origin/master..origin/<branch>`), and the tag/release (`gh release view X.Y.Z`, with the asset's download count).
3. Re-run the flow from **step 1** on the branch: compare-code until RELEASE READY, test the changed parts (step 2), the changelog against the **last version actually shipped**, not the unshipped GitHub release (step 3). Fixes to code that is new in this unshipped version are regressions and stay out of the changelog. Then step 2b with the developer branch check and the optional test zip.
4. The merge-base check in step 4 will show the branch "behind" `master`/`main` by the old release's merge commits. If `git diff origin/<branch>...origin/master` is empty (no content), that is fine; say so.
5. **Separate confirmation to replace**, after the 2b OK and before merging: say plainly that the published release X.Y.Z and its tag will be deleted permanently, the old zip link stops working, and the N copies already downloaded differ from the new X.Y.Z. Wait for a yes for this specific replacement.
6. Merge through PRs (step 4). Then delete the old release and tag: `gh release delete X.Y.Z --repo <org/repo> --yes --cleanup-tag && git tag -d X.Y.Z`. Re-tag on the new verified merge commit and continue with steps 5–9. The changelog date is the new release day.
7. If the manager **has already shipped** X.Y.Z (customers have it), never replace it: release the next version instead.

## 0. Intake

- Plugin dir: the cwd or the path the user gave. Slug = folder name (e.g. `smart-post-show-pro`). Repo: `git remote get-url origin` (e.g. `ShapedPlugin/smart-post-show-pro`).
- Developer branch: the name the user gave. `git fetch origin` then `git checkout <branch> && git pull --ff-only`.
- Last release: `git tag | sort -V | tail -1` and `gh release list --repo <org/repo> -L 3`.
- Scope: `git log --oneline <last-tag>..<branch>` and `git diff --stat origin/develop...<branch>`. Note what the branch claims to do (new feature, fix, improvement).
- Next version: from the user, else propose one (patch for fixes, minor for features) and confirm.
- Early heads-up: run the "behind" check from step 4 now too. If the branch is already behind `master`/`main`, tell the user at once so the developer can update it before the review, instead of after.

## 1. Review gate: compare-code until RELEASE READY

Run the `compare-code` skill on the developer's branch (base = `master`/`main`). Its Release Decision decides what happens next:

- **RELEASE READY** → go to step 2.
- **Anything else** (NOT READY, READY WITH FIXES, blockers or must-fix items listed) → **stop**. Tell the user exactly what must be fixed: each blocker with `file:line`, why it matters and the fix. Then either:
  - fix it on the branch if the user asks you to (commit on the developer's branch, no AI attribution), or
  - wait for the developer to push fixes (`git pull` the branch when the user says it's updated).
- **After every fix, re-run `compare-code`** so its report and Release Decision are updated (it rewrites `CODE_REVIEW_REPORT_FOR_<branch>.md`). Repeat until the decision is RELEASE READY. Never continue on an old or stale decision.
- Show the user the final decision line and the report path before moving on.

Also check, as part of the review:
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
- Record results: passed, failed (with steps), not tested and why.
- **A failed test sends the flow back to step 1**: report the failure, get it fixed on the branch, re-run `compare-code` (the decision must be RELEASE READY again), then re-test the failed item.

## 2b. User approval (manual OK — always required)

Before any merge, stop and present to the user:
- The compare-code decision (RELEASE READY) and report path.
- AI test results: passed / failed / not tested.
- The manual checklist for their own testing.
- The proposed version and changelog draft.

- **The developer branch check request:** the user checks the developer branch themselves before it is merged into `develop`. Leave the branch checked out on the local site (`git checkout <branch>`, plugin active) and say so: "`<branch>` @ `<short-sha>` is checked out on `<siteurl>` — check it, then reply OK to merge it into `develop`." Name the exact commit; the OK covers only that commit.

- **Offer a test zip from the branch** for the user's live/staging site: "Need a test zip of `<branch>` @ `<short-sha>` for the live site?" Build it when asked (or when the user's request already asked for one):
  - Same rules as steps 5–6: build files only, root folder exactly the slug, the must-not-ship list excluded, the contents/version/reference checks from step 6 run on it. Package from the branch commit (`git archive <sha>` with the plugin's allowlist, or its own package script on a clean checkout of that commit), never from a dirty working tree; `git status --porcelain` must show no tracked change afterward.
  - Name it `<slug>-vX.Y.Z-<short-sha>-test.zip` in the scratchpad so it can never be mistaken for the release build. Give the user its full path and SHA-256.
  - Never attach it to a GitHub release, never tag for it, never upload it anywhere. The user installs it on their site themselves.
  - The test zip belongs to that commit. If the branch changes after it, offer a new test zip with the new SHA when asking for the OK again.

Then **wait for the user's explicit OK** ("okay", "approved", "go ahead") given after that request. This approval is required every release, even if the original message said "release it" — that earlier instruction does not replace this checkpoint. If the user reports a problem from their manual testing, go back to step 1.

**Approval is tied to the commit.** If anything is committed on the branch after the OK (changelog wording, readme, build), the branch has changed: before opening the PR to `develop`, stop again, show the new commits (`git log --oneline <approved-sha>..HEAD`), keep the branch checked out on the local site, and ask the user to check the branch once more and OK the merge. Never open the `develop` PR on an OK given for an earlier commit, and never treat an OK of the changelog text as an OK to merge.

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

### Build once on the branch (plugins with a build step)

Do this after the version bump, so the committed build matches the release version, and before the PR to `develop`:

1. Find the script: `node -e "console.log(require('./package.json').scripts)"`. Use the one the zip script uses (`release` if `package` depends on it, else `build`). `npm ci` first if `node_modules` is missing.
2. Run it. It must rebuild **every** bundle the script builds (block editor, admin dashboard, etc.), not only the one the change touched; shared components change several bundles.
3. `git status --porcelain`: commit all generated files (`build/`, `dist/`, `includes/**/build/`, `index.asset.php`, compiled CSS/JS) on the developer branch, e.g. `build: regenerate bundles for X.Y.Z`, no AI attribution. Leave review reports and other untracked leftovers out.
4. Run the script a second time. `git status --porcelain` must show no new change; if it does, the build is not reproducible, so stop and tell the user.
5. Check the build commit holds only generated files and version bumps (`git show --stat HEAD`). Any other source change means re-run `compare-code`.
6. Push the branch. If the user is already past step 2b, a generated-files-only build commit does not need a new approval; say so in the next update.

## 4. Conflict check, then merge

Only after step 2b approval **for the branch's current head commit** (`git rev-parse --short origin/<branch>` equals the SHA the user OK'd after checking the branch). If it differs, go back to 2b and ask again.

**First: the developer branch must not be behind `master`/`main`.**

```bash
git fetch origin
git rev-list --count origin/<branch>..origin/master    # or origin/main; must be 0
git log --oneline origin/<branch>..origin/master        # the commits it is missing
git rev-list --count origin/<branch>..origin/develop   # info: commits on develop it lacks
```

- **Behind `master`/`main` (count > 0) → stop. Do not merge.** Tell the user which commits the branch is missing, and ask the developer to merge `master`/`main` into their branch (`git checkout <branch> && git merge origin/master`, resolve, push). Do not do this merge yourself unless the user asks.
- After the developer updates the branch: `git pull` it, confirm the count is 0, then **re-run `compare-code` (step 1)** because the code changed, re-test anything the new commits touch (step 2), and get the user's OK again (step 2b) if the update brought code changes.
- Behind `develop` only: report it; the conflict check below decides whether it is a problem.

**Then check both merges for conflicts without touching any branch:**

```bash
git fetch origin
# branch → develop
git merge-tree --write-tree --name-only origin/develop origin/<branch> \
  && echo "develop: no conflict" || echo "develop: CONFLICT"
# develop (with the branch merged) → master/main
DEV_TIP=$(git merge-tree --write-tree origin/develop origin/<branch> | head -1)
git merge-tree --write-tree --name-only origin/master "$(git commit-tree "$DEV_TIP" -p origin/develop -p origin/<branch> -m check)" \
  && echo "master: no conflict" || echo "master: CONFLICT"
```

(`git merge-tree --write-tree` needs git 2.38+. It exits non-zero and lists the conflicting files when there is a conflict. On older git, do a trial merge with `git merge --no-commit --no-ff` and then `git merge --abort`.)

- **Any conflict → stop.** Show the conflicting files and ask the developer (or the user) to resolve them on the branch — usually by merging `develop` into the branch. Do not resolve feature logic by guessing. After it is resolved, re-run `compare-code` (step 1) because the code changed, then re-check conflicts.
- Also check that `develop` and `master`/`main` are not behind their remotes, and that `master` has nothing `develop` lacks (`git log --oneline origin/develop..origin/master`); if it does, tell the user before merging.

**No conflicts → merge:**

**Merge through pull requests on GitHub, never with a local `git merge` + push.** GitHub signs the merge commit it creates, so the release commit and its tag show **Verified**; a local merge is unsigned and the tag shows unverified (local signing is not set up).

```bash
REPO=$(git remote get-url origin | sed -E 's#.*github.com[:/]##; s#\.git$##')
git fetch origin
# 1) developer branch -> develop
PR1=$(gh pr create --repo "$REPO" --base develop --head <branch> --title "Merge <branch> into develop for X.Y.Z" --body "Release X.Y.Z." | grep -o '[0-9]*$')
gh pr merge "$PR1" --repo "$REPO" --merge
# 2) develop -> master/main
PR2=$(gh pr create --repo "$REPO" --base master --head develop --title "Release X.Y.Z" --body "Release X.Y.Z." | grep -o '[0-9]*$')
gh pr merge "$PR2" --repo "$REPO" --merge
# 3) tag the GitHub merge commit
git fetch origin && git checkout master && git pull --ff-only origin master
gh api repos/$REPO/commits/$(git rev-parse HEAD) --jq '.commit.verification.verified'   # must print true
git tag X.Y.Z && git push origin X.Y.Z
```

- Use `--merge` (a merge commit), not squash or rebase. Never pass `--admin` to get past branch protection; if a PR needs reviews or checks, stop and tell the user.
- If the PR shows conflicts, stop (same as the conflict rule) and do not resolve feature logic by guessing.
- Tag only after the verification check prints `true`.
- Before tagging, on the updated master: `git status --porcelain` is empty and `git diff --stat origin/master` is empty. The build was committed in step 3, so no build runs between the merge and the tag.
- No AI attribution in PR titles or bodies.

Traps:
- **Filename case:** macOS is case-insensitive, git is not. Before `git add readme.txt`, check `git ls-files | grep -i readme`.
- If a local `develop` does not exist: `git checkout -b develop origin/develop`.
- Merge conflicts: stop and show them; do not resolve feature logic by guessing.

## 5. Build the Pro zip (build files only)

From master/main after the merge:

1. **No new build.** The build is already committed (step 3). Confirm `git rev-parse HEAD` equals `git rev-parse X.Y.Z^{commit}`. For Composer plugins whose `vendor/` is not tracked, run `composer install --no-dev --optimize-autoloader` so `vendor/` holds only runtime code.
2. Package with the plugin's own script (`npm run package`; use `npm run release` only if it is the sole zip script, since it may rebuild) if it exists, then check it against the lists below.
3. **Clean-tree check, always.** `git status --porcelain` right after packaging must show no tracked change (untracked review files and untracked `vendor/` are fine). If a bundle changed, the committed build and the zip disagree: **stop, do not publish the release**, and tell the user. Fix: commit the files through PR → `develop` → `master` and ship the next version; the tag stays as is. The build was not run on the branch in step 3.
4. If the plugin has no packaging script, stage with an rsync allowlist into `<scratchpad>/<slug>/` and zip from the scratchpad: `cd <scratchpad> && zip -rq <slug>-vX.Y.Z.zip <slug>`.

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
# The tag was already created on the verified GitHub merge commit in step 4.
gh release create X.Y.Z <path>/<slug>-vX.Y.Z.zip \
  --repo <org/repo> --title "Version X.Y.Z" --notes-file <notes.md> --latest
gh release view X.Y.Z --repo <org/repo> --json url,assets --jq '.url, .assets[].name'
```

- Title `Version X.Y.Z`, tag `X.Y.Z` (no `v`), notes from step 3, the build-only zip attached.
- GitHub always adds its own "Source code (zip)" and "Source code (tar.gz)" archives to every release, and they cannot be removed. Tell the user the attached `<slug>-vX.Y.Z.zip` is the build to install, not those.
- If the user wants a draft first, add `--draft`, then `gh release edit X.Y.Z --draft=false` after their OK.

## 8. Hand-off message (for the user to send to the manager)

Always give this draft reply, ready to paste, at the end of every release. Use exactly this wording and layout; only fill in the plugin name, version, repo and zip:

```
Sir,

The <Plugin Name> <X.Y.Z> is ready for release. Feel free to release it.

Changelog:
https://github.com/<org>/<repo>/releases/tag/<X.Y.Z>

Release-ready zip:
https://github.com/<org>/<repo>/releases/download/<X.Y.Z>/<slug>-v<X.Y.Z>.zip
```

- `<Plugin Name>` is the `Plugin Name:` header without any "(formerly …)" part.
- The zip link is the attached release asset's download URL; confirm it with `gh release view X.Y.Z --repo <org/repo> --json assets --jq '.assets[].url'`. Below the draft, also tell the user the local zip path in case they attach the file instead.

## 9. Report

- What shipped: merges (hashes), tag, release URL, zip path + SHA-256, attached asset name.
- Testing: what passed, what failed or was not tested, and the manual checklist.
- Leftovers: untracked files, test-site changes, branches that can be deleted (only delete if the user asks).
