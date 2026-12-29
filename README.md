# Mercalli

[![Latest Version on Packagist](https://img.shields.io/packagist/v/sandermuller/mercalli.svg?style=flat-square)](https://packagist.org/packages/sandermuller/mercalli)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/mercalli/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/sandermuller/mercalli/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/sandermuller/mercalli.svg?style=flat-square)](https://packagist.org/packages/sandermuller/mercalli)
[![License](https://img.shields.io/packagist/l/sandermuller/mercalli.svg?style=flat-square)](LICENSE)

Zoomable architecture map and incident triage for Laravel apps on Vapor and Laravel Cloud, built on LikeC4.

## Installation

```bash
composer require sandermuller/mercalli
```

## Usage

```bash
php artisan mercalli:generate   # write the model to architecture/generated
php artisan mercalli:build      # build the offline viewer and the incident guide
```

### When something is broken

`php artisan mercalli:build` writes three files: `index.html`, the start page where you choose
between an incident, the map and the AI setup; `map.html`, the LikeC4 map; and `incident.html`, the
incident guide. It refuses to build when the generated model is not current: run
`mercalli:generate` first, so the map and the guide show the same model. Three ways in, all with the
same ranking and the same fix steps:

- **The incident guide.** Open `index.html`, or open `incident.html` directly. Type what is broken or
  paste the error. It ranks the likely causes and shows, per part, the resource name per environment, how
  to get access, the facts that matter (timeouts, memory, queues) and the steps to fix it, with links
  into the map.
- **The terminal.** `php artisan mercalli:triage "SQLSTATE[HY000]: 1205 Lock wait timeout exceeded"`.
  Add `--json` for scripts.
- **An AI assistant.** `php artisan mercalli:mcp --write` registers the `triage` MCP tool and the LikeC4
  MCP server. The `mercalli-triage` skill tells the assistant how to use them.

Set `mercalli.vapor.region` (for example `eu-west-1`) to link each Vapor function to its page and
its logs in the AWS console. The guide, triage and the map show the links.

Set `mercalli.animations` to `false` to turn off the animations of the map: the glide to another view,
the zoom, the moving dashes on a line, and the box that grows or pulses. Run `php artisan mercalli:build`
again to apply it.

A command on the server can do harm of its own during an incident. Set `mercalli.vapor.commands` to
`false` and the Vapor steps no longer tell people to run `vapor command`: they point to the
CloudWatch logs of the CLI function, the `migrations` table and the failed jobs table instead.

Many apps have a dev page with the facts of the running instance: the release and commit, PHP, the
drivers and the state of the database, cache and queue connections. Set `mercalli.dev_page.url`, and
list per incident category what the page shows for it in `mercalli.dev_page.shows`. Those categories
then name the page first under **Where to look**, in the guide, the map and triage:

```php
use SanderMuller\Mercalli\Incidents\Category;

'dev_page' => [
    'url' => 'https://app.example.com/dev',
    'shows' => [
        Category::Deploy->value => 'the release and commit that run',
        Category::Database->value => 'the MySQL version and the open connections',
    ],
],
```

The keys are incident category slugs. The `Category` enum lists the built-in ones, so the link to the
category is explicit and a typo fails in the IDE. A category of the app's own, from
`mercalli.incidents`, keeps its string slug. A slug that matches no category stops the run.
With Mercalli in `require-dev`, write the plain slugs instead (`'deploy'`): production loads
`config/mercalli.php` without the dev packages, so the enum class does not exist there.

The map shows the schedule of the machine that generates it. Set `mercalli.schedule.environment` to
`production` to show that schedule instead, with the tasks and times that differ. Mercalli then loads the
schedule in a second artisan process. That process uses the config of this machine, not the config of
production: list the config values that the schedule depends on in `mercalli.schedule.config`.

The fix steps for failed jobs point to the dashboard of the app instead of a command on the server
when the app has one, set with `mercalli.queue_dashboard`. `auto` (the default) takes
[Queue Insights](https://github.com/SanderMuller/laravel-queue-insights) when it is installed with
its dashboard on: it reads failed jobs on every queue driver. Horizon sees only Redis queues, so it
is never automatic. Vapor runs SQS and Laravel Cloud runs managed queues by default. Set `horizon`
when the app runs its queues on Redis with Horizon, on Laravel Cloud or without a hosting preset;
the Vapor steps then keep the commands. The text of the job parts follows the primary platform.

The map itself opens on **Start here**. The amber **Something is broken?** node leads to a picker per
kind of problem, and each one shows the parts that can cause it in red.

### What the team knows

Code cannot show how to get access or the team's own runbooks. Put that in `architecture/notes.yml`,
next to the model, and review it like code. Name the vault or the role, never a secret:

```yaml
contacts:
  Hosting: [Platform on-call, Platform team lead]
  Database: [Database owner, Platform on-call]

channels:
  '#ops-alerts':
    url: https://chat.example.com/archives/ops-alerts
    gets: Downtime and degradation alerts of the platform.
  '#failed-jobs':
    url: https://chat.example.com/archives/failed-jobs
    gets: A message per failed job.

gen.vapor:
  contact: Hosting
  channel: '#ops-alerts'
gen.app.jobs:
  channel: '#failed-jobs'
gen.vapor.database:
  contact: Database
  note: Aurora MySQL 8, one writer.
  access: AWS SSO role "prod-readonly". Ask #platform for write access.
  links:
    Runbook: https://wiki.example.com/runbooks/database
  fix:
    database: Post in #incidents before you stop a query.
```

`contacts` names the people to contact per area, the owner first and then the people to try when
the owner is not reachable. A part names one area or a list of areas under `contact`. Its child parts
take the same contacts unless they name their own, so one `contact` on `gen.vapor` covers every Vapor
part. `contact: []` gives a part and its child parts no contacts. The guide, triage and the incident views show the contacts before the steps.

`channels` names the chat channels, or other feeds, that get messages about the app: alerts, failed
jobs, deploys. Each one has a `url` and `gets`, what messages it gets. A part names one channel or a
list under `channel`, and its child parts get them too: unlike contacts, the channels of a part add up with those of
its parent parts, so a channel on `gen` reaches every part. `channel: []` stops that. The guide, triage and
the incident views list them with their link, so a responder knows where the first signal arrived.

In the incident guide, `note`, `access` and `contact` show inline Markdown: `code`, **bold** and
[links](https://example.com). `fix` steps show full Markdown, with lists and headings.

Add `checked: 2026-12-08` to an entry when the team checks it. The guide, triage and the incident
views show the date, and `mercalli:check` warns when it is older than `mercalli.notes_max_age_days`
(180 by default, null turns it off). The warning does not fail the check. Write a real date:
YAML turns an impossible unquoted date such as 2026-02-30 into the next valid day.

`mercalli:generate` also keeps the facts of each checked part in `generated/notes-checked.json`:
its resource names, limits and other values that the sources and presets give it, not those of its
child parts. When a fact changes later, through the code, the config or a Mercalli update,
`mercalli:check` names the entry and the facts that changed, so the team checks the notes again. That
warning does not fail the check either. A new `checked` date takes the current facts, and so does the
first run that writes the file. Commit the file. It holds the facts of earlier checks, so resolve a
merge conflict in it by hand: deleting it takes the current facts for every entry.

`fix` steps go before the general steps of the hosting preset. Steps under a category also put the
part in that category, so it shows in that incident and its views. Set `mercalli.viewer_url` to the
address of the published map (for the build: `https://…/map.html#`) to get full links in triage.
Without it, triage links to the local build when it exists.

When the team does not follow a general step, for example a rollback when the team fixes forward,
replace the general steps for that category. The part then shows only the team's steps, marked as
such. A `replace` on a part without general steps for that category stops the run:

```yaml
gen.vapor.deployer:
  fix:
    deploy:
      replace: true
      steps: |-
        1. The team fixes forward: merge the fix, then deploy again.
```

## Testing

```bash
composer test
```

## License

MIT — see [LICENSE](LICENSE).
