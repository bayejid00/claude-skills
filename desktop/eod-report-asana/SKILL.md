---
name: eod-report-asana
description: Writes the user's End of Day (EOD) report in Claude Desktop chat from today's Asana activity (through the Asana connector) plus any notes the user pastes, as a bold dated heading, then a numbered list with one entry per product and short detail bullets, ending with the collaboration line. Use when the user says "EOD", "make an EOD", "end of day report", "daily report", "write today's report", or pastes a previous EOD and asks for one like it.
version: 1.0.0
---

# EOD Report (Claude Desktop + Asana connector)

Build the report from what actually happened today. Never list work that did not happen, and never pad.

## Time window: local 8:00 AM to now

Cover today from **08:00 local time until now**, nothing earlier. Work before 08:00 belongs to the previous day's report. Check today's date and weekday first; never copy them from an example.

## Sources

1. **Asana connector (always).** Find the user's own activity in the window:
   - tasks they **created**,
   - tasks they **assigned** (the final assignee only),
   - tasks they **completed**,
   - tasks they **commented** on (only to find the product, never listed).
   Search tasks modified today in the user's workspace and projects, and read each task's stories/activity to see what *the user* did and when. Group by project/product. If the connector is not connected or returns nothing, say so and ask the user to paste their work instead; never invent entries.
2. **What the user pastes** (git commits, releases, SVN deploys, `wl report` output, notes). This is the main source for code work: QC, fixes, releases, pushes. A prompt or a request alone is not proof of finished work.

## Asana is supporting detail, keep it minimal

- **Merge into the product's entry.** Asana lines go under the same product entry as that product's code/QC/release work, never in a separate "Asana" entry. A product with only Asana activity gets one short entry.
- **One bullet per assignee, not per ticket:** "Assigned 6 tickets to <teammate> (security findings, axios update, WPGraphQL fatal)". Name at most 3 tickets, the most important first (security, fatal errors, releases), in the shortest wording that still identifies them. Drop audit IDs, version ranges and endpoint names.
- **Created + assigned to self** collapses to one bullet: "Created QC ticket for <topic>". Never list subtasks; they count as part of their parent.
- **Completed** tasks go in only when they are real work ("Completed the WordPress.org screenshot update"), not housekeeping.
- **Skip:** comments, reassignments between the same people, tickets the user assigned to themselves with no other work, and anything already covered by a code/release bullet.
- **At most 2 Asana bullets per product.** If more remain, fold them: "Assigned 4 more tickets to the team".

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

If the user asks for the short style, use one plain line per item, no bullets or bold except the heading:

```
**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**

QC and released <Product> <version>.
Fixed <issue> in <Product>, then released <version> to WordPress.org.
…
And collaborate with members works as expected.
```

## Rules

- **Heading always bold**, in every style: `**End of Day (EOD) Report – <Weekday>, <Mon DD, YYYY>**`, e.g. `Wednesday, Nov 25, 2026`.
- **One entry per product.** Use the product's public name, with the former name in brackets when it was renamed (e.g. "Reno Product Gallery (formerly WooGallery)"). Put the released version in the title.
- **2–5 detail bullets per entry**, each a short past-tense line in plain user terms ("Fixed YouTube videos not playing in the Video block in the editor"), never internal file or class names.
- **Say what happened to each release:** "released to WordPress.org (trunk + tag)", "tagged X.Y.Z (not deployed)", "pushed to git".
- **Pro plugins (released outside WordPress.org): always add the bullet `Sent the release zip to sir with changelog`** as the last detail of every Pro release entry (e.g. WP Carousel Pro, Real Testimonial Pro, Smart Swatches Pro). Use exactly this wording. In the short style, end the Pro line with ", and sent the release zip to sir with changelog."
- **Group small repeated tasks** into one entry, e.g. a single "Readme 'not updated after a major release' notices" entry listing each plugin and what was added.
- **Order:** the order the work was done, or the most important release first if the user prefers.
- **Always end** with the collaboration line.
- **Unsure about an item?** Leave it out and ask the user whether to add it, rather than guessing.
- Plain text the user can paste into chat or email: no tables, no emoji, no links unless asked.
