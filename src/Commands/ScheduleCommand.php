<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use SanderMuller\Mercalli\Sources\Laravel\ScheduledTask;
use Symfony\Component\Console\Output\OutputInterface;

/** Runs in the process that ScheduleSource starts: gives it the schedule of the environment that this process has. */
final class ScheduleCommand extends Command
{
    protected $signature = 'mercalli:schedule';

    protected $description = 'Print the schedule as JSON, for mercalli:generate';

    protected $hidden = true;

    public function handle(Schedule $schedule, Application $app): int
    {
        $tasks = [];

        foreach ($schedule->events() as $event) {
            if ($event->runsInEnvironment((string) $app->environment())) {
                $tasks[] = ScheduledTask::fromEvent($event)->toArray();
            }
        }

        $this->output->writeln(json_encode($tasks, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
