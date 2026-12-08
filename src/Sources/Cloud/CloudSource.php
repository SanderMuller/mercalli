<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Cloud;

use Illuminate\Contracts\Config\Repository;
use Override;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Sources\Source;

/**
 * Facts from the Laravel Cloud CLI about one environment: its name and PHP version, its
 * instances, its database cluster and its cache. Names, types and sizes only.
 */
final readonly class CloudSource implements Source
{
    private const string ID = 'gen.cloud';

    public function __construct(
        private Repository $config,
        private CloudCli $cli,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'cloud';
    }

    #[Override]
    public function isPresent(): bool
    {
        return $this->cli->isInstalled();
    }

    #[Override]
    public function absentReason(): string
    {
        return 'the Laravel Cloud CLI (cloud) is not installed';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        if (! in_array('laravel-cloud', [$this->config->get('mercalli.hosting.primary'), $this->config->get('mercalli.hosting.secondary')], true)) {
            throw new InvalidConfig('The cloud source is switched on, but mercalli.hosting has no laravel-cloud platform.');
        }

        $environmentId = $this->config->get('mercalli.cloud.environment');

        if (! is_string($environmentId) || ! str_starts_with($environmentId, 'env-')) {
            throw new InvalidConfig('mercalli.cloud.environment must be the ID of the Laravel Cloud environment (env-…).');
        }

        $environment = $this->cli->json('environment:get', [$environmentId]);
        $id = self::ID;

        $builder->metadata($id, 'environment', $this->string($environment, 'name', 'environment:get'));
        $php = $environment['phpMajorVersion'] ?? null;

        if (is_string($php) && $php !== '') {
            $builder->metadata($id, 'php', $php);
        }

        $this->instances($builder, $this->cli->jsonList('instance:list', [$environmentId]));
        $this->database($builder, $environment['databaseSchemaId'] ?? null);
        $this->cache($builder, $environment['cacheId'] ?? null);
    }

    /**
     * @param  array<mixed>  $instances
     */
    private function instances(ArchitectureBuilder $builder, array $instances): void
    {
        $byElement = [];
        $scheduler = [];

        foreach ($instances as $instance) {
            if (! is_array($instance)) {
                throw new SourceFailed('`cloud instance:list` returned an instance that is not an object.');
            }

            $name = $this->string($instance, 'name', 'instance:list');
            $element = match ($this->string($instance, 'type', 'instance:list')) {
                'app' => 'app_compute',
                'managed_queue' => 'queue',
                default => 'workers',
            };
            $byElement[$element][] = "{$name} ({$this->size($instance)})";

            if (($instance['usesScheduler'] ?? false) === true) {
                $scheduler[] = $name;
            }
        }

        foreach ($byElement as $element => $descriptions) {
            sort($descriptions);
            $builder->metadata(self::ID . ".{$element}", 'instances', implode(', ', $descriptions));
        }

        if ($scheduler !== []) {
            sort($scheduler);
            $builder->metadata(self::ID . '.scheduler', 'runsOn', implode(', ', $scheduler));
        }
    }

    /**
     * @param  array<mixed>  $instance
     */
    private function size(array $instance): string
    {
        $size = is_string($instance['size'] ?? null) ? $instance['size'] : 'unknown size';
        $min = $instance['minReplicas'] ?? null;
        $max = $instance['maxReplicas'] ?? null;

        if (! is_int($min) || ! is_int($max)) {
            return $size;
        }

        if ($min === $max) {
            return $min === 1 ? "{$size}, 1 replica" : "{$size}, {$min} replicas";
        }

        return "{$size}, {$min}–{$max} replicas";
    }

    private function database(ArchitectureBuilder $builder, mixed $schemaId): void
    {
        if (! is_string($schemaId)) {
            return;
        }

        foreach ($this->cli->jsonList('database-cluster:list') as $cluster) {
            if (is_array($cluster) && $this->hasSchema($cluster, $schemaId)) {
                $builder->metadata(self::ID . '.database', 'cluster', $this->nameAndType($cluster, 'database-cluster:list'));

                return;
            }
        }

        throw new SourceFailed("`cloud database-cluster:list` has no cluster with the database of the environment ({$schemaId}).");
    }

    /**
     * @param  array<mixed>  $cluster
     */
    private function hasSchema(array $cluster, string $schemaId): bool
    {
        $schemas = is_array($cluster['schemas'] ?? null) ? $cluster['schemas'] : [];

        return array_any($schemas, static fn (mixed $schema): bool => is_array($schema) && ($schema['id'] ?? null) === $schemaId);
    }

    private function cache(ArchitectureBuilder $builder, mixed $cacheId): void
    {
        if (! is_string($cacheId)) {
            return;
        }

        $cache = array_find($this->cli->jsonList('cache:list'), static fn (mixed $cache): bool => is_array($cache) && ($cache['id'] ?? null) === $cacheId);

        if (! is_array($cache)) {
            throw new SourceFailed("`cloud cache:list` has no cache with the ID of the environment ({$cacheId}).");
        }

        $builder->metadata(self::ID . '.cache', 'cache', $this->nameAndType($cache, 'cache:list'));
    }

    /**
     * @param  array<mixed>  $resource
     */
    private function nameAndType(array $resource, string $command): string
    {
        $type = is_string($resource['type'] ?? null) ? $resource['type'] : 'unknown type';

        return "{$this->string($resource, 'name', $command)} ({$type})";
    }

    /**
     * @param  array<mixed>  $data
     */
    private function string(array $data, string $key, string $command): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new SourceFailed("`cloud {$command}` returned no '{$key}'.");
        }

        return $value;
    }
}
