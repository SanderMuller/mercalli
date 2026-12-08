<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Console\Scheduling\Schedule;
use SanderMuller\Mercalli\Tests\Fixtures\PruneSessions;
use SanderMuller\Mercalli\Tests\TestCase;

final class ScheduleSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['schedule' => true]);
    }

    public function test_without_tasks_the_source_is_reported(): void
    {
        $this->command('mercalli:generate')
            ->expectsOutputToContain('the app has no scheduled tasks')
            ->assertSuccessful();
    }

    public function test_a_task_tells_how_to_run_it_on_the_hosting_platform(): void
    {
        config()->set('mercalli.hosting.primary', 'vapor');
        resolve(Schedule::class)->command('reports:send')->daily();

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertMatchesRegularExpression('/run it once by hand: `vapor command <environment> --command=\\\\?"reports:send/', $this->generated('app.c4'));
    }

    public function test_tasks_are_children_of_the_scheduler_with_their_frequency_and_no_arguments(): void
    {
        $schedule = resolve(Schedule::class);
        $schedule->command('reports:send --token=schedule-secret')->dailyAt('06:00');
        $schedule->command('reports:send --token=other')->hourly();
        $schedule->exec('/usr/bin/backup --password=exec-secret')->daily();
        $schedule->job(new PruneSessions())->everyFiveMinutes();
        $schedule->call(static fn (): null => null)->description('warm-cache')->everyMinute();
        $schedule->command('queue:monitor')->everyThirtySeconds();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("scheduler = component 'Scheduled tasks'", $app);
        $this->assertStringContainsString("reports_send = component 'reports:send'", $app);
        $this->assertStringContainsString("schedule '0 * * * *, 0 6 * * *'", $app);
        $this->assertStringContainsString("schedule '* * * * * every 30s'", $app);
        $this->assertStringContainsString("backup = component 'backup'", $app);
        $this->assertStringContainsString("PruneSessions = component 'PruneSessions'", $app);
        $this->assertStringContainsString("warm-cache = component 'warm-cache'", $app);
        $this->assertStringNotContainsString('secret', $app);
        $this->assertStringNotContainsString('/usr/bin', $app);
    }

    public function test_two_task_names_with_the_same_id_stop_the_run(): void
    {
        $schedule = resolve(Schedule::class);
        $schedule->command('reports:send')->daily();
        $schedule->command('reports_send')->daily();

        $this->command('mercalli:generate')
            ->expectsOutputToContain("Scheduled tasks 'reports:send' and 'reports_send' both give the ID gen.app.scheduler.reports_send.")
            ->assertFailed();
    }
}
