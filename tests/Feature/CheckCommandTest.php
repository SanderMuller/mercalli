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

    public function test_a_part_that_changed_after_its_check_gives_a_warning_but_does_not_fail(): void
    {
        $this->vaporProject(memory: 1024);
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.http_lambda:\n  checked: 2026-12-08\ngen.vapor.database:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();

        $this->vaporProject(memory: 2048);
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame(0, Artisan::call('mercalli:check'));
        $output = Artisan::output();

        $this->assertStringContainsString('notes.yml entry gen.vapor.http_lambda was checked on 2026-12-08, and the part changed after that: memory.', $output);
        $this->assertStringNotContainsString('entry gen.vapor.database', $output);
    }

    public function test_a_new_checked_date_takes_the_current_facts(): void
    {
        $this->vaporProject(memory: 1024);
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.http_lambda:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();
        $this->vaporProject(memory: 2048);

        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.http_lambda:\n  checked: 2026-12-09\n");
        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:check');

        $this->assertStringNotContainsString('changed after that', Artisan::output());
        $this->assertStringContainsString('"memory": "2048 MB"', $this->generated('notes-checked.json'));
    }

    public function test_notes_without_a_checked_date_write_no_record(): void
    {
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  note: Aurora.\n");

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->generatedPath()}/notes-checked.json");
    }

    public function test_an_unreadable_record_stops_the_run(): void
    {
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();
        file_put_contents("{$this->generatedPath()}/notes-checked.json", "<<<<<<< HEAD\n{}\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('generated/notes-checked.json is not valid. Resolve the merge conflict in it, or delete it')
            ->assertFailed();
    }

    public function test_a_changed_note_is_no_change_of_the_part(): void
    {
        $this->vaporProject(memory: 1024);
        file_put_contents("{$this->workspace}/architecture/notes.yml", "contacts:\n  Hosting: [Owner]\ngen.vapor.http_lambda:\n  checked: 2026-12-08\n  note: One.\n  access: Ask.\n");
        $this->command('mercalli:generate')->assertSuccessful();

        file_put_contents("{$this->workspace}/architecture/notes.yml", "contacts:\n  Hosting: [Owner]\ngen.vapor.http_lambda:\n  checked: 2026-12-08\n  note: Two.\n  access: Ask the team.\n  contact: Hosting\n");
        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:check');

        $this->assertStringNotContainsString('changed after that', Artisan::output());
    }

    public function test_a_fact_that_is_gone_counts_as_a_change(): void
    {
        $this->vaporProject(memory: 1024);
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.http_lambda:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();

        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "id: 1\nname: sample\nenvironments:\n  production:\n    timeout: 20\n"]);
        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:check');

        $this->assertStringContainsString('the part changed after that: memory, timeout.', Artisan::output());
    }

    public function test_an_entry_without_a_checked_date_leaves_the_record(): void
    {
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2026-12-08\ngen.vapor.sqs:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();

        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2026-12-08\n");
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('gen.vapor.sqs', $this->generated('notes-checked.json'));
        $this->assertStringContainsString('gen.vapor.database', $this->generated('notes-checked.json'));
    }

    public function test_the_first_checked_date_shows_as_a_new_generated_file_without_a_warning(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        file_put_contents("{$this->workspace}/architecture/notes.yml", "gen.vapor.database:\n  checked: 2026-12-08\n");

        $this->assertSame(1, Artisan::call('mercalli:check'));
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/notes-checked\.json .*new/', $output);
        $this->assertStringNotContainsString('changed after that', $output);
    }

    public function test_check_works_without_node(): void
    {
        config()->set('mercalli.likec4.binary', '/nonexistent/likec4');

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:check')->assertSuccessful();
    }

    private function vaporProject(int $memory): void
    {
        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "id: 1\nname: sample\nenvironments:\n  production:\n    memory: {$memory}\n"]);
    }
}
