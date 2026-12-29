<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Sources\Laravel\ScheduleEnvironment;
use SanderMuller\Mercalli\Tests\TestCase;

final class ScheduleEnvironmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['schedule' => true]);
    }

    protected function tearDown(): void
    {
        unset($_SERVER[ScheduleEnvironment::VARIABLE]);
        parent::tearDown();
    }

    #[Override]
    protected function defineEnvironment($app): void
    {
        $app->make(Repository::class)->set('mercalli.schedule', ['environment' => 'production', 'config' => ['services.reports.is_enabled' => true]]);
    }

    public function test_the_map_shows_the_schedule_that_a_second_process_loads_for_the_environment(): void
    {
        resolve(Schedule::class)->command('local:only')->daily();
        Process::fake(['*' => Process::result("A notice of the app.\n" . json_encode([
            ['name' => 'reports:send', 'expression' => '*/3 * * * *', 'timezone' => 'UTC', 'command' => 'reports:send --queue'],
            ['name' => 'PruneSessions', 'expression' => '30 3 * * *', 'timezone' => 'Europe/Amsterdam', 'command' => null],
        ]) . "\n")]);

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("description 'Tasks of the Laravel scheduler in the production environment.'", $app);
        $this->assertStringContainsString("reports_send = component 'reports:send'", $app);
        $this->assertStringContainsString("description 'Runs every 3 minutes.'", $app);
        $this->assertStringContainsString("command 'reports:send --queue'", $app);
        $this->assertStringContainsString("description 'Runs daily at 03:30 (Europe/Amsterdam).'", $app);
        $this->assertStringNotContainsString('local:only', $app);
        Process::assertRanTimes(static fn (PendingProcess $process): bool => $process->command === [PHP_BINARY, 'artisan', 'mercalli:schedule', '--no-interaction']
            && $process->path === base_path()
            && $process->environment === [ScheduleEnvironment::VARIABLE => '1'], 1);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function failures(): iterable
    {
        yield 'the process fails' => ['Something broke.', 1, '`php artisan mercalli:schedule` failed: Something broke.'];
        yield 'no JSON' => ['Something else.', 0, 'did not return the schedule as JSON'];
        yield 'other JSON' => ['[{"name": "reports:send"}]', 0, 'did not return the schedule as JSON'];
    }

    #[DataProvider('failures')]
    public function test_without_the_schedule_of_the_environment_the_run_stops(string $output, int $exitCode, string $message): void
    {
        Process::fake(['*' => Process::result($output, exitCode: $exitCode)]);

        $this->command('mercalli:generate')->expectsOutputToContain($message)->assertFailed();
    }

    public function test_the_second_process_has_the_environment_and_the_config_before_the_schedule_loads(): void
    {
        $_SERVER[ScheduleEnvironment::VARIABLE] = '1';
        $this->refreshApplication();

        $this->assertTrue(app()->isProduction());
        $this->assertSame('production', config('app.env'));
        $this->assertTrue(config('services.reports.is_enabled'));

        $schedule = resolve(Schedule::class);
        $schedule->command('reports:send --token=secret')->everyThreeMinutes()->environments(['production']);
        $schedule->command('staging:only')->daily()->environments('staging');
        Artisan::call('mercalli:schedule');

        $this->assertSame([
            ['name' => 'reports:send', 'expression' => '*/3 * * * *', 'timezone' => 'UTC', 'command' => 'reports:send --token=…'],
        ], json_decode(Artisan::output(), true));
    }

    public function test_the_first_process_keeps_its_own_environment(): void
    {
        $this->assertFalse(app()->isProduction());
        $this->assertNull(config('services.reports.is_enabled'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'environment' => [['environment' => ['production']], 'mercalli.schedule.environment must be the name of an environment, or null.'];
        yield 'config' => [['environment' => 'production', 'config' => ['services.cron']], 'mercalli.schedule.config must be an array of config key => value.'];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidSettings')]
    public function test_an_invalid_setting_stops_the_run(array $settings, string $message): void
    {
        config()->set('mercalli.schedule', $settings);

        $this->command('mercalli:generate')->expectsOutputToContain($message)->assertFailed();
    }
}
