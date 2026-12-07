# Mercalli — Zoomable Architecture Map (Architectuurplaat) for Laravel Apps

<!-- spec:planned-at 7db025fd002e5329af2ed82ae1e5849ada52d48f 2026-12-07 -->

## Overview

Mercalli (`sandermuller/mercalli`) is an open-source Laravel package. It gives a Laravel app on Vapor or Laravel Cloud an architecture map, an "Architectuurplaat" at every zoom level. It also maps an incident category to the parts of the architecture it affects. Humans use a static offline viewer. AI agents use an MCP server.

The name pairs with Richter. Richter measures the size of a change (blast radius in code). Mercalli measures where an incident has an effect (location in the architecture).

hihaho is the first adopter. This spec ends with a fictional example model. The hihaho adoption is a separate follow-up (see § 7).

---

## Assumptions

### Load-bearing decisions

- Mercalli is a separate public Laravel package under `sandermuller/`. It is created with the `repo-new` CLI and bootstrapped with the `repo-init` skill (category `laravel-package`). It is not part of the hihaho app.
- LikeC4 is the modeling and rendering engine. Its version is pinned. Prototypes of LikeC4, Mermaid, D2 and Structurizr confirmed that only LikeC4 meets all requirements (see § 1).
- The model has three input layers: detectors, a config file with hosting presets and the incident catalog, and hand-written `.c4` files. The config selects the primary and secondary hosting (for hihaho: Vapor primary, Laravel Cloud secondary).
- `mercalli:generate` is pure PHP. It reads only detector sources and the config. It never parses hand-written `.c4` files. LikeC4 validation is a separate step.
- Presets are generated into `generated/` on every run. The app changes them only through `extend` blocks in hand-written files. (Originally drafted as "copied once into `architecture/presets/` and owned by the app" — corrected during the Codex review, because copied files go stale on a package upgrade or a hosting change.)
- The incident catalog is defined in the config (or a YAML file that the config points to). Mercalli writes each category as a `.c4` element with metadata, and generates its views. Elements get incident tags from their kind (detectors) or by hand (hand-written files). (Originally drafted as hand-written `.c4` categories — corrected during the Codex review, because PHP cannot read them.)
- Incident triage data lives in the `.c4` model. Agents use the built-in LikeC4 MCP server. Mercalli ships no MCP server of its own in this version. Phase 1 proves that this works before other phases start.
- A detector run is all or nothing. An absent source emits nothing. A source that is present but fails (broken YAML, a failing command, invalid JSON, lost Cloud authentication) stops the run, and the run writes no files.
- Generated `.c4` files are committed, so the viewer and the MCP read them without running PHP.
- Agent skills keep the model current, the same way developer docs are kept current. No CI gate fails on drift. `mercalli:check` exists for the skill and for manual use.
- The generated model stays at architecture level. It has no package versions, no single routes and no command arguments.
- Infra facts come from `vapor.yml` and the hosting config, never from runtime config (`about`, `config:show`). Runtime config describes the machine that runs the command, not production.
- Optional sources (laravel-brain, the Cloud CLI) change the output only when the config switches them on, never because they are installed or authenticated.
- Mercalli does not depend on Richter or on the Laravel first-party tools Ranger and Surveyor. laravel-brain is an optional source.
- The hihaho adoption is a separate follow-up with its own Jira issue and its own spec in the hihaho repo, not a phase of this spec.

### Mechanical confirmations

- Artisan prefix is `mercalli:`.
- Supported Laravel versions: 12 and later.
- The skills ship as Boost skills under `resources/boost/skills/`, like Richter does (`vendor/sandermuller/richter/resources/boost/skills/`).
- The public repo ships a fictional example model. It contains no hihaho names, domains, resource IDs or customer names.
- "CISM" in the original ask means two things: cmi5, and SCIM provisioning (`app/Models/Scim/`, `routes/scim.php`).

---

## Terminology

- **Architectuurplaat**: one architecture diagram at one zoom level. In LikeC4 terms: one view.
- **Model**: the full set of `.c4` files (generated + hand-written) for one app. One model gives many views.
- **Level 0 (context)**: the app and the systems and people around it.
- **Level 1 (containers)**: the parts of one area (infra, backend, integrations).
- **Level 2 (detail)**: the inside of one container (for example how Vapor runs HTTP, queue and CLI on Lambda).
- **Flow**: a LikeC4 dynamic view. It shows ordered steps across elements, and risk points as step notes.
- **Incident category**: an entry in the config catalog. Mercalli writes it as a `.c4` element with metadata, plus a tag `#incident-<slug>` that marks the elements it can involve.
- **Preset**: the elements, flows and default incident categories that Mercalli generates for one hosting platform.
- **Drift**: a difference between the committed generated files and what `mercalli:generate` produces now.

---

## 1. Engine — LikeC4

Prototype evidence: `.context/archplaat-prototypes/` in this workspace (LikeC4 1.61.1, MIT).

- Drill-down: a scoped view (`view x of element`) becomes a click target automatically.
- Flows: `dynamic view` with steps; risk text as step `notes`.
- Highlight: `#incident-*` tags plus a style rule. A style rule applies **per view**, so Mercalli generates the highlight views (§ 5). Global styles were not tested.
- Deployment model: `deployment { environment … }` describes Vapor and Laravel Cloud as two environments of the same app. Trap found in the prototype: `include prod.**` rendered an empty view; `include prod, prod.*, prod.**` works.
- Offline viewer: `likec4 build --output-single-file --use-hash-history --base ./` gives one HTML file (about 4 MB) that opens over `file://`.
- MCP: `likec4 mcp --stdio` exposes 22 tools. `query-by-tags` with `incident-database` returned the database element and the 3 views that include it. The prototype did not test the path from a symptom to a category's checks. Phase 1 tests it.
- Node is needed only to validate, build and run the MCP. `generate` and `check` are pure PHP.

Main risk: LikeC4 has mostly one maintainer and releases often, and the DSL changed between minor versions. Mitigation: pin the version in config, validate the example model in the package test suite, and keep the generated DSL simple.

## 2. Package Shape

- Config file `config/mercalli.php`: the model path (default `architecture/`), the pinned LikeC4 version, `hosting.primary` / `hosting.secondary` (each a preset key: `vapor`, `laravel-cloud`), the detectors that are switched on, the package → integration map overrides, and the incident catalog.
- Commands (intent, not signatures):
  - `mercalli:generate` — runs the detectors and the presets in memory, then replaces `architecture/generated/` in one step. It never touches hand-written files. Generated files that no longer belong are removed and listed in the run report.
  - `mercalli:check` — runs `generate` in memory and reports drift against the committed generated files: changed, new and obsolete files. It exits non-zero on drift. It is for skills and manual use, not a CI gate.
  - `mercalli:validate` / `mercalli:build` — run the pinned LikeC4 through `npx`. `build` writes the single-file viewer. If Node is not present, they fail with an install hint.
  - `mercalli:mcp` — prints or writes the `.mcp.json` entry for the LikeC4 MCP server, pointed at the model path.
- Skills (Boost):
  - `mercalli-setup` — installs the package, chooses the presets, and writes the first hand-written L0 file.
  - `mercalli-update` — runs when a change touches hosting, queues, storage, schedule, entry-point groups, integrations, deploy hooks or the incident catalog. It runs `generate` and then `validate`, and updates the hand-written flows, tags and `extend` blocks that the change affects.
  - `mercalli-triage` — gives the incident workflow over the LikeC4 MCP: from a symptom or error text to a category, to the elements, then the checks and where to look.

## 3. Model Layout, Ownership and IDs

```
architecture/
├── generated/        ← written only by mercalli:generate, committed, never edited
└── *.c4              ← hand-written: L0, integrations, flows, failover, tags, extend blocks
```

Ownership — one source per element:

| Source | Owns |
|---|---|
| Preset (generated) | Hosting elements, the deployment environment per platform, the platform flows, the default incident categories |
| Detectors (generated) | Facts the app declares: environments, queues, database, cache, storage, scheduler, route groups, integrations, deploy-hook steps |
| Config catalog (generated) | Incident category elements, their metadata, the highlight views |
| Hand-written | Everything else, plus `extend` blocks on generated elements |

- A detector fact overrides the preset default for the same element (for example the real queue names replace the preset's placeholder queue).
- Generated IDs live in the reserved `gen.*` namespace. `validate` rejects a hand-written element in `gen.*`.
- IDs are slugs of the source name: a route group is `host` + first prefix segment, a queue is its unprefixed name, an integration is its catalog key. When two sources produce the same ID, the run stops with an error that names both sources.
- When a generated element disappears, a hand-written reference to it fails `validate`. This is intended: the map must not point at things that do not exist. `mercalli-update` fixes the reference.

## 4. Detectors — Sources and Allowed Output

Each detector has one source. An absent source emits nothing and appears in the run report. A present source that fails stops the run (see Assumptions).

| Fact | Source | Allowed in the output |
|---|---|---|
| Environments, memory, timeouts, queues, database, cache, storage, network, firewall, scheduler, runtime, build + deploy hooks | `vapor.yml` via `symfony/yaml` | Resource names and numbers. A hook is shown by its command name only (`migrate`, `deployment:successful`), never with arguments. Not through `Laravel\VaporCli\Manifest`, which is a CLI internal. |
| Laravel Cloud environment, instances, database, cache, buckets | `cloud … --json` CLI (optional, switched on in config) | Names and types. Never `--show-sensitive`. |
| HTTP entry points | `route:list --json` | Groups only: host + first prefix segment. A new route inside an existing group gives no drift. The controller namespace is used only to match an integration. |
| Scheduled tasks | `schedule:list --json` | One scheduler element; tasks as command names with their frequency in L2. |
| Events → listeners | `event:list --json` | Only listeners that the integration matcher assigns to an integration (by namespace). |
| Installed integrations | `roster:scan` JSON (or `composer.lock`) + Mercalli's own package → integration map | Integration names. No versions. |
| Integrations without a package (LTI, SCIM, OIDC, SCORM, xAPI, cmi5, Caliper) | Route groups + controller/service namespaces + `config/services.php` keys | Integration names and config key names, never values. |
| Queue per job | `onQueue` / `$queue` / queue enum | Queue name per job family. |
| Jobs, listeners, observers, admin surfaces, outbound HTTP hosts, AI agents | laravel-brain `brain:scan` JSON (optional, switched on in config) | Class families, config key names, provider names. |

Not detectable, so always hand-written: object storage outside Laravel disks (for hihaho: Azure Blob Storage + Front Door through its own handler), the failover setup, CDN rules outside `vapor.yml`, flows and their risk points, and incident symptoms and checks.

## 5. Views, Flows and Incident Catalog

- Levels: L0 context, L1 per area (infra, backend, integrations), L2 per container. Each element links to its child view. Drill-down always opens the normal view, not an incident view.
- Deployment views: one per hosting environment, from the presets plus the detectors.
- Preset flows (Vapor): HTTP request (CloudFront / API Gateway → HTTP Lambda → app → database, cache, S3, SQS), queue job (dispatch → SQS → queue Lambda → retry → failed job), scheduler (EventBridge → CLI Lambda → command), deployment (build → asset upload → activate → deploy hooks). The deploy flow gets its steps from the detected `deploy:` hooks. A `migrate` hook gets a risk note: the CLI timeout, a DDL lock that stays on the server after a timeout, and Lambda retries.
- Preset flows (Laravel Cloud): request, queue, scheduler, deployment, and failover switch-over.
- Incident catalog: each category in the config has a slug, a title, symptoms and error patterns, first checks, where to look (logs, Sentry, AWS console, Vapor dashboard, Cloud dashboard) and related flows. Mercalli writes it as an element of kind `incidentCategory` with that metadata. The symptoms go in the description, so `search-element` finds the category from symptom text.
- Presets ship generic categories: Database, Migration, Deploy, Compute/Lambda, Queue, Scheduler, Cache, Storage/CDN, Timeout, Failover. The app adds its own in config.
- Tags: detectors tag generated elements by kind (an SQS queue gets `#incident-queue`, a database gets `#incident-database`, the deploy flow steps get `#incident-deploy` and `#incident-migration`). Hand-written elements are tagged by hand. One element can carry several categories.
- Highlight views: per category, one view for L0 and one for each L1 area that contains a tagged element. A parent is shown when a child is tagged. In practice, a category gets 1–4 views, not one view per level.

## 6. Triage Contract (Phase 1 Gate)

An agent that has only the LikeC4 MCP must be able to do this on the example model:

1. From a symptom or error text (for example "SQLSTATE lock wait timeout during deploy"), find the matching categories with `search-element`.
2. From a category, read its checks, where to look and related flows with `read-element`.
3. From a category tag, list the affected elements and views with `query-by-tags`.
4. When two categories match, get both, with no error.

If one step fails, STOP 1 applies.

## 7. hihaho Adoption — Follow-up, Not In This Spec

This needs its own Jira issue and its own spec in the hihaho repo, after Phase 5 of this spec. The input from the research (traced at the stamp commit):

- `vapor.yml`: production + staging; 6 queues (`default`, `stats`, `mail`, `tts`, `ttsRealtime`, `aiChat`); `production-aurora-8`; `production-cache`; scheduler on; timeout 180, cli-timeout 120, queue-timeout 900; `docker-arm`; firewall with bot control; deploy hooks `migrate --force`, two translation warm-ups, `deployment:successful --vapor`.
- Failover: no Cloud config in the repo. There are only hooks: `config/cloud.php`, `app/Helpers/Classes/AppHost.php:29`, `deployment:successful --cloud`. `.ai/docs/laravel-vapor.md` describes a DR environment with Redis + Horizon. All failover facts are `NEEDS-CONFIRMATION`.
- Azure: `config/azure.php`, `app/Handlers/AzureBlobHandler.php`, Front Door CDN URL rewriting.
- Integrations: SAML SP (`routes/saml.php`) and IdP (`config/samlidp.php`), OIDC (`routes/oidc.php`), SCIM (`routes/scim.php`), LTI 1.3 (`routes/lti.php`, grade passback job), SCORM / cmi5 (package downloads + player launch routes), xAPI and Caliper (outbound jobs), 17 AI providers in `config/ai.php`, AssemblyAI, ElevenLabs, 9 video platforms in `app/Services/`, Mollie, Intercom, Sentry, inbound webhooks in `routes/webhooks.php`, and the MCP servers in `routes/ai.php`.
- Hand-written content starts from `docs/architecture.md` and `.ai/docs/architecture.md` + sub-docs. hihaho categories (Authentication/SSO, Provisioning (SCIM), LMS/learning standards, AI integration, Video platform) and risk notes come from `.ai/docs/laravel-vapor.md` and `.ai/docs/database-scale-and-ddl.md` (HPB-5876 deploy-hook incident as the migration example).
- The follow-up can ship with failover marked `NEEDS-CONFIRMATION`. It is done only when Open Question 1 has an answer and a person has fetched the viewer from that location without AWS.
- Known doc drift found during research: `.ai/docs/laravel-vapor.md:113` lists 3 queues, but `vapor.yml` has 6. This supports generating from the source. Fixing that doc is out of scope.

---

## Edge Cases

| Scenario | Handling |
|----------|----------|
| App has no `vapor.yml` (Cloud only, or other hosting) | The Vapor detector emits nothing and reports it. The model comes from the selected preset + hand-written files. Tests in `detectors`. |
| `vapor.yml` is present but broken | The run stops and writes nothing. The last committed output stays. Tests in `model-core` + `detectors`. |
| A source disappears for real (a queue is removed) vs. a failed read | A removal drops the element and reports the obsolete file. A failed read stops the run. Separate tests in `detectors`. |
| `vapor.yml` has several environments | One deployment environment per Vapor environment. Queue names carry their per-environment prefix in L2 only. Tests in `detectors`. |
| `about` / `config:show` report the local driver (redis, log) | Never used for infra facts. Test in `detectors`. |
| Large route count (hihaho has 670) | Groups only. A new route inside a group gives no drift. Tests in `detectors`. |
| The same prefix on two hosts | Two groups, because the ID includes the host. Test in `detectors`. |
| A controller namespace changes, the prefix does not | No drift in the group. The integration match can change. Test in `detectors`. |
| Two source names give the same ID | The run stops with an error that names both. Test in `model-core`. |
| `composer.json` version bump | No drift, because versions are not in the output. Test in `detectors`. |
| Hand-written file refers to a generated element that disappeared | `validate` fails. `mercalli-update` gives the fix. Test with the example model in `model-core`. |
| Hand-written element in `gen.*` | `validate` rejects it. Test in `model-core`. |
| Node or npx missing | `generate` and `check` work (pure PHP). `validate`, `build` and `mcp` fail with an install hint. Test in `model-core`. |
| Incident category renamed or removed in config, Node absent | `generate` rewrites the category element and its views and reports the obsolete files. Test in `incident-catalog`. |
| Hosting changes (Vapor → Cloud as primary) | The preset output is regenerated. No stale preset files, because nothing is copied. Test in `model-core`. |
| Package upgrade changes a preset | The next `generate` shows the change as drift. App changes stay in `extend` blocks. Test in `model-core`. |
| LikeC4 version bump changes the DSL | The version is pinned in config. The package test suite validates the example model on the pinned version. |
| laravel-brain or the Cloud CLI is installed but not switched on | No effect on the output. Test in `brain-source` and `cloud-adapter`. |
| Cloud CLI switched on but not installed or not authenticated | Not installed: absent source, reported. Installed but auth lost: the run stops. Tests in `cloud-adapter`. |
| A secret could reach the model (hook arguments, URLs, config values) | Only the allowed output in § 4 is written: hooks by command name, config by key name. Test with fixture secrets in hook arguments, URLs and config values, checked in the generated `.c4` and the built HTML. Test in `detectors`. |
| Two incident categories match one symptom | Both are returned. Test in `triage-spike` and `incident-catalog`. |
| An incident spans two L1 areas | One highlight view per area plus L0. Test in `incident-catalog`. |
| An integration matched by both a package and a route group | One element. The package map sets the name; the route group adds the entry point. Test in `detectors`. |

---

## Implementation

### Phase 1: Triage Spike — Prove the MCP Contract (Priority: HIGH)

**ID:** triage-spike · **Depends:** none

- [x] Hand-write a minimal example model with two incident categories as `incidentCategory` elements (metadata + symptoms in the description) and tagged elements — no PHP yet, extends the prototype in `.context/archplaat-prototypes/likec4/`
- [x] Walk the § 6 triage contract over `likec4 mcp --stdio` on the pinned version; record the exact tool calls and answers in Findings
- [x] Tests — a scripted MCP probe that asserts the four contract steps; it becomes the package's MCP test later

### Phase 2: Repo Scaffold (Priority: HIGH)

**ID:** scaffold · **Depends:** triage-spike

- [x] Create `sandermuller/mercalli` with `repo-new` + `repo-init` (`laravel-package`); confirm that the scaffold can ship Boost skills and a pinned Node dev toolchain (STOP 5)
- [x] Move the spike model and probe into the repo as the starting example model and MCP test

### Phase 3: Model Core — Config, Presets, Emitter, Commands (Priority: HIGH)

**ID:** model-core · **Depends:** scaffold

- [x] `config/mercalli.php` per § 2, with the incident catalog and the switches for optional sources
- [x] In-memory emitter — builds all output, then replaces `generated/` in one step; deterministic order so an unchanged rerun is byte-equal; nothing written when any present source fails
- [x] ID rules — `gen.*` namespace, slug derivation, collision error naming both sources
- [x] Vapor and Laravel Cloud presets as generated output — elements, deployment environment (use the `env, env.*, env.**` include form), flows, default categories; detector facts override preset defaults
- [x] `mercalli:generate`, `mercalli:check` (changed / new / obsolete files), `mercalli:validate`, `mercalli:build`, `mercalli:mcp`
- [x] Extend the example model to use both presets and `extend` blocks
- [x] Tests — the `model-core` rows in § Edge Cases, plus `likec4 validate` on the example model

### Phase 4: Detectors (Priority: HIGH)

**ID:** detectors · **Depends:** model-core

- [x] Vapor detector on `vapor.yml` (symfony/yaml) — the facts in § 4, hooks by command name only
- [x] Deploy-hook risk notes — a `migrate` hook adds the timeout/lock/retry note to the deploy flow
- [x] Artisan JSON detectors — route groups (host + first prefix), schedule, event → listener through the integration matcher
- [x] Integration detector — `roster:scan` / `composer.lock` + the package → integration map, and route/namespace/config-key matchers for integrations without a package
- [x] Queue-per-job static scan
- [x] Tag generated elements by kind for the incident catalog (§ 5)
- [x] Absent vs. failed source — absent is reported, failed stops the run
- [x] Tests — the `detectors` rows in § Edge Cases, with fixture apps, including the secret-leak test on `.c4` and built HTML

### Phase 5: Incident Catalog and Highlight Views (Priority: HIGH)

**ID:** incident-catalog · **Depends:** model-core

- [x] Emit each config category as an `incidentCategory` element with its metadata and the symptoms in the description
- [x] Highlight views per § 5 — L0 plus each L1 area with a tagged element; parents shown for tagged children
- [x] Re-run the § 6 contract on the generated example model with the probe from Phase 1
- [x] Tests — the `incident-catalog` rows in § Edge Cases, and the MCP probe

### Phase 6: Boost Skills (Priority: HIGH)

**ID:** skills · **Depends:** detectors, incident-catalog

- [x] `mercalli-setup`, `mercalli-update`, `mercalli-triage` under `resources/boost/skills/`, following the Richter skill layout
- [x] `mercalli-update` names its triggers (§ 2) and tells the agent to update hand-written flows, tags and `extend` blocks too, then run `validate` — not only `generate`
- [x] `mercalli-triage` follows the § 6 contract
- [x] Tests — skill files present and synced by Boost (as the repo-init baseline checks)

### Phase 7: laravel-brain Source (Priority: MEDIUM)

**ID:** brain-source · **Depends:** detectors

- [x] Optional detector on `brain:scan` JSON, switched on in config — jobs, listeners, observers, admin surfaces, outbound HTTP hosts by config key, AI agents
- [x] Tests — fixture `brain:scan` output; no effect when installed but switched off

### Phase 8: Laravel Cloud CLI Adapter (Priority: LOW)

**ID:** cloud-adapter · **Depends:** detectors

- [x] Optional detector on `cloud … --json`, switched on in config — environment, instances, database, cache, buckets; never `--show-sensitive`
- [x] Tests — the `cloud-adapter` rows in § Edge Cases, with fixture JSON

---

## STOP Conditions

Stop and report — do not improvise — if any of these proves false during implementation:

1. **The LikeC4 MCP meets the § 6 triage contract** — if a step fails in Phase 1, the "no own MCP" decision fails. Report and propose a small laravel/mcp triage server on the `likec4 export json` output before Phase 2.
2. **A single-file LikeC4 build opens offline** — if a pinned version no longer supports `--output-single-file` over `file://`, the outage use case fails. Report before you choose another viewer.
3. **`vapor.yml` holds the infra facts** — if a Vapor app keeps infra outside `vapor.yml` (for example only in the Vapor dashboard), the detect-first approach for Vapor fails. Report which facts are missing.
4. **Generated output stays at architecture level** — if a detector cannot aggregate without single routes, versions or arguments, drift becomes noise and the skill-based upkeep fails. Report before you add finer output.
5. **`repo-init` supports this package shape** — if the `laravel-package` category cannot ship Boost skills or a Node dev toolchain, report before you build a custom scaffold.
6. **LikeC4 `extend` can change generated elements from another file** — if it cannot, the "presets are generated, not copied" decision fails. Report before Phase 3 continues.

---

## Open Questions

1. **Where is the hihaho viewer stored for outage use?** It must not depend on AWS. Options: a CI artifact, a page on an internal static host outside AWS, or a local build only. Blocks completion of the hihaho follow-up, not this spec.
2. **What is the actual Laravel Cloud failover setup?** Which parts move (HTTP, queues on Redis + Horizon, scheduler), which stay on AWS (Aurora? S3?), and how the switch happens. The code has only hooks. Needed for the hihaho failover flow and deployment view.
3. **Is the DR environment in `.ai/docs/laravel-vapor.md` (Redis + Horizon off Vapor) the same as the Laravel Cloud failover?**
4. **Read-only-mode fallback (draft `specs/HPB-3054-read-only-mode-fallback.md`)** — Azure Front Door serving static player snapshots. Should the hihaho failover view include it now, or only after that spec ships?

---

## Resolved Questions

1. **Where does the tool live?** **Decision:** a separate public repo under `sandermuller/`, created with `repo-new` + `repo-init`. **Rationale:** a tool hosted on Vapor is down when Vapor is down, and other Vapor/Cloud users can use it.
2. **Product shape?** **Decision:** a Laravel package. **Rationale:** it fits Vapor/Cloud users, installs with Composer, and runs locally during an outage.
3. **Data source?** **Decision:** detectors + config (hosting presets, incident catalog) + hand-written files. **Rationale:** detect what the app declares; config selects the hosting; hand-written files cover what code cannot show.
4. **Rendering engine?** **Decision:** LikeC4, pinned. **Rationale:** in the prototypes it was the only engine with one model, drill-down, flows, a deployment model, a working MCP and an offline single file. Structurizr tooling is frozen; Mermaid and D2 have no shared model and no MCP.
5. **Triage over MCP?** **Decision:** data in `.c4`, LikeC4 MCP only, proven first in Phase 1. **Rationale:** minimal surface; add an own server only when the contract fails (STOP 1).
6. **Location of the hihaho model?** **Decision:** `architecture/` in the hihaho repo. **Rationale:** it changes in the same PR as the code.
7. **Reuse of existing tools?** **Decision:** artisan JSON, roster and `vapor.yml` (symfony/yaml) first; laravel-brain optional; no Richter, Ranger or Surveyor. **Rationale:** Richter is pre-1.0 and diff-oriented, and its entry-point list is MCP-only without jobs or listeners. Ranger and Surveyor are beta and cover the data model; Ranger reads `.env`.
8. **Name?** **Decision:** Mercalli. **Rationale:** it pairs with Richter (intensity per location vs. magnitude). It is free on Packagist and npm. "Ortelius" collides with an active architecture-mapping project, and "Mercator" collides on Packagist.
9. **Drift?** **Decision:** agent skills keep the model current; no CI gate. **Rationale:** the user prefers the developer-docs upkeep model, and a CI gate adds friction to about 2% of commits.
10. **Presets copied or generated?** **Decision:** generated every run; the app changes them through `extend`. **Rationale:** copied files go stale on an upgrade or a hosting change (Codex review).
11. **Where does the incident catalog live?** **Decision:** in the config; Mercalli emits it. **Rationale:** `generate` is pure PHP and cannot parse hand-written `.c4` (Codex review).
12. **What does a failed source do?** **Decision:** stop the run, write nothing. **Rationale:** treating a failed read as empty input erases valid elements and breaks hand-written references (Codex review).
13. **Is the hihaho adoption part of this spec?** **Decision:** no; it is a follow-up with its own Jira issue and spec. **Rationale:** it is work in another repo under the hihaho workflow.

## Findings

<!-- Notes added during implementation. Do not remove this section. -->

### Phase 1 — triage spike (2026-12-07, LikeC4 1.61.1)

Files: `.context/mercalli-spike/model.c4`, `.context/mercalli-spike/probe.mjs` (run: `node probe.mjs <workspace>`), `.context/mercalli-spike/extend-test.sh`.

- **STOP 1 holds.** The probe asserts all four § 6 steps over `likec4 mcp --stdio --no-watch`:
  1. `search-element` `kind:incidentCategory lock wait timeout` → `incident.database` + `incident.migration` (both, no error — step 4). `kind:incidentCategory deploy` → `incident.migration` only.
  2. `read-element` `incident.migration` → metadata `checks`, `whereToLook`, `relatedFlows`, `incidentTag`, plus outgoing `affects` relationships to the affected elements.
  3. `query-by-tags` `anyOf: [incident-migration]` → the CLI Lambda + the database, each with `includedInViews` that lists the highlight view and the deployment flow.
  - Negative check: removing the `checks` metadata makes the probe fail.
- **Raw error text does not match.** `search-element` needs every word to match, so a full error string (`SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded`) returns 0. Key words (`lock wait`, `deadlock`) match. Consequence for Phase 6: `mercalli-triage` must tell the agent to search with 1–3 key words from the error, plus `kind:incidentCategory`. The probe asserts the 0 result, so a LikeC4 change to search shows up.
- **`tag` is reserved in `metadata`.** The key is `incidentTag`. Use that name in the emitter (Phase 3/5).
- **Category → element link has two forms.** The tag on the element (for highlight views and `query-by-tags`) and an `affects` relationship from the category (visible in `read-element` of the category). Both work. The emitter writes both: the tag for views, the relationship for agents that start at the category.
- **Category elements are in no view** (`includedInViews: []`). Not a problem for triage over MCP. A viewer user reaches categories through the highlight views.
- **STOP 6 checked early: holds.** A hand-written file can `extend gen.sqs` from a file in `generated/`, add a tag, metadata and a child element; `likec4 validate` passes and the JSON export shows the merged element.
- **STOP 2** was already confirmed by the prototype (single-file build opened over `file://`).
- The `spec` pipeline was not run: this phase has no PHP and lives outside the hihaho repo. The package repo will get its own checks from `repo-init`.

### Phase 2 — scaffold (2026-12-07)

- Created locally at `~/PhpstormProjects/mercalli` with `repo new` 1.4.0: `--type=laravel-package --variant=spatie --test-framework=phpunit --php=8.4 --laravel='^12.0||^13.0' --skill-tags=php,github --license=MIT`. The repo-init `bootstrap-laravel-package.md` phase found nothing to do: no placeholders left, `composer.lock` gitignored, all shared workflows present, Boost skills synced. `composer qa-check` passes (rector, pint, phpstan, phpunit).
- **Deviation:** PHPUnit and the spatie variant instead of the repo-init default (Pest, sander variant) for vendor `sandermuller`. Reason: this matches Richter, the sibling package (`spatie/laravel-package-tools`, `phpunit/phpunit`).
- **STOP 5 holds.** The scaffold ships Boost skills through `sandermuller/package-boost-laravel`. The Node toolchain is a `package.json` with `likec4` pinned to the exact version `1.61.1` (dev only, `export-ignore`).
- Example model: `examples/basic/model.c4`. MCP contract test: `tests/Mcp/triage-contract.mjs`. `npm run validate:example` and `npm run test:mcp` both pass. They are not in CI yet; Phase 3 adds that together with the PHP-generated example.
- GitHub repo `SanderMuller/mercalli` created as private (2026-12-07), set as `origin`. Nothing is committed or pushed yet (the user decides when).
- The spec moved from the hihaho workspace `.context/specs/` to `specs/` in this repo.

### Phase 3 — model core (2026-12-07)

- **Layout of `generated/`:** `specification.c4`, `gen.c4` (the `gen` system, the `gen` hosting deployment node, the `gen` view) and one file per top-level container (`app.c4`, `vapor.c4`, `cloud.c4`). A container file holds its elements inside `extend gen`, the relations that start in it, its deployment platform (`extend gen` in `deployment`), its scoped views, its flows and its deployment view. A hosting change therefore removes a whole file, and the run report lists it.
- **ID rules:** element IDs live under `gen`; view IDs start with `gen_` (`gen_vapor`, `gen_flow_vapor_deployment`, `gen_deployment_vapor`); deployment nodes live under the deployment node `gen`. Slugs keep `[A-Za-z0-9_-]` and turn every other run of characters into `_`. LikeC4 1.61.1 rejects 39 keywords as element names (`title`, `style`, `tag`, `view`, `views`, `notes`, …; tested one by one), and so does a leading digit; such a slug gets a leading `_`.
- **Generated specification owns the element kinds and every `incident-*` tag.** LikeC4 rejects a kind or tag that two files declare, so hand-written files may only add new kinds and tags. The example model no longer has its own specification.
- **`gen.*` guard (in `mercalli:validate`, before LikeC4 runs):** hand-written `extend gen…` blocks may add tags, metadata and relations, but not child elements or deployment nodes; a top-level `gen = …` and a `gen_` view ID are also rejected. STOP 6 showed that `extend` can add children, but a hand-written child would collide with a later generated one, so the guard forbids it. The guard blanks strings and comments before it scans.
- **Override rule:** a source fact replaces the preset element with the same ID and keeps the union of the tags; a source environment for a platform replaces all preset environments of that platform. Two presets or two sources with the same ID stop the run with a message that names both.
- **Deviation — Vapor deploy order:** § 5 lists "build → asset upload → activate → deploy hooks". Vapor runs the deploy hooks on the new release *before* it activates it, so the flow is upload assets → run deploy hooks → activate. Phase 4 adds the detected hook steps.
- **Deviation — incident catalog split:** Phase 3 merges the default categories with the config and declares their tags, and the presets tag their elements. Writing the `incidentCategory` elements and the highlight views stays in Phase 5. The example model keeps two hand-written categories until then. Defaults: database, migration, deploy, compute, queue, scheduler, cache, storage, timeout, plus failover with a secondary platform.
- **Failover:** with a secondary platform, the generator adds the `failover` flow (in the secondary's file), a `fails over to` relation between the two entry elements, and the `incident-failover` tag on both. The data path stays hand-written (Open Question 2).
- **LikeC4 commands:** `npx --yes likec4@<version>` by default; `mercalli.likec4.binary` points at a local binary instead. Without `node`/`npx`, `validate`, `build` and `mcp` stop with an install hint; `generate` and `check` never call Node. `mercalli:mcp` prints a `mercalli` server entry, and `--write` merges it into `.mcp.json`.
- **New dependencies:** `illuminate/console`, `illuminate/filesystem`, `illuminate/process` (all part of the framework the package already targets).
- **Example model:** `examples/basic/generated/` is produced by the generator with Vapor primary and Laravel Cloud secondary (`ExampleModelTest` fails when it is stale; `UPDATE_EXAMPLE=1` rewrites it). The hand-written `model.c4` shows an L0 view, an external system, an `extend` block and the two categories. The MCP contract test now asserts the generated IDs and still passes 4/4.
- **CI:** `.github/workflows/likec4.yml` runs the example and validation tests with Node, `npm run validate:example` and `npm run test:mcp`. `LikeC4ValidationTest` runs the real pinned LikeC4 and is skipped without Node.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 43 tests), `npm run validate:example` (✓ Valid, 6 files), `npm run test:mcp` (4/4). All views of the example have nodes, including both deployment views.

### Phase 4 — detectors (2026-12-07)

- **Deviation — framework objects instead of `route:list --json`, `schedule:list --json` and `event:list --json`:** the package supports `^12.0`. Laravel 12.0.0 has `--json` on none of the three commands; `event:list --json` exists from 12.20.0 and `schedule:list --json` from 12.40.0. The detectors read the objects those commands read: the router's route collection, the `Schedule` singleton's events and the event dispatcher's raw listeners. The allowed output in § 4 is unchanged.
- **Deviation — `composer.lock` instead of `roster:scan`:** the lock file is always there, needs no extra package, and gives the package names. Only `packages` counts, not `packages-dev`. Versions are never read into the model.
- **Integrations:** one element per catalog key under `gen.integrations` (own file `integrations.c4`), with metadata `packages`, `configKeys`, `listenerEvents` and `namespaces` (names only). The package map sets the title; route groups, controller and listener namespaces and app directories add evidence. A keyword (LTI, SCIM, OIDC, SAML, SCORM, xAPI, cmi5, Caliper) creates an integration without a package. A `services` key creates one too, except the skeleton keys (`mailgun`, `postmark`, `resend`, `ses`, `slack`), which only add to an integration that a package found. Relations: `gen.app -> integration 'uses'`, `integration -> route group 'calls'`.
- **The `events` switch** has no source of its own: the integration detector reads listeners only when it is on.
- **Route groups:** `gen.app.http.<host>_<segment>` (`root` for `/`). Two groups with the same ID stop the run with both titles.
- **Scheduler:** `gen.app.scheduler` with one child per task: the command name (`CommandName`, arguments dropped) or, for a callback, its description or job class basename. Metadata `schedule` lists the cron expressions. Two task names with the same ID stop the run.
- **Vapor:** one deployment environment per Vapor environment, with its settings as metadata. Queue elements use the unprefixed name (`production_default` → `default`); the per-environment names are in the description. Limits on the shared elements show one value when all environments agree, else `env: value · env: value`. Build steps and deploy hooks are command names only. The deploy flow uses the hooks of `production` (else the first environment with hooks); a `migrate` hook adds the CLI-timeout / DDL-lock / retry risk note. `vapor.yml` without a Vapor platform in `mercalli.hosting` stops the run.
- **Queue per job:** part of the Vapor detector. A queued class (`ShouldQueue`) with `$queue = '…'`, `onQueue('…')` or `onQueue(Enum::Case)` adds its namespace below the app namespace to the queue's `jobFamilies`. Jobs without an explicit queue are skipped.
- **Tags:** detector queues get `incident-queue`, scheduler tasks `incident-scheduler`; the preset elements they extend keep their tags.
- **Example:** `examples/basic/project/` holds a fixture `vapor.yml` (production + staging, migrate hook) and `composer.lock`; `ExampleModelTest` adds routes and tasks. The generated example now has `integrations.c4`, route groups, scheduler tasks, queues and two deployment environments.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 73 tests, including the secret-leak test on the generated `.c4` and on the HTML that `mercalli:build` writes with the pinned LikeC4), `npm run validate:example` (✓ Valid, 7 files), `npm run test:mcp` (4/4). All 22 views of the example have nodes.

### Phase 5 — incident catalog (2026-12-07)

- **Elements:** the catalog is written to `incidents.c4` as the container `gen.incidents` with one `incidentCategory` element per category (`gen.incidents.<slug>`). The description is `Symptoms: …`, so `search-element` finds a category from symptom words. Metadata: `incidentTag`, `checks`, `whereToLook`, `relatedFlows` and `highlightViews`. An empty catalog writes no file. A source that produces `gen.incidents` stops the run.
- **Related flows:** a flow name in the config (`deployment`) becomes the view IDs of every generated flow with that name (`gen_flow_vapor_deployment`, `gen_flow_cloud_deployment`). An entry that matches no generated flow is kept as written, so it can name a hand-written view.
- **No relations from a category to the elements it affects.** A relation would pull every category into the scoped view of each area, because `include *` adds elements with relations. The tag is the link: `query-by-tags` lists the affected elements and their views, and the category lists its highlight views in its metadata. This replaces the `affects` relations of the Phase 1 spike; the MCP contract checks `highlightViews` and `relatedFlows` instead.
- **Highlight views:** `gen_incident_<slug>` (scope `gen`, the areas with a tagged element in red, `gen.incidents` excluded) and `gen_incident_<slug>_<area>` for each area that holds a tagged element (scope: the area, its tagged children and the children that hold a tagged element in red). Both views also color every element with the tag, so hand-written tagged elements are highlighted too. The root view `gen` excludes `gen.incidents`.
- **The catalog runs after the build** (`IncidentElements::addTo`), because the highlight views depend on the final tags, including tags that `ArchitectureBuilder::tag()` adds.
- **A removed category keeps its tag on preset elements:** the preset still tags its elements, so `specification.c4` still declares the tag. Only the category element and its views disappear. This keeps the presets independent of the config.
- **Example:** the hand-written categories and highlight views in `examples/basic/model.c4` are removed; the generated catalog replaces them. The MCP contract now runs on the generated categories: `lock wait timeout` finds database and migration, `deploy hook` finds deploy and migration, the raw error string still finds nothing, and `incident-migration` lists the four tagged elements and the views `gen_incident_migration_vapor`, `gen_incident_migration_cloud` and `gen_flow_vapor_deployment`.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 80 tests), `npm run validate:example` (✓ Valid, 8 files), `npm run test:mcp` (4/4). All 52 views of the example have nodes; in the exported model the highlighted nodes have the color red.

### Phase 6 — Boost skills (2026-12-07)

- **Layout as Richter:** `resources/boost/skills/<name>/SKILL.md` with `name`, `description` and `metadata.schema-required: "^1"`. `resources/` is not export-ignored, so the skills ship in the dist archive. boost-core consumers sync them when `sandermuller/mercalli` is in their `withAllowedVendors()` list.
- **`mercalli-setup`** is invoke-only (`disable-model-invocation: true`), like `richter-setup`: it proposes and confirms every write (config, first `generate`, the hand-written L0 file, `validate`, opt-in MCP registration).
- **`mercalli-update`** activates on its own: its description names the triggers of § 2 (hosting, queues, schedule, route groups, integrations, deploy hooks, the config and the incident catalog, or drift from `mercalli:check`). Its body runs `check` → `generate` → hand-written updates (references, flows, tags, `extend` blocks, external systems) → `validate` → `check`.
- **`mercalli-triage`** activates on incident reports and follows § 6: `search-element` with `kind:incidentCategory` and 1–3 key words (never the raw error, per the Phase 1 finding), `read-element` for `checks`, `whereToLook`, `relatedFlows`, `highlightViews` and `incidentTag`, then `query-by-tags`. It reports every matching category and keeps map facts apart from observed facts. Without the MCP server it falls back to reading `incidents.c4`.
- **Test:** `BoostSkillsTest` discovers the package with boost-core's own `VendorScanner` and loads the skills with its `SkillLoader` (the path `boost sync` takes), with no errors or warnings. It also checks that every `mercalli:*` command a skill names exists, that `mercalli-update` names its triggers, and that `mercalli-triage` names each contract step. `SkillLoader` is marked `@internal` in boost-core; boost-core is a dev dependency here, so a break shows up as a failing test, not a user-facing problem.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 83 tests).

### Phase 7 — laravel-brain source (2026-12-07)

- **Deviation — no `brain:scan` JSON:** `brain:scan` has no JSON output. It writes the graph to Brain's own store for its viewer. Mercalli runs Brain's `ProjectAnalyzer` in the same process, as Richter does, behind a small `BrainGraph` interface (`LaravelBrainGraph`). Tests bind a fake graph with fixture nodes instead of fixture JSON. One test runs the real analyzer on a tiny fixture project to prove the adapter.
- **Dependency:** `laramint/laravel-brain` is a dev dependency (for the tests) and a `suggest` entry. The source is absent, with the reason `laramint/laravel-brain is not installed`, when the class does not exist. It is off by default (`sources.brain => false`), so an installed Brain changes nothing until the user switches it on.
- **Output rules:** groups under `gen.app` — `jobs` (tag `incident-queue`), `listeners`, `observers`, `admin` (Filament panel IDs), `outbound` (tag `incident-timeout`) and `ai` (one child per provider, `agents` metadata with class basenames). Job, listener and observer children are namespace families below the app namespace, not classes, so a new class in an existing family gives no drift. Outbound HTTP shows only the config key of a URL. Literal and dynamic URLs and hosts are skipped, because a literal URL can hold a token. A group with no children is not written.
- **Progress output:** `ProjectAnalyzer::analyze()` prints every step to stdout unless it gets a progress callback. Mercalli passes an empty callback so `mercalli:generate` output stays clean.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 88 tests), `npm run validate:example` (valid, 8 files; Brain is off in the example), `npm run test:mcp` (4/4).

### Phase 8 — Laravel Cloud CLI adapter (2026-12-07)

- **Commands:** `environment:get <env>`, `instance:list <env>`, `database-cluster:list` and `cache:list`, each with `--json --no-interaction`, through Laravel's process factory (`Process::fake` in tests). `--json` also suppresses the CLI's prompt output, so stdout holds only JSON. `--show-sensitive` is never passed. Fixture JSON follows the CLI DTOs (camelCase keys, read from the laravel/cloud-cli source).
- **Config:** `mercalli.cloud.environment` takes the environment ID (`env-…`), not the name. The CLI resolves a name only inside an application, which it finds from the local git branch or a prompt. An ID works the same on every machine. `mercalli.cloud.binary` (default `cloud`) takes a full path when `cloud` is not on PHP's PATH. The source also needs `laravel-cloud` as the primary or secondary hosting, like the Vapor source needs `vapor`.
- **Output:** metadata on the preset elements, no new elements. `gen.cloud`: `environment` and `php`. `app_compute`: service instances with size and replicas. `queue`: managed-queue instances. `scheduler`: `runsOn` (instances with the scheduler on). `database`: `cluster` (name and type of the cluster that holds the environment's database). `cache`: `cache` (name and type). URLs, connection data and environment variables are never read.
- **Deviation — no buckets:** `bucket:list` lists every bucket of the organization, and the CLI gives no link from a bucket to an environment. Listing them would put other apps' bucket names in this model. The preset `bucket` element stays without detected facts.
- **Failure handling:** a missing binary is an absent source (`the Laravel Cloud CLI (cloud) is not installed`). A non-zero exit (for example lost authentication), output that is not JSON, a missing name, or a database or cache ID that the lists do not contain stops the run, and nothing is written. The error shows the CLI's own `message` from its JSON error output.
- Checks run: `composer qa-check` (rector, pint, phpstan level max, 95 tests), `npm run validate:example` (valid, 8 files), `npm run test:mcp` (4/4).

### Final verification (2026-12-07)

Six review agents (conformance, code critic, security, simplification, test coverage, comments) and an eye check of the built viewer. Fixed:

- **Drill-down opened incident views (§ 5).** LikeC4 picks any `view … of <element>` as the drill-down target, and it picked `gen_incident_*` views for `gen`, `gen.vapor`, `gen.cloud` and `gen.app`. Highlight views are now unscoped (`include S, S.*, * -> S.*, S.* -> *, S <-> *`). They show nearly the same elements (one view gains three neighbors). `LikeC4ValidationTest` exports the example and asserts that no drill-down opens an incident view.
- **A quoted env value leaked as the command name.** `TOKEN="Bearer x y" ./notify.sh` gave `y`. `CommandName` now strips quote-aware assignments and an `env` prefix, and returns `command` for any name outside `[A-Za-z0-9:._-]`.
- **Symbolic links in the generated directory.** Laravel's `deleteDirectory()` empties the target of a link. `generate` now refuses to write when `generated`, `.mercalli-new` or `.mercalli-old` is a link, and it reports a failed restore or cleanup.
- **Error messages:** a YAML error names the line number only (Symfony quotes the broken line, which can hold a secret). Cloud CLI stderr is cut to its first line and 200 characters.
- **Silent config errors:** an unknown key in `mercalli.sources` and a malformed `mercalli.integrations` map now stop the run. A blank `app.name` no longer fails when `mercalli.name` is set.
- **Queue scanner:** only `$this->onQueue(…)` counts (a job that dispatches another job onto a queue is not on that queue). A fully qualified enum and a `use … as` alias resolve.
- **Collisions:** an ID collision inside one source names both source values. Two environment names with the same slug stop the run.
- **Smaller:** hidden files in `generated/` are no drift; `isPresent()` errors are wrapped like `contribute()` errors; the unused `HandWrittenInGenerated` exception is removed; 11 comments that were false are corrected, and comments that repeated the code are removed.
- **Tests added** for every failure branch the coverage audit listed (wrong-shape `vapor.yml`, invalid `composer.lock`, Cloud lookups without a match, malformed Cloud JSON, route group collision).

Recorded interpretations (the spec wording does not match the built behavior; no change made):

- Detected queues are children of the preset `SQS` element, not a replacement for it.
- With one file per container, a removed queue or category shows as a changed file (`vapor.c4`, `incidents.c4`), not as an obsolete file.
- The Vapor HTTP flow has no CloudFront or S3 step, although § 5 names both. Adding them is a small follow-up.
- Deploy flow steps carry no tags (LikeC4 dynamic steps have none); the elements in the steps carry `#incident-deploy` and `#incident-migration`.
- The incident catalog lives in config only; the optional YAML file is not built.
- `relatedFlows` keeps a name that matches no flow, so a category can point at a hand-written view.

Codex review (second model), fixed:

- `CommandName` takes the command after `artisan` only for `artisan …` or `php… artisan …`, and keeps quoted tokens whole (the scheduler quotes a PHP path that can hold spaces).
- `vapor.yml` `domain` and `asset-domain` must be host names; a URL stops the run. A `build` or `deploy` entry that is not a string stops the run. `queues: false` leaves SQS and the queue Lambda out of that environment.
- `composer.lock` without a `packages` list stops the run. Cloud list commands must return a JSON list (`{}` stops the run).
- Cloud instance type `app` maps to the app compute, `managed_queue` to the queue, and any other type (`service`) to the workers. The CLI's own test helper uses `app` for the web cluster.
- Schedule frequencies are sorted, and a sub-minute task shows its repeat (`* * * * * every 30s`).
- The queue scanner ignores comments. The hand-written guard also catches the `component extra 'Title'` declaration form. A container file name that would overwrite a core file stops the run. `generate` moves a left-over `.mercalli-old` back when `generated/` is missing. `mercalli:mcp --write` keeps other servers' JSON objects (`"env": {}`).

Codex findings not applied: a schedule callback `description()` stays the task name (a developer-written label, not an argument); integration titles that give the same key merge (composer.lock order is stable); wildcard listeners give no integration evidence; concurrent `generate` runs are not serialized.

Open follow-ups (not fixed, they need a decision):

- Vendor and debug routes (`_debugbar`, `_ignition`, Telescope, Horizon) become route groups, and some exist only in some environments. That can make `check` differ between machines. Options: exclude routes whose controller is outside the app namespace, or add an exclude list to the config.
- An optional source that is switched on but absent on one machine (Cloud CLI, Brain) gives a different model on that machine. Consider an error instead of a report when the user switched the source on.
