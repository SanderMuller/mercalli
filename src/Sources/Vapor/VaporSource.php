<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Vapor;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Override;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\DeploymentEnvironment;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\FlowStep;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Model\RelationKind;
use SanderMuller\Mercalli\Sources\AppNamespace;
use SanderMuller\Mercalli\Sources\Source;

final readonly class VaporSource implements Source
{
    public const string ID = 'gen.vapor';

    /** Vapor names the functions `vapor-<project>-<environment>`, with these suffixes. */
    private const array FUNCTION_SUFFIXES = [self::ID . '.http_lambda' => '', self::ID . '.cli_lambda' => '-cli', self::ID . '.queue_lambda' => '-queue'];

    public function __construct(
        private Application $app,
        private Repository $config,
        private JobQueueScanner $scanner,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'vapor';
    }

    #[Override]
    public function isPresent(): bool
    {
        return is_file($this->manifestPath());
    }

    #[Override]
    public function absentReason(): string
    {
        return 'no vapor.yml in the project root';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        if (! in_array('vapor', [$this->config->get('mercalli.hosting.primary'), $this->config->get('mercalli.hosting.secondary')], true)) {
            throw new InvalidConfig('vapor.yml exists, but mercalli.hosting has no vapor platform. Add it, or set mercalli.sources.vapor to false.');
        }

        $manifest = VaporManifest::read($this->manifestPath());

        if ($manifest->environments === []) {
            return;
        }

        $environments = $manifest->environments;
        $this->queues($builder, $environments);
        $this->limits($builder, $environments, $manifest->assetDomain);
        $this->functionNames($builder, $environments, $manifest->project);
        $this->consoleLinks($builder, $environments, $manifest->project);
        $this->deployments($builder, $environments);
        $workflows = DeployWorkflows::in($this->app->basePath());
        $this->deployWorkflows($builder, $workflows);
        $this->deploymentFlow($builder, $environments, $workflows !== []);
    }

    /**
     * @param  array<string, string>  $workflows  file → triggers
     */
    private function deployWorkflows(ArchitectureBuilder $builder, array $workflows): void
    {
        if ($workflows === []) {
            return;
        }

        $id = self::ID;
        $list = implode(' · ', array_map(static fn (string $file, string $triggers): string => "{$file}: {$triggers}", array_keys($workflows), $workflows));
        $builder
            ->element(new Element("{$id}.github_actions", 'component', 'GitHub Actions', 'The workflows that run vapor deploy.', 'GitHub Actions', ['incident-deploy'], ['workflows' => $list]), Origin::source('vapor'))
            ->relation("{$id}.github_actions", "{$id}.deployer", 'runs vapor deploy', RelationKind::Change);
    }

    /**
     * @param  list<VaporEnvironment>  $environments
     */
    private function queues(ArchitectureBuilder $builder, array $environments): void
    {
        $declared = [];

        foreach ($environments as $environment) {
            foreach ($environment->queues as $queue) {
                $declared[$environment->unprefixed($queue)][$environment->name] = $queue;
            }
        }

        ksort($declared);
        $families = $this->scanner->scan(app_path(), AppNamespace::of($this->app));

        foreach ($declared as $name => $perEnvironment) {
            $name = (string) $name;
            $id = Id::child(self::ID . '.sqs', $name);
            $names = implode(' · ', array_map(static fn (string $environment, string $queue): string => "{$environment}: {$queue}", array_keys($perEnvironment), $perEnvironment));
            $builder->element(new Element($id, 'queue', $name, 'SQS queue.', 'AWS SQS', ['incident-queue'], ['names' => $names]), Origin::source('vapor'));

            if (isset($families[$name])) {
                $builder->metadata($id, 'jobFamilies', implode(', ', $families[$name]));
            }
        }
    }

    /**
     * @param  list<VaporEnvironment>  $environments
     */
    private function limits(ArchitectureBuilder $builder, array $environments, ?string $assetDomain): void
    {
        $id = self::ID;
        $entries = [
            "{$id}.http_lambda" => ['memory' => $this->setting('memory'), 'timeout' => $this->setting('timeout'), 'concurrency' => $this->setting('concurrency'), 'runtime' => $this->setting('runtime'), 'tmpStorage' => $this->setting('tmpStorage')],
            "{$id}.queue_lambda" => ['memory' => $this->setting('queueMemory'), 'timeout' => $this->setting('queueTimeout'), 'concurrency' => $this->setting('queueConcurrency'), 'tmpStorage' => $this->setting('queueTmpStorage')],
            "{$id}.cli_lambda" => ['memory' => $this->setting('cliMemory'), 'timeout' => $this->setting('cliTimeout'), 'tmpStorage' => $this->setting('cliTmpStorage')],
            "{$id}.api_gateway" => ['domains' => static fn (VaporEnvironment $environment): ?string => $environment->domains === [] ? null : implode(', ', $environment->domains), 'firewall' => static fn (VaporEnvironment $environment): ?string => $environment->firewall],
            "{$id}.database" => ['names' => static fn (VaporEnvironment $environment): ?string => $environment->database],
            "{$id}.cache" => ['names' => static fn (VaporEnvironment $environment): ?string => $environment->cache],
            "{$id}.s3" => ['names' => static fn (VaporEnvironment $environment): ?string => $environment->storage],
            "{$id}.sqs" => ['names' => static fn (VaporEnvironment $environment): ?string => $environment->queues === [] ? null : implode(', ', $environment->queues)],
            "{$id}.scheduler" => ['enabledIn' => static fn (VaporEnvironment $environment): string => $environment->hasScheduler ? 'on' : 'off'],
            "{$id}.deployer" => [
                'buildSteps' => static fn (VaporEnvironment $environment): ?string => $environment->buildSteps === [] ? null : implode(', ', $environment->buildSteps),
                'deployHooks' => static fn (VaporEnvironment $environment): ?string => $environment->deployHooks === [] ? null : implode(', ', $environment->deployHooks),
            ],
        ];

        foreach ($entries as $elementId => $metadata) {
            foreach ($metadata as $key => $read) {
                $value = $this->perEnvironment($environments, $read);

                if ($value !== null) {
                    $builder->metadata($elementId, $key, $value);
                }
            }
        }

        if ($assetDomain !== null) {
            $builder->metadata("{$id}.cloudfront", 'assetDomain', $assetDomain);
        }
    }

    /**
     * Vapor names the HTTP function `vapor-<project>-<environment>`, and the CLI and Queue functions
     * the same with `-cli` and `-queue`; the CloudWatch log group is `/aws/lambda/` plus that name.
     *
     * @param  list<VaporEnvironment>  $environments
     */
    private function functionNames(ArchitectureBuilder $builder, array $environments, ?string $project): void
    {
        if ($project === null) {
            return;
        }

        foreach (self::FUNCTION_SUFFIXES as $elementId => $suffix) {
            $names = $this->perEnvironment($environments, static fn (VaporEnvironment $environment): ?string => $suffix === '-queue' && ! $environment->hasQueues ? null : "vapor-{$project}-{$environment->name}{$suffix}");

            if ($names !== null) {
                $builder->metadata($elementId, 'names', $names);
            }
        }
    }

    /**
     * Links to each function and its CloudWatch log group in the AWS console, so a person in an
     * incident opens the right resource in one click. Vapor does not write the region in vapor.yml.
     *
     * @param  list<VaporEnvironment>  $environments
     */
    private function consoleLinks(ArchitectureBuilder $builder, array $environments, ?string $project): void
    {
        $region = $this->region();

        if ($region === null || $project === null) {
            return;
        }

        $console = "https://{$region}.console.aws.amazon.com";

        foreach (self::FUNCTION_SUFFIXES as $elementId => $suffix) {
            foreach ($environments as $environment) {
                if ($suffix === '-queue' && ! $environment->hasQueues) {
                    continue;
                }

                $function = "vapor-{$project}-{$environment->name}{$suffix}";
                $builder
                    ->link($elementId, "Function, {$environment->name}", "{$console}/lambda/home?region={$region}#/functions/{$function}")
                    ->link($elementId, "Logs, {$environment->name}", "{$console}/cloudwatch/home?region={$region}#logsV2:log-groups/log-group/\$252Faws\$252Flambda\$252F{$function}");
            }
        }
    }

    private function region(): ?string
    {
        $region = $this->config->get('mercalli.vapor.region');

        if ($region === null) {
            return null;
        }

        // China and GovCloud regions have their own console domains.
        if (! is_string($region) || preg_match('/^(?!cn-)[a-z]{2}-[a-z]+-\d$/', $region) !== 1) {
            throw new InvalidConfig('mercalli.vapor.region must be a commercial AWS region such as eu-west-1, or null.');
        }

        return $region;
    }

    /**
     * @param  list<VaporEnvironment>  $environments
     */
    private function deployments(ArchitectureBuilder $builder, array $environments): void
    {
        foreach ($environments as $environment) {
            $metadata = $environment->settings;

            foreach (['database' => $environment->database, 'cache' => $environment->cache, 'storage' => $environment->storage, 'firewall' => $environment->firewall] as $key => $value) {
                if ($value !== null) {
                    $metadata[$key] = $value;
                }
            }

            if ($environment->domains !== []) {
                $metadata['domains'] = implode(', ', $environment->domains);
            }

            if ($environment->queues !== []) {
                $metadata['queues'] = implode(', ', $environment->queues);
            }

            ksort($metadata);
            $builder->environment(new DeploymentEnvironment('vapor', $environment->name, $this->instances($environment), $metadata), Origin::source('vapor'));
        }
    }

    /**
     * @return list<string>
     */
    private function instances(VaporEnvironment $environment): array
    {
        $id = self::ID;

        return array_values(array_filter([
            'gen.app', "{$id}.dns", "{$id}.api_gateway", "{$id}.http_lambda",
            $environment->hasQueues ? "{$id}.queue_lambda" : null,
            "{$id}.cli_lambda",
            $environment->hasScheduler ? "{$id}.scheduler" : null,
            $environment->hasQueues ? "{$id}.sqs" : null,
            $environment->database !== null ? "{$id}.database" : null,
            $environment->cache !== null ? "{$id}.cache" : null,
            $environment->storage !== null ? "{$id}.s3" : null,
            "{$id}.dynamodb", "{$id}.assets", "{$id}.cloudfront",
        ]));
    }

    /**
     * @param  list<VaporEnvironment>  $environments
     */
    private function deploymentFlow(ArchitectureBuilder $builder, array $environments, bool $hasWorkflows): void
    {
        $withHooks = array_values(array_filter($environments, static fn (VaporEnvironment $environment): bool => $environment->deployHooks !== []));

        if ($withHooks === [] && ! $hasWorkflows) {
            return;
        }

        $environment = array_find($withHooks, static fn (VaporEnvironment $candidate): bool => $candidate->name === 'production') ?? $withHooks[0] ?? null;
        $id = self::ID;
        $steps = $hasWorkflows ? [new FlowStep("{$id}.github_actions", "{$id}.deployer", 'run vapor deploy', 'The workflow builds the release on the CI runner: a failing build step stops the deploy before AWS changes.')] : [];
        $steps[] = new FlowStep("{$id}.deployer", "{$id}.assets", 'upload the release assets');
        $steps = [...$steps, ...($environment === null ? [] : $this->hookSteps($environment))];
        $steps[] = new FlowStep("{$id}.deployer", "{$id}.http_lambda", 'activate the release', 'Risk: requests of the old release are still in flight against the new schema.');
        $title = $environment === null ? 'Deployment on Vapor' : "Deployment on Vapor ({$environment->name} hooks)";

        $builder->flow(new Flow('deployment', 'vapor', $title, $steps), Origin::source('vapor'));
    }

    /**
     * @return list<FlowStep>
     */
    private function hookSteps(VaporEnvironment $environment): array
    {
        $id = self::ID;
        $timeout = $environment->setting('cliTimeout') ?? 'the CLI timeout';
        $steps = [];

        foreach ($environment->deployHooks as $index => $hook) {
            $steps[] = new FlowStep("{$id}.deployer", "{$id}.cli_lambda", "deploy hook: {$hook}", $index === 0
                ? 'Hooks run on the new release before it is active. A failing hook stops the deploy; earlier hooks are not rolled back.'
                : null);

            if ($hook === 'migrate') {
                $steps[] = new FlowStep("{$id}.cli_lambda", "{$id}.database", 'migrate', "Risk: the CLI timeout ({$timeout}) can stop a migration halfway; a DDL statement that timed out can keep its lock on the database server; Lambda can retry the hook, so every migration must survive a second run.");
            }
        }

        return $steps;
    }

    /**
     * @param  list<VaporEnvironment>  $environments
     * @param  Closure(VaporEnvironment): ?string  $read
     */
    private function perEnvironment(array $environments, Closure $read): ?string
    {
        $values = [];

        foreach ($environments as $environment) {
            $value = $read($environment);

            if ($value !== null) {
                $values[$environment->name] = $value;
            }
        }

        if ($values === []) {
            return null;
        }

        if (count(array_unique($values)) === 1 && count($values) === count($environments)) {
            return array_values($values)[0];
        }

        return implode(' · ', array_map(static fn (string $environment, string $value): string => "{$environment}: {$value}", array_keys($values), $values));
    }

    /**
     * @return Closure(VaporEnvironment): ?string
     */
    private function setting(string $key): Closure
    {
        return static fn (VaporEnvironment $environment): ?string => $environment->setting($key);
    }

    private function manifestPath(): string
    {
        return $this->app->basePath('vapor.yml');
    }
}
