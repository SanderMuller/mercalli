<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/**
 * The page in the app that lists failed jobs and retries them. With one, the fix steps send people
 * there instead of to a command on the server, which can do harm of its own during an incident.
 */
final readonly class QueueDashboard
{
    private const string QUEUE_INSIGHTS = 'queue-insights';

    private const string HORIZON = 'horizon';

    private function __construct(private string $kind, private string $path) {}

    /**
     * `auto` takes Queue Insights when the app has it: it reads failed jobs on every queue driver.
     * Horizon is never automatic: it sees only Redis queues, Vapor runs SQS and Laravel Cloud runs
     * managed queues by default, and the queue connection can differ per environment.
     *
     * @param  (Closure(string): bool)|null  $isInstalled  whether the app has a Composer package
     */
    public static function fromConfig(Repository $config, ?Closure $isInstalled = null): ?self
    {
        $setting = $config->get('mercalli.queue_dashboard', 'auto');
        $isInstalled ??= static fn (string $package): bool => InstalledVersions::isInstalled($package);

        return match ($setting) {
            null, false => null,
            self::QUEUE_INSIGHTS => self::queueInsights($config),
            self::HORIZON => self::horizon($config),
            'auto' => match (true) {
                $isInstalled('sandermuller/laravel-queue-insights') && $config->get('queue-insights.dashboard.enabled', true) !== false => self::queueInsights($config),
                default => null,
            },
            default => throw new InvalidConfig("mercalli.queue_dashboard must be 'auto', 'queue-insights', 'horizon' or null."),
        };
    }

    public function isHorizon(): bool
    {
        return $this->kind === self::HORIZON;
    }

    /** The fix step for failed jobs, as Markdown. */
    public function failedJobsStep(): string
    {
        return $this->kind === self::HORIZON
            ? "Failed jobs: the Failed Jobs page of Horizon (`/{$this->path}/failed` in the app) lists the failed jobs of the Redis queues. Retry them there after the fix, not with a command on the server."
            : "Failed jobs: Queue Insights (`/{$this->path}` in the app) lists them. Retry one job, or a filtered set, there after the fix, not with a command on the server.";
    }

    private static function queueInsights(Repository $config): self
    {
        return new self(self::QUEUE_INSIGHTS, self::path($config->get('queue-insights.dashboard.path'), 'queue-insights'));
    }

    private static function horizon(Repository $config): self
    {
        return new self(self::HORIZON, self::path($config->get('horizon.path'), 'horizon'));
    }

    private static function path(mixed $path, string $default): string
    {
        $path = is_string($path) ? trim($path, '/') : '';

        return $path === '' ? $default : $path;
    }
}
