<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;

final readonly class IncidentCategory
{
    /**
     * @param  string  $symptoms  error text and symptoms; LikeC4 search matches every word, so list the key words
     * @param  list<string>  $relatedFlows  flow names (`deployment`) or view IDs
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $symptoms,
        public string $checks = '',
        public string $whereToLook = '',
        public array $relatedFlows = [],
    ) {
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new InvalidConfig("Incident category slug '{$slug}' must be lowercase kebab-case.");
        }
    }

    public function withWhereToLookFirst(string $text): self
    {
        return new self($this->slug, $this->title, $this->symptoms, $this->checks, trim("{$text} {$this->whereToLook}"), $this->relatedFlows);
    }

    public function tag(): string
    {
        return "incident-{$this->slug}";
    }
}
