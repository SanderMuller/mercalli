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

        return new self($this->id, $this->kind, $this->title, $this->description, $this->technology, $merged, $this->metadata, $this->summary);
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

        return new self($this->id, $this->kind, $this->title, $this->description, $this->technology, $this->tags, $merged, $this->summary);
    }
}
