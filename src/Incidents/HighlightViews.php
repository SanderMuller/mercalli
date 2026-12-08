<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;

/**
 * The highlight views of a category: one for L0, and one for each L1 area that holds a tagged
 * element. A parent is highlighted when one of its descendants carries the tag.
 */
final class HighlightViews
{
    /**
     * @return list<HighlightView>
     */
    public static function of(Architecture $architecture, IncidentCategory $category): array
    {
        $hot = self::hot($architecture, $category->tag());
        $areas = array_values(array_filter(
            $architecture->children(Id::ROOT),
            static fn (Element $area): bool => $area->id !== IncidentElements::CONTAINER,
        ));

        $views = [new HighlightView(
            Id::view(Id::ROOT . ".incident.{$category->slug}"),
            ['Incidents', $category->title, 'All areas'],
            Id::ROOT,
            $category->tag(),
            self::hotIds($areas, $hot),
            IncidentElements::CONTAINER,
        )];

        foreach ($areas as $area) {
            if (! isset($hot[$area->id])) {
                continue;
            }

            $parts = self::hotIds($architecture->children($area->id), $hot);
            $views[] = new HighlightView(
                Id::view(Id::ROOT . ".incident.{$category->slug}.{$area->name()}"),
                ['Incidents', $category->title, $area->title],
                $area->id,
                $category->tag(),
                // An area without tagged children, such as a person, is itself the part.
                $parts === [] ? [$area->id] : $parts,
            );
        }

        return $views;
    }

    /**
     * @return array<string, true>
     */
    private static function hot(Architecture $architecture, string $tag): array
    {
        $hot = [];

        foreach ($architecture->elements as $element) {
            if (! in_array($tag, $element->tags, true)) {
                continue;
            }

            for ($id = $element->id; $id !== null && $id !== Id::ROOT; $id = Id::parent($id)) {
                $hot[$id] = true;
            }
        }

        return $hot;
    }

    /**
     * @param  list<Element>  $elements
     * @param  array<string, true>  $hot
     * @return list<string>
     */
    private static function hotIds(array $elements, array $hot): array
    {
        return array_values(array_map(
            static fn (Element $element): string => $element->id,
            array_filter($elements, static fn (Element $element): bool => isset($hot[$element->id])),
        ));
    }
}
