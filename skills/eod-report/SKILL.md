---
name: eod-report
description: Writes the user's End of Day (EOD) report from the work actually done in the session — a dated heading, then a numbered list with one entry per plugin or task and short detail bullets (what was checked, fixed, released, deployed or pushed), ending with the collaboration line. Use when the user says "EOD", "make an EOD", "end of day report", "daily report", "write today's report", or pastes a previous EOD and asks for one like it.
version: 1.2.0
---

# EOD Report

Build the report from what actually happened today: this session's work, commits, tags, SVN revisions and releases. Never list work that did not happen, and never pad.

## Time window: local 8:00 AM to now

The report covers today from **08:00 local time until now**, nothing earlier. Apply this window to every source: worklog, Claude Code conversations, git (`git log --since="$(date +%Y-%m-%d) 08:00"`), tags, SVN and releases. Work before 08:00 belongs to the previous day's report.

## Check all Claude Code conversations

Do not rely on this session alone. Read the prompts from every Claude Code conversation on this machine since 08:00 local (transcript timestamps are UTC, so convert first):

```bash
since=$(date -u -j -f "%Y-%m-%d %H:%M" "$(date +%Y-%m-%d) 08:00" +%Y-%m-%dT%H:%M:%S)
find ~/.claude/projects -name '*.jsonl' -newermt "$(date +%Y-%m-%d) 08:00" \
  -exec jq -r --arg s "$since" 'select(.type=="user" and .timestamp >= $s and (.message.content|type)=="string")
    | "\(.timestamp) \(.cwd | split("/") | last): \(.message.content | gsub("\n";" ") | .[0:200])"' {} + 2>/dev/null \
  | sort | uniq
```

Each line is `<UTC time> <project folder>: <prompt>`. Group by project, then check that project's repo (commits, tags, pushes since 08:00) to see what actually got done; a prompt alone is a request, not proof of finished work. Skip context-continuation summaries, logins and one-word housekeeping prompts.

## Read the day's worklog

Run `~/bin/wl report` (or `~/bin/wl report YYYY-MM-DD` for another day). It prints a digest of the whole PC's day, across all sessions: manual notes the user logged with `wl "…"` (always include these — e.g. Asana tickets, meetings), git commits/tags/uncommitted work per repo, Claude Code prompts per project, release/deploy shell commands, and app/window time. Use it to recover work done in other sessions. Turn signals into plain-language entries; skip noise (idle browsing, branch housekeeping) and ask about anything ambiguous.

## Format (default: numbered list with short details)

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

1. **<Product name> (<version released>)**
   - <what was checked / reviewed (QC)>
   - <what was fixed, in user terms>
   - <released to WordPress.org (trunk + tag) / pushed to git>
   - Sent the release zip to sir with changelog   ← Pro plugins: always, as the last bullet

2. **<Next product or task>**
   - …

N. **Collaboration:** worked with team members as expected.
```

If the user asks for the short style instead, use one plain line per item, no bullets or bold:

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

QC and released <Product> <version>.
Fixed <issue> in <Product>, then released <version> to WordPress.org.
…
And collaborate with members works as expected.
```

## Rules

- **Window:** only work done between 08:00 local and now, from all Claude Code conversations plus the worklog and git, not just this session.
- **Heading always bold:** `**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**` in every style (default and short), and the Next Day Plan heading too when one is added.
- **Date:** today's date, with the weekday, e.g. `Wednesday, Nov 25, 2026`. Check the date; do not copy it from the user's example.
- **One entry per product.** Use the product's public name, with the former name in brackets when it was renamed (e.g. "Reno Product Gallery (formerly WooGallery)"). Put the released version in the title.
- **2–5 detail bullets per entry**, each a short past-tense line in plain user terms: "Fixed YouTube videos not playing in the Video block in the editor", not internal file or class names.
- **Say what happened to each release:** "released to WordPress.org (trunk + tag)", "tagged X.Y.Z (not deployed)", "pushed to git".
- **Pro plugins (released outside WordPress.org): always add the bullet `Sent the release zip to sir with changelog`** as the last detail of every Pro release entry (e.g. WP Carousel Pro, Real Testimonial Pro, Smart Swatches Pro). Use exactly this wording. In the short style, end the Pro line with ", and sent the release zip to sir with changelog."
- **Group small repeated tasks** into one entry, e.g. a single "Readme 'not updated after a major release' notices" entry listing each plugin and what was added.
- **Order:** the order the work was done, or the most important release first if the user prefers.
- **Always end** with the collaboration line.
- **Unsure about an item** (done in another session, or not visible here)? Leave it out and ask the user whether to add it, rather than guessing.
- Plain text the user can paste into chat or email: no tables, no emoji, no links unless asked.
