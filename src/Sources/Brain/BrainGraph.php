<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Brain;

interface BrainGraph
{
    public function isAvailable(): bool;

    /**
     * @return list<BrainNode>
     */
    public function nodes(string $projectRoot): array;
}
