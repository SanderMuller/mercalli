<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Viewer;

use SanderMuller\Mercalli\Incidents\IncidentCategory;
use SanderMuller\Mercalli\Incidents\IncidentElements;
use SanderMuller\Mercalli\Incidents\IncidentGuide;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;

/**
 * The first page of the build: pick what to do. Something is broken goes to the incident guide,
 * how the system works goes to the views of the map, and the AI part shows the CLI and MCP setup.
 * Plain HTML that opens over file:// without network access.
 */
final readonly class StartPage
{
    public const string FILE = 'index.html';

    /** The LikeC4 viewer, which `likec4 build` writes as index.html. */
    public const string MAP = 'map.html';

    public function __construct(private Architecture $architecture) {}

    public function html(): string
    {
        return strtr((string) file_get_contents(__DIR__ . '/../../resources/start-page.html'), [
            '{{title}}' => self::escape($this->architecture->root()->title),
            '{{guide}}' => IncidentGuide::FILE,
            '{{categories}}' => $this->categories(),
            '{{overview}}' => $this->links([['index', 'Start here: the whole system'], [Id::view(Id::ROOT), 'All areas side by side']]),
            '{{areas}}' => $this->links($this->areas()),
            '{{flows}}' => $this->links($this->flows()),
            '{{deployment}}' => $this->links($this->deployment()),
            '{{mcp}}' => self::escape('php artisan mercalli:mcp --write'),
        ]);
    }

    private function categories(): string
    {
        return implode('', array_map(
            static fn (IncidentCategory $category): string => '<li><a href="' . IncidentGuide::FILE . '#q=' . rawurlencode($category->title) . '">' . self::escape($category->title) . '</a></li>',
            array_values($this->architecture->incidents->categories),
        ));
    }

    /**
     * @return list<array{string, string}> view ID and title of each top-level area with a view
     */
    private function areas(): array
    {
        $areas = array_filter(
            $this->architecture->children(Id::ROOT),
            fn (Element $element): bool => $element->id !== IncidentElements::CONTAINER && $this->architecture->hasChildren($element->id),
        );

        return array_values(array_map(static fn (Element $element): array => [Id::view($element->id), $element->title], $areas));
    }

    /**
     * @return list<array{string, string}>
     */
    private function flows(): array
    {
        $views = [];

        foreach ($this->architecture->flows as $viewId => $flow) {
            $views[] = [(string) $viewId, $flow->title];
        }

        return $views;
    }

    /**
     * @return list<array{string, string}>
     */
    private function deployment(): array
    {
        $views = [];

        foreach ($this->architecture->platforms as $container => $title) {
            $views[] = [Id::view(Id::ROOT . ".deployment.{$container}"), "Deployment: {$title}"];
        }

        return $views;
    }

    /**
     * @param  list<array{string, string}>  $views  view ID and title
     */
    private function links(array $views): string
    {
        if ($views === []) {
            return '<li class="none">None in this map.</li>';
        }

        return implode('', array_map(
            static fn (array $view): string => '<li><a href="' . self::MAP . "#/view/{$view[0]}/\">" . self::escape($view[1]) . '</a></li>',
            $views,
        ));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }
}
