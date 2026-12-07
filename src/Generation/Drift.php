<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

final readonly class Drift
{
    /**
     * @param  list<string>  $changed
     * @param  list<string>  $new
     * @param  list<string>  $obsolete
     */
    public function __construct(
        public array $changed,
        public array $new,
        public array $obsolete,
    ) {}

    public function isEmpty(): bool
    {
        return $this->changed === [] && $this->new === [] && $this->obsolete === [];
    }
}
