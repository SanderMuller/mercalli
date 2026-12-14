---
name: mercalli-update
description: "Keeps the Mercalli architecture model current. Activates when a change touches hosting (vapor.yml, Laravel Cloud), queues, storage, the schedule, route groups (a new first URI segment or host), integrations (a package, a services config key, an integration namespace), deploy hooks, config/mercalli.php or the incident catalog, or when `php artisan mercalli:check` reports drift. Runs generate and validate, and updates the hand-written flows, tags and extend blocks that the change affects."
metadata:
  schema-required: "^1"
---

# Update the Mercalli architecture model

The model in `architecture/` has two parts. `architecture/generated/` is written by
`php artisan mercalli:generate` only. Every other `.c4` file is hand-written. A change to the app can
make both parts wrong, so update both, the same way you update developer docs.

## When this applies

The change touches one of these:

- hosting: `vapor.yml` (environments, memory, timeouts, queues, database, cache, storage, firewall,
  build steps, deploy hooks) or the Laravel Cloud setup;
- queues: a new queue, or a job that moves to another queue;
- the schedule: a task is added, removed or renamed, or the options it runs with change;
- route groups: a route with a new first URI segment or a new host (a new route inside an existing
  group changes nothing, unless its controller namespace names an integration);
- integrations: an integration package, a `services` config key, an integration namespace or listener;
- `config/mercalli.php`, including the incident catalog.

## Step 1 — Generate

Run `php artisan mercalli:check`. No drift and no hand-written impact: stop here.

On drift, run `php artisan mercalli:generate`. Read the run report:

- A **failed source stops the run and writes nothing.** Fix the cause (for example broken YAML).
  Do not switch the source off to get past it.
- An **absent source** is reported. Check that it is meant to be absent.
- **Removed files** are listed. A whole file disappears when a hosting platform or a whole area
  goes away.

## Step 2 — Update the hand-written files

Search the hand-written `.c4` files for every generated ID that the change renamed or removed, and
for the areas it touched:

- **References to removed elements** — a relation, `extend` block, view or flow step that names an
  element that no longer exists. Point it at the new element or remove it.
- **Flows** — a hand-written dynamic view (for example a failover data path, an LTI launch, a
  webhook) whose steps the change alters. Update the steps and their risk notes.
- **Tags** — a hand-written element that a new or changed incident category affects gets the
  `#incident-<slug>` tag. A tag that no longer applies is removed.
- **`extend` blocks** — facts on generated elements (engine version, owner) that the change made wrong.
- **External systems** — a new system outside the app (an IdP, a storage service, a CDN outside
  `vapor.yml`) gets an element and its relations.

Never edit `architecture/generated/`. Never add elements inside `gen` from a hand-written file;
change generated elements only with `extend` blocks.

## Step 3 — Validate

Run `php artisan mercalli:validate`. It checks the hand-written files against the generated ones with
LikeC4 (Node is needed). A reference to an element that disappeared fails here: this is
intended. Fix every error, then run `php artisan mercalli:check` again: it must report no drift.

Commit the generated and the hand-written files in the same change as the code.
