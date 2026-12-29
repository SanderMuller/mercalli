<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use DateTimeZone;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use SanderMuller\Mercalli\Sources\CommandName;

/** One entry of the schedule, without the values of its options: they can hold secrets. */
final readonly class ScheduledTask
{
    /**
     * @param  string  $expression  the cron expression, with "every 30s" after it for a task that repeats within the minute
     * @param  string|null  $command  the command with its option names, or null for a callback or job
     */
    private function __construct(
        public string $name,
        public string $expression,
        public string $timezone,
        public ?string $command,
    ) {}

    public static function fromEvent(Event $event): self
    {
        $timezone = $event->timezone ?? date_default_timezone_get();

        return new self(
            self::nameOf($event),
            $event->repeatSeconds === null ? $event->expression : "{$event->expression} every {$event->repeatSeconds}s",
            $timezone instanceof DateTimeZone ? $timezone->getName() : $timezone,
            $event instanceof CallbackEvent ? null : CommandName::withOptions((string) $event->command),
        );
    }

    /** Null when the value is not what toArray() gives. */
    public static function fromArray(mixed $task): ?self
    {
        if (! is_array($task)) {
            return null;
        }

        $name = $task['name'] ?? null;
        $expression = $task['expression'] ?? null;
        $timezone = $task['timezone'] ?? null;
        $command = $task['command'] ?? null;

        return is_string($name) && is_string($expression) && is_string($timezone) && ($command === null || is_string($command))
            ? new self($name, $expression, $timezone, $command)
            : null;
    }

    /**
     * @return array{name: string, expression: string, timezone: string, command: string|null}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'expression' => $this->expression, 'timezone' => $this->timezone, 'command' => $this->command];
    }

    private static function nameOf(Event $event): string
    {
        if (! $event instanceof CallbackEvent) {
            return CommandName::of((string) $event->command);
        }

        $summary = (string) $event->getSummaryForDisplay();

        return class_exists($summary) ? class_basename($summary) : $summary;
    }
}
