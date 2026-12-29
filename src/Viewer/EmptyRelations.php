<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Viewer;

/**
 * Hides the relations button of an element that has no relations in the open view: it would open an
 * empty window. LikeC4 has no setting for this, and its page does not say which view is open, so a
 * small script puts the view of the address on the html tag and one CSS rule per view hides the buttons.
 */
final readonly class EmptyRelations
{
    private const string OPEN_VIEW = <<<'HTML'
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
        })();
        </script>
        HTML;

    /**
     * @param  array<mixed>  $views  the views of `likec4 export json`: view ID → view
     */
    public function __construct(private array $views) {}

    public function html(): string
    {
        $rules = '';

        foreach ($this->views as $viewId => $view) {
            $elements = $this->withoutRelations($view);

            if ($elements !== []) {
                $rules .= "html[data-view=\"{$viewId}\"] :is(" . implode(',', $elements) . ') button[aria-label^="Browse "] { display: none; }' . "\n";
            }
        }

        return $rules === '' ? '' : self::OPEN_VIEW . "\n<style>\n{$rules}</style>";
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
