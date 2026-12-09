<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use SanderMuller\Mercalli\Presets\FixSteps;
use SanderMuller\Mercalli\Tests\TestCase;

final class VaporCommandsTest extends TestCase
{
    public function test_by_default_the_steps_name_vapor_command(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString('`vapor command <environment> --command="schedule:list"`', $this->generated('vapor.c4'));
    }

    public function test_without_commands_no_step_names_vapor_command(): void
    {
        config()->set('mercalli.vapor.commands', false);
        config()->set('mercalli.queue_dashboard');

        $this->command('mercalli:generate')->assertSuccessful();
        $output = $this->generated('vapor.c4') . $this->generated('app.c4');

        $this->assertStringNotContainsString('vapor command', $output);
        $this->assertStringContainsString('2. The CloudWatch log of the CLI function has the full error: the deploy hooks run there.', $output);
        $this->assertStringContainsString('1. The CloudWatch log of the CLI function shows each `schedule:run` and the tasks it started.', $output);
        $this->assertStringContainsString('4. ' . FixSteps::FAILED_JOBS_TABLE, $output);
        $this->assertStringContainsString('The `migrations` table of the database lists the migrations that ran.', $output);
    }

    public function test_commands_must_be_true_or_false(): void
    {
        config()->set('mercalli.vapor.commands', 'no');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.vapor.commands must be true or false.')
            ->assertFailed();
    }
}
