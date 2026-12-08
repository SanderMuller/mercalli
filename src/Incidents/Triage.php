<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\Id;

/**
 * Matches a symptom or a pasted error text to the incident categories. Unlike LikeC4 search, a match
 * needs no exact phrase: every symptom of a category whose words all occur in the text counts most,
 * a single shared word counts a little, and so does the name of a part that the category involves.
 */
final readonly class Triage
{
    private const array STOP_WORDS = [
        'and', 'are', 'but', 'can', 'for', 'from', 'has', 'have', 'into', 'its', 'not', 'off', 'on',
        'that', 'the', 'then', 'this', 'was', 'were', 'when', 'with', 'error', 'errors', 'fail', 'fails',
        'failed', 'general', 'app', 'laravel', 'our', 'all', 'any', 'out', 'after', 'during', 'right',
    ];

    public function __construct(private Architecture $architecture) {}

    /**
     * @return list<TriageMatch> best match first; empty when nothing matches
     */
    public function match(string $text): array
    {
        $words = $this->words($text);

        if ($words === []) {
            return [];
        }

        $matches = [];

        foreach ($this->architecture->incidents->categories as $category) {
            $match = $this->score($category, $words);

            if ($match->score > 0) {
                $matches[] = $match;
            }
        }

        usort($matches, static fn (TriageMatch $a, TriageMatch $b): int => [$b->score, $a->category->slug] <=> [$a->score, $b->category->slug]);

        return $matches;
    }

    /**
     * @param  array<string, true>  $words
     */
    private function score(IncidentCategory $category, array $words): TriageMatch
    {
        $score = 0;
        $matched = [];

        foreach ([$category->title, ...$this->split('/[,;.]+/', $category->symptoms)] as $symptom) {
            $symptomWords = $this->words($symptom);
            $shared = array_intersect_key($symptomWords, $words);

            if ($symptomWords !== [] && count($shared) === count($symptomWords)) {
                $score += 2 * count($symptomWords) + 1;
                $matched[] = trim($symptom);
            } else {
                // A shared number is an HTTP status or an error code: `502` alone says more than a word.
                $score += count($shared) + 2 * count(array_filter(array_keys($shared), ctype_digit(...)));
            }
        }

        $parts = $this->parts($category);

        foreach ($parts as $part) {
            $partWords = $this->words($part->title);

            if ($partWords !== [] && array_diff_key($partWords, $words) === []) {
                $score += 2;
                $matched[] = $part->title;
            }
        }

        return new TriageMatch($category, $score, array_values(array_unique($matched)), $parts, $this->views($category), $this->flows($category));
    }

    /**
     * @return list<Element> the elements that carry the tag of the category
     */
    private function parts(IncidentCategory $category): array
    {
        return array_values(array_filter(
            $this->architecture->elements,
            static fn (Element $element): bool => in_array($category->tag(), $element->tags, true),
        ));
    }

    /**
     * @return list<string>
     */
    private function views(IncidentCategory $category): array
    {
        return array_map(static fn (HighlightView $view): string => $view->id, HighlightViews::of($this->architecture, $category));
    }

    /**
     * @return list<string> the view IDs of the related flows in the model
     */
    private function flows(IncidentCategory $category): array
    {
        return array_map(strval(...), array_keys(array_filter(
            $this->architecture->flows,
            static fn (Flow $flow, string $viewId): bool => in_array($flow->name, $category->relatedFlows, true) || in_array($viewId, $category->relatedFlows, true),
            ARRAY_FILTER_USE_BOTH,
        )));
    }

    /**
     * Lowercase words of three or more characters (or numbers such as 429), without stop words and
     * a plural `s`, so that `deadlocks` matches `deadlock`.
     *
     * @return array<string, true>
     */
    private function words(string $text): array
    {
        $words = [];

        foreach ($this->split('/[^a-z0-9]+/', strtolower($text)) as $word) {
            if (strlen($word) < 3 && ! ctype_digit($word)) {
                continue;
            }

            if (in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            $words[strlen($word) > 4 && str_ends_with($word, 's') ? substr($word, 0, -1) : $word] = true;
        }

        return $words;
    }

    /**
     * The best matches as plain data, for the console and the MCP tool.
     *
     * @return array{text: string, matches: list<array{category: string, title: string, matched: list<string>, checks: string, whereToLook: string, parts: list<string>, views: list<string>, flows: list<string>}>, more: int, categories: list<string>}
     */
    public function report(string $text, int $limit = 3): array
    {
        $matches = $this->match($text);

        return [
            'text' => $text,
            'matches' => array_map(fn (TriageMatch $match): array => [
                'category' => $match->category->slug,
                'title' => $match->category->title,
                'matched' => $match->matched,
                'checks' => $match->category->checks,
                'whereToLook' => $match->category->whereToLook,
                'parts' => array_map($this->partTitle(...), $match->parts),
                'views' => array_map($this->viewPath(...), $match->views),
                'flows' => array_map($this->viewPath(...), $match->flows),
            ], array_slice($matches, 0, $limit)),
            'more' => max(0, count($matches) - $limit),
            'categories' => array_values(array_map(static fn (IncidentCategory $category): string => $category->title, $this->architecture->incidents->categories)),
        ];
    }

    /** The URL path of a view in the LikeC4 viewer. */
    private function viewPath(string $viewId): string
    {
        return "/view/{$viewId}/";
    }

    /** `Database (AWS via Vapor)`: the same part exists on each hosting platform. */
    private function partTitle(Element $element): string
    {
        $area = $this->architecture->elements[Id::ROOT . '.' . Id::container($element->id)] ?? null;

        return $area === null || $area->id === $element->id ? $element->title : "{$element->title} ({$area->title})";
    }

    /**
     * @return list<string> the non-empty parts
     */
    private function split(string $pattern, string $text): array
    {
        $parts = preg_split($pattern, $text, flags: PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : $parts;
    }
}
