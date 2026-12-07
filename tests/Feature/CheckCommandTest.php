<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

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

        $this->command('mercalli:check')
            ->expectsOutputToContain('vapor.c4')
            ->expectsOutputToContain('changed')
            ->expectsOutputToContain('old.c4')
            ->expectsOutputToContain('obsolete')
            ->expectsOutputToContain('app.c4')
            ->assertFailed();

        $this->assertSame('output of an older package version', file_get_contents("{$this->generatedPath()}/vapor.c4"));
    }

    public function test_check_works_without_node(): void
    {
        config()->set('mercalli.likec4.binary', '/nonexistent/likec4');

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:check')->assertSuccessful();
    }
}
