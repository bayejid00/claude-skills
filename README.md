# Claude Skills

Shared [Claude Code](https://claude.com/claude-code) skills for WordPress plugin work.

| Skill | What it does |
|-------|--------------|
| [`compare-code`](skills/compare-code/SKILL.md) | Compares the current branch with `master`/`main`, reviews only the changed code (WPCS, PSR-4/PSR-12, security, Gutenberg, REST, performance, upgrade path), gives a release decision, and writes the changelog (Free: `= Version X.Y.Z – date =` with `* ` lines; Pro: `**Version X.Y.Z – date**` with `- ` lines). |
| [`eod-report`](skills/eod-report/SKILL.md) | Writes the End of Day (EOD) report from the day's actual work: a dated heading and a numbered list per plugin or task with short details (checked, fixed, released, deployed, pushed), including the day's Asana activity (through Chrome when Asana is disconnected), and a Next Day Plan of priority releases and QC. |

## Install (once)

Clone the repo, then link each skill into your personal skills folder so `git pull` updates it:

```bash
git clone https://github.com/bayejid00/claude-skills.git ~/claude-skills
mkdir -p ~/.claude/skills
ln -s ~/claude-skills/skills/compare-code ~/.claude/skills/compare-code
ln -s ~/claude-skills/skills/eod-report ~/.claude/skills/eod-report
```

Windows (PowerShell, as administrator or with Developer Mode on):

```powershell
git clone https://github.com/bayejid00/claude-skills.git $HOME\claude-skills
New-Item -ItemType SymbolicLink -Path $HOME\.claude\skills\compare-code -Target $HOME\claude-skills\skills\compare-code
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

## Git shortcuts (optional)

[`git-shortcuts.md`](git-shortcuts.md): setup and use of `git rso` (show the state of `origin`) and `git rlb` (delete local branches that are gone from GitHub, with a `-n` preview).

## Contributing

Edit `skills/<name>/SKILL.md`, bump `version:` in its frontmatter, and open a pull request.
