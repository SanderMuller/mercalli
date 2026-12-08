<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

final readonly class FlowStep
{
    /**
     * @param  ?string  $notes  shown as the step note
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $label,
        public ?string $notes = null,
    ) {}
}
