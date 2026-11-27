#!/bin/bash
# Token savers for Claude Code: prompt-sharpener hook, token status line,
# compaction/effort/connector settings, and trims for local skills.
# Safe to run again: it only changes what is missing.
#
# Usage: bash install.sh [--keep-connectors] [--skip-skills]
#   --keep-connectors  keep claude.ai connectors (Gmail, Notion, Slack, ...) in Claude Code
#   --skip-skills      leave local skill descriptions alone
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
cfg="${CLAUDE_CONFIG_DIR:-$HOME/.claude}"
settings="$cfg/settings.json"
stamp=$(date +%Y%m%d-%H%M%S)
keep_connectors=0
skip_skills=0

for arg in "$@"; do
	case "$arg" in
		--keep-connectors) keep_connectors=1 ;;
		--skip-skills) skip_skills=1 ;;
		-h | --help)
			sed -n '2,8p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
			exit 0
			;;
		*)
			echo "Unknown option: $arg (see --help)" >&2
			exit 2
			;;
	esac
done

say() { printf '%-28s %s\n' "$1" "$2"; }

jq_bin=$(command -v jq || true)
if [ -z "$jq_bin" ] && [ -x /usr/bin/jq ]; then jq_bin=/usr/bin/jq; fi
if [ -z "$jq_bin" ]; then
	echo "jq is required. Install it (brew install jq) and run again." >&2
	exit 1
fi
node_bin=$(command -v node || true)

mkdir -p "$cfg/hooks"

# 1. Link the hook and the status line to this repo, so `git pull` updates them.
link() {
	local src=$1 dst=$2 label=$3
	if [ -L "$dst" ] && [ "$(readlink "$dst")" = "$src" ]; then
		say "$label" "already linked"
		return
	fi
	if [ -L "$dst" ] || [ -e "$dst" ]; then
		if [ -f "$dst" ] && [ ! -L "$dst" ] && cmp -s "$src" "$dst"; then
			rm "$dst"
		else
			mv "$dst" "$dst.bak-$stamp"
			say "$label" "moved the old one to $(basename "$dst").bak-$stamp"
		fi
	fi
	ln -s "$src" "$dst"
	say "$label" "linked to $src"
}
link "$here/prompt-sharpener.js" "$cfg/hooks/prompt-sharpener.js" "hooks/prompt-sharpener.js"
link "$here/statusline.sh" "$cfg/statusline.sh" "statusline.sh"

# 2. Settings: merge only what is missing; back up first when anything changes.
[ -f "$settings" ] || echo '{}' >"$settings"
add_hook=0
[ -n "$node_bin" ] && add_hook=1
tmp=$(mktemp)
"$jq_bin" --argjson keep "$keep_connectors" --argjson add_hook "$add_hook" '
	def has_sharpener:
		[(.hooks.UserPromptSubmit // [])[] | (.hooks // [])[] | (.command // "") | contains("prompt-sharpener.js")] | any;
	def ours_or_unset:
		(.statusLine == null) or ((.statusLine.command // "") | test("caveman-statusline|\\.claude/statusline\\.sh"));
	(if $add_hook == 1 and (has_sharpener | not) then
		.hooks.UserPromptSubmit = ((.hooks.UserPromptSubmit // []) + [{hooks: [{type: "command", command: "node \"$HOME/.claude/hooks/prompt-sharpener.js\"", timeout: 5}]}])
	else . end)
	| (if ours_or_unset then .statusLine = {type: "command", command: "bash \"$HOME/.claude/statusline.sh\""} else . end)
	| .modelSettings["claude-opus-5-5"].autoCompactWindow = 200000
	| .modelSettings["claude-opus-5-5"].effortLevel //= "medium"
	| (if $keep == 1 then del(.disableClaudeAiConnectors) else .disableClaudeAiConnectors = true end)
' "$settings" >"$tmp"
"$jq_bin" empty "$tmp"
if cmp -s "$tmp" "$settings"; then
	say "settings.json" "already set"
else
	cp -p "$settings" "$settings.bak-$stamp"
	cat "$tmp" >"$settings" # write in place: keeps permissions and any symlink
	say "settings.json" "updated (backup: settings.json.bak-$stamp)"
fi
rm -f "$tmp"

if [ -z "$node_bin" ]; then
	say "prompt sharpener" "NOT registered: node not found. Install Node, then run again."
fi
if ! "$jq_bin" -e '(.statusLine.command // "") | test("\\.claude/statusline\\.sh")' "$settings" >/dev/null; then
	say "statusLine" "kept your own; ours is: bash \"\$HOME/.claude/statusline.sh\""
fi
if [ "$keep_connectors" = 1 ]; then
	say "claude.ai connectors" "kept"
else
	say "claude.ai connectors" "off in Claude Code (--keep-connectors keeps them)"
fi

# 3. Local skills that live outside this repo.
if [ "$skip_skills" = 1 ]; then
	say "skills" "skipped (--skip-skills)"
elif [ -z "$node_bin" ]; then
	say "skills" "skipped (node not found)"
else
	"$node_bin" "$here/trim-local-skills.js" "$cfg/skills" "$cfg/skills-backup-$stamp"
fi

# 4. Caveman: output compression; the status line shows its badge.
if ! ls -d "$cfg"/plugins/cache/caveman/caveman/*/ >/dev/null 2>&1; then
	say "caveman plugin" "not installed. In Claude Code run:"
	echo "    /plugin marketplace add JuliusBrussee/caveman"
	echo "    /plugin install caveman@caveman"
fi

echo
if [ -n "$node_bin" ]; then
	echo "Done. Restart Claude Code, then check that /hooks lists prompt-sharpener."
	echo "Turn the sharpener off any time: touch \"$cfg/prompt-sharpener.off\""
else
	echo "Done, without the prompt sharpener (install Node and run again). Restart Claude Code."
fi
