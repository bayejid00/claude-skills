# Claude Skills

Shared [Claude Code](https://claude.com/claude-code) skills for WordPress plugin work.

| Skill | What it does |
|-------|--------------|
| [`compare-code`](skills/compare-code/SKILL.md) | Compares the current branch with `master`/`main`, reviews only the changed code (WPCS, PSR-4/PSR-12, security, Gutenberg, REST, performance, upgrade path), gives a release decision, and writes a readme.txt-style changelog. |
| [`wporg-gatekeeper`](skills/wporg-gatekeeper/SKILL.md) | Pre-submission gate for the WordPress.org Plugin Directory: a static scan for issues plugin reviewers have flagged before (prefixes, output buffers, file writes, generic plugin names, and the automated pre-review's GPL-compatibility and locked-functionality patterns, with a license inventory), Plugin Check, PHPCS/WPCS and a guideline pass, with a SUBMIT / FIX FIRST verdict. Also drafts replies to review emails and checks release readiness. |
| [`wporg-release`](skills/wporg-release/SKILL.md) | Ships a WordPress.org plugin release end to end: release review fixes, version bump, readme changelog, the branch → develop → master → tag git flow, the release zip, and the manual SVN deploy to trunk and tags. Also fixes the "Readme not updated after a major release" notice with a readme-only deploy. |
| [`pro-release`](skills/pro-release/SKILL.md) | Release readiness and release for a Pro plugin: runs compare-code on the developer's branch until it is RELEASE READY, tests it (AI in the browser plus a manual checklist), waits for your manual OK, makes sure the branch is not behind master/main, checks develop and master/main for merge conflicts, writes the changelog, merges branch → develop → master/main, builds and verifies a build-files-only zip (`<slug>-vX.Y.Z.zip`, no source or package files), tags and publishes a GitHub release with the zip attached, and writes the hand-off message with the release link. |
| [`eod-report`](skills/eod-report/SKILL.md) | Writes the End of Day (EOD) report from the day's actual work: a dated heading and a numbered list per plugin or task with short details (checked, fixed, released, deployed, pushed). |

## Install (once)

Clone the repo, then link each skill into your personal skills folder so `git pull` updates it:

```bash
git clone https://github.com/bayejid00/claude-skills.git ~/claude-skills
mkdir -p ~/.claude/skills
ln -s ~/claude-skills/skills/compare-code ~/.claude/skills/compare-code
ln -s ~/claude-skills/skills/wporg-gatekeeper ~/.claude/skills/wporg-gatekeeper
ln -s ~/claude-skills/skills/wporg-release ~/.claude/skills/wporg-release
ln -s ~/claude-skills/skills/pro-release ~/.claude/skills/pro-release
ln -s ~/claude-skills/skills/eod-report ~/.claude/skills/eod-report
```

Windows (PowerShell, as administrator or with Developer Mode on):

```powershell
git clone https://github.com/bayejid00/claude-skills.git $HOME\claude-skills
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\compare-code -Target $HOME\claude-skills\skills\compare-code
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\wporg-gatekeeper -Target $HOME\claude-skills\skills\wporg-gatekeeper
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\wporg-release -Target $HOME\claude-skills\skills\wporg-release
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\pro-release -Target $HOME\claude-skills\skills\pro-release
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\eod-report -Target $HOME\claude-skills\skills\eod-report
```

Restart Claude Code. Use it by typing `/compare-code`, or ask "is this branch release ready?".

## Update

```bash
git -C ~/claude-skills pull
```

## Contributing

Edit `skills/<name>/SKILL.md`, bump `version:` in its frontmatter, and open a pull request.
