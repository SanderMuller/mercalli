<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

use SanderMuller\Mercalli\Exceptions\InvalidModel;

final readonly class Flow
{
    /**
     * @param  string  $container  the top-level container whose file holds the flow (`vapor` for `gen.vapor`)
     * @param  list<FlowStep>  $steps
     */
    public function __construct(
        public string $name,
        public string $container,
        public string $title,
        public array $steps,
    ) {
        if ($steps === []) {
            throw new InvalidModel("Flow '{$name}' has no steps.");
        }
    }

    public function viewId(): string
    {
        return Id::view(Id::ROOT . ".flow.{$this->container}.{$this->name}");
    }
}
