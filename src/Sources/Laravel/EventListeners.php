<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Events\Dispatcher;

final readonly class EventListeners
{
    public function __construct(private Application $app) {}

    /**
     * Event name (class basename for an event class) → listener classes. Closures have no class and
     * are skipped.
     *
     * @return array<string, list<string>>
     */
    public function all(): array
    {
        $events = $this->app->make(DispatcherContract::class);

        if (! $events instanceof Dispatcher) {
            return [];
        }

        $listeners = [];

        foreach ($events->getRawListeners() as $event => $eventListeners) {
            $event = (string) $event;
            $name = class_exists($event) || interface_exists($event) ? class_basename($event) : $event;

            foreach (is_array($eventListeners) ? $eventListeners : [] as $listener) {
                $class = $this->listenerClass($listener);

                if ($class !== null) {
                    $listeners[$name][] = $class;
                }
            }
        }

        ksort($listeners);

        return $listeners;
    }

    private function listenerClass(mixed $listener): ?string
    {
        if (is_string($listener)) {
            return explode('@', $listener)[0];
        }

        if (! is_array($listener) || ! isset($listener[0])) {
            return null;
        }

        if (is_object($listener[0])) {
            return $listener[0]::class;
        }

        return is_string($listener[0]) ? $listener[0] : null;
    }
}
