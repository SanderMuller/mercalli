<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Config\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;
use SanderMuller\Mercalli\Incidents\PartAccess;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Presets\QueueDashboard;
use SanderMuller\Mercalli\Presets\VaporPreset;
use SanderMuller\Mercalli\Tests\TestCase;

final class QueueDashboardTest extends TestCase
{
    public function test_without_a_dashboard_the_steps_keep_the_commands(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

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
        $step = '4. Failed jobs: Queue Insights (`/ops/queues` in the app) lists them. Retry one job, or a filtered set, there after the fix, not with a command on the server.';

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
     * @return iterable<string, array{list<string>, array<string, mixed>, string|null}>
     */
    public static function autoDetection(): iterable
    {
        yield 'queue insights installed' => [['sandermuller/laravel-queue-insights'], [], 'Queue Insights (`/queue-insights`'];
        yield 'queue insights with its dashboard off' => [['sandermuller/laravel-queue-insights'], ['queue-insights.dashboard.enabled' => false], null];
        yield 'horizon only, even on a Redis queue' => [['laravel/horizon'], ['queue.default' => 'redis', 'queue.connections.redis.driver' => 'redis'], null];
        yield 'nothing installed' => [[], [], null];
    }

    /**
     * @param  list<string>  $installed
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('autoDetection')]
    public function test_auto_detects_only_queue_insights(array $installed, array $settings, ?string $expected): void
    {
        $config = new Repository();
        $config->set('mercalli.queue_dashboard', 'auto');

        foreach ($settings as $key => $value) {
            $config->set($key, $value);
        }

        $dashboard = QueueDashboard::fromConfig($config, static fn (string $package): bool => in_array($package, $installed, true));

        if ($expected === null) {
            $this->assertNull($dashboard);

            return;
        }

        $this->assertStringContainsString($expected, $dashboard?->failedJobsStep() ?? '');
    }

    public function test_the_job_parts_point_to_the_dashboard(): void
    {
        $config = new Repository(['mercalli' => ['queue_dashboard' => 'queue-insights']]);
        $architecture = new Architecture(
            ['gen' => new Element('gen', 'system', 'App'), 'gen.app' => new Element('gen.app', 'container', 'Laravel app'), 'gen.app.jobs' => new Element('gen.app.jobs', 'component', 'Queued jobs')],
            [], [], [], [], IncidentCatalog::fromConfig([], false),
        );

        $access = PartAccess::addTo($architecture, new VaporPreset(QueueDashboard::fromConfig($config)))->elements['gen.app.jobs']->metadata['access'] ?? '';

        $this->assertSame('The job classes of the app. Failed jobs: Queue Insights (`/queue-insights` in the app) lists them. Retry one job, or a filtered set, there after the fix, not with a command on the server.', $access);
    }
}
