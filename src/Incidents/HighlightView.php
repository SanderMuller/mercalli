<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

final readonly class HighlightView
{
    /**
     * @param  list<string>  $titlePath  view folders, then the title
     * @param  list<string>  $highlighted  elements in the view that carry the tag or contain an element that does
     */
    public function __construct(
        public string $id,
        public array $titlePath,
        public string $scope,
        public string $tag,
        public array $highlighted,
        public ?string $exclude = null,
    ) {}
}
