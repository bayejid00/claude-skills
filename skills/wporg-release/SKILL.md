---
name: wporg-release
description: Ships a WordPress.org plugin release end to end, with the rules this user works by — compare-code until RELEASE READY, version bump, readme changelog, git branch flow (branch → develop → master/main → tag), release zip, testing the zip, the GitHub release with the zip attached, and the manual SVN deploy to trunk and tags. Also fixes WordPress.org's "Readme not updated after a major release" notice with a readme-only deploy. Use when the user says "make it ready to release", "merge develop then master", "tag X.Y.Z", "build the zip", "deploy to wp.org / SVN trunk and tag", "release as X.Y.Z", "readme not updated after a major release", or "update only the readme on wp org".
version: 1.5.0
---

# WordPress.org Release

Run the steps in order and stop at the user's checkpoints. Each plugin's own `CLAUDE.md` wins over this file where they differ (branch names, commit style, version locations, package script).

## Hard rules

- **Never add `Co-Authored-By:` or any AI attribution** to commits, tags or PR bodies.
- **Release order:** work branch → **test zip from the work branch, user OK** → `develop` → `master`/`main` → tag → GitHub release (zip attached) → WordPress.org SVN deploy. Never skip the GitHub release, and never deploy to SVN before it exists. Never commit or merge a work branch straight into master. If the user is on master with changes, create the branch first (`git checkout -b fix/<topic>` carries the changes over).
- **Review gate:** never merge until `compare-code` says **RELEASE READY** on the final state of the branch. Re-run it after every fix; never merge on an old decision.
- **Ask before outward actions** unless the user's message already asked for them: pushing, tagging, SVN commit. A request like "merge, tag and deploy" counts as the go-ahead.
- **Never type a password.** If SVN says `Access denied: user '<name>' cannot modify`, stop, leave the working copy ready, and give the user the command to run with `! …` (or tell them to ask a committer to add them on `wordpress.org/plugins/<slug>/advanced/`).
- **Build once, before the PR.** If the plugin has a build step (`npm run build` / `npm run release`), run it on the work branch and commit every generated file **before** the PR to `develop`. After the merges, tagging, zip and GitHub release must need no new build commit (see step 1).
- **Test the zip before the PR.** The user tests a zip built from the work branch before anything is merged or tagged (step 1b), so a packaging or code problem never forces a re-tag, a replaced release asset or a skipped version.
- **A tag that was never deployed to SVN can be skipped.** If a fix comes after tagging but before deploying, release the next version (e.g. 1.3.9 tagged but not deployed → ship 1.4.0, and rename the readme's unreleased changelog block to the new version). Never move or delete a pushed tag.
- **"Tested up to"**: when the maintainer says they tested on an RC of the next WordPress version (e.g. 7.2 RC3), accept that version.

## 1. Release prep and review gate

Prepare the release on the work branch first, so the review gate sees the final diff:

- Check version consistency: plugin header `Version:`, the version constant, readme `Stable tag`, and `package.json` if the package script reads it.
- Readme changelog: newest block on top, format `= X.Y.Z – Mon DD, YYYY =`, one `* Type: …` line per change (`New:`, `Improved:`, `Fixed:`/`Fix:`, `Updated:`, `Tested:`, `Security:`), using the plugin's existing style. Bullets are `* `, never `- `. Write in user terms.
- Readme `Tags:` header: **at most 5 tags**. WordPress.org warns past 5.
- **Build once (plugins with a build step).** After the version bump and the final code changes, and before `compare-code`'s last run and the PR:
  1. Find the script: `node -e "console.log(require('./package.json').scripts)"`. Use the one the zip script uses (`release` if `package` depends on it, else `build`). Install deps first if `node_modules` is missing.
  2. Run it. It must rebuild **every** bundle the release script builds (block editor, admin dashboard, etc.), not just the one you touched; shared components change several bundles.
  3. `git status --porcelain`: commit all generated files (`build/`, `includes/**/build/`, `index.asset.php`, `*.css`/`*.js` outputs) with the source change, e.g. `build: regenerate bundles for X.Y.Z`. Do not commit review reports or other untracked leftovers.
  4. Run the script a second time. `git status --porcelain` must show no new change. If it does, the build is not reproducible (timestamps, hashes); stop and tell the user.
  5. Never commit `.map` files or anything `.distignore` excludes unless the repo already tracks them.
- Release tooling: `.distignore` / package allowlist must keep out review reports (`CODE_REVIEW_REPORT_*.md`), `CHANGELOG.md`, `*.map`, `*.log`, lock files, `node_modules`, `.DS_Store`, tests and dev configs.
- **Anchor root-only patterns.** A `.distignore` line without a leading `/` matches at any depth: `package.json` also drops `src/**/package.json`. Write root-only dev files as `/package.json`, `/package-lock.json`, `/scripts`. Never drop a file the last release shipped unless the user agrees (step 1b compares the file lists).

Then run the `compare-code` skill on the work branch (base = `master`/`main`; it includes uncommitted changes). Its Release Decision decides what happens next:

- **RELEASE READY** → go to step 1b.
- **Anything else** (NOT READY, READY WITH FIXES, blockers or must-fix items listed) → **stop**. Tell the user exactly what must be fixed: each blocker with `file:line`, why it matters and the fix. Then fix it on the branch if the user asks you to (no AI attribution), or wait for their fixes.
- **After every fix, re-run `compare-code`** so its report and Release Decision are updated. Repeat until the decision is RELEASE READY. Never continue on an old or stale decision.
- Show the user the final decision line and the report path before moving on.

## 1b. Test zip before the PR

After RELEASE READY, and before any PR, tag or merge, build the release zip from the **committed, pushed** work branch and hand it to the user to test.

1. Commit and push the work branch (step 2's first block). `git status --porcelain` shows no tracked change.
2. Build the zip exactly as step 3 will: `npm run package` / `npm run release` when the plugin has one. Otherwise:
   ```bash
   S=<scratchpad>/zip; rm -rf "$S"; mkdir -p "$S/export" "$S/stage"
   git archive HEAD | tar -x -C "$S/export"
   rsync -a --exclude-from=.distignore "$S/export/" "$S/stage/<slug>/"
   Z="$(cd .. && pwd)/<slug>-v<version>.zip"; rm -f "$Z"   # beside the plugin folder
   (cd "$S/stage" && zip -qrX "$Z" <slug> -x '*.DS_Store')
   ```
3. Check it like step 3: file count, header version, `Stable tag`, no excluded files, clean tree after the build.
4. **Compare with the live WordPress.org zip** (the current stable release), so every packaging and content change is seen before the PR:
   ```bash
   C=<scratchpad>/cmp; rm -rf "$C"; mkdir -p "$C/old" "$C/new"
   curl -sfL -o "$C/wporg.zip" https://downloads.wordpress.org/plugin/<slug>.zip
   unzip -q "$C/wporg.zip" -d "$C/old"; unzip -q <zip> -d "$C/new"
   grep -i 'Version:' "$C/old/<slug>/<main-file>.php"                  # the live version, = <last> tag
   diff -rq "$C/old/<slug>" "$C/new/<slug>" > "$C/diff.txt"
   grep '^Only in' "$C/diff.txt"                                        # added / removed files
   grep '^Files' "$C/diff.txt" | sed -E "s#Files $C/old/<slug>/([^ ]+) and.*#\1#" | sort > "$C/changed.txt"
   git diff --name-only --diff-filter=M <last> HEAD | sort > "$C/git.txt"   # filter out paths .distignore drops
   diff "$C/changed.txt" "$C/git.txt" && echo "changed files match git <last>..HEAD"
   ```
   Report a short table (size and file count, old vs new) and:
   - **Removed files:** each one needs the user's OK or a `.distignore` fix. Never drop a file the live release ships without asking.
   - **Added files:** expected ones (new features, translations) vs anything dev-looking (tooling, lock files, reports), which is a `.distignore` fix.
   - **Changed files:** must equal git's `<last>..HEAD` list (minus `.distignore`d paths). A file changed in the zip but not in git means a stale build or a packaging problem; a file changed in git but not in the zip means a missed build or a wrong exclude. Stop and tell the user either way.
   - `vendor/` and other bundled libraries: identical unless the release meant to update them.
   Run this again on the final zip in step 3 if anything changed since the test zip.
5. Give the full path and SHA-256, run `open -R <zip>`, and **wait for the user's OK**.
6. If the user finds a problem: fix it on the work branch, re-run `compare-code`, rebuild the zip, and ask again. Nothing is merged or tagged yet, so no version is lost.

## 2. Git

Commit the release changes on the work branch and push it:

```bash
git add <only the files you changed>   # never git add -A on a dirty tree without checking
git commit -m "<type(scope): description>"   # follow the repo's convention
git push -u origin <branch>
```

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
- Before tagging, on the updated master check the build is in git: `git status --porcelain` is empty and `git diff --stat origin/master` is empty. The build was committed in step 1, so no build runs between the merge and the tag.
- No AI attribution in PR titles or bodies.

Traps:
- **Filename case.** macOS is case-insensitive but git is not. Before `git add readme.txt`, run `git ls-files | grep -i readme`; some repos track `README.txt`. A wrong-case `git add` stages nothing, and the merges that follow become empty merge commits.
- **Generated files.** A source fix in shared components can change more than one bundle (block editor and admin dashboard). Build everything and commit all outputs; a missed bundle forces a new version.
- Chain with `&&` and `set -e` so a failed commit stops the merges.
- Check `git status` before and after; report untracked files you left alone.

## 3. Build and test the zip

- Build the zip from the tagged master commit: `git rev-parse HEAD` equals `git rev-parse X.Y.Z^{commit}`. Use the same method as the step 1b test zip.
- **Match the tested zip.** Its content must equal the zip the user approved in 1b: `diff -r` of the two unpacked trees shows no difference (the merges add no file changes). If it differs, stop and tell the user before publishing.
- `npm run package`, or `npm run release` when that is the only zip script (it may rebuild). The zip lands beside the plugin folder, usually `../<slug>-v<version>.zip`.
- **Clean-tree check, always.** Run `git status --porcelain` right after the zip script. It must show no tracked change (untracked review files are fine). If a bundle changed, the committed build and the zip disagree. **Stop and tell the user**, and do not publish the release or deploy. Fix: commit the files through PR → `develop` → `master` and ship the next version (the tag stays as is). The build was not run on the branch in step 1.
- Check it: file count, the header version inside the zip, and that none of the excluded files above are in it (`unzip -l … | grep -E "CODE_REVIEW|\.map$|node_modules|lock|\.DS_Store|CHANGELOG.md"`; note `block.json` matches `lock` — use anchored patterns).
- Give the full path and SHA-256 of the final zip. The user already tested the same content in 1b, so deploy after the GitHub release when the user has asked for it.

## 4. GitHub release (zip attached)

After the zip passes step 3 and before any SVN work, publish the git release, the same way as `pro-release`:

```bash
REPO=$(git remote get-url origin | sed -E 's#.*github.com[:/]##; s#\.git$##')
{ echo "**X.Y.Z - Mon DD, YYYY**"; awk '/^= X.Y.Z /{f=1;next} /^= /{f=0} f && /^\* /' readme.txt; } > <scratchpad>/notes-X.Y.Z.md
gh release create X.Y.Z <zip> --repo "$REPO" --title "Version X.Y.Z" --notes-file <scratchpad>/notes-X.Y.Z.md --latest
gh release view X.Y.Z --repo "$REPO" --json url,assets --jq '.url, (.assets[] | .name + " " + .digest)'
```

- Title `Version X.Y.Z`, tag `X.Y.Z` (no `v`), notes = the readme changelog block for this version under a bold `**X.Y.Z - Mon DD, YYYY**` line (the repo's existing release format), the tested zip attached.
- Check the asset digest matches the zip's SHA-256.
- Never move or delete a published release; ship the next version instead.

## 5. SVN deploy (trunk + tag)

The SVN checkouts live in `~/wp-org-plugins/<slug>`.

```bash
cd ~/wp-org-plugins/<slug> && svn up
S=<scratchpad>/<slug>-<version>; rm -rf "$S"; mkdir -p "$S"; unzip -q <zip> -d "$S"
rsync -a --delete --exclude='.svn' "$S/<slug>/" trunk/
svn status trunk | grep '^?' | awk '{print $2}' | xargs -I{} svn add -q "{}@"
svn status trunk | grep '^!' | awk '{print $2}' | xargs -I{} svn rm -q "{}@"
diff -rq "$S/<slug>" trunk -x .svn && echo IDENTICAL
svn cp trunk tags/X.Y.Z
svn ci -m "Release plugin version X.Y.Z"
```

- The commit message is exactly `Release plugin version X.Y.Z` unless the user gives another.
- Never touch `assets/` (WordPress.org banners/icons) during a code release.
- If `svn ci` prints only a long path list, capture the full log to a file and read the `E165001` lines; do not assume it committed.
- Verify: `svn log -l1 -v <repo-url>`, `svn cat <repo-url>/trunk/readme.txt | grep "Stable tag"`, `svn cat <repo-url>/tags/X.Y.Z/<main-file>.php | grep Version:`, `svn status` empty.

## 6. "Readme not updated after a major release" notice

WordPress.org flags a major release whose description does not mention its new features. Fix the readme only — no version bump, no code.

1. Find the major release's changelog block and its `New:` lines.
2. Check that the git readme, SVN `trunk/readme.txt` and `tags/<stable>/readme.txt` are identical before editing.
3. Add a section to the Description, e.g. `= What's New in Version X.0 =` (or `### …` / `## … ##`, matching the readme's existing heading style), with one bullet per `New:` item, worded close to the changelog so the checker matches it. Cover every `New:` item, not only the ones the notice names ("and N more").
4. **Accuracy against the code:** for a free plugin, check every bullet against what Free actually does (allow-lists, Pro gates). If the changelog says something that is now Pro, reword it to the free behaviour or mark the split (e.g. "9 layouts (3 free, 6 in Pro)"). Never advertise a Pro feature as free.
5. Deploy: copy the readme to `trunk/` **and** `tags/<current stable tag>/`, then `svn ci -m "Update readme: describe the X.0 features"`. Mind the SVN filename case (`README.txt` vs `readme.txt`).
6. Verify with `svn cat` that the stable tag's readme shows the new section.
7. Git: branch `fix/readme-X-0-features`, commit `docs(readme): describe the X.0 features in the description`, then develop → master.
8. Tell the user the notice clears on WordPress.org's next check, which cannot be confirmed from here.

## 7. After the release

- Report: what shipped, commit hashes, tag, GitHub release URL, SVN revision, zip path, what was verified and what was not.
- Leftovers: test pages, open editor tabs with unsaved changes, untracked files. Do not trash test pages the user keeps for release checks.

For the daily report, use the `eod-report` skill.
