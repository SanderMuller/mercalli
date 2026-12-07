<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources;

use SanderMuller\Mercalli\Model\ArchitectureBuilder;

/**
 * Detects facts that the app declares. contribute() runs only when isPresent() is true; any
 * exception from it stops the whole run.
 */
interface Source
{
    public function key(): string;

    /** False when the input of the source does not exist (no vapor.yml, for example). */
    public function isPresent(): bool;

    public function absentReason(): string;

    public function contribute(ArchitectureBuilder $builder): void;
}
