<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Config\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;
use SanderMuller\Mercalli\Incidents\PartAccess;
use SanderMuller\Mercalli\MercalliConfig;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Presets\QueueDashboard;
use SanderMuller\Mercalli\Tests\TestCase;

final class QueueDashboardTest extends TestCase
{
    private const string QUEUE_INSIGHTS_STEP = 'Failed jobs: Queue Insights (`/queue-insights` in the app) lists them. Retry one job, or a filtered set, there after the fix. The retry buttons show only when the app defines the `retryFailedJobs` gate.';

    public function test_without_a_dashboard_the_steps_keep_the_commands(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        config()->set('mercalli.queue_dashboard');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString('4. Failed jobs: `vapor command <environment> --command="queue:failed"` lists them', $this->generated('vapor.c4'));
        $this->assertStringContainsString('4. Failed jobs: run `php artisan queue:failed` in the Commands tab', $this->generated('cloud.c4'));
    }

    public function test_queue_insights_replaces_the_commands_on_vapor_and_laravel_cloud(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        config()->set('mercalli.queue_dashboard', 'queue-insights');
        config()->set('queue-insights.dashboard.path', '/ops/queues/');

        $this->command('mercalli:generate')->assertSuccessful();
        $step = '4. Failed jobs: Queue Insights (`/ops/queues` in the app) lists them. Retry one job, or a filtered set, there after the fix.';

        $this->assertStringContainsString($step, $this->generated('vapor.c4'));
        $this->assertStringContainsString($step, $this->generated('cloud.c4'));
        $this->assertStringNotContainsString('queue:failed', $this->generated('vapor.c4') . $this->generated('cloud.c4'));
    }

    public function test_horizon_applies_to_laravel_cloud_but_not_to_the_sqs_queues_of_vapor(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        config()->set('mercalli.queue_dashboard', 'horizon');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString('4. Failed jobs: the Failed Jobs page of Horizon (`/horizon/failed` in the app) lists the failed jobs of the Redis queues.', $this->generated('cloud.c4'));
        $this->assertStringContainsString('4. Failed jobs: `vapor command <environment> --command="queue:failed"` lists them', $this->generated('vapor.c4'));
    }

    public function test_horizon_with_only_vapor_stops_the_run(): void
    {
        config()->set('mercalli.queue_dashboard', 'horizon');

        $this->command('mercalli:generate')
            ->expectsOutputToContain("mercalli.queue_dashboard is 'horizon', but Horizon sees only Redis queues and Vapor runs SQS.")
            ->assertFailed();
    }

    public function test_an_unknown_dashboard_stops_the_run(): void
    {
        config()->set('mercalli.queue_dashboard', 'telescope');

        $this->command('mercalli:generate')
            ->expectsOutputToContain("mercalli.queue_dashboard must be 'auto', 'queue-insights', 'horizon' or null.")
            ->assertFailed();
    }

    /**
     * @return iterable<string, array{array{primary: string|null, secondary: string|null}, string}>
     */
    public static function jobParts(): iterable
    {
        yield 'no hosting preset takes the dashboard as set' => [['primary' => null, 'secondary' => null], 'Failed Jobs page of Horizon'];
        yield 'laravel cloud first takes horizon' => [['primary' => 'laravel-cloud', 'secondary' => 'vapor'], 'Failed Jobs page of Horizon'];
        yield 'vapor first keeps the commands' => [['primary' => 'vapor', 'secondary' => 'laravel-cloud'], '`vapor command <environment> --command="queue:failed"`'];
    }

    /**
     * @param  array{primary: string|null, secondary: string|null}  $hosting
     */
    #[DataProvider('jobParts')]
    public function test_the_job_parts_follow_the_primary_platform(array $hosting, string $expected): void
    {
        config()->set('mercalli.hosting', $hosting);
        config()->set('mercalli.queue_dashboard', 'horizon');
        $config = MercalliConfig::fromRepository(config());

        $elements = PartAccess::addTo($this->jobs(), $config->primary, $config->queueDashboard)->elements;

        $this->assertStringContainsString($expected, $elements['gen.app.jobs']->metadata['access'] ?? '');
        $this->assertStringContainsString($expected, $elements['gen.app.jobs.billing']->metadata['access'] ?? '');
    }

    public function test_the_job_parts_point_to_queue_insights(): void
    {
        $dashboard = QueueDashboard::fromConfig(new Repository(['mercalli' => ['queue_dashboard' => 'queue-insights']]));

        $elements = PartAccess::addTo($this->jobs(), null, $dashboard)->elements;

        $this->assertSame('The job classes of the app. ' . self::QUEUE_INSIGHTS_STEP, $elements['gen.app.jobs']->metadata['access'] ?? null);
        $this->assertSame('The classes in the `Jobs\\Billing` namespace of the app (`app/Jobs/Billing`). ' . self::QUEUE_INSIGHTS_STEP, $elements['gen.app.jobs.billing']->metadata['access'] ?? null);
    }

    /**
     * @return iterable<string, array{list<string>, array<string, mixed>, bool}>
     */
    public static function autoDetection(): iterable
    {
        $both = ['sandermuller/laravel-queue-insights', 'livewire/livewire'];

        yield 'queue insights installed' => [$both, ['mercalli.queue_dashboard' => 'auto'], true];
        yield 'an old config without the setting' => [$both, [], true];
        yield 'queue insights turned off' => [$both, ['queue-insights.enabled' => false], false];
        yield 'its dashboard turned off' => [$both, ['queue-insights.dashboard.enabled' => false], false];
        yield 'its dashboard turned off with a string' => [$both, ['queue-insights.dashboard.enabled' => 'off'], false];
        yield 'without livewire it has no dashboard' => [['sandermuller/laravel-queue-insights'], [], false];
        yield 'horizon is never automatic' => [['laravel/horizon', 'livewire/livewire'], [], false];
        yield 'set to false' => [$both, ['mercalli.queue_dashboard' => false], false];
    }

    /**
     * @param  list<string>  $installed
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('autoDetection')]
    public function test_auto_detects_only_a_queue_insights_dashboard(array $installed, array $settings, bool $expected): void
    {
        $config = new Repository();

        foreach ($settings as $key => $value) {
            $config->set($key, $value);
        }

        $dashboard = QueueDashboard::fromConfig($config, static fn (string $package): bool => in_array($package, $installed, true));

        $this->assertSame($expected ? self::QUEUE_INSIGHTS_STEP : null, $dashboard?->failedJobsStep());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function paths(): iterable
    {
        yield 'horizon with slashes' => ['horizon', '/ops/horizon/', '`/ops/horizon/failed`'];
        yield 'horizon at the root' => ['horizon', '/', '`/failed`'];
        yield 'queue insights at the root' => ['queue-insights', '/', 'Queue Insights (`/` in the app)'];
    }

    #[DataProvider('paths')]
    public function test_the_step_names_the_path_of_the_dashboard(string $kind, string $path, string $expected): void
    {
        $key = $kind === 'horizon' ? 'horizon.path' : 'queue-insights.dashboard.path';

        $config = new Repository(['mercalli' => ['queue_dashboard' => $kind]]);
        $config->set($key, $path);

        $this->assertStringContainsString($expected, QueueDashboard::fromConfig($config)?->failedJobsStep() ?? '');
    }

    private function jobs(): Architecture
    {
        return new Architecture(
            [
                'gen' => new Element('gen', 'system', 'App'),
                'gen.app' => new Element('gen.app', 'container', 'Laravel app'),
                'gen.app.jobs' => new Element('gen.app.jobs', 'component', 'Queued jobs'),
                'gen.app.jobs.billing' => new Element('gen.app.jobs.billing', 'component', 'Jobs\\Billing'),
            ],
            [], [], [], [], IncidentCatalog::fromConfig([], false),
        );
    }
}
