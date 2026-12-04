# Claude Skills

Shared [Claude Code](https://claude.com/claude-code) skills for WordPress plugin work.

| Skill | What it does |
|-------|--------------|
| [`compare-code`](skills/compare-code/SKILL.md) | Compares the current branch with `master`/`main`, reviews only the changed code (WPCS, PSR-4/PSR-12, security, Gutenberg, REST, performance, upgrade path), gives a release decision, and writes the changelog (Free: `= Version X.Y.Z – date =` with `* ` lines; Pro: `**Version X.Y.Z – date**` with `- ` lines). |
| [`wporg-gatekeeper`](skills/wporg-gatekeeper/SKILL.md) | Pre-submission gate for the WordPress.org Plugin Directory: a static scan for issues plugin reviewers have flagged before (prefixes, output buffers, file writes, generic plugin names, the automated pre-review's GPL-compatibility and locked-functionality patterns with a license inventory, and its "common technical issues": saved custom CSS/JS, tracking without consent, library conflicts, `ABSPATH` path checks, direct `mysqli_*` and hidden REST permission checks), Plugin Check, PHPCS/WPCS and a guideline pass, with a SUBMIT / FIX FIRST verdict. Also drafts replies to review emails and checks release readiness. |
| [`wporg-release`](skills/wporg-release/SKILL.md) | Ships a WordPress.org plugin release end to end: compare-code until RELEASE READY, version bump, readme changelog, the branch → develop → master → tag git flow (merged through GitHub pull requests, so the tag is on a verified commit), a test zip from the work branch, compared with the live WordPress.org zip and approved by the user before any merge, the GitHub release with the zip attached, and the manual SVN deploy to trunk and tags. Also fixes the "Readme not updated after a major release" notice with a readme-only deploy. |
| [`pro-release`](skills/pro-release/SKILL.md) | Release readiness and release for a Pro plugin: runs compare-code on the developer's branch until it is RELEASE READY, tests it (AI in the browser plus a manual checklist), waits for your manual OK, makes sure the branch is not behind master/main, checks develop and master/main for merge conflicts, writes the changelog, merges branch → develop → master/main through GitHub pull requests (verified merge commit and tag), builds and verifies a build-files-only zip (`<slug>-vX.Y.Z.zip`, no source or package files), tags and publishes a GitHub release with the zip attached, and writes the hand-off message with the release link. |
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

## Token savers (optional)

A global Claude Code setup that cuts token use without lowering answer quality. It lives in [`token-savers/`](token-savers/):

- **Prompt sharpener**: a `UserPromptSubmit` hook adds a short instruction to each real prompt. Claude restates the goal, target, constraints and how to verify, asks one question only when it is blocked, and works at the smallest scope. Slash commands, short replies (`yes`, `ok`, `2`) and caveman commands are skipped. Turn it off with `touch ~/.claude/prompt-sharpener.off`.
- **Status line**: `[CAVEMAN] · max · ctx 93k · 5h 41%` shows the effort level, context size and 5-hour usage. An item turns red on max effort, at 150k context, or at 90% of the 5-hour limit.
- **Settings**: auto-compact at 200k tokens, and `medium` effort when none is set (Opus 5.5); claude.ai connectors turned off in Claude Code.
- **Local skill trims**: if they are installed, `wp-malware-forensics` gets a shorter description, and `full-plugin-review` and `wp-plugin-review` become manual-only (`/name` still works).

Install or update (macOS; needs `jq`, and `node` for the hook):

```bash
git -C ~/claude-skills pull
bash ~/claude-skills/token-savers/install.sh
```

Add `--keep-connectors` if you use claude.ai connectors (Gmail, Notion, Slack, …) in Claude Code, or `--skip-skills` to leave local skills alone. The script is safe to run again. It backs up `settings.json` before changing it, and links the hook and status line to this repo, so `git pull` updates them. Restart Claude Code afterwards.

Undo: restore `~/.claude/settings.json.bak-<date>` and delete the two links, `~/.claude/hooks/prompt-sharpener.js` and `~/.claude/statusline.sh`.

## Contributing

Edit `skills/<name>/SKILL.md`, bump `version:` in its frontmatter, and open a pull request.
