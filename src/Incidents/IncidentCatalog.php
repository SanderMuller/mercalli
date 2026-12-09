<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;

final readonly class IncidentCatalog
{
    private const array FIELDS = ['title', 'symptoms', 'checks', 'where_to_look', 'related_flows'];

    /**
     * @param  array<string, IncidentCategory>  $categories  keyed and sorted by slug
     */
    private function __construct(public array $categories) {}

    /**
     * @param  array<mixed>  $config
     */
    public static function fromConfig(array $config, bool $hasFailover): self
    {
        $categories = DefaultCatalog::categories($hasFailover);

        foreach ($config as $slug => $entry) {
            if (! is_string($slug)) {
                throw new InvalidConfig('mercalli.incidents must be keyed by category slug.');
            }

            if ($entry === false) {
                unset($categories[$slug]);

                continue;
            }

            if (! is_array($entry)) {
                throw new InvalidConfig("mercalli.incidents.{$slug} must be an array or false.");
            }

            $categories[$slug] = self::category($slug, $entry, $categories[$slug] ?? null);
        }

        ksort($categories);

        return new self($categories);
    }

    /** Puts the dev page first in where to look, for the categories it helps with. */
    public function withDevPage(?DevPage $devPage): self
    {
        if ($devPage === null) {
            return $this;
        }

        $unknown = array_diff(array_keys($devPage->shows), array_keys($this->categories));

        if ($unknown !== []) {
            throw new InvalidConfig('mercalli.dev_page.shows has unknown incident categories: ' . implode(', ', $unknown) . '. Known: ' . implode(', ', array_keys($this->categories)) . '.');
        }

        $categories = [];

        foreach ($this->categories as $slug => $category) {
            $first = $devPage->whereToLook($slug);
            $categories[$slug] = $first === null ? $category : $category->withWhereToLookFirst($first);
        }

        return new self($categories);
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return array_values(array_map(static fn (IncidentCategory $category): string => $category->tag(), $this->categories));
    }

    /**
     * @param  array<mixed>  $entry
     */
    private static function category(string $slug, array $entry, ?IncidentCategory $default): IncidentCategory
    {
        $unknown = array_diff(array_keys($entry), self::FIELDS);

        if ($unknown !== []) {
            throw new InvalidConfig("mercalli.incidents.{$slug} has unknown keys: " . implode(', ', $unknown) . '.');
        }

        $title = self::text($slug, $entry, 'title', $default?->title);
        $symptoms = self::text($slug, $entry, 'symptoms', $default?->symptoms);

        if ($title === '' || $symptoms === '') {
            throw new InvalidConfig("mercalli.incidents.{$slug} needs a title and symptoms.");
        }

        return new IncidentCategory(
            $slug,
            $title,
            $symptoms,
            self::text($slug, $entry, 'checks', $default?->checks),
            self::text($slug, $entry, 'where_to_look', $default?->whereToLook),
            self::flows($slug, $entry, $default->relatedFlows ?? []),
        );
    }

    /**
     * @param  array<mixed>  $entry
     */
    private static function text(string $slug, array $entry, string $field, ?string $default): string
    {
        $value = $entry[$field] ?? $default ?? '';

        if (! is_string($value)) {
            throw new InvalidConfig("mercalli.incidents.{$slug}.{$field} must be a string.");
        }

        return trim($value);
    }

    /**
     * @param  array<mixed>  $entry
     * @param  list<string>  $default
     * @return list<string>
     */
    private static function flows(string $slug, array $entry, array $default): array
    {
        $flows = $entry['related_flows'] ?? $default;

        if (! is_array($flows) || ! array_is_list($flows) || array_filter($flows, is_string(...)) !== $flows) {
            throw new InvalidConfig("mercalli.incidents.{$slug}.related_flows must be a list of flow names.");
        }

        return $flows;
    }
}
