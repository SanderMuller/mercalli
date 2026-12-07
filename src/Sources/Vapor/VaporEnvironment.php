<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Vapor;

/** The facts of one vapor.yml environment that may enter the model: names and numbers only. */
final readonly class VaporEnvironment
{
    /**
     * @param  array<string, string>  $settings  memory, timeouts, runtime, network, … as display values
     * @param  list<string>  $domains
     * @param  list<string>  $queues  queue names as declared, with their environment prefix
     * @param  list<string>  $buildSteps  command names only
     * @param  list<string>  $deployHooks  command names only
     */
    public function __construct(
        public string $name,
        public array $settings,
        public array $domains,
        public ?string $database,
        public ?string $cache,
        public ?string $storage,
        public array $queues,
        public bool $hasScheduler,
        public bool $hasQueues,
        public ?string $firewall,
        public array $buildSteps,
        public array $deployHooks,
    ) {}

    /** The queue name without the environment prefix (`staging_mail` → `mail`). */
    public function unprefixed(string $queue): string
    {
        foreach (["{$this->name}_", "{$this->name}-"] as $prefix) {
            if (str_starts_with($queue, $prefix) && strlen($queue) > strlen($prefix)) {
                return substr($queue, strlen($prefix));
            }
        }

        return $queue;
    }

    public function setting(string $key): ?string
    {
        return $this->settings[$key] ?? null;
    }
}
