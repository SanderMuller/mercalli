<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Emission;

use Closure;
use SanderMuller\Mercalli\Generation\Notes;
use SanderMuller\Mercalli\Incidents\HighlightView;
use SanderMuller\Mercalli\Incidents\HighlightViews;
use SanderMuller\Mercalli\Incidents\IncidentCategory;
use SanderMuller\Mercalli\Incidents\IncidentElements;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;

/**
 * The highlight views of the incident categories. An L0 view shows every area with the red ones; an
 * area view shows only the red parts and what they talk to, with the steps to fix each part.
 */
final readonly class IncidentViews
{
    /**
     * @param  Closure(string): void  $registerView
     */
    public function __construct(private Closure $registerView) {}

    public function emit(Lines $out, Architecture $architecture): void
    {
        foreach ($architecture->incidents->categories as $category) {
            $views = HighlightViews::of($architecture, $category);
            $areaViews = array_column(array_map(static fn (HighlightView $view): array => [$view->scope, $view->id], $views), 1, 0);

            foreach ($views as $view) {
                $this->view($out, $architecture, $category, $view, $areaViews);
            }
        }
    }

    /**
     * @param  array<string, string>  $areaViews  area ID → its highlight view of the same category
     */
    private function view(Lines $out, Architecture $architecture, IncidentCategory $category, HighlightView $view, array $areaViews): void
    {
        ($this->registerView)($view->id);
        // Not `view … of <scope>`: LikeC4 can pick any view of an element as its drill-down target.
        $out->open("view {$view->id}")->line('title ' . Dsl::title($view->titlePath));
        Dsl::text($out, 'description', $this->highlightGuide($architecture, $category, $view->scope));

        foreach ($this->includes($architecture, $view, $areaViews) as $line) {
            $out->line($line);
        }

        if ($view->highlighted !== []) {
            $out->open('style ' . implode(', ', $view->highlighted))->line('color red')->close();
        }

        $out->open("style element.tag = #{$view->tag}")->line('color red')->close()->close();
    }

    /**
     * @param  array<string, string>  $areaViews
     * @return list<string>
     */
    private function includes(Architecture $architecture, HighlightView $view, array $areaViews): array
    {
        $scope = $view->scope;

        if ($scope !== Id::ROOT) {
            // Only the red parts and what they talk to: the whole area is too big to read.
            $neighbors = $this->neighbors($architecture, $view->highlighted);
            // One card alone only leads to a second click: show what is inside it instead.
            $inside = count($view->highlighted) === 1 && $neighbors === [] && $architecture->hasChildren($view->highlighted[0]) ? ["{$view->highlighted[0]}.*"] : [];

            return ['include ' . implode(', ', [...$view->highlighted, ...$inside, ...$neighbors])];
        }

        $lines = ["include {$scope}, {$scope}.*, * -> {$scope}.*, {$scope}.* -> *, {$scope} <-> *"];

        if ($view->exclude !== null) {
            $lines[] = "exclude {$view->exclude}";
        }

        // A red area opens its own highlight view, so the red parts stay red one level down.
        foreach ($view->highlighted as $area) {
            if (isset($areaViews[$area])) {
                $lines[] = "include {$area} with { navigateTo {$areaViews[$area]} }";
            }
        }

        return $lines;
    }

    /**
     * @param  list<string>  $parts
     * @return list<string> the elements that a part relates to directly, sorted
     */
    private function neighbors(Architecture $architecture, array $parts): array
    {
        $neighbors = [];

        foreach ($architecture->relations as $relation) {
            if (Id::container($relation->from) === Id::name(IncidentElements::CONTAINER)) {
                continue;
            }

            if (in_array($relation->from, $parts, true)) {
                $neighbors[$relation->to] = true;
            }

            if (in_array($relation->to, $parts, true)) {
                $neighbors[$relation->from] = true;
            }
        }

        $neighbors = array_values(array_diff(array_map(strval(...), array_keys($neighbors)), $parts));
        sort($neighbors);

        return $neighbors;
    }

    private function highlightGuide(Architecture $architecture, IncidentCategory $category, string $scope): string
    {
        $guide = [$scope === Id::ROOT
            ? "Red: the parts that can cause a {$category->title} incident. Click a red area to zoom in."
            : "Red: the parts in {$architecture->elements[$scope]->title} that can cause a {$category->title} incident, and what they talk to. The steps to fix each part are below."];

        if ($category->checks !== '') {
            $guide[] = "**Check first:** {$category->checks}";
        }

        if ($category->whereToLook !== '') {
            $guide[] = "**Where to look:** {$category->whereToLook}";
        }

        if ($scope !== Id::ROOT) {
            foreach ($architecture->elements as $element) {
                if (($element->id === $scope || str_starts_with($element->id, "{$scope}.")) && in_array($category->tag(), $element->tags, true)) {
                    $guide[] = $this->fixGuide($element, $category);
                }
            }
        }

        $guide[] = 'Back to [[view:' . Id::view(IncidentElements::CONTAINER) . ']]';

        return implode("\n\n", $guide);
    }

    /** What the team and the preset know about fixing this part: notes, access, links and steps. */
    private function fixGuide(Element $element, IncidentCategory $category): string
    {
        $parts = ['### ' . $element->title . ($element->technology === null ? '' : " ({$element->technology})")];

        foreach ([Notes::CONTACT => 'Contact', 'names' => 'Per environment', 'note' => 'Note', Notes::CHECKED => 'Notes checked', 'access' => 'Access'] as $key => $label) {
            if (isset($element->metadata[$key])) {
                $parts[] = "**{$label}:** {$element->metadata[$key]}";
            }
        }

        if (isset($element->metadata[Notes::CHANNEL])) {
            $parts[] = "**Channels:**\n\n{$element->metadata[Notes::CHANNEL]}";
        }

        if ($element->links !== []) {
            $parts[] = '**Links:** ' . implode(' · ', array_map(static fn (string $title, string $url): string => "[{$title}]({$url})", array_keys($element->links), $element->links));
        }

        $parts[] = $element->fixes[$category->slug] ?? 'No fix steps yet. Add them under `fix: ' . $category->slug . '` for ' . $element->id . ' in ' . Notes::FILE . '.';

        return implode("\n\n", $parts);
    }
}
