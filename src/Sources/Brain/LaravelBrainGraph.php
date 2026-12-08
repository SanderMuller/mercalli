<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Brain;

use LaraMint\LaravelBrain\Analysis\ProjectAnalyzer;
use Override;

/**
 * Runs the laravel-brain analysis in this process. `brain:scan` has no JSON
 * output: it writes the graph to Brain's own store for its viewer. The empty progress callback
 * replaces Brain's default, which prints every step to stdout.
 */
final class LaravelBrainGraph implements BrainGraph
{
    #[Override]
    public function isAvailable(): bool
    {
        return class_exists(ProjectAnalyzer::class);
    }

    /**
     * @return list<BrainNode>
     */
    #[Override]
    public function nodes(string $projectRoot): array
    {
        $nodes = [];

        foreach (new ProjectAnalyzer()->analyze($projectRoot, static function (): void {})->fullGraph->nodes() as $node) {
            $nodes[] = new BrainNode($node->type, $node->data);
        }

        return $nodes;
    }
}
