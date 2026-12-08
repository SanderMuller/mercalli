<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

use SanderMuller\Mercalli\Incidents\IncidentCatalog;

final readonly class Architecture
{
    /**
     * @param  array<string, Element>  $elements  keyed and sorted by ID
     * @param  list<Relation>  $relations
     * @param  array<string, Flow>  $flows  keyed and sorted by view ID
     * @param  list<DeploymentEnvironment>  $environments
     * @param  array<string, string>  $platforms  hosting container → deployment node title
     */
    public function __construct(
        public array $elements,
        public array $relations,
        public array $flows,
        public array $environments,
        public array $platforms,
        public IncidentCatalog $incidents,
    ) {}

    /**
     * @param  array<string, Element>  $elements  new elements, keyed by ID
     */
    public function withElements(array $elements): self
    {
        $all = [...$this->elements, ...$elements];
        ksort($all);

        return new self($all, $this->relations, $this->flows, $this->environments, $this->platforms, $this->incidents);
    }

    /**
     * @param  list<Relation>  $relations
     */
    public function withRelations(array $relations): self
    {
        return new self([...$this->elements], [...$this->relations, ...$relations], $this->flows, $this->environments, $this->platforms, $this->incidents);
    }

    public function root(): Element
    {
        return $this->elements[Id::ROOT];
    }

    /**
     * @return list<Element>
     */
    public function children(string $parentId): array
    {
        return array_values(array_filter($this->elements, static fn (Element $element): bool => $element->parentId() === $parentId));
    }

    public function hasChildren(string $id): bool
    {
        return $this->children($id) !== [];
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = $this->incidents->tags();

        foreach ($this->elements as $element) {
            $tags = [...$tags, ...$element->tags];
        }

        $tags = array_values(array_unique($tags));
        sort($tags);

        return $tags;
    }
}
