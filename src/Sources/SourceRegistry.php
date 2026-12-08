<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources;

use Illuminate\Contracts\Container\Container;
use LogicException;

final class SourceRegistry
{
    /** @var array<string, class-string<Source>> */
    private array $sources = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<Source>  $source
     */
    public function register(string $key, string $source): void
    {
        $this->sources[$key] = $source;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->sources);
    }

    /**
     * @param  callable(string): bool  $isEnabled
     * @return list<Source>
     */
    public function enabled(callable $isEnabled): array
    {
        $enabled = [];

        foreach ($this->sources as $key => $class) {
            if (! $isEnabled($key)) {
                continue;
            }

            $source = $this->container->make($class);

            if (! $source instanceof Source) {
                throw new LogicException("Source '{$key}' must implement " . Source::class . '.');
            }

            $enabled[] = $source;
        }

        return $enabled;
    }
}
