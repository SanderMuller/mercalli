<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use SanderMuller\Mercalli\Model\Architecture;

final readonly class GenerationResult
{
    /**
     * @param  array<string, string>  $files  path relative to `generated/` → contents, sorted by path
     * @param  array<string, string>  $absentSources  source key → why it is absent
     */
    public function __construct(
        public array $files,
        public array $absentSources,
        public Architecture $architecture,
    ) {}
}
