<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Viewer;

use SanderMuller\Mercalli\Incidents\IncidentElements;
use SanderMuller\Mercalli\Model\Id;

/**
 * What the build adds to the LikeC4 page, because LikeC4 has no setting for it:
 *
 * - no relations button on an element without relations in the open view: it would open an empty window;
 * - one click on "Something is broken?" or on a category opens its view, not only its small button;
 * - no colored tag stripes outside the incident views: nothing there says what they mean;
 * - a long title without spaces, such as a class name, wraps: LikeC4 cuts it off at the edge of the card.
 *
 * The page does not say which view is open, so the script puts the view of the address on the html tag.
 */
final readonly class MapPatch
{
    private const string INCIDENTS = ':is([data-id="' . IncidentElements::CONTAINER . '"],[data-id^="' . IncidentElements::CONTAINER . '."])';

    private const string NO_ANIMATIONS = '*, *::before, *::after { animation: none !important; transition: none !important; }';

    private const string SCRIPT = <<<'HTML'
        <script>
        (() => {
          const mark = () => { document.documentElement.dataset.view = location.hash.match(/^#\/view\/([^/?]+)/)?.[1] ?? 'index'; };
          for (const name of ['pushState', 'replaceState']) {
            const original = history[name];
            history[name] = function (...args) { original.apply(this, args); mark(); };
          }
          addEventListener('popstate', mark);
          addEventListener('hashchange', mark);
          mark();
          document.addEventListener('click', (event) => {
            if (event.target.closest('button, a')) return;
            event.target.closest('.react-flow__node{{incidents}}')?.querySelector('button[aria-label="Navigate to view"]')?.click();
          }, true);
        })();
        </script>
        HTML;

    /**
     * @param  array<mixed>  $views  the views of `likec4 export json`: view ID → view
     */
    public function __construct(private array $views, private bool $hasAnimations) {}

    public function html(): string
    {
        $rules = "[data-likec4-node-title] { overflow-wrap: anywhere; -webkit-line-clamp: 3 !important; }\n"
            . '.react-flow__node' . self::INCIDENTS . " { cursor: pointer; }\n"
            . 'html:not([data-view^="' . Id::view(Id::ROOT . '.incident') . "\"]) .likec4-element-tags { display: none; }\n";

        foreach ($this->views as $viewId => $view) {
            $elements = $this->withoutRelations($view);

            if ($elements !== []) {
                $rules .= "html[data-view=\"{$viewId}\"] :is(" . implode(',', $elements) . ') button[aria-label^="Browse "] { display: none; }' . "\n";
            }
        }

        if (! $this->hasAnimations) {
            $rules .= self::NO_ANIMATIONS . "\n";
        }

        return str_replace('{{incidents}}', self::INCIDENTS, self::SCRIPT) . "\n<style>\n{$rules}</style>";
    }

    /**
     * @return list<string> the CSS selector of each element without a relation in this view
     */
    private function withoutRelations(mixed $view): array
    {
        $nodes = is_array($view) && is_array($view['nodes'] ?? null) ? $view['nodes'] : [];
        $selectors = [];

        foreach ($nodes as $node) {
            if (is_array($node) && is_string($node['id'] ?? null) && ($node['inEdges'] ?? null) === [] && ($node['outEdges'] ?? null) === []) {
                $selectors[] = "[data-id=\"{$node['id']}\"]";
            }
        }

        return $selectors;
    }
}
