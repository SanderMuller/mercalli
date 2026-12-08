<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Emission;

/** Strings in LikeC4 DSL: plain, Markdown, and view titles with folders. */
final class Dsl
{
    /**
     * A view title in folders. An unescaped `/` separates folders in LikeC4, so a `/` inside a
     * segment (`/lti`, `laravel/framework`) is escaped.
     *
     * @param  list<string>  $path
     */
    public static function title(array $path): string
    {
        return self::string(implode(' / ', array_map(static fn (string $segment): string => str_replace('/', '\\/', $segment), $path)));
    }

    /** Markdown when the text holds a line break, a plain string otherwise. */
    public static function text(Lines $out, string $property, string $text): void
    {
        if (! str_contains($text, "\n")) {
            $out->line("{$property} " . self::string($text));

            return;
        }

        $out->line("{$property} '''");

        foreach (explode("\n", str_replace(['\\', "'''"], ['\\\\', "\\'''"], $text)) as $line) {
            $line === '' ? $out->blank() : $out->line("  {$line}");
        }

        $out->line("'''");
    }

    public static function string(string $value): string
    {
        $singleLine = (string) preg_replace('/\s+/', ' ', trim($value));

        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $singleLine) . "'";
    }
}
