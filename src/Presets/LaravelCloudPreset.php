<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\DeploymentEnvironment;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\FlowStep;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Model\RelationKind;
use SanderMuller\Mercalli\Sources\Laravel\RouteGroup;
use SanderMuller\Mercalli\Sources\Laravel\ScheduleSource;

/** Laravel Cloud. The optional cloud source adds the resources of one environment as metadata. */
final readonly class LaravelCloudPreset implements Preset
{
    private const string ID = 'gen.cloud';

    public function __construct(private ?QueueDashboard $queueDashboard = null) {}

    #[Override]
    public function container(): string
    {
        return 'cloud';
    }

    #[Override]
    public function entryId(): string
    {
        return self::ID . '.edge';
    }

    #[Override]
    public function computeId(): string
    {
        return self::ID . '.app_compute';
    }

    #[Override]
    public function workerId(): string
    {
        return self::ID . '.workers';
    }

    #[Override]
    public function queueDashboard(): ?QueueDashboard
    {
        return $this->queueDashboard;
    }

    #[Override]
    public function artisan(string $command): string
    {
        return "`php artisan {$command}` in the Commands tab of the environment";
    }

    #[Override]
    public function migrationRunnerId(): string
    {
        return self::ID . '.deployer';
    }

    /** The deploy commands live in the Cloud dashboard, so the config cannot show them. */
    #[Override]
    public function migrationRunLabel(ArchitectureBuilder $builder): string
    {
        return 'runs when a deploy command runs migrate';
    }

    #[Override]
    public function databaseId(): string
    {
        return self::ID . '.database';
    }

    /** Laravel Cloud does not host the DNS of custom domains. */
    #[Override]
    public function dnsId(): ?string
    {
        return null;
    }

    #[Override]
    public function linkEntryPoints(ArchitectureBuilder $builder): void
    {
        if ($builder->has(RouteGroup::PARENT)) {
            $builder->retarget(self::ID . '.app_compute', 'gen.app', RouteGroup::PARENT);
        }

        if ($builder->has(ScheduleSource::ID)) {
            $builder->retarget(self::ID . '.scheduler', 'gen.app', ScheduleSource::ID);
        }
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder, HostingRole $role): void
    {
        $origin = Origin::preset('laravel-cloud');
        $id = self::ID;

        $elements = [
            new Element($id, 'container', 'Laravel Cloud', ucfirst($role->value) . ' hosting.', 'Laravel Cloud'),
            new Element("{$id}.edge", 'component', 'Edge network', 'Receives HTTP requests, terminates TLS and caches static responses.', 'Laravel Cloud edge', ['incident-timeout']),
            new Element("{$id}.app_compute", 'component', 'App compute', 'Runs web and API requests.', 'Laravel Cloud app cluster', ['incident-compute', 'incident-timeout']),
            new Element("{$id}.workers", 'component', 'Queue workers', 'Run queued jobs.', 'Laravel Cloud worker processes', ['incident-compute', 'incident-queue', 'incident-timeout']),
            new Element("{$id}.scheduler", 'component', 'Scheduler', 'Runs schedule:run every minute on the app compute.', 'Laravel Cloud scheduler', ['incident-scheduler']),
            new Element("{$id}.queue", 'queue', 'Queue', 'Queues the jobs that the app dispatches.', 'Queue connection of the environment', ['incident-queue']),
            new Element("{$id}.database", 'database', 'Database', 'Relational database of the app.', 'Laravel Cloud database', ['incident-database', 'incident-migration']),
            new Element("{$id}.cache", 'database', 'Cache', 'Cache, locks and sessions.', 'Laravel Cloud KV store', ['incident-cache']),
            new Element("{$id}.bucket", 'storage', 'Object storage', 'Files of the app storage disks.', 'Laravel Cloud bucket', ['incident-storage']),
            new Element("{$id}.deploy_trigger", 'component', 'Deploy trigger', 'Starts a deploy: the Deploy button in the Cloud dashboard, a push to the deploy branch when push-to-deploy is on, or a cloud deploy command in CI.', 'Laravel Cloud dashboard', ['incident-deploy']),
            new Element("{$id}.deployer", 'component', 'Cloud deployment', 'Builds the release, runs deploy commands and moves traffic to the new release.', 'Laravel Cloud', ['incident-deploy', 'incident-migration']),
        ];

        foreach ($elements as $element) {
            $access = CloudFixSteps::access($element->name());
            $builder->element($element->withFixes(CloudFixSteps::for($element->name(), $this->queueDashboard))->withMetadata($access === '' ? [] : ['access' => $access]), $origin);
        }

        $builder
            ->relation("{$id}.edge", "{$id}.app_compute", 'forwards requests', RelationKind::Request)
            ->relation("{$id}.app_compute", 'gen.app', 'runs HTTP requests', RelationKind::Request)
            ->relation("{$id}.workers", 'gen.app', 'runs jobs', RelationKind::Async)
            ->relation("{$id}.scheduler", 'gen.app', 'runs scheduled tasks', RelationKind::Async)
            ->relation("{$id}.app_compute", "{$id}.database", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.app_compute", "{$id}.cache", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.app_compute", "{$id}.bucket", 'reads/writes files', RelationKind::Data)
            ->relation("{$id}.app_compute", "{$id}.queue", 'dispatches jobs', RelationKind::Async)
            ->relation("{$id}.workers", "{$id}.queue", 'take jobs from', RelationKind::Async)
            ->relation("{$id}.workers", "{$id}.database", 'read/write', RelationKind::Data)
            ->relation("{$id}.workers", "{$id}.cache", 'read/write', RelationKind::Data)
            ->relation("{$id}.scheduler", "{$id}.queue", 'dispatches queued tasks', RelationKind::Async)
            ->relation("{$id}.deploy_trigger", "{$id}.deployer", 'starts the deploy', RelationKind::Change)
            ->relation("{$id}.deployer", "{$id}.database", 'runs deploy commands such as migrate', RelationKind::Change)
            ->relation("{$id}.deployer", "{$id}.app_compute", 'moves traffic to the new release', RelationKind::Change);

        $builder
            ->platform('cloud', 'Laravel Cloud')
            ->environment(new DeploymentEnvironment('cloud', 'production', [
                'gen.app', "{$id}.edge", "{$id}.app_compute", "{$id}.workers", "{$id}.scheduler", "{$id}.queue",
                "{$id}.database", "{$id}.cache", "{$id}.bucket",
            ]), $origin);

        foreach ($this->flows() as $flow) {
            $builder->flow($flow, $origin);
        }
    }

    /**
     * @return list<Flow>
     */
    private function flows(): array
    {
        $id = self::ID;

        return [
            new Flow('http_request', 'cloud', 'HTTP request on Laravel Cloud', [
                new FlowStep("{$id}.edge", "{$id}.app_compute", 'forward', 'Risk: the request timeout of the edge and the app compute.'),
                new FlowStep("{$id}.app_compute", 'gen.app', 'handle the request'),
                new FlowStep("{$id}.app_compute", "{$id}.database", 'query', 'Risk: connection limit and slow queries.'),
                new FlowStep("{$id}.app_compute", "{$id}.cache", 'read/write cache'),
                new FlowStep("{$id}.app_compute", "{$id}.queue", 'dispatch a job'),
            ]),
            new Flow('queue_job', 'cloud', 'Queued job on Laravel Cloud', [
                new FlowStep("{$id}.app_compute", "{$id}.queue", 'dispatch'),
                new FlowStep("{$id}.workers", "{$id}.queue", 'take the job', 'Risk: a job that runs longer than retry_after runs twice.'),
                new FlowStep("{$id}.workers", 'gen.app', 'run the job'),
                new FlowStep("{$id}.workers", "{$id}.database", 'read/write', 'After the last try the job goes to the failed_jobs table.'),
            ]),
            new Flow('scheduler', 'cloud', 'Scheduler on Laravel Cloud', [
                new FlowStep("{$id}.scheduler", 'gen.app', 'schedule:run every minute', 'Risk: tasks without withoutOverlapping or onOneServer can run on more than one instance.'),
                new FlowStep("{$id}.scheduler", "{$id}.queue", 'dispatch queued tasks'),
            ]),
            new Flow('deployment', 'cloud', 'Deployment on Laravel Cloud', [
                new FlowStep("{$id}.deploy_trigger", "{$id}.deployer", 'start the deploy', 'The deploy builds the commit of the deploy branch, not the local working tree.'),
                new FlowStep("{$id}.deployer", "{$id}.database", 'run deploy commands', 'Risk: a deploy command such as migrate runs against the live database before the new release gets traffic.'),
                new FlowStep("{$id}.deployer", "{$id}.app_compute", 'move traffic to the new release'),
            ]),
        ];
    }
}
