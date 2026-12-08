<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

final readonly class DeploymentEnvironment
{
    /**
     * @param  string  $container  the hosting container this environment belongs to (`vapor`, `cloud`)
     * @param  list<string>  $instances  element IDs that have an instance in this environment
     * @param  array<string, string>  $metadata  resource names and numbers, never secrets
     */
    public function __construct(
        public string $container,
        public string $name,
        public array $instances,
        public array $metadata = [],
    ) {}

    public function key(): string
    {
        return "{$this->container}.{$this->name}";
    }
}
