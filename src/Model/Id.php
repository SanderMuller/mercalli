<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

use SanderMuller\Mercalli\Exceptions\InvalidModel;

final class Id
{
    /** Root of every generated element, deployment node and view. Hand-written files never define anything here. */
    public const string ROOT = 'gen';

    /** Metadata keys that the LikeC4 grammar rejects. */
    public const array RESERVED_METADATA_KEYS = ['tag'];

    /**
     * LikeC4 keywords that are not valid element names. Checked against LikeC4 1.61.1; a slug that
     * equals one of them, or starts with a digit, gets a leading underscore.
     */
    private const array KEYWORDS = [
        'and', 'autoLayout', 'border', 'color', 'description', 'dynamic', 'exclude', 'extend', 'extends',
        'global', 'icon', 'import', 'include', 'instanceOf', 'is', 'it', 'kind', 'link', 'metadata',
        'navigateTo', 'not', 'notes', 'of', 'opacity', 'or', 'rank', 'shape', 'size', 'specification', 'style',
        'summary', 'tag', 'technology', 'this', 'title', 'view', 'views', 'where', 'with',
    ];

    public static function slug(string $name): string
    {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $name), '_-');

        if ($slug === '') {
            throw new InvalidModel("Cannot derive an ID from '{$name}'.");
        }

        if (ctype_digit($slug[0]) || in_array($slug, self::KEYWORDS, true)) {
            return "_{$slug}";
        }

        return $slug;
    }

    public static function child(string $parentId, string $sourceName): string
    {
        return "{$parentId}." . self::slug($sourceName);
    }

    public static function name(string $id): string
    {
        $position = strrpos($id, '.');

        return $position === false ? $id : substr($id, $position + 1);
    }

    public static function parent(string $id): ?string
    {
        $position = strrpos($id, '.');

        return $position === false ? null : substr($id, 0, $position);
    }

    /** The top-level container under the root (`gen.vapor.sqs` → `vapor`), or null for the root itself. */
    public static function container(string $id): ?string
    {
        return explode('.', $id)[1] ?? null;
    }

    public static function view(string $id): string
    {
        return str_replace(['.', '-'], '_', $id);
    }

    public static function assertGenerated(string $id): void
    {
        if ($id !== self::ROOT && ! str_starts_with($id, self::ROOT . '.')) {
            throw new InvalidModel("Generated ID '{$id}' must be in the '" . self::ROOT . ".*' namespace.");
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]*(\.[A-Za-z_][A-Za-z0-9_-]*)*$/', $id) !== 1) {
            throw new InvalidModel("'{$id}' is not a valid LikeC4 ID.");
        }
    }
}
