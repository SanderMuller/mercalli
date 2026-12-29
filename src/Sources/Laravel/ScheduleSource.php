<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use DateTimeZone;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Container\Container;
use Override;
use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\CommandName;
use SanderMuller\Mercalli\Sources\Source;

/**
 * One scheduler element with the scheduled tasks as children: command names, cron expressions and
 * the option names that each task runs with, never their values. Reads the same Schedule that
 * schedule:list reads.
 */
final readonly class ScheduleSource implements Source
{
    public const string ID = Id::ROOT . '.app.scheduler';

    public function __construct(private Container $container) {}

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
        $builder->element(new Element(self::ID, 'component', 'Scheduled tasks', 'Tasks of the Laravel scheduler.', tags: ['incident-scheduler']), $origin);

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

        foreach ($this->container->make(Schedule::class)->events() as $event) {
            $name = $this->name($event);
            $id = Id::child(self::ID, $name);

            if (isset($ids[$id]) && $ids[$id] !== $name) {
                throw new InvalidModel("Scheduled tasks '{$ids[$id]}' and '{$name}' both give the ID {$id}.");
            }

            $ids[$id] = $name;
            $expression = $event->repeatSeconds === null ? $event->expression : "{$event->expression} every {$event->repeatSeconds}s";
            $tasks[$name]['expressions'][] = $expression;
            $tasks[$name]['texts'][] = CronText::of($expression, $this->timezone($event));
            $tasks[$name]['commands'] ??= [];

            if (! $event instanceof CallbackEvent) {
                $tasks[$name]['commands'][] = CommandName::withOptions((string) $event->command);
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

    private function timezone(Event $event): string
    {
        $timezone = $event->timezone ?? date_default_timezone_get();

        return $timezone instanceof DateTimeZone ? $timezone->getName() : $timezone;
    }

    private function name(Event $event): string
    {
        if (! $event instanceof CallbackEvent) {
            return CommandName::of((string) $event->command);
        }

        $summary = (string) $event->getSummaryForDisplay();

        return class_exists($summary) ? class_basename($summary) : $summary;
    }
}
