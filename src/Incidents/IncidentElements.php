<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Relation;
use SanderMuller\Mercalli\Model\RelationKind;

/**
 * Writes the catalog into the model: one `incidentCategory` element per category, with the
 * symptoms in the description so that LikeC4 search finds the category from error text. Only the
 * symptoms: more text there makes the search match categories that do not fit.
 */
final class IncidentElements
{
    public const string CONTAINER = Id::ROOT . '.incidents';

    public const string TITLE = 'Something is broken?';

    private const int SUMMARY_LENGTH = 150;

    /** Runs after the build, because the highlight views depend on the final tags. */
    public static function addTo(Architecture $architecture): Architecture
    {
        if ($architecture->incidents->categories === []) {
            return $architecture;
        }

        if (isset($architecture->elements[self::CONTAINER])) {
            throw new InvalidModel("'" . self::CONTAINER . "' is reserved for the incident catalog.");
        }

        $elements = [self::CONTAINER => new Element(self::CONTAINER, 'container', self::TITLE, 'Open this when something is broken: pick the symptom, see the parts that can cause it in red, and how to fix them.')];
        $relations = [];

        foreach ($architecture->incidents->categories as $category) {
            $element = self::category($architecture, $category);
            $elements[$element->id] = $element;
            $relations = [...$relations, ...self::causes($architecture, $category, $element->id)];
        }

        return $architecture->withElements($elements)->withRelations($relations);
    }

    /**
     * A relation from the category to each part that can cause it, so that the relationship
     * browser of a category lists those parts.
     *
     * @return list<Relation>
     */
    private static function causes(Architecture $architecture, IncidentCategory $category, string $categoryId): array
    {
        $relations = [];

        foreach ($architecture->elements as $element) {
            if (in_array($category->tag(), $element->tags, true)) {
                $relations[] = new Relation($categoryId, $element->id, 'can be caused by', RelationKind::Cause);
            }
        }

        return $relations;
    }

    private static function category(Architecture $architecture, IncidentCategory $category): Element
    {
        $views = array_map(static fn (HighlightView $view): string => $view->id, HighlightViews::of($architecture, $category));
        $metadata = array_filter([
            'incidentTag' => $category->tag(),
            'checks' => $category->checks,
            'whereToLook' => $category->whereToLook,
            'relatedFlows' => implode(', ', self::flowViews($architecture, $category->relatedFlows)),
            'highlightViews' => implode(', ', $views),
        ], static fn (string $value): bool => $value !== '');

        return new Element(
            Id::child(self::CONTAINER, $category->slug),
            'incidentCategory',
            $category->title,
            "Symptoms: {$category->symptoms}",
            metadata: $metadata,
            summary: self::summary($category->symptoms),
        );
    }

    /** The symptoms up to the last whole item that fits on the node. */
    private static function summary(string $symptoms): string
    {
        if (mb_strlen($symptoms) <= self::SUMMARY_LENGTH) {
            return $symptoms;
        }

        $cut = mb_substr($symptoms, 0, self::SUMMARY_LENGTH - 1);
        $comma = mb_strrpos($cut, ',');

        return ($comma === false ? $cut : mb_substr($cut, 0, $comma)) . '…';
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function flowViews(Architecture $architecture, array $names): array
    {
        $views = [];

        foreach ($names as $name) {
            $matching = array_filter($architecture->flows, static fn (Flow $flow): bool => $flow->name === $name);
            $views = [...$views, ...($matching === [] ? [$name] : array_keys($matching))];
        }

        return array_values(array_unique($views));
    }
}
