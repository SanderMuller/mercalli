<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Fixtures;

use Override;
use RuntimeException;
use SanderMuller\Mercalli\Sources\Brain\BrainGraph;
use SanderMuller\Mercalli\Sources\Brain\BrainNode;

final class FakeBrainGraph implements BrainGraph
{
    public static bool $isAvailable = true;

    public static int $scans = 0;

    /** @var list<BrainNode> */
    public static array $nodes = [];

    public static function reset(): void
    {
        self::$isAvailable = true;
        self::$scans = 0;
        self::$nodes = [];
    }

    #[Override]
    public function isAvailable(): bool
    {
        return self::$isAvailable;
    }

    #[Override]
    public function nodes(string $projectRoot): array
    {
        if (! self::$isAvailable) {
            throw new RuntimeException('Brain is not installed.');
        }

        self::$scans++;

        return self::$nodes;
    }
}
