<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

final readonly class Origin
{
    private function __construct(
        public string $name,
        public bool $isPreset,
    ) {}

    public static function preset(string $key): self
    {
        return new self("preset {$key}", true);
    }

    public static function source(string $key): self
    {
        return new self("source {$key}", false);
    }
}
