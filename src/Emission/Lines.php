<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Emission;

use LogicException;

final class Lines
{
    /** @var list<string> */
    private array $lines = [];

    private int $depth = 0;

    public function line(string $text): self
    {
        $this->lines[] = str_repeat('  ', $this->depth) . $text;

        return $this;
    }

    public function open(string $text): self
    {
        $this->line("{$text} {");
        $this->depth++;

        return $this;
    }

    public function close(): self
    {
        if ($this->depth === 0) {
            throw new LogicException('No open block to close.');
        }

        $this->depth--;

        return $this->line('}');
    }

    public function blank(): self
    {
        $this->lines[] = '';

        return $this;
    }

    public function render(): string
    {
        if ($this->depth !== 0) {
            throw new LogicException("{$this->depth} blocks are still open.");
        }

        return implode("\n", $this->lines) . "\n";
    }
}
