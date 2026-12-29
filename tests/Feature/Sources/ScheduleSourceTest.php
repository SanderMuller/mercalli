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

    public function test_a_task_names_the_options_that_the_schedule_runs_it_with(): void
    {
        resolve(Schedule::class)->command('site-stats:generate --dispatch')->daily();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("site-stats_generate = component 'site-stats:generate'", $app);
        $this->assertStringContainsString("command 'site-stats:generate --dispatch'", $app);
        $this->assertStringContainsString('The schedule runs it as `site-stats:generate --dispatch`.', $app);
        $this->assertMatchesRegularExpression('/run it once by hand: `vapor command <environment> --command=\\\\?"site-stats:generate --dispatch\\\\?"`/', $app);
    }

    public function test_a_task_with_more_commands_lists_each_one_without_values(): void
    {
        $schedule = resolve(Schedule::class);
        $schedule->command('backup:run --only-db')->hourly();
        $schedule->command('backup:run')->daily();
        $schedule->command('telescope:prune --hours=48')->daily();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("command 'backup:run, backup:run --only-db'", $app);
        $this->assertStringContainsString('The schedule runs it as `backup:run` and as `backup:run --only-db`.', $app);
        $this->assertStringContainsString('run the command of the missed run once by hand: `vapor command <environment> --command="backup:run"` or `vapor command <environment> --command="backup:run --only-db"`.', $app);
        $this->assertStringContainsString("command 'telescope:prune --hours=…'", $app);
        $this->assertStringContainsString('`…` stands for values and arguments that the map leaves out, because they can hold secrets. `vapor command <environment> --command="schedule:list"` shows when it runs next and the full command. When the task is an artisan command that did not run and is safe to run twice, run it once by hand, with the values of the full command in place of `…`: `vapor command <environment> --command="telescope:prune --hours=…"`.', $app);
    }

    public function test_without_a_command_to_run_a_task_still_names_its_options(): void
    {
        config()->set('mercalli.vapor.commands', false);
        resolve(Schedule::class)->command('telescope:prune --hours=48')->daily();

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("access 'The task `telescope:prune` in the schedule of the app (`routes/console.php` or the console kernel). The schedule runs it as `telescope:prune --hours=…`. `…` stands for values and arguments that the map leaves out, because they can hold secrets.'", $this->generated('app.c4'));
    }

    public function test_a_callback_task_with_an_ellipsis_in_its_name_gets_no_note_about_left_out_values(): void
    {
        resolve(Schedule::class)->call(static fn (): null => null)->description('warm…')->daily();

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('stands for values and arguments', $this->generated('app.c4'));
    }

    public function test_a_callback_task_with_a_comma_in_its_name_stays_one_command(): void
    {
        resolve(Schedule::class)->call(static fn (): null => null)->description('warm, then prune')->daily();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringNotContainsString('The schedule runs it as', $app);
        $this->assertStringContainsString('run it once by hand: `vapor command <environment> --command="warm, then prune"`.', $app);
    }

    public function test_a_task_without_arguments_gets_no_command(): void
    {
        resolve(Schedule::class)->command('reports:send')->daily();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringNotContainsString("command '", $app);
        $this->assertStringNotContainsString('The schedule runs it as', $app);
    }

    public function test_tasks_are_children_of_the_scheduler_with_their_frequency_and_no_argument_values(): void
    {
        $schedule = resolve(Schedule::class);
        $schedule->command('reports:send --token=schedule-secret')->dailyAt('06:00')->timezone('Europe/Amsterdam');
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
        $this->assertStringContainsString("description 'Runs daily at 06:00 (Europe/Amsterdam) and every hour.'", $app);
        $this->assertStringContainsString("description 'Runs daily at 00:00 (UTC).'", $app);
        $this->assertStringContainsString("description 'Runs every 30 seconds.'", $app);
        $this->assertStringContainsString("backup = component 'backup'", $app);
        $this->assertStringContainsString("PruneSessions = component 'PruneSessions'", $app);
        $this->assertStringContainsString("warm-cache = component 'warm-cache'", $app);
        $this->assertStringContainsString("command 'reports:send --token=…'", $app);
        $this->assertStringContainsString("command 'backup …'", $app);
        $this->assertStringNotContainsString("command 'command'", $app);
        $this->assertStringNotContainsString("command ''", $app);
        $this->assertSame(2, substr_count($app, 'The schedule runs it as'));
        $this->assertStringNotContainsString('schedule-secret', $app);
        $this->assertStringNotContainsString('exec-secret', $app);
        $this->assertStringNotContainsString('--token=other', $app);
        $this->assertStringNotContainsString('/usr/bin', $app);
    }

    public function test_a_long_list_of_tasks_gets_small_cards_with_room_for_the_schedule(): void
    {
        foreach (range(1, 13) as $number) {
            resolve(Schedule::class)->command("reports:send-{$number}")->daily();
        }

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertMatchesRegularExpression('/view gen_app_scheduler of .*?style gen\\.app\\.scheduler\\.\\* \\{\n\\s+size small\n.*?autoLayout LeftRight 20 20/s', $this->generated('app.c4'));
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
