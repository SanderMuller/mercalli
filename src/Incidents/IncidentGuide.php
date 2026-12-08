<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;

/**
 * One HTML file that opens without a server or network: type what is broken, and it ranks the
 * incident categories, with the parts to check, how to get access and the steps to fix them. It
 * scores the same way as `mercalli:triage`, and links each view into the map next to it.
 *
 * @phpstan-import-type TriageMatchData from TriageReport
 */
final readonly class IncidentGuide
{
    public const string FILE = 'incident.html';

    /**
     * @param  string|null  $secondary  the container of the secondary hosting
     * @param  string  $mapUrl  the address of the viewer that the view links start with, for example `map.html#`
     */
    public function __construct(private Architecture $architecture, private ?string $secondary, private string $mapUrl) {}

    public function html(): string
    {
        $data = [
            'title' => $this->architecture->root()->title,
            'stopWords' => Triage::STOP_WORDS,
            'negations' => Triage::NEGATIONS,
            'synonyms' => Triage::SYNONYMS,
            'partsLimit' => TriageReport::PARTS_LIMIT,
            'generalSteps' => Element::GENERAL_STEPS,
            'replacedSteps' => Element::REPLACED_STEPS,
            'categories' => $this->categories(),
            'viewTitles' => $this->viewTitles(),
        ];

        return strtr((string) file_get_contents(__DIR__ . '/../../resources/incident-guide.html'), [
            '{{title}}' => htmlspecialchars($this->architecture->root()->title),
            '{{data}}' => json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categories(): array
    {
        $triage = new Triage($this->architecture, $this->secondary, $this->mapUrl);
        $report = new TriageReport($this->architecture, $this->mapUrl, $this->secondary);
        $categories = [];

        foreach ($triage->all() as $match) {
            // Every part: the guide ranks them per text and then shows the first PARTS_LIMIT, as mercalli:triage does.
            $data = $report->build('', [$match], 1, PHP_INT_MAX)['matches'][0];

            foreach ($data['parts'] as $index => $part) {
                $element = $match->parts[$index];
                $data['parts'][$index] = [...$part, 'rank' => $triage->rank($element, $match->category), 'words' => array_map(strval(...), array_keys($triage->partWords($element))), 'resourceNames' => Triage::resourceNames($element)];
            }

            $categories[] = [
                ...$data,
                'symptoms' => $match->category->symptoms,
                'phrases' => array_map(static fn (string $phrase): array => [trim($phrase), self::tokens($phrase)], Triage::phrases($match->category)),
                'partNames' => array_values(array_filter(
                    array_map(static fn (Element $part): array => [$part->title, self::tokens($part->title)], $match->parts),
                    static fn (array $name): bool => $name[1] !== [],
                )),
            ];
        }

        return $categories;
    }

    /**
     * @return list<string> the words as strings: the guide compares them with the words that it splits itself
     */
    private static function tokens(string $text): array
    {
        return array_map(strval(...), array_keys(Triage::words($text)));
    }

    /**
     * @return array<string, string> view URL → title
     */
    private function viewTitles(): array
    {
        $titles = [];

        foreach ($this->architecture->incidents->categories as $category) {
            foreach (HighlightViews::of($this->architecture, $category) as $view) {
                $titles["{$this->mapUrl}/view/{$view->id}/"] = implode(' / ', array_slice($view->titlePath, 1));
            }
        }

        foreach ($this->architecture->flows as $viewId => $flow) {
            $titles["{$this->mapUrl}/view/{$viewId}/"] = $flow->title;
        }

        return $titles;
    }
}
