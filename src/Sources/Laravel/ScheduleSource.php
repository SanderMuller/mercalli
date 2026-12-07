<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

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
 * One scheduler element with the scheduled tasks as children: command names and cron expressions,
 * never arguments. Reads the same Schedule that schedule:list reads.
 */
final readonly class ScheduleSource implements Source
{
    private const string ID = Id::ROOT . '.app.scheduler';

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

        foreach ($this->tasks() as $name => $expressions) {
            $name = (string) $name;
            $builder->element(new Element(Id::child(self::ID, $name), 'component', $name, tags: ['incident-scheduler'], metadata: ['schedule' => implode(', ', $expressions)]), $origin);
        }
    }

    /**
     * @return array<string, list<string>> task name → cron expressions, sorted by name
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
            $tasks[$name][] = $event->repeatSeconds === null ? $event->expression : "{$event->expression} every {$event->repeatSeconds}s";
        }

        ksort($tasks);

        return array_map(static function (array $expressions): array {
            $expressions = array_values(array_unique($expressions));
            sort($expressions);

            return $expressions;
        }, $tasks);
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
