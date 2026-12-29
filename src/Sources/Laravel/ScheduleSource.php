<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Process\Factory;
use Illuminate\Support\Str;
use Override;
use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\Source;

/**
 * One scheduler element with the scheduled tasks as children: command names, cron expressions and
 * the option names that each task runs with, never their values. Reads the same Schedule that
 * schedule:list reads, or the one of the environment in mercalli.schedule.environment.
 */
final class ScheduleSource implements Source
{
    public const string ID = Id::ROOT . '.app.scheduler';

    /** @var list<ScheduledTask>|null */
    private ?array $entries = null;

    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
        private readonly Factory $process,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'schedule';
    }

    #[Override]
    public function isPresent(): bool
    {
        return $this->tasks() !== [];
    }

    #[Override]
    public function absentReason(): string
    {
        return 'the app has no scheduled tasks';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $origin = Origin::source('schedule');
        $environment = ScheduleEnvironment::fromConfig($this->config);
        $description = $environment === null ? 'Tasks of the Laravel scheduler.' : "Tasks of the Laravel scheduler in the {$environment->name} environment.";
        $builder->element(new Element(self::ID, 'component', 'Scheduled tasks', $description, tags: ['incident-scheduler']), $origin);

        foreach ($this->tasks() as $name => $task) {
            $name = (string) $name;
            $metadata = ['schedule' => implode(', ', $task['expressions'])];

            if ($task['commands'] !== [] && $task['commands'] !== [$name]) {
                $metadata['command'] = implode(', ', $task['commands']);
            }

            $builder->element(new Element(Id::child(self::ID, $name), 'component', $name, 'Runs ' . implode(' and ', $task['texts']) . '.', tags: ['incident-scheduler'], metadata: $metadata), $origin);
        }
    }

    /**
     * @return array<string, array{expressions: list<string>, texts: list<string>, commands: list<string>}> task name → cron expressions, the same in words, and commands, sorted by name
     */
    private function tasks(): array
    {
        $tasks = [];
        $ids = [];

        foreach ($this->entries() as $task) {
            $id = Id::child(self::ID, $task->name);

            if (isset($ids[$id]) && $ids[$id] !== $task->name) {
                throw new InvalidModel("Scheduled tasks '{$ids[$id]}' and '{$task->name}' both give the ID {$id}.");
            }

            $ids[$id] = $task->name;
            $tasks[$task->name]['expressions'][] = $task->expression;
            $tasks[$task->name]['texts'][] = CronText::of($task->expression, $task->timezone);
            $tasks[$task->name]['commands'] ??= [];

            if ($task->command !== null) {
                $tasks[$task->name]['commands'][] = $task->command;
            }
        }

        ksort($tasks);

        return array_map(static fn (array $task): array => array_map(self::sorted(...), $task), $tasks);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        $values = array_unique($values);
        sort($values);

        return $values;
    }

    /**
     * @return list<ScheduledTask>
     */
    private function entries(): array
    {
        return $this->entries ??= ScheduleEnvironment::fromConfig($this->config) === null
            ? array_values(array_map(ScheduledTask::fromEvent(...), $this->container->make(Schedule::class)->events()))
            : $this->entriesOfEnvironment();
    }

    /**
     * @return list<ScheduledTask>
     */
    private function entriesOfEnvironment(): array
    {
        $result = $this->process->newPendingProcess()
            ->path(base_path())
            ->env([ScheduleEnvironment::VARIABLE => '1'])
            ->timeout(60)
            ->run([PHP_BINARY, 'artisan', 'mercalli:schedule', '--no-interaction']);

        if ($result->failed()) {
            throw new SourceFailed('`php artisan mercalli:schedule` failed: ' . trim($result->errorOutput() . $result->output()));
        }

        // The app can print notices while it boots: the schedule is the last line.
        $tasks = json_decode(Str::afterLast(trim($result->output()), "\n"), true);
        $entries = [];

        foreach (is_array($tasks) ? $tasks : [null] as $task) {
            $entries[] = ScheduledTask::fromArray($task) ?? throw new SourceFailed('`php artisan mercalli:schedule` did not return the schedule as JSON.');
        }

        return $entries;
    }
}
