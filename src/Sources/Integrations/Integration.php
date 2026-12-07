<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Integrations;

use SanderMuller\Mercalli\Model\Id;

/** One detected integration and the evidence that found it. Names only, never versions or values. */
final class Integration
{
    public const string PARENT = Id::ROOT . '.integrations';

    /** @var array<string, true> */
    private array $packages = [];

    /** @var array<string, true> */
    private array $configKeys = [];

    /** @var array<string, true> route group element IDs */
    private array $routeGroups = [];

    /** @var array<string, true> */
    private array $listenerEvents = [];

    /** @var array<string, true> */
    private array $namespaces = [];

    public function __construct(public readonly string $title) {}

    public static function keyOf(string $title): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($title)), '_');
    }

    public function key(): string
    {
        return self::keyOf($this->title);
    }

    public function id(): string
    {
        return Id::child(self::PARENT, $this->key());
    }

    public function addPackage(string $package): void
    {
        $this->packages[$package] = true;
    }

    public function addConfigKey(string $key): void
    {
        $this->configKeys[$key] = true;
    }

    public function addRouteGroup(string $id): void
    {
        $this->routeGroups[$id] = true;
    }

    public function addListenerEvent(string $event): void
    {
        $this->listenerEvents[$event] = true;
    }

    public function addNamespace(string $namespace): void
    {
        $this->namespaces[$namespace] = true;
    }

    /**
     * @return list<string>
     */
    public function routeGroups(): array
    {
        return $this->sorted($this->routeGroups);
    }

    /**
     * @return array<string, string>
     */
    public function metadata(): array
    {
        $metadata = [
            'configKeys' => $this->sorted($this->configKeys),
            'listenerEvents' => $this->sorted($this->listenerEvents),
            'namespaces' => $this->sorted($this->namespaces),
            'packages' => $this->sorted($this->packages),
        ];

        return array_filter(
            array_map(static fn (array $values): string => implode(', ', $values), $metadata),
            static fn (string $value): bool => $value !== '',
        );
    }

    /**
     * @param  array<string, true>  $set
     * @return list<string>
     */
    private function sorted(array $set): array
    {
        $values = array_map(strval(...), array_keys($set));
        sort($values);

        return $values;
    }
}
