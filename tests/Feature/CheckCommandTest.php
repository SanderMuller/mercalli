<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use SanderMuller\Mercalli\Tests\TestCase;

final class CheckCommandTest extends TestCase
{
    public function test_no_drift_after_generate(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        $this->command('mercalli:check')
            ->expectsOutputToContain('No drift')
            ->assertSuccessful();
    }

    public function test_a_changed_preset_shows_as_drift_without_writing(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        file_put_contents("{$this->generatedPath()}/vapor.c4", 'output of an older package version');
        file_put_contents("{$this->generatedPath()}/old.c4", 'no longer generated');
        File::delete("{$this->generatedPath()}/app.c4");

        $this->assertSame(1, Artisan::call('mercalli:check'));
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/vapor\.c4 .*changed/', $output);
        $this->assertMatchesRegularExpression('/old\.c4 .*obsolete/', $output);
        $this->assertMatchesRegularExpression('/app\.c4 .*new/', $output);

        $this->assertSame('output of an older package version', file_get_contents("{$this->generatedPath()}/vapor.c4"));
    }

    public function test_notes_checked_too_long_ago_give_a_warning_but_do_not_fail(): void
    {
        config()->set('mercalli.notes_max_age_days', 30);
        $recent = Date::now()
            ->format('Y-m-d');
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2020-01-31\ngen.vapor.sqs:\n  checked: '{$recent}'\n");

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame(0, Artisan::call('mercalli:check'));
        $output = Artisan::output();

        $this->assertStringContainsString('notes.yml entry gen.vapor.database was last checked on 2020-01-31, more than 30 days ago.', $output);
        $this->assertStringNotContainsString('gen.vapor.sqs', $output);
    }

    public function test_a_note_checked_exactly_the_maximum_age_ago_gives_no_warning(): void
    {
        config()->set('mercalli.notes_max_age_days', '30');
        $limit = Date::today()->subDays(30)->format('Y-m-d');
        $older = Date::today()->subDays(31)->format('Y-m-d');
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: '{$limit}'\ngen.vapor.sqs:\n  checked: '{$older}'\n");

        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:check');
        $output = Artisan::output();

        $this->assertStringNotContainsString('gen.vapor.database', $output);
        $this->assertStringContainsString("entry gen.vapor.sqs was last checked on {$older}", $output);
    }

    public function test_a_null_maximum_age_turns_the_warning_off(): void
    {
        config()->set('mercalli.notes_max_age_days');
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2020-01-31\n");

        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:check');

        $this->assertStringNotContainsString('last checked', Artisan::output());
    }

    public function test_check_works_without_node(): void
    {
        config()->set('mercalli.likec4.binary', '/nonexistent/likec4');

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:check')->assertSuccessful();
    }
}
