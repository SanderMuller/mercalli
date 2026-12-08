---
name: mercalli-triage
description: "Incident triage on the Mercalli architecture map through the mercalli triage tool and the LikeC4 MCP server. Activates when the user reports a production incident, outage, error spike, failed deploy, stuck queue, timeout or a pasted error message and asks where in the architecture it goes wrong, or mentions mercalli triage. Finds the matching incident categories from key words of the symptom, reads their checks, where to look and related flows, and lists the affected elements and views."
metadata:
  schema-required: "^1"
---

# Triage an incident with the Mercalli map

The model in `architecture/` holds an incident catalog: one `incidentCategory` element per category
(`gen.incidents.<slug>`), with the symptoms in its description and the checks in its metadata. Every
element that a category can involve carries the tag `incident-<slug>`.

Two tools answer the questions below. `php artisan mercalli:mcp --write` registers both:

- the **triage tool** (`triage` on the `mercalli-triage` server, or `php artisan mercalli:triage
  "<text>" --json` without MCP) takes the raw symptom or error text and returns Steps 1–3 in one call;
- the **LikeC4 MCP server** (`mercalli`) reads the elements, relations and views themselves.

The map tells you **where to look**. It does not tell you what is wrong: the logs, Sentry and the
hosting dashboards do. Say which facts come from the map and which you observed.

## Step 0 — Triage tool first

Pass the full symptom or error text to the triage tool. It needs no key words. Each match gives the
category, the symptoms it matched, the checks, where to look, the parts and the viewer paths of the
highlight views and flows. Continue with Step 4 for the matches, and use Steps 1–3 only to read more
detail (the metadata of a part, the step notes of a flow) or when the triage tool is not available.

## Rules for the LikeC4 MCP server

- **Search with key words, never with the raw error.** `search-element` matches only when every word
  matches. A full error string (`SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded`)
  finds nothing. Use 1–3 key words from it (`lock wait`, `deadlock`, `timeout`, `deploy hook`).
- **Always add `kind:incidentCategory`** to the search, so only categories come back.
- **Report every matching category.** One symptom can match two categories (a lock wait timeout
  during a deploy is both Database and Migration). Do not pick one without a reason.
- **Without the MCP server**, read `architecture/generated/incidents.c4` and search the `.c4` files
  for the tag. The steps stay the same.

## Step 1 — Symptom to categories

Call `search-element` with `kind:incidentCategory <key words>`. No result: try other key words (the
error class, the HTTP status, the failing step) before you conclude that no category matches. Still
no result: say so, and fall back to the areas the error names (a job class → the queue area).

## Step 2 — Category to checks

For each category, call `read-element` with its ID. Its metadata gives:

- `checks` — what to check first;
- `whereToLook` — the logs, dashboards and Sentry views;
- `relatedFlows` — the flow views (dynamic views) whose steps and risk notes describe the path;
- `highlightViews` — the views that show the affected parts in red;
- `incidentTag` — the tag for Step 3.

Read the related flows: their step notes name the known risk points (for example the CLI timeout in
the migrate hook).

## Step 3 — Tag to affected elements

Call `query-by-tags` with `anyOf: [<incidentTag>]`. Each result is an element the category can
involve, with the views that include it. Read the metadata of those elements with `read-element`:
the generated metadata holds the real limits (memory, timeouts, queue names, environments).

## Step 4 — Report

Give the user, per matching category:

1. the category and why it matches the symptom;
2. the first checks, in order;
3. where to look;
4. the affected elements, with the limits that matter for this symptom;
5. the highlight view to open in the viewer (`php artisan mercalli:build`, or the committed build).
   Colleagues without an agent start at the **Start here** view and open **Something is broken?**.

Then follow the checks with the tools you have (logs, Sentry, the hosting dashboard), and report what
you observed separately from what the map says.
