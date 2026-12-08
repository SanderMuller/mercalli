---
name: mercalli-setup
description: "Invoke-only — run with `/mercalli-setup` or when asked to set up Mercalli or an architecture map; never activates on its own. Publishes config/mercalli.php, picks the hosting presets and sources from what the project declares, runs the first generate, writes the first hand-written L0 file, and optionally registers the LikeC4 MCP server. Proposes and confirms every write."
disable-model-invocation: true
metadata:
  schema-required: "^1"
---

# Set up Mercalli for this project

Mercalli writes an architecture model in LikeC4: generated files from the hosting presets and the
sources the app declares (`vapor.yml`, routes, schedule, integrations), plus hand-written files for
what code cannot show. This skill makes the first model. It proposes each write and waits for a yes.

## Rules

- **Propose, then confirm.** Show the exact config block or file before you write it.
- **Facts come from the project, never from runtime config.** Read `vapor.yml`, `composer.json` and
  the tree. Do not use `about`, `config:show` or `.env` for infra facts: they describe this machine,
  not production.
- **Never write in `architecture/generated/`.** Only `mercalli:generate` writes there.
- **The MCP registration is opt-in** (Step 5).

## Step 1 — Read the project (read-only)

- Hosting: `vapor.yml` in the root means Vapor. Laravel Cloud has no file to detect; ask the user.
  Ask also whether there is a secondary (failover) platform.
- Is `config/mercalli.php` published? If yes, every proposal is relative to it.
- Is Node 22 or later on the PATH? `generate` and `check` need no Node; `validate`, `build` and the
  MCP server do.

## Step 2 — Propose config/mercalli.php

Publish with `php artisan vendor:publish --tag=mercalli-config` as part of the confirmed write. Then
propose, each with a one-line reason:

- **`hosting.primary` / `hosting.secondary`** — `vapor` or `laravel-cloud`. A secondary platform adds
  the failover flow and the failover incident category.
- **`sources`** — keep the defaults (`vapor`, `routes`, `schedule`, `events`, `integrations` on).
  Switch `vapor` off only when the app has a `vapor.yml` that is not its hosting.
- **`cloud`** — only for Laravel Cloud hosting: switch `sources.cloud` on and set
  `cloud.environment` to the environment ID from `cloud environment:list --json`. When the user has
  API tokens for more than one organization, the non-interactive `cloud` commands that Mercalli runs
  fail with "Multiple API tokens found" until the user runs
  `cloud repo:config <application> --organization=<org>` in the project root. That command writes a
  default for the repository; it is the user's step, not an edit the agent makes.
- **`integrations`** — a package → title entry for each integration package that Mercalli does not
  know. Run Step 3 first and add entries only for integrations that are missing from `integrations.c4`.
- **`integration_categories`** — when `integrations.c4` has many of the app's own systems under
  Other, propose categories for them (for example `'Insurers' => ['ASR AOV', 'Movir']`). Use the
  titles from `integrations.c4`.
- **`incidents`** — the app's own categories (for example SSO, provisioning, payments). Put the key
  words of the error text in `symptoms`: LikeC4 search matches every word.

## Step 3 — Generate

Run `php artisan mercalli:generate`. Read the run report:

- An absent source (no `vapor.yml`, no routes) is reported and skipped. Confirm that this is correct.
- A failed source stops the run and writes nothing. Fix the cause; do not switch the source off to
  get past it.

Read the generated files and check the integrations, route groups, queues and environments against
what the user knows about the app.

## Step 4 — Write the first hand-written file

Propose `architecture/model.c4` with:

- the people and external systems around the app. Do not write `view index`: Mercalli generates the
  **Start here** view (`index`), which shows every top-level element next to the areas of the app.
  A hand-written view gets another ID (for example `context`);
- external systems that no source detects (object storage outside Laravel disks, a CDN outside
  `vapor.yml`, the IdP of the customers);
- relations from those systems to generated elements (`gen.app`, `gen.vapor.api_gateway`, …);
- `extend gen.<id>` blocks for facts the generator cannot know (an engine version, an owner).

Do not declare element kinds or `incident-*` tags: `generated/specification.c4` owns them. Do not add
elements inside `gen`: `mercalli:validate` rejects them. Add new kinds and tags in a hand-written
`specification` block only when no generated one fits.

Then run `php artisan mercalli:validate` and fix every error in the hand-written file.

Offer `architecture/notes.yml` for what the team knows about a generated part: a `note`, how to get
`access`, `links` to documentation, and the app's own `fix` steps per incident category. Keys are
generated element IDs (`gen.vapor.database`). Ask the user for the facts; never copy secrets into it
(name the vault, not the password). `mercalli:generate` stops when an entry names an element that is
not in the model.

## Step 5 — MCP registration (opt-in)

Ask: "Register the MCP servers for this model in `.mcp.json`?" On yes, run
`php artisan mercalli:mcp` to show the entries, and `php artisan mercalli:mcp --write` after the
confirmation. The command merges the `mercalli` server (LikeC4) into an existing `.mcp.json`, and the
`mercalli-triage` server (`php artisan mcp:start mercalli-triage`) when the app has `laravel/mcp`.

## After setup

- Commit `architecture/`, including `generated/`: the viewer and the MCP server read the committed files.
- `php artisan mercalli:build` writes the offline viewer (one HTML file). Keep a copy outside the
  hosting platform it describes, so it opens during an outage of that platform.
- The `mercalli-update` skill keeps the model current; `mercalli-triage` uses it during an incident.
- Colleagues start at the **Start here** view. In an incident they open **Something is broken?**, or
  run `php artisan mercalli:triage "<error text>"`.
