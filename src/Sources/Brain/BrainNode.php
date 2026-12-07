<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Brain;

/** One node of the laravel-brain code graph: its type (`job`, `listener`, `ai_agent`, …) and data. */
final readonly class BrainNode
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(
        public string $type,
        public array $data,
    ) {}

    public function string(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
