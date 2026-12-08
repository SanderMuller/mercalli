<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Model\Element;

final readonly class TriageMatch
{
    /**
     * @param  list<string>  $matched  the symptoms and part names that the text matched, or else the shared words
     * @param  list<Element>  $parts  the elements that can cause an incident of this category
     * @param  list<string>  $views  highlight view IDs
     * @param  list<string>  $flows  flow view IDs
     */
    public function __construct(
        public IncidentCategory $category,
        public int $score,
        public array $matched,
        public array $parts,
        public array $views,
        public array $flows,
    ) {}
}
