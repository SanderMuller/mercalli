<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use Closure;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Presets\FixSteps;
use SanderMuller\Mercalli\Presets\Preset;
use SanderMuller\Mercalli\Presets\QueueDashboard;
use SanderMuller\Mercalli\Sources\Laravel\DisksSource;
use SanderMuller\Mercalli\Sources\Laravel\MigrationsSource;
use SanderMuller\Mercalli\Sources\Laravel\ScheduleSource;
use SanderMuller\Mercalli\Sources\Vapor\VaporSource;

/**
 * Where to find a part of the app, an external system or the people with database access, and how
 * to reach it, for the parts that the hosting preset does not cover. notes.yml replaces this text.
 */
final readonly class PartAccess
{
    private const string APP = Id::ROOT . '.app';

    /** Brain groups of classes by namespace. */
    private const array CLASS_GROUPS = ['jobs', 'listeners', 'observers'];

    /**
     * @param  QueueDashboard|null  $queueDashboard  the dashboard of the app; the primary platform can refuse it
     */
    public static function addTo(Architecture $architecture, ?Preset $primary, ?QueueDashboard $queueDashboard): Architecture
    {
        $added = [];
        $queueDashboard = $primary === null ? $queueDashboard : $primary->queueDashboard();

        foreach ($architecture->elements as $id => $element) {
            $access = isset($element->metadata['access']) ? null : self::for($element, $primary, $queueDashboard);

            if ($access !== null) {
                $added[$id] = $element->withMetadata(['access' => $access]);
            }
        }

        return $architecture->withElements($added);
    }

    private static function for(Element $element, ?Preset $primary, ?QueueDashboard $queueDashboard): ?string
    {
        $parent = $element->parentId();
        $artisan = static fn (string $command): ?string => $primary === null ? "`php artisan {$command}`" : $primary->artisan($command);
        $failedJobs = $queueDashboard?->failedJobsStep() ?? ($artisan('queue:failed') === null ? FixSteps::FAILED_JOBS_TABLE : "Failed jobs: {$artisan('queue:failed')}; after the fix, {$artisan('queue:retry <id>')}.");
        $nextRuns = $artisan('schedule:list') === null ? '' : " {$artisan('schedule:list')} shows every task and its next run.";

        return match (true) {
            $element->id === Generator::OPERATOR => 'There is no single place: ask the team who holds credentials for the database. The logs of the database show who ran what when they are on: the general or audit log on MySQL, the logs and Performance Insights in the AWS console on RDS.',
            $element->id === MigrationsSource::ID => 'The files in `database/migrations` of the app. ' . ($artisan('migrate:status') === null ? 'The `migrations` table of the database lists the migrations that ran.' : "{$artisan('migrate:status')} shows which migrations ran."),
            $element->id === ScheduleSource::ID => "The schedule of the app (`routes/console.php` or the console kernel).{$nextRuns}",
            $element->id === DisksSource::ID => 'The disks in `config/filesystems.php`. Their settings name the bucket, container or path; the credentials come from the environment settings of the app.',
            $element->id === self::APP . '.jobs' => "The job classes of the app. {$failedJobs}",
            $element->id === self::APP . '.ai', $parent === self::APP . '.ai' => 'The agent classes of the app (see `agents`). The provider itself, with its dashboard and keys, is under Integrations → AI.',
            $element->id === VaporSource::ID . '.github_actions' => 'The Actions tab of the GitHub repository of the app: each run of the workflows, with the log of each step.',
            $parent === ScheduleSource::ID => self::task($element, $artisan),
            $parent === DisksSource::ID => "The disk `{$element->title}` in `config/filesystems.php`. Its settings name the bucket, container or path; the credentials come from the environment settings of the app.",
            $parent === self::APP . '.jobs' => self::classes($element) . " {$failedJobs}",
            $parent !== null && in_array(Id::name($parent), self::CLASS_GROUPS, true) && Id::parent($parent) === self::APP => self::classes($element),
            $element->kind === 'system' && $element->id !== Id::ROOT => self::external($element),
            default => null,
        };
    }

    /**
     * @param  Closure(string): ?string  $artisan
     */
    private static function task(Element $element, Closure $artisan): string
    {
        $commands = isset($element->metadata['command']) ? explode(', ', $element->metadata['command']) : [$element->title];
        $hidden = str_contains($element->metadata['command'] ?? '', '…');
        $text = "The task `{$element->title}` in the schedule of the app (`routes/console.php` or the console kernel).";

        if ($commands !== [$element->title]) {
            $text .= ' The schedule runs it as `' . implode('` and as `', $commands) . '`.';
        }

        if ($hidden) {
            $text .= ' `…` stands for values and arguments that the map leaves out, because they can hold secrets.';
        }

        if ($artisan('schedule:list') === null) {
            return $text;
        }

        $runs = implode(' or ', array_map(static fn (string $command): string => (string) $artisan($command), $commands));
        $values = $hidden ? ' and the full command' : '';
        $run = count($commands) === 1 ? 'run it' : 'run the command of the missed run';
        $fill = $hidden ? ', with the values of the full command in place of `…`' : '';

        return "{$text} {$artisan('schedule:list')} shows when it runs next{$values}. When the task is an artisan command that did not run and is safe to run twice, {$run} once by hand{$fill}: {$runs}.";
    }

    private static function classes(Element $element): string
    {
        if ($element->title === 'root') {
            return 'The classes in the root namespace of the app.';
        }

        $path = 'app/' . str_replace('\\', '/', $element->title);

        return "The classes in the `{$element->title}` namespace of the app (`{$path}`).";
    }

    private static function external(Element $element): string
    {
        $keys = $element->metadata['configKeys'] ?? null;
        $config = $keys === null ? '' : " The app reads its settings from the config: `{$keys}`.";

        return "The dashboard or admin of {$element->title}: its status page, logs, usage and keys. Ask the owner of the {$element->title} account for access.{$config}";
    }
}
