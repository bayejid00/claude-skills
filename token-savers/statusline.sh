#!/bin/bash
# Claude Code status line: caveman badge · effort · context tokens · 5-hour usage · folder name (git branch).
# Reads the status-line JSON on stdin. Uses no model tokens.

input=$(cat)
cfg="${CLAUDE_CONFIG_DIR:-$HOME/.claude}"
jq_bin=$(command -v jq || echo /usr/bin/jq)

red=$'\033[31m'
cyan=$'\033[36m'
yellow=$'\033[33m'
green=$'\033[32m'
dim=$'\033[2m'
reset=$'\033[0m'

parts=()

# Caveman badge: the plugin's own script, newest cached version (survives plugin updates).
cave=$(ls -t "$cfg"/plugins/cache/caveman/caveman/*/src/hooks/caveman-statusline.sh 2>/dev/null | head -n 1)
if [ -n "$cave" ]; then
	badge=$(bash "$cave" 2>/dev/null)
	[ -n "$badge" ] && parts+=("$badge")
fi

# One jq call. "-" is a placeholder: tab is IFS whitespace, so an empty field would shift the others.
IFS=$'\t' read -r effort ctx five dir <<<"$(printf '%s' "$input" | "$jq_bin" -r '[
	(.effort.level // "-"),
	((.context_window.total_input_tokens // 0) | floor),
	((.rate_limits.five_hour.used_percentage // -1) | floor),
	(.workspace.project_dir // .workspace.current_dir // .cwd // "-")
] | @tsv' 2>/dev/null)"

# Effort: max/xhigh burn the most thinking tokens, so show them in red.
case "$effort" in
	max | xhigh) parts+=("${red}${effort}${reset}") ;;
	- | "") ;;
	*) parts+=("${dim}${effort}${reset}") ;;
esac

# Context re-read on every call. Auto-compact runs at 200k.
if [ "${ctx:-0}" -gt 0 ] 2>/dev/null; then
	k=$(((ctx + 500) / 1000))
	if [ "$ctx" -ge 150000 ]; then
		c=$red
	elif [ "$ctx" -ge 100000 ]; then
		c=$yellow
	else
		c=$green
	fi
	parts+=("${c}ctx ${k}k${reset}")
fi

# 5-hour plan usage, when Claude Code reports it.
if [ "${five:--1}" -ge 0 ] 2>/dev/null; then
	if [ "$five" -ge 90 ]; then
		c=$red
	elif [ "$five" -ge 70 ]; then
		c=$yellow
	else
		c=$dim
	fi
	parts+=("${c}5h ${five}%${reset}")
fi

# Folder the session was started in (name only), with its git branch, or the short commit when detached.
case "$dir" in
	- | "") ;;
	*)
		branch=$(git -C "$dir" symbolic-ref --quiet --short HEAD 2>/dev/null || git -C "$dir" rev-parse --short HEAD 2>/dev/null)
		parts+=("${cyan}${dir##*/}${reset}${branch:+ ${dim}(${branch})${reset}}")
		;;
esac

out=""
for p in "${parts[@]}"; do
	[ -n "$out" ] && out+=" ${dim}·${reset} "
	out+="$p"
done
printf '%s' "$out"
