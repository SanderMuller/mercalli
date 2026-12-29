<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Viewer;

/**
 * Keeps the relationships window of LikeC4 readable. LikeC4 gives every nested part its own card, in
 * one column, so the window of a large part zooms out until nothing can be read. In a column with
 * too many cards, this shows the groups instead of the parts in them. A click on a group opens the
 * relationships of that group, with its parts.
 *
 * LikeC4 has no setting for this, so it changes the bundled code of the pinned version: the call
 * that lays out the window first sends its data through the script, and the cards are less high.
 */
final class RelationsWindow
{
    private const string LAYOUT_CALL = '/([\w$]+)\(([\w$]+\([\w$]+,[\w$]+,[\w$]+,[\w$]+\)),(?=[\w$]+===`view`\?[\w$]+:null,\{withNavigateButtons:)/';

    private const string CARD_HEIGHT = '/\bnodeWidth:330,nodeHeight:180\b/';

    public const string SCRIPT = <<<'HTML'
        <script>
        globalThis.mercalliGroupRelations = (data) => {
          const maxCards = 6;
          const depth = (element) => element.id.split('.').length;
          const [subject] = [...data.subjects].sort((a, b) => depth(a) - depth(b));

          const group = (elements) => {
            const shown = new Map([...elements].map((element) => [element.id, element]));
            const groups = new Map();
            const parent = (element) => shown.get(element.id.slice(0, element.id.lastIndexOf('.')));

            for (;;) {
              const parents = new Set([...shown.values()].map((element) => parent(element)?.id));
              const cards = [...shown.values()].filter((element) => !parents.has(element.id));
              const nested = cards.filter((element) => parent(element) && parent(element).id !== subject.id);
              if (cards.length <= maxCards || nested.length === 0) break;
              const deepest = Math.max(...nested.map(depth));
              const moves = nested.filter((element) => depth(element) === deepest).map((element) => [element.id, parent(element)]);
              for (const [id, to] of moves) {
                groups.set(id, to);
                shown.delete(id);
              }
            }

            const cardOf = (element) => groups.has(element.id) ? cardOf(groups.get(element.id)) : element;
            return { elements: new Set(shown.values()), cardOf };
          };

          const [incomers, subjects, outgoers] = [data.incomers, data.subjects, data.outgoers].map(group);
          const between = (relations, from, to) => new Set([...relations].map((relation) => new Proxy(relation, {
            get(target, key) {
              if (key === 'source') return from.cardOf(target.source);
              if (key === 'target') return to.cardOf(target.target);
              const value = Reflect.get(target, key, target);
              return typeof value === 'function' ? value.bind(target) : value;
            },
          })));

          return {
            ...data,
            incomers: incomers.elements,
            subjects: subjects.elements,
            outgoers: outgoers.elements,
            incoming: between(data.incoming, incomers, subjects),
            outgoing: between(data.outgoing, subjects, outgoers),
          };
        };
        </script>
        HTML;

    /**
     * @return string|null the viewer that groups the cards, or null when LikeC4 has other code than expected
     */
    public static function group(string $viewer): ?string
    {
        $viewer = preg_replace(self::LAYOUT_CALL, '$1(globalThis.mercalliGroupRelations($2),', $viewer, count: $calls);
        $viewer = preg_replace(self::CARD_HEIGHT, 'nodeWidth:330,nodeHeight:160', (string) $viewer, count: $cards);

        return $calls === 1 && $cards > 0 ? $viewer : null;
    }
}
