---
name: eod-report
description: Writes the user's End of Day (EOD) report from the work actually done in the session — a dated heading, then a numbered list with one entry per plugin or task and short detail bullets (what was checked, fixed, released, deployed or pushed), ending with the collaboration line. Use when the user says "EOD", "make an EOD", "end of day report", "daily report", "write today's report", or pastes a previous EOD and asks for one like it.
version: 1.0.0
---

# EOD Report

Build the report from what actually happened today: this session's work, commits, tags, SVN revisions and releases. Never list work that did not happen, and never pad.

## First: read the day's worklog

Run `~/bin/wl report` (or `~/bin/wl report YYYY-MM-DD` for another day). It prints a digest of the whole PC's day, across all sessions: manual notes the user logged with `wl "…"` (always include these — e.g. Asana tickets, meetings), git commits/tags/uncommitted work per repo, Claude Code prompts per project, release/deploy shell commands, and app/window time. Use it to recover work done in other sessions. Turn signals into plain-language entries; skip noise (idle browsing, branch housekeeping) and ask about anything ambiguous.

## Format (default: numbered list with short details)

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

1. **<Product name> (<version released>)**
   - <what was checked / reviewed (QC)>
   - <what was fixed, in user terms>
   - <released to WordPress.org (trunk + tag) / sent the release zip with changelog / pushed to git>

2. **<Next product or task>**
   - …

N. **Collaboration:** worked with team members as expected.
```

If the user asks for the short style instead, use one plain line per item, no bullets or bold:

```
End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>

QC and released <Product> <version>.
Fixed <issue> in <Product>, then released <version> to WordPress.org.
…
And collaborate with members works as expected.
```

## Rules

- **Date:** today's date, with the weekday, e.g. `Wednesday, Nov 25, 2026`. Check the date; do not copy it from the user's example.
- **One entry per product.** Use the product's public name, with the former name in brackets when it was renamed (e.g. "Reno Product Gallery (formerly WooGallery)"). Put the released version in the title.
- **2–5 detail bullets per entry**, each a short past-tense line in plain user terms: "Fixed YouTube videos not playing in the Video block in the editor", not internal file or class names.
- **Say what happened to each release:** "released to WordPress.org (trunk + tag)", "tagged X.Y.Z (not deployed)", "sent the release zip with changelog" (Pro plugins), "pushed to git".
- **Group small repeated tasks** into one entry, e.g. a single "Readme 'not updated after a major release' notices" entry listing each plugin and what was added.
- **Order:** the order the work was done, or the most important release first if the user prefers.
- **Always end** with the collaboration line.
- **Unsure about an item** (done in another session, or not visible here)? Leave it out and ask the user whether to add it, rather than guessing.
- Plain text the user can paste into chat or email: no tables, no emoji, no links unless asked.
