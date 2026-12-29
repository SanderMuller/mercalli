<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Viewer;

/**
 * Turns off the animations that LikeC4 runs with JavaScript, which CSS cannot reach: the glide to
 * another view, the zoom, and the cards that grow on hover. LikeC4 has no setting for them, so
 * this changes the bundled code of the pinned version. The property names in it survive the
 * minifier, the variable names do not.
 */
final class Animations
{
    private const array REPLACEMENTS = [
        // Motion (panels, buttons, cards): its own switch.
        '/\breducedMotion:[\w$]+,\.\.\./' => 'reducedMotion:`always`,skipAnimations:!0,...',
        // React Flow (pan and zoom to a view): always take the path of a duration of 0.
        '/typeof ([\w$]+)==`number`&&\1>0;return /' => '!1;return ',
        // D3 (zoom on a double click): the same.
        '/([\w$]+)>0\?(?=[\w$]+\(this\)\.transition\(\)\.duration\(\1\))/' => '!1?',
    ];

    public const string CSS = "*, *::before, *::after { animation: none !important; transition: none !important; }\n"
        . ".likec4-element-node { transform: none !important; }\n";

    /**
     * @return string|null the viewer without animations, or null when LikeC4 has other code than expected
     */
    public static function remove(string $viewer): ?string
    {
        foreach (self::REPLACEMENTS as $pattern => $replacement) {
            $viewer = preg_replace($pattern, $replacement, $viewer, count: $count);

            if ($viewer === null || $count === 0) {
                return null;
            }
        }

        return $viewer;
    }
}
