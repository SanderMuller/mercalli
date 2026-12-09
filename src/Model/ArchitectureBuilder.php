<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;

/**
 * Collects what presets and sources contribute. A source overrides a preset part with the same ID
 * (tags are merged). Two presets, or two sources, that produce the same ID are a collision.
 */
final class ArchitectureBuilder
{
    /** @var array<string, array{Element, Origin}> */
    private array $elements = [];

    /** @var array<string, Relation> */
    private array $relations = [];

    /** @var array<string, array{Flow, Origin}> */
    private array $flows = [];

    /** @var array<string, array{DeploymentEnvironment, Origin}> */
    private array $environments = [];

    /** @var array<string, string> */
    private array $platforms = [];

    /** @var array<string, list<string>> */
    private array $extraTags = [];

    /** @var array<string, array<string, string>> */
    private array $extraMetadata = [];

    /** @var array<string, array<string, string>> */
    private array $extraLinks = [];

    /** Adds tags to an element, whichever contribution of it wins. */
    public function tag(string $id, string ...$tags): self
    {
        $this->extraTags[$id] = [...$this->extraTags[$id] ?? [], ...array_values($tags)];

        return $this;
    }

    /** Adds a metadata entry to an element, whichever contribution of it wins. */
    public function metadata(string $id, string $key, string $value): self
    {
        $current = $this->extraMetadata[$id][$key] ?? null;

        if ($current !== null && $current !== $value) {
            throw new InvalidModel("Metadata '{$key}' of {$id} is set twice with different values.");
        }

        $this->extraMetadata[$id][$key] = $value;

        return $this;
    }

    /** Adds a link to an element, whichever contribution of it wins. */
    public function link(string $id, string $title, string $url): self
    {
        $this->extraLinks[$id][$title] = $url;

        return $this;
    }

    public function element(Element $element, Origin $origin): self
    {
        $existing = $this->elements[$element->id] ?? null;

        if ($existing === null) {
            $this->elements[$element->id] = [$element, $origin];

            return $this;
        }

        [$current, $currentOrigin] = $existing;
        $this->assertNoCollision($element->id, $currentOrigin, $origin, " ('{$current->title}' and '{$element->title}')");

        $this->elements[$element->id] = $origin->isPreset
            ? [$current->withTags($element->tags), $currentOrigin]
            : [$element->withTags($current->tags), $origin];

        return $this;
    }

    public function relation(string $from, string $to, string $label, RelationKind $kind): self
    {
        $relation = new Relation($from, $to, $label, $kind);
        $this->relations[$relation->key()] = $relation;

        return $this;
    }

    /**
     * @return list<string> the IDs of the elements that carry `$tag`, sorted
     */
    public function idsTagged(string $tag): array
    {
        $ids = [];

        foreach ($this->elements as $id => [$element]) {
            if (in_array($tag, [...$element->tags, ...$this->extraTags[$id] ?? []], true)) {
                $ids[] = (string) $id;
            }
        }

        sort($ids);

        return $ids;
    }

    public function metadataOf(string $id, string $key): ?string
    {
        return $this->extraMetadata[$id][$key] ?? ($this->elements[$id][0] ?? null)?->metadata[$key] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->elements[$id]);
    }

    /** Points every relation from `$from` to `$to` at `$newTo` instead, with the same label and kind. */
    public function retarget(string $from, string $to, string $newTo): self
    {
        foreach ($this->relations as $key => $relation) {
            if ($relation->from === $from && $relation->to === $to) {
                unset($this->relations[$key]);
                $this->relation($from, $newTo, $relation->label, $relation->kind);
            }
        }

        return $this;
    }

    public function flow(Flow $flow, Origin $origin): self
    {
        $existing = $this->flows[$flow->viewId()] ?? null;

        if ($existing !== null) {
            $this->assertNoCollision($flow->viewId(), $existing[1], $origin);

            if ($origin->isPreset) {
                return $this;
            }
        }

        $this->flows[$flow->viewId()] = [$flow, $origin];

        return $this;
    }

    public function platform(string $container, string $title): self
    {
        $this->platforms[$container] = $title;

        return $this;
    }

    public function environment(DeploymentEnvironment $environment, Origin $origin): self
    {
        $existing = $this->environments[$environment->key()] ?? null;

        if ($existing !== null) {
            $this->assertNoCollision($environment->key(), $existing[1], $origin);

            if ($origin->isPreset) {
                return $this;
            }
        }

        $this->environments[$environment->key()] = [$environment, $origin];

        return $this;
    }

    public function build(IncidentCatalog $incidents): Architecture
    {
        foreach ([...array_keys($this->extraTags), ...array_keys($this->extraMetadata), ...array_keys($this->extraLinks)] as $id) {
            if (! isset($this->elements[$id])) {
                throw new InvalidModel("Cannot add tags, metadata or links to unknown element '{$id}'.");
            }
        }

        $elements = array_map(
            fn (array $entry): Element => $entry[0]
                ->withTags($this->extraTags[$entry[0]->id] ?? [])
                ->withMetadata($this->extraMetadata[$entry[0]->id] ?? [])
                ->withLinks($this->extraLinks[$entry[0]->id] ?? []),
            $this->elements,
        );
        ksort($elements);

        $relations = array_values($this->relations);
        usort($relations, static fn (Relation $a, Relation $b): int => $a->key() <=> $b->key());

        $flows = array_map(static fn (array $entry): Flow => $entry[0], $this->flows);
        ksort($flows);

        $environments = array_values(array_map(static fn (array $entry): DeploymentEnvironment => $entry[0], $this->sourceEnvironmentsWin()));
        usort($environments, static fn (DeploymentEnvironment $a, DeploymentEnvironment $b): int => $a->key() <=> $b->key());

        $platforms = $this->platforms;
        ksort($platforms);

        $architecture = new Architecture($elements, $relations, $flows, $environments, $platforms, $incidents);
        $this->assertComplete($architecture);

        return $architecture;
    }

    private function assertNoCollision(string $id, Origin $current, Origin $new, string $names = ''): void
    {
        if ($current->isPreset === $new->isPreset) {
            throw new InvalidModel("ID collision: '{$id}' is produced by both {$current->name} and {$new->name}{$names}.");
        }
    }

    /**
     * When a source describes the environments of a platform, the preset's placeholder environments
     * for that platform no longer apply.
     *
     * @return array<string, array{DeploymentEnvironment, Origin}>
     */
    private function sourceEnvironmentsWin(): array
    {
        $detected = [];

        foreach ($this->environments as [$environment, $origin]) {
            if (! $origin->isPreset) {
                $detected[$environment->container] = true;
            }
        }

        return array_filter(
            $this->environments,
            static fn (array $entry): bool => ! $entry[1]->isPreset || ! isset($detected[$entry[0]->container]),
        );
    }

    private function assertComplete(Architecture $architecture): void
    {
        if (! isset($architecture->elements[Id::ROOT])) {
            throw new InvalidModel("The model has no '" . Id::ROOT . "' root element.");
        }

        foreach ($architecture->elements as $element) {
            $this->assertKnown($architecture, $element->parentId() ?? Id::ROOT, "the parent of {$element->id}");
        }

        foreach ($architecture->relations as $relation) {
            $this->assertKnown($architecture, $relation->from, "relation '{$relation->key()}'");
            $this->assertKnown($architecture, $relation->to, "relation '{$relation->key()}'");
        }

        foreach ($architecture->flows as $flow) {
            $this->assertKnown($architecture, Id::ROOT . ".{$flow->container}", "the container of flow {$flow->viewId()}");

            foreach ($flow->steps as $step) {
                $this->assertKnown($architecture, $step->from, "flow {$flow->viewId()}");
                $this->assertKnown($architecture, $step->to, "flow {$flow->viewId()}");
            }
        }

        $slugs = [];

        foreach ($architecture->environments as $environment) {
            $slug = "{$environment->container}." . Id::slug($environment->name);

            if (isset($slugs[$slug])) {
                throw new InvalidModel("Environments '{$slugs[$slug]}' and '{$environment->name}' of {$environment->container} both give the ID {$slug}.");
            }

            $slugs[$slug] = $environment->name;

            if (! isset($architecture->platforms[$environment->container])) {
                throw new InvalidModel("Environment {$environment->key()} has no platform.");
            }

            $this->assertKnown($architecture, Id::ROOT . ".{$environment->container}", "the container of environment {$environment->key()}");

            foreach ($environment->instances as $instance) {
                $this->assertKnown($architecture, $instance, "environment {$environment->key()}");
            }
        }
    }

    private function assertKnown(Architecture $architecture, string $id, string $usedBy): void
    {
        if (! isset($architecture->elements[$id])) {
            throw new InvalidModel("Unknown element '{$id}' in {$usedBy}.");
        }
    }
}
