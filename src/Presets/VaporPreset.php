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

/**
 * Laravel Vapor on AWS. The vapor source adds the declared resource names as metadata and queues
 * as children of the SQS element, and replaces the placeholder production environment.
 */
final readonly class VaporPreset implements Preset
{
    private const string ID = 'gen.vapor';

    private ?QueueDashboard $queueDashboard;

    /**
     * Horizon sees only Redis queues, and Vapor runs SQS, so Vapor never takes Horizon.
     *
     * @param  bool  $commands  whether the steps may tell people to run `vapor command`
     */
    public function __construct(?QueueDashboard $queueDashboard, private bool $commands = true)
    {
        $this->queueDashboard = $queueDashboard?->isHorizon() === true ? null : $queueDashboard;
    }

    #[Override]
    public function container(): string
    {
        return 'vapor';
    }

    #[Override]
    public function entryId(): string
    {
        return self::ID . '.api_gateway';
    }

    #[Override]
    public function computeId(): string
    {
        return self::ID . '.http_lambda';
    }

    #[Override]
    public function workerId(): string
    {
        return self::ID . '.queue_lambda';
    }

    #[Override]
    public function queueDashboard(): ?QueueDashboard
    {
        return $this->queueDashboard;
    }

    #[Override]
    public function artisan(string $command): ?string
    {
        return $this->commands ? "`vapor command <environment> --command=\"{$command}\"`" : null;
    }

    #[Override]
    public function migrationRunnerId(): string
    {
        return self::ID . '.cli_lambda';
    }

    #[Override]
    public function migrationRunLabel(ArchitectureBuilder $builder): ?string
    {
        $hooks = $builder->metadataOf(self::ID . '.deployer', 'deployHooks');

        return match (true) {
            $hooks === null => 'runs when a deploy hook runs migrate',
            preg_match('/(?<![\w:-])migrate(?![\w:-])/', $hooks) === 1 => 'runs in the migrate deploy hook',
            default => null,
        };
    }

    #[Override]
    public function databaseId(): string
    {
        return self::ID . '.database';
    }

    #[Override]
    public function dnsId(): string
    {
        return self::ID . '.dns';
    }

    #[Override]
    public function linkEntryPoints(ArchitectureBuilder $builder): void
    {
        if ($builder->has(RouteGroup::PARENT)) {
            $builder->retarget($this->computeId(), 'gen.app', RouteGroup::PARENT);
        }

        if ($builder->has(ScheduleSource::ID)) {
            $builder->relation(self::ID . '.cli_lambda', ScheduleSource::ID, 'runs scheduled tasks', RelationKind::Async);
        }
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder, HostingRole $role): void
    {
        $origin = Origin::preset('vapor');
        $id = self::ID;

        $elements = [
            new Element($id, 'container', 'AWS via Vapor', ucfirst($role->value) . ' hosting.', 'Laravel Vapor'),
            new Element("{$id}.dns", 'component', 'DNS zone', 'The hosted zone that points the domains of vapor.yml at API Gateway and CloudFront, when Vapor manages the DNS.', 'AWS Route 53'),
            new Element("{$id}.api_gateway", 'component', 'API Gateway', 'Receives HTTP requests and invokes the HTTP function.', 'AWS API Gateway', ['incident-timeout']),
            new Element("{$id}.http_lambda", 'component', 'HTTP function', 'Runs web and API requests.', 'AWS Lambda', ['incident-compute', 'incident-timeout']),
            new Element("{$id}.queue_lambda", 'component', 'Queue function', 'Runs queued jobs that SQS delivers.', 'AWS Lambda', ['incident-compute', 'incident-queue', 'incident-timeout']),
            new Element("{$id}.cli_lambda", 'component', 'CLI function', 'Runs artisan commands, the scheduler and deploy hooks.', 'AWS Lambda', ['incident-compute', 'incident-deploy', 'incident-migration', 'incident-scheduler', 'incident-timeout']),
            new Element("{$id}.scheduler", 'component', 'Scheduler', 'Invokes the CLI function every minute to run schedule:run.', 'AWS EventBridge', ['incident-scheduler']),
            new Element("{$id}.sqs", 'queue', 'SQS', 'Queues the jobs that the app dispatches.', 'AWS SQS', ['incident-queue']),
            new Element("{$id}.database", 'database', 'Database', 'Relational database of the app.', 'AWS RDS', ['incident-database', 'incident-migration']),
            new Element("{$id}.cache", 'database', 'Cache cluster', 'The cache cluster that `cache:` in vapor.yml attaches. Present only in the environments that declare it.', 'AWS ElastiCache', ['incident-cache']),
            new Element("{$id}.dynamodb", 'database', 'DynamoDB cache table', 'Vapor configures the dynamodb cache store on every environment. The default cache store decides whether the app and its locks use this table or the cache cluster.', 'AWS DynamoDB', ['incident-cache']),
            new Element("{$id}.s3", 'storage', 'Storage bucket', 'The bucket that `storage:` in vapor.yml names: uploads through Vapor.store() and the s3 disk. Present only in the environments that declare it.', 'AWS S3', ['incident-storage']),
            new Element("{$id}.assets", 'storage', 'Asset bucket', 'The public files of each release, which the deploy uploads and CloudFront serves.', 'AWS S3', ['incident-storage']),
            new Element("{$id}.cloudfront", 'component', 'CloudFront', 'Serves the release assets.', 'AWS CloudFront', ['incident-storage']),
            new Element("{$id}.deployer", 'component', 'Vapor deployment', 'Builds the release, uploads assets, runs deploy hooks and activates the release.', 'Vapor CLI and Vapor', ['incident-deploy']),
        ];

        foreach ($elements as $element) {
            $access = VaporFixSteps::access($element->name());
            $builder->element($element->withFixes(VaporFixSteps::for($element->name(), $this->queueDashboard, $this->commands))->withMetadata($access === '' ? [] : ['access' => $access]), $origin);
        }

        $builder
            ->relation("{$id}.dns", "{$id}.api_gateway", 'resolves the app domains to', RelationKind::Request)
            ->relation("{$id}.dns", "{$id}.cloudfront", 'resolves the asset domain to', RelationKind::Request)
            ->relation("{$id}.api_gateway", "{$id}.http_lambda", 'invokes', RelationKind::Request)
            ->relation("{$id}.http_lambda", 'gen.app', 'runs HTTP requests', RelationKind::Request)
            ->relation("{$id}.queue_lambda", 'gen.app', 'runs jobs', RelationKind::Async)
            ->relation("{$id}.cli_lambda", 'gen.app', 'runs commands', RelationKind::Request)
            ->relation("{$id}.http_lambda", "{$id}.database", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.http_lambda", "{$id}.cache", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.http_lambda", "{$id}.dynamodb", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.http_lambda", "{$id}.s3", 'reads/writes files', RelationKind::Data)
            ->relation("{$id}.http_lambda", "{$id}.sqs", 'dispatches jobs', RelationKind::Async)
            ->relation("{$id}.sqs", "{$id}.queue_lambda", 'delivers jobs', RelationKind::Async)
            ->relation("{$id}.queue_lambda", "{$id}.database", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.queue_lambda", "{$id}.cache", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.queue_lambda", "{$id}.dynamodb", 'reads/writes', RelationKind::Data)
            ->relation("{$id}.queue_lambda", "{$id}.sqs", 'releases jobs for retry', RelationKind::Async)
            ->relation("{$id}.queue_lambda", "{$id}.s3", 'reads/writes files', RelationKind::Data)
            ->relation("{$id}.scheduler", "{$id}.cli_lambda", 'runs schedule:run', RelationKind::Async)
            ->relation("{$id}.cli_lambda", "{$id}.database", 'reads/writes, runs migrations', RelationKind::Data)
            ->relation("{$id}.cli_lambda", "{$id}.sqs", 'dispatches jobs', RelationKind::Async)
            ->relation("{$id}.cloudfront", "{$id}.assets", 'serves assets from', RelationKind::Request)
            ->relation("{$id}.deployer", "{$id}.assets", 'uploads assets', RelationKind::Change)
            ->relation("{$id}.deployer", "{$id}.cli_lambda", 'runs deploy hooks', RelationKind::Change)
            ->relation("{$id}.deployer", "{$id}.http_lambda", 'activates the release', RelationKind::Change);

        $builder
            ->platform('vapor', 'Vapor')
            ->environment(new DeploymentEnvironment('vapor', 'production', [
                'gen.app', "{$id}.dns", "{$id}.api_gateway", "{$id}.http_lambda", "{$id}.queue_lambda", "{$id}.cli_lambda",
                "{$id}.scheduler", "{$id}.sqs", "{$id}.database", "{$id}.cache", "{$id}.dynamodb", "{$id}.s3", "{$id}.assets", "{$id}.cloudfront",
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
            new Flow('http_request', 'vapor', 'HTTP request on Vapor', [
                new FlowStep("{$id}.api_gateway", "{$id}.http_lambda", 'invoke', 'Risk: API Gateway stops waiting after 29 seconds; the function timeout comes from vapor.yml.'),
                new FlowStep("{$id}.http_lambda", 'gen.app', 'handle the request'),
                new FlowStep("{$id}.http_lambda", "{$id}.database", 'query', 'Risk: connection limit and slow queries.'),
                new FlowStep("{$id}.http_lambda", "{$id}.cache", 'read/write cache', 'In an environment without a cache cluster, the default cache store decides: the DynamoDB cache table or a local store.'),
                new FlowStep("{$id}.http_lambda", "{$id}.sqs", 'dispatch a job'),
            ]),
            new Flow('queue_job', 'vapor', 'Queued job on Vapor', [
                new FlowStep("{$id}.http_lambda", "{$id}.sqs", 'dispatch'),
                new FlowStep("{$id}.sqs", "{$id}.queue_lambda", 'deliver', 'Risk: a job that runs longer than the queue timeout becomes visible again and runs twice.'),
                new FlowStep("{$id}.queue_lambda", 'gen.app', 'run the job'),
                new FlowStep("{$id}.queue_lambda", "{$id}.database", 'read/write'),
                new FlowStep("{$id}.queue_lambda", "{$id}.sqs", 'release for retry', 'After the last try the job goes to the failed_jobs table.'),
            ]),
            new Flow('scheduler', 'vapor', 'Scheduler on Vapor', [
                new FlowStep("{$id}.scheduler", "{$id}.cli_lambda", 'schedule:run every minute', 'Risk: the CLI timeout stops long tasks; tasks without withoutOverlapping can overlap.'),
                new FlowStep("{$id}.cli_lambda", 'gen.app', 'run due tasks'),
                new FlowStep("{$id}.cli_lambda", "{$id}.sqs", 'dispatch queued tasks'),
            ]),
            new Flow('deployment', 'vapor', 'Deployment on Vapor', [
                new FlowStep("{$id}.deployer", "{$id}.assets", 'upload the release assets'),
                new FlowStep("{$id}.deployer", "{$id}.cli_lambda", 'run deploy hooks', 'Hooks run on the new release before it is active. A failing hook stops the deploy; earlier hooks are not rolled back.'),
                new FlowStep("{$id}.deployer", "{$id}.http_lambda", 'activate the release', 'Risk: requests of the old release are still in flight against the new schema.'),
            ]),
        ];
    }
}
