<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/** The page in the app that lists failed jobs, so the fix steps need no command on the server. */
final readonly class QueueDashboard
{
    private const string QUEUE_INSIGHTS = 'queue-insights';

    private const string HORIZON = 'horizon';

    /**
     * @param  string  $path  the URL path without slashes; empty when the page is at the root
     */
    private function __construct(private string $kind, private string $path) {}

    /**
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
            'auto' => self::hasQueueInsightsDashboard($config, $isInstalled) ? self::queueInsights($config) : null,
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
            ? "Failed jobs: the Failed Jobs page of Horizon (`/{$this->at('failed')}` in the app) lists the failed jobs of the Redis queues. Retry them there after the fix. Horizon removes failed jobs after some days (`trim.failed` in `config/horizon.php`): `queue:failed` still lists an older one."
            : "Failed jobs: Queue Insights (`/{$this->at('')}` in the app) lists them. Retry one job, or a filtered set, there after the fix. The retry buttons show only when the app defines the `retryFailedJobs` gate.";
    }

    private function at(string $page): string
    {
        return trim("{$this->path}/{$page}", '/');
    }

    /**
     * The same checks as Queue Insights makes before it registers its dashboard route.
     *
     * @param  Closure(string): bool  $isInstalled
     */
    private static function hasQueueInsightsDashboard(Repository $config, Closure $isInstalled): bool
    {
        return $isInstalled('sandermuller/laravel-queue-insights')
            && $isInstalled('livewire/livewire')
            && $config->get('queue-insights.enabled', true) !== false
            && filter_var($config->get('queue-insights.dashboard.enabled', true), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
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
        return is_string($path) && $path !== '' ? trim($path, '/') : $default;
    }
}
