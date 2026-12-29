<?php declare(strict_types=1);

return [
    /*
    | Directory of the model. Mercalli writes only to its `generated/` subdirectory; every other
    | `.c4` file in it is hand-written and Mercalli never changes it.
    */
    'path' => base_path('architecture'),

    /*
    | Title of the app system in the model. Null uses app.name.
    */
    'name' => null,

    /*
    | Hosting presets: 'vapor', 'laravel-cloud' or null. A secondary platform adds the failover
    | flow and the failover incident category.
    */
    'hosting' => [
        'primary' => 'vapor',
        'secondary' => null,
    ],

    /*
    | Sources that detect facts the app declares. A source that is switched on but absent (no
    | vapor.yml, for example) is reported and skipped. A source that is present but fails stops the
    | run, and nothing is written. Optional sources change the output only when switched on here.
    | `events` is not a source: it lets the integrations source match listener namespaces.
    */
    'sources' => [
        'vapor' => true,
        'routes' => true,
        'schedule' => true,
        'disks' => true,
        'migrations' => true,
        'events' => true,
        'integrations' => true,
        'brain' => false,
        'cloud' => false,
    ],

    /*
    | The cloud source reads one Laravel Cloud environment through the Cloud CLI (laravel/cloud-cli,
    | logged in with `cloud auth`). Use the environment ID (env-…): `cloud environment:list --json`
    | lists them. Set `binary` to the full path when `cloud` is not on the PATH of PHP. With API
    | tokens for more than one organization, run `cloud repo:config` in the project root first.
    */
    'cloud' => [
        'environment' => null,
        'binary' => 'cloud',
    ],

    /*
    | The environment whose schedule the map shows, for example 'production'. Null shows the schedule
    | of the machine that generates the map, which often differs. With an environment, Mercalli loads
    | the schedule in a second artisan process under that name. The config values there are still
    | those of this machine: put the ones that the schedule depends on in `config`, with the value
    | they have in that environment. Put no secrets in it. Example:
    | 'config' => ['services.cron.is_enabled' => true],
    */
    'schedule' => [
        'environment' => null,
        'config' => [],
    ],

    /*
    | The AWS region of the Vapor project, for example eu-west-1. Vapor does not write it in
    | vapor.yml. With a region, the Vapor functions link to their page and their logs in the AWS
    | console. Null gives no console links.
    |
    | `commands` false keeps `vapor command` out of the steps: they point to the CloudWatch logs and
    | the database instead, for teams that do not run commands on the server during an incident.
    */
    'vapor' => [
        'region' => null,
        'commands' => true,
    ],

    /*
    | A page of the app with the facts of the running instance: its release and commit, PHP, the
    | drivers and the state of its connections. `url` is the full URL or a path (/dev). `shows` maps
    | an incident category to what the page shows for it; those categories name the page first in
    | where to look. Null `url` leaves it out. The keys are category slugs: use the Category enum
    | (SanderMuller\Mercalli\Incidents\Category) for the built-in ones. Example:
    | 'shows' => [
    |     Category::Deploy->value => 'the release and commit that run',
    |     Category::Cache->value => 'the Redis memory and the keys per database',
    | ],
    */
    'dev_page' => [
        'url' => null,
        'shows' => [],
    ],

    /*
    | The page in the app that lists failed jobs and retries them: 'queue-insights'
    | (sandermuller/laravel-queue-insights), 'horizon' (laravel/horizon), 'auto' or null. With one,
    | the fix steps for failed jobs point there instead of to a command on the server. 'auto' takes
    | Queue Insights when the app has it with its dashboard on: it works on every queue driver.
    | Horizon sees only Redis queues, so it is never automatic: set 'horizon' when the app runs its
    | queues on Redis with Horizon, on Laravel Cloud or without a hosting preset. Vapor runs SQS, so
    | its steps keep the commands then. Null keeps the commands everywhere.
    */
    'queue_dashboard' => 'auto',

    /*
    | Package → integration names, merged over Mercalli's own map. Example:
    | 'acme/lms-client' => 'LMS',
    */
    'integrations' => [],

    /*
    | Category title → the integrations (by title or key) in it. Wins over the built-in categories
    | (AI, Identity and SSO, Learning standards, Payments, …), so the app can group its own
    | systems instead of leaving them in Other. Example:
    | 'Insurers' => ['ASR AOV', 'Movir'],
    */
    'integration_categories' => [],

    /*
    | Incident catalog, merged over the default categories (ai, database, migration, deploy,
    | compute, queue, scheduler, cache, storage, timeout, and failover with a secondary platform). Set a
    | default to false to remove it, or give its slug to change some of its fields.
    |
    | 'sso' => [
    |     'title' => 'Authentication / SSO',
    |     'symptoms' => 'SAML login fails, invalid signature, OIDC token rejected, redirect loop.',
    |     'checks' => 'IdP certificate dates; clock skew; recent changes to the SSO config.',
    |     'where_to_look' => 'Sentry issues of the SSO routes; IdP logs.',
    |     'related_flows' => ['http_request'],
    | ],
    |
    | LikeC4 search matches every word, so put the key words of the error text in the symptoms.
    */
    'incidents' => [],

    /*
    | LikeC4 runs through npx at this exact version. Set `binary` to a local likec4 executable to
    | skip npx (for example node_modules/.bin/likec4).
    */
    'likec4' => [
        'version' => '1.61.1',
        'binary' => null,
    ],

    /*
    | Output directory of mercalli:build (a single offline HTML file).
    */
    'build_path' => base_path('build/architecture'),

    /*
    | The animations of the map that mercalli:build writes: the glide to another view, the zoom, the
    | moving dashes on a line, and the box that grows or pulses when you hover or select it. False
    | turns them off.
    */
    'animations' => true,

    /*
    | Where the team opens the viewer. Triage then links each view in full, so a person or an AI
    | assistant can open it directly. For the mercalli:build output, end with `map.html#`, for
    | example https://architecture.example.com/map.html#. Null links to the mercalli:build output
    | (file://…/map.html#) when it exists, else gives paths such as /view/gen_incidents/.
    */
    'viewer_url' => null,

    /*
    | Days after the `checked` date of an entry in notes.yml before mercalli:check warns that the
    | entry may be out of date. Entries without a `checked` date get no warning. Null turns it off.
    */
    'notes_max_age_days' => 180,
];
