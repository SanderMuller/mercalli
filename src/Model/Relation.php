<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

final readonly class Relation
{
    public function __construct(
        public string $from,
        public string $to,
        public string $label,
        public RelationKind $kind,
    ) {}

    public function key(): string
    {
        return "{$this->from} -> {$this->to} {$this->label}";
    }
}
