---
name: eod-report
description: Writes the user's End of Day (EOD) report from the work actually done in the session and the day's Asana activity — a dated heading, then a numbered list with one entry per plugin or task and short detail bullets (what was checked, fixed, released, deployed or pushed), ending with the collaboration line and a Next Day Plan (priority releases and QC). Use when the user says "EOD", "make an EOD", "end of day report", "daily report", "write today's report", or pastes a previous EOD and asks for one like it.
version: 1.4.0
---

# EOD Report

Build the report from what actually happened today: this session's work, commits, tags, SVN revisions and releases. Never list work that did not happen, and never pad.

## Time window: local 8:00 AM to now

The report covers today from **08:00 local time until now**, nothing earlier. Apply this window to every source: worklog, Claude Code conversations, git (`git log --since="$(date +%Y-%m-%d) 08:00"`), tags, SVN and releases. Work before 08:00 belongs to the previous day's report.

## Check all Claude Code conversations

Do not rely on this session alone. Read the prompts from every Claude Code conversation on this machine since 08:00 local (transcript timestamps are UTC, so convert first):

```bash
since=$(date -u -r "$(date -j -f "%Y-%m-%d %H:%M:%S" "$(date +%Y-%m-%d) 08:00:00" +%s)" +%Y-%m-%dT%H:%M:%S)
find ~/.claude/projects -name '*.jsonl' -newermt "$(date +%Y-%m-%d) 08:00" \
  -exec jq -r --arg s "$since" 'select(.type=="user" and .timestamp >= $s and (.message.content|type)=="string")
    | "\(.timestamp) \(.cwd | split("/") | last): \(.message.content | gsub("\n";" ") | .[0:200])"' {} + 2>/dev/null \
  | sort | uniq
```

Each line is `<UTC time> <project folder>: <prompt>`. Group by project, then check that project's repo (commits, tags, pushes since 08:00) to see what actually got done (for work that leaves no commit, read that session's last replies); a prompt alone is a request, not proof of finished work. Skip context-continuation summaries, logins and one-word housekeeping prompts.

## Read the day's worklog

Run `~/bin/wl report` (or `~/bin/wl report YYYY-MM-DD` for another day). It prints a digest of the whole PC's day, across all sessions: manual notes the user logged with `wl "…"` (always include these — e.g. Asana tickets, meetings), git commits/tags/uncommitted work per repo, Claude Code prompts per project, release/deploy shell commands, and app/window time. Use it to recover work done in other sessions. Turn signals into plain-language entries; skip noise (idle browsing, branch housekeeping) and ask about anything ambiguous.

## Read the day's Asana activity

Run `python3 ~/.claude/scripts/asana-eod.py` (add `YYYY-MM-DD` for another day; token in `~/.config/asana/token`; takes a minute or two, so run it in the background). It prints, per project, what the user did in Asana today: `Created`, `Assigned` (final assignee only), `Completed`, `Commented`. Read it to the end before writing.

**If Asana is disconnected, use Chrome.** That means the Asana MCP is not connected or asks to sign in, or the script fails (401, missing token, no network). Also use Chrome when the user asks for it. Don't stop the report to reconnect:

1. Load the Claude in Chrome tools and work in a new tab. Read only: never complete, edit, assign or comment on a task.
2. Open https://app.asana.com/0/search, then **More filters > Add filter > Dates > Modification date > Today** and **Search**. Scroll to the end of the list.
3. The list shows the whole team's activity. To keep only the user's own, add **Add filter > People** (created by the user), and search again with the user as assignee and **Completion date > Today**. For a task that is still unclear, open it and read who did what under **All activity**.
4. Apply the 08:00 window and the rules below, then close the tab.
5. Not signed in to Asana: ask the user to sign in; never type a password. Chrome not available either: write the report without Asana and say so under it.

Asana is supporting detail, not the report. Keep it to the minimum:

- **Merge into the product's entry.** Asana lines go under the same product entry as that product's git/QC/release work, never as a separate "Asana" entry. A product with only Asana activity gets one short entry.
- **One bullet per assignee, not per ticket:** "Assigned 6 tickets to <teammate> (security findings, axios update, WPGraphQL fatal)". Name at most 3 tickets, the most important first (security, fatal errors, releases), the shortest wording that still identifies them; drop audit IDs, version ranges and endpoint names.
- **Created + assigned to self** collapses to one bullet: "Created QC ticket for <topic>". Subtasks are never listed one by one; they count as part of their parent.
- **Completed** tasks go in only when they are real work ("Completed the WordPress.org screenshot update"), not housekeeping.
- **Skip:** comments, reassignments between the same people, tickets assigned to the user by themselves with no other work, and anything already covered by a git/release bullet.
- **At most 2 Asana bullets per product.** If more remain, fold them: "Assigned 4 more tickets to the team".

## Format (default: numbered list with short details)

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

1. **Daily checks**
   - Added attendance to own Google Sheet
   - Checked the plugin monitor panel: acknowledged free plugin releases and reviewed other warnings and issues
   - Checked support status and release gap of all plugins

2. **<Product name> (<version released>)**
   - <what was checked / reviewed (QC)>
   - <what was fixed, in user terms>
   - <released to WordPress.org (trunk + tag) / pushed to git>
   - Sent the release zip to sir with changelog   ← Pro plugins: always, as the last bullet

3. **<Next product or task>**
   - …

N. **Collaboration:** worked with team members as expected.

**Next Day Plan**

1. **Priority releases**
   - <Product> <version>: <what is left before release>

2. **Priority QC**
   - <Product> <version>: <what to check>

3. **Follow-up**
   - <feedback, support or handed-over work to watch>
```

If the user asks for the short style instead, use one plain line per item, no bullets or bold:

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

QC and released <Product> <version>.
Fixed <issue> in <Product>, then released <version> to WordPress.org.
…
And collaborate with members works as expected.

**Next Day Plan**
Release <Product> <version>.
QC <Product> <version>.
```

## Next Day Plan (always, after the collaboration line)

- **Sources only, no guesses:** work left unfinished today, blockers and items deferred to the next version, releases waiting for the manager, branches ready for review, and open Asana tasks that are urgent, high priority, due today or tomorrow, or waiting for the user's QC.
- **Priority releases first**, then **Priority QC**, then **Follow-up**. Most urgent first in each: security, fatal errors and broken frontends, then due dates, then the rest.
- **At most 4 bullets in each group**, one line each: product, version, and the next step. Leave out an empty group.
- A product already released today goes under Follow-up, not under releases. Waiting on someone's branch: say so ("when <name>'s branch is ready").
- Write plans as plans ("QC the license fix"), never as finished work.
- **Heading:** "Next Working Day Plan" when tomorrow is a day off the user has told you about; otherwise "Next Day Plan".
- Below the report, tell the user the order is a suggestion, and name any item seen only as an Asana task and not checked in the code.

## Rules

- **Window:** only work done between 08:00 local and now, from all Claude Code conversations plus the worklog and git, not just this session.
- **Heading always bold:** `**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**` in every style (default and short) and the Next Day Plan heading.
- **Date:** today's date, with the weekday, e.g. `Wednesday, Nov 25, 2026`. Check the date; do not copy it from the user's example.
- **Daily checks always first:** entry no. 1 of every report is the "Daily checks" entry with exactly the three bullets in the format above. The user does these every day and asked for them as a standing entry, so they need no proof from the worklog. Product entries start at no. 2. In the short style, make it one plain first line.
- **One entry per product.** Use the product's public name, with the former name in brackets when it was renamed (e.g. "Reno Product Gallery (formerly WooGallery)"). Put the released version in the title.
- **2–5 detail bullets per entry**, each a short past-tense line in plain user terms: "Fixed YouTube videos not playing in the Video block in the editor", not internal file or class names.
- **Say what happened to each release:** "released to WordPress.org (trunk + tag)", "tagged X.Y.Z (not deployed)", "pushed to git".
- **Pro plugins (released outside WordPress.org): always add the bullet `Sent the release zip to sir with changelog`** as the last detail of every Pro release entry (e.g. WP Carousel Pro, Real Testimonial Pro, Smart Swatches Pro). Use exactly this wording. In the short style, end the Pro line with ", and sent the release zip to sir with changelog."
- **Group small repeated tasks** into one entry, e.g. a single "Readme 'not updated after a major release' notices" entry listing each plugin and what was added.
- **Order:** the order the work was done, or the most important release first if the user prefers.
- **Always end** with the collaboration line, then the Next Day Plan.
- **Unsure about an item** (done in another session, or not visible here)? Leave it out and ask the user whether to add it, rather than guessing.
- Plain text the user can paste into chat or email: no tables, no emoji, no links unless asked.
