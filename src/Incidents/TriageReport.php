<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Generation\Notes;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\Id;

/**
 * The triage result as plain data. Each part carries what a person or an AI assistant needs to act
 * on it without opening the model: its ID, the resource name per environment, who to contact, how
 * to get access, and the steps to fix it.
 *
 * @phpstan-type TriagePart array{id: string, title: string, names: string, contact: string, channels: string, access: string, note: string, checked: string, facts: array<string, string>, links: array<string, string>, steps: string|null}
 * @phpstan-type TriageMatchData array{category: string, title: string, score: int, matched: list<string>, checks: string, whereToLook: string, parts: list<TriagePart>, moreParts: int, risks: list<string>, views: list<string>, flows: list<string>}
 * @phpstan-type TriageReportData array{text: string, matches: list<TriageMatchData>, more: int, categories: list<string>}
 */
final readonly class TriageReport
{
    /** More parts make the list hard to read; the views show all of them. */
    public const int PARTS_LIMIT = 8;

    private const string RISK = 'Risk: ';

    /**
     * @param  string|null  $secondary  the container of the secondary hosting: its risks only matter after a failover
     */
    public function __construct(private Architecture $architecture, private string $viewerUrl = '', private ?string $secondary = null) {}

    /**
     * @param  list<TriageMatch>  $matches  best match first
     * @return TriageReportData
     */
    public function build(string $text, array $matches, int $limit, int $partsLimit = self::PARTS_LIMIT): array
    {
        return [
            'text' => $text,
            'matches' => array_map(fn (TriageMatch $match): array => $this->match($match, $partsLimit), array_slice($matches, 0, $limit)),
            'more' => max(0, count($matches) - $limit),
            'categories' => array_values(array_map(static fn (IncidentCategory $category): string => $category->title, $this->architecture->incidents->categories)),
        ];
    }

    /**
     * @return TriageMatchData
     */
    private function match(TriageMatch $match, int $partsLimit): array
    {
        $slug = $match->category->slug;

        return [
            'category' => $slug,
            'title' => $match->category->title,
            'score' => $match->score,
            'matched' => $match->matched,
            'checks' => $match->category->checks,
            'whereToLook' => $match->category->whereToLook,
            'parts' => array_map(fn (Element $part): array => $this->part($part, $slug), array_slice($match->parts, 0, $partsLimit)),
            'moreParts' => max(0, count($match->parts) - $partsLimit),
            'risks' => $this->risks($match),
            'views' => array_map($this->viewUrl(...), $match->views),
            'flows' => array_map($this->viewUrl(...), $match->flows),
        ];
    }

    /**
     * @return TriagePart
     */
    private function part(Element $part, string $slug): array
    {
        return [
            'id' => $part->id,
            'title' => $this->title($part),
            'names' => $part->metadata['names'] ?? '',
            'contact' => $part->metadata[Notes::CONTACT] ?? '',
            'channels' => $part->metadata[Notes::CHANNEL] ?? '',
            'access' => $part->metadata['access'] ?? '',
            'note' => $part->metadata['note'] ?? '',
            'checked' => $part->metadata[Notes::CHECKED] ?? '',
            'facts' => array_diff_key($part->metadata, array_flip(['names', Notes::CONTACT, Notes::CHANNEL, 'access', 'note', Notes::CHECKED])),
            'links' => $part->links,
            'steps' => $part->fixes[$slug] ?? null,
        ];
    }

    /**
     * The risk notes of the related flows at the steps that touch a part of the category, such as
     * a timeout of the platform. Not those of the secondary hosting, and not the plain notes.
     *
     * @return list<string>
     */
    private function risks(TriageMatch $match): array
    {
        $ids = array_map(static fn (Element $part): string => $part->id, $match->parts);
        $risks = [];

        $flows = array_intersect_key($this->architecture->flows, array_flip($match->flows));
        $primary = array_filter($flows, fn (Flow $flow): bool => $flow->container !== $this->secondary);

        // The secondary hosting matters only for a category that has no flow on the primary, such as the failover.
        foreach ($primary === [] ? $flows : $primary as $flow) {
            foreach ($this->notesTouching($flow, $ids) as $note) {
                if (str_starts_with($note, self::RISK)) {
                    $risks[] = "{$flow->title}: " . substr($note, strlen(self::RISK));
                }
            }
        }

        return array_values(array_unique($risks));
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function notesTouching(Flow $flow, array $ids): array
    {
        $notes = [];

        foreach ($flow->steps as $step) {
            if ($step->notes !== null && (in_array($step->from, $ids, true) || in_array($step->to, $ids, true))) {
                $notes[] = $step->notes;
            }
        }

        return $notes;
    }

    private function viewUrl(string $viewId): string
    {
        return "{$this->viewerUrl}/view/{$viewId}/";
    }

    /** `Database (AWS via Vapor)`: the same part exists on each hosting platform. */
    private function title(Element $element): string
    {
        $area = $this->architecture->elements[Id::ROOT . '.' . Id::container($element->id)] ?? null;

        if ($area === null || $area->id === $element->id) {
            return $element->title;
        }

        return $area->name() === $this->secondary ? "{$element->title} ({$area->title}, secondary)" : "{$element->title} ({$area->title})";
    }
}
