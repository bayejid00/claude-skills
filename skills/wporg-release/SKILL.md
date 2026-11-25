---
name: wporg-release
description: Ships a WordPress.org plugin release end to end, with the rules this user works by — release review fixes, version bump, readme changelog, git branch flow (branch → develop → master/main → tag), release zip, testing the zip, and the manual SVN deploy to trunk and tags. Also fixes WordPress.org's "Readme not updated after a major release" notice with a readme-only deploy, and writes the daily EOD report. Use when the user says "make it ready to release", "merge develop then master", "tag X.Y.Z", "build the zip", "deploy to wp.org / SVN trunk and tag", "release as X.Y.Z", "readme not updated after a major release", "update only the readme on wp org", or "make an EOD".
version: 1.0.0
---

# WordPress.org Release

Run the steps in order and stop at the user's checkpoints. Each plugin's own `CLAUDE.md` wins over this file where they differ (branch names, commit style, version locations, package script).

## Hard rules

- **Never add `Co-Authored-By:` or any AI attribution** to commits, tags or PR bodies.
- **Branch flow:** work branch → `develop` → `master`/`main` → tag. Never commit or merge a work branch straight into master. If the user is on master with changes, create the branch first (`git checkout -b fix/<topic>` carries the changes over).
- **Ask before outward actions** unless the user's message already asked for them: pushing, tagging, SVN commit. A request like "merge, tag and deploy" counts as the go-ahead.
- **Never type a password.** If SVN says `Access denied: user '<name>' cannot modify`, stop, leave the working copy ready, and give the user the command to run with `! …` (or tell them to ask a committer to add them on `wordpress.org/plugins/<slug>/advanced/`).
- **A tag that was never deployed to SVN can be skipped.** If a fix comes after tagging but before deploying, release the next version (e.g. 1.3.9 tagged but not deployed → ship 1.4.0, and rename the readme's unreleased changelog block to the new version). Do not move a pushed tag.
- **"Tested up to"**: when the maintainer says they tested on an RC of the next WordPress version (e.g. 7.2 RC3), accept that version.

## 1. Release review

- Run `/compare-code` (or the user's review skill). Fix every release blocker before merging.
- Check version consistency: plugin header `Version:`, the version constant, readme `Stable tag`, and `package.json` if the package script reads it.
- Readme changelog: newest block on top, format `= X.Y.Z – Mon DD, YYYY =`, one `* Type: …` line per change (`New:`, `Improved:`, `Fixed:`/`Fix:`, `Updated:`, `Tested:`, `Security:`), using the plugin's existing style. Bullets are `* `, never `- `. Write in user terms.
- Readme `Tags:` header: **at most 5 tags**. WordPress.org warns past 5.
- Release tooling: `.distignore` / package allowlist must keep out review reports (`CODE_REVIEW_REPORT_*.md`), `CHANGELOG.md`, `*.map`, `*.log`, lock files, `node_modules`, `.DS_Store`, tests and dev configs.

## 2. Git

```bash
git checkout -b fix/<topic>            # or the branch the user named
git add <only the files you changed>   # never git add -A on a dirty tree without checking
git commit -m "<type(scope): description>"   # follow the repo's convention
git push -u origin fix/<topic>
git checkout develop && git pull --ff-only origin develop
git merge --no-ff -m "Merge branch 'fix/<topic>' into develop" fix/<topic> && git push origin develop
git checkout master && git pull --ff-only origin master
git merge --no-ff -m "Merge branch 'develop'" develop && git push origin master
git tag X.Y.Z && git push origin X.Y.Z
```

Traps:
- **Filename case.** macOS is case-insensitive but git is not. Before `git add readme.txt`, run `git ls-files | grep -i readme`; some repos track `README.txt`. A wrong-case `git add` stages nothing, and the merges that follow become empty merge commits.
- Chain with `&&` and `set -e` so a failed commit stops the merges.
- If a local `develop` does not exist, create it from `origin/develop`.
- Check `git status` before and after; report untracked files you left alone.

## 3. Build and test the zip

- `npm run package` (or `npm run release` when the build must run first). The zip lands beside the plugin folder, usually `../<slug>-v<version>.zip`.
- Check it: file count, the header version inside the zip, and that none of the excluded files above are in it (`unzip -l … | grep -E "CODE_REVIEW|\.map$|node_modules|lock|\.DS_Store|CHANGELOG.md"`; note `block.json` matches `lock` — use anchored patterns).
- When the user asks for the zip to test: give the full path and SHA-256, and `open -R <zip>` to show it in Finder. Wait for their OK before deploying.

## 4. SVN deploy (trunk + tag)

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

## 5. "Readme not updated after a major release" notice

WordPress.org flags a major release whose description does not mention its new features. Fix the readme only — no version bump, no code.

1. Find the major release's changelog block and its `New:` lines.
2. Check that the git readme, SVN `trunk/readme.txt` and `tags/<stable>/readme.txt` are identical before editing.
3. Add a section to the Description, e.g. `= What's New in Version X.0 =` (or `### …` / `## … ##`, matching the readme's existing heading style), with one bullet per `New:` item, worded close to the changelog so the checker matches it. Cover every `New:` item, not only the ones the notice names ("and N more").
4. **Accuracy against the code:** for a free plugin, check every bullet against what Free actually does (allow-lists, Pro gates). If the changelog says something that is now Pro, reword it to the free behaviour or mark the split (e.g. "9 layouts (3 free, 6 in Pro)"). Never advertise a Pro feature as free.
5. Deploy: copy the readme to `trunk/` **and** `tags/<current stable tag>/`, then `svn ci -m "Update readme: describe the X.0 features"`. Mind the SVN filename case (`README.txt` vs `readme.txt`).
6. Verify with `svn cat` that the stable tag's readme shows the new section.
7. Git: branch `fix/readme-X-0-features`, commit `docs(readme): describe the X.0 features in the description`, then develop → master.
8. Tell the user the notice clears on WordPress.org's next check, which cannot be confirmed from here.

## 6. After the release

- Report: what shipped, commit hashes, tag, SVN revision, zip path, what was verified and what was not.
- Leftovers: test pages, open editor tabs with unsaved changes, untracked files. Do not trash test pages the user keeps for release checks.

## 7. EOD report

When the user asks for an EOD, write it from the session's actual work, as a numbered list with short details per plugin:

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

1. **<Plugin> (<version>)**
   - <what was checked / fixed>
   - <released to WordPress.org (trunk + tag) / pushed to git>
...
N. **Collaboration:** worked with team members as expected.
```

Name each plugin by its product name, include the version released, and say "(not deployed)" for anything tagged but not shipped. Do not claim work that did not happen in the session.
