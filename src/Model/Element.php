<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

use SanderMuller\Mercalli\Exceptions\InvalidModel;

final readonly class Element
{
    /** External storage that every hosting platform uses: shown on L0 and linked to each platform's compute. */
    public const string SHARED_STORAGE_TAG = 'shared-storage';

    /**
     * @param  list<string>  $tags  tag names without the leading `#`
     * @param  array<string, string>  $metadata
     * @param  string|null  $description  Markdown when it holds a line break
     * @param  string|null  $summary  the short text on the node, at most 150 characters
     * @param  array<string, string>  $fixes  incident category slug → Markdown steps that fix that kind of incident in this part
     * @param  array<string, string>  $links  title → URL
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $title,
        public ?string $description = null,
        public ?string $technology = null,
        public array $tags = [],
        public array $metadata = [],
        public ?string $summary = null,
        public array $fixes = [],
        public array $links = [],
    ) {
        Id::assertGenerated($id);

        foreach (array_keys($metadata) as $key) {
            if (in_array($key, Id::RESERVED_METADATA_KEYS, true)) {
                throw new InvalidModel("Metadata key '{$key}' on {$id} is reserved in LikeC4.");
            }
        }
    }

    public function name(): string
    {
        return Id::name($this->id);
    }

    public function parentId(): ?string
    {
        return Id::parent($this->id);
    }

    /**
     * @param  list<string>  $tags
     */
    public function withTags(array $tags): self
    {
        $merged = array_values(array_unique([...$this->tags, ...$tags]));
        sort($merged);

        return $this->with(tags: $merged);
    }

    /**
     * @param  array<string, string>  $metadata
     */
    public function withMetadata(array $metadata): self
    {
        if ($metadata === []) {
            return $this;
        }

        $merged = [...$this->metadata, ...$metadata];
        ksort($merged);

        return $this->with(metadata: $merged);
    }

    /**
     * @param  array<string, string>  $links  title → URL
     */
    public function withLinks(array $links): self
    {
        return $links === [] ? $this : $this->with(links: [...$this->links, ...$links]);
    }

    /** The line between the app's own fix steps and the general steps of the preset. */
    public const string GENERAL_STEPS = '**General steps:**';

    /** The first line of the app's own fix steps when they replace the general steps of the preset. */
    public const string REPLACED_STEPS = '**Team steps. They replace the general steps.**';

    /**
     * Notes from notes.yml: the app's own fix steps go before the general ones of the preset, or
     * replace them for the categories in `$replace`.
     *
     * @param  array<string, string>  $fixes
     * @param  array<string, string>  $links
     * @param  list<string>  $replace
     */
    public function withNotes(array $fixes, array $links, array $replace): self
    {
        $merged = $this->fixes;

        foreach ($fixes as $slug => $steps) {
            $merged[$slug] = match (true) {
                in_array($slug, $replace, true) => self::REPLACED_STEPS . "\n\n{$steps}",
                isset($merged[$slug]) => "{$steps}\n\n" . self::GENERAL_STEPS . "\n\n{$merged[$slug]}",
                default => $steps,
            };
        }

        ksort($merged);

        return $this->with(fixes: $merged, links: [...$this->links, ...$links]);
    }

    /**
     * @param  array<string, string>  $fixes  incident category slug → steps; they replace the steps of the same category
     */
    public function withFixes(array $fixes): self
    {
        if ($fixes === []) {
            return $this;
        }

        $merged = [...$this->fixes, ...$fixes];
        ksort($merged);

        return $this->with(fixes: $merged);
    }

    /**
     * @param  list<string>|null  $tags
     * @param  array<string, string>|null  $metadata
     * @param  array<string, string>|null  $fixes
     * @param  array<string, string>|null  $links
     */
    private function with(?array $tags = null, ?array $metadata = null, ?array $fixes = null, ?array $links = null): self
    {
        return new self(
            $this->id,
            $this->kind,
            $this->title,
            $this->description,
            $this->technology,
            $tags ?? $this->tags,
            $metadata ?? $this->metadata,
            $this->summary,
            $fixes ?? $this->fixes,
            $links ?? $this->links,
        );
    }
}
