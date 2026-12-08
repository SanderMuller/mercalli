<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Vapor;

use SanderMuller\Mercalli\Exceptions\SourceFailed;
use SanderMuller\Mercalli\Sources\CommandName;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/** Not the Vapor CLI's manifest class: it is internal to the CLI. Only the keys listed here are read. */
final readonly class VaporManifest
{
    /** vapor.yml key → metadata key and unit. */
    private const array SETTINGS = [
        'memory' => ['memory', ' MB'],
        'cli-memory' => ['cliMemory', ' MB'],
        'queue-memory' => ['queueMemory', ' MB'],
        'timeout' => ['timeout', ' s'],
        'cli-timeout' => ['cliTimeout', ' s'],
        'queue-timeout' => ['queueTimeout', ' s'],
        'queue-concurrency' => ['queueConcurrency', ''],
        'concurrency' => ['concurrency', ''],
        'warm' => ['warm', ''],
        'runtime' => ['runtime', ''],
        'network' => ['network', ''],
        'gateway-version' => ['gatewayVersion', ''],
        'tmp-storage' => ['tmpStorage', ' MB'],
        'cli-tmp-storage' => ['cliTmpStorage', ' MB'],
        'queue-tmp-storage' => ['queueTmpStorage', ' MB'],
    ];

    /**
     * @param  list<VaporEnvironment>  $environments  sorted by name
     */
    private function __construct(
        public ?string $project,
        public ?string $assetDomain,
        public array $environments,
    ) {}

    public static function read(string $path): self
    {
        try {
            $manifest = Yaml::parseFile($path);
        } catch (ParseException $parseException) {
            // The parser message quotes the broken line, which can hold a secret (an env value in a build step).
            throw new SourceFailed("vapor.yml cannot be read: invalid YAML at line {$parseException->getParsedLine()}.", previous: $parseException);
        } catch (Throwable $throwable) {
            throw new SourceFailed("vapor.yml cannot be read: {$throwable->getMessage()}", previous: $throwable);
        }

        if (! is_array($manifest) || ! is_array($manifest['environments'] ?? null)) {
            throw new SourceFailed('vapor.yml has no environments map.');
        }

        $environments = [];

        foreach ($manifest['environments'] as $name => $environment) {
            if (! is_string($name) || ! is_array($environment)) {
                throw new SourceFailed('vapor.yml environments must be a map of name → settings.');
            }

            $environments[] = self::environment($name, $environment);
        }

        usort($environments, static fn (VaporEnvironment $a, VaporEnvironment $b): int => $a->name <=> $b->name);

        $assetDomain = self::hosts($manifest['asset-domain'] ?? [], 'asset-domain');

        return new self(self::scalar($manifest['name'] ?? null), $assetDomain[0] ?? null, $environments);
    }

    /**
     * @param  array<mixed>  $environment
     */
    private static function environment(string $name, array $environment): VaporEnvironment
    {
        $settings = [];

        foreach (self::SETTINGS as $key => [$metadataKey, $unit]) {
            $value = self::scalar($environment[$key] ?? null);

            if ($value !== null) {
                $settings[$metadataKey] = $value . $unit;
            }
        }

        return new VaporEnvironment(
            $name,
            $settings,
            self::hosts($environment['domain'] ?? [], "domain of environment {$name}"),
            self::scalar($environment['database'] ?? null),
            self::scalar($environment['cache'] ?? null),
            self::scalar($environment['storage'] ?? null),
            self::queues($environment['queues'] ?? null),
            ($environment['scheduler'] ?? true) !== false,
            ($environment['queues'] ?? true) !== false,
            self::firewall($environment['firewall'] ?? null),
            array_values(array_unique(array_map(CommandName::of(...), self::commands($environment['build'] ?? [], "build of environment {$name}")))),
            array_map(CommandName::of(...), self::commands($environment['deploy'] ?? [], "deploy of environment {$name}")),
        );
    }

    /**
     * `queues` is a name, a list of names, or a list of `name: concurrency` maps.
     *
     * @return list<string>
     */
    private static function queues(mixed $queues): array
    {
        if ($queues === null || $queues === false) {
            return [];
        }

        $names = [];

        foreach (is_array($queues) ? $queues : [$queues] as $queue) {
            $names = [...$names, ...(is_array($queue) ? array_map(strval(...), array_keys($queue)) : self::strings($queue))];
        }

        return $names;
    }

    private static function firewall(mixed $firewall): ?string
    {
        if (! is_array($firewall)) {
            return null;
        }

        $parts = [];
        $rateLimit = self::scalar($firewall['rate-limit'] ?? null);

        if ($rateLimit !== null) {
            $parts[] = "rate limit {$rateLimit}";
        }

        $botControl = $firewall['bot-control'] ?? [];

        if (is_array($botControl) && $botControl !== []) {
            $parts[] = count($botControl) . ' bot-control rules';
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_values(array_filter(array_map(self::scalar(...), $values), static fn (?string $item): bool => $item !== null));
    }

    /**
     * Host names only. A URL can carry credentials or a token, so anything else stops the run.
     *
     * @return list<string>
     */
    private static function hosts(mixed $value, string $key): array
    {
        $hosts = self::strings($value);

        foreach ($hosts as $host) {
            if (preg_match('/^[A-Za-z0-9*]([A-Za-z0-9*.-]*[A-Za-z0-9])?$/', $host) !== 1) {
                throw new SourceFailed("vapor.yml {$key} must be a host name.");
            }
        }

        return $hosts;
    }

    /**
     * @return list<string>
     */
    private static function commands(mixed $value, string $key): array
    {
        $commands = is_array($value) ? $value : [$value];

        if (array_any($commands, static fn (mixed $command): bool => ! is_string($command))) {
            throw new SourceFailed("vapor.yml {$key} must be a list of commands.");
        }

        /** @var list<string> $commands */
        return array_values($commands);
    }

    private static function scalar(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
