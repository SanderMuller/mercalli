<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\LikeC4;

use Illuminate\Filesystem\Filesystem;
use SanderMuller\Mercalli\Model\Id;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Finds hand-written definitions in the reserved `gen` namespace: an element or deployment node
 * defined inside `extend gen…`, an assignment `gen = …` anywhere, a view whose ID starts with `gen_`,
 * or a view `index` (the generated Start here view).
 * Tags, metadata and relations on generated elements stay allowed.
 */
final readonly class HandWrittenGuard
{
    public function __construct(private Filesystem $files) {}

    /**
     * @return list<string> one line per violation: `file:line: message`
     */
    public function violations(string $modelPath, string $generatedPath): array
    {
        if (! $this->files->isDirectory($modelPath)) {
            return [];
        }

        $violations = [];

        /** @var SplFileInfo $file */
        foreach ($this->files->allFiles($modelPath) as $file) {
            if ($file->getExtension() !== 'c4' || str_starts_with($file->getPathname(), rtrim($generatedPath, '/') . '/')) {
                continue;
            }

            foreach ($this->scan($this->code($file->getContents())) as [$line, $message]) {
                $violations[] = "{$file->getRelativePathname()}:{$line}: {$message}";
            }
        }

        sort($violations);

        return $violations;
    }

    /**
     * @return list<array{int, string}>
     */
    private function scan(string $code): array
    {
        $violations = [];
        $root = preg_quote(Id::ROOT, '/');

        foreach ($this->extendBlocks($code, $root) as [$start, $end]) {
            $body = substr($code, $start, $end - $start);
            preg_match_all('/([A-Za-z_][\w-]*)\s*=\s*[A-Za-z_]/', $body, $assigned, PREG_OFFSET_CAPTURE);
            // `component extra 'Title'` is the other declaration form of LikeC4 1.61.1.
            preg_match_all('/^[ \t]*[A-Za-z_][\w-]*[ \t]+([A-Za-z_][\w-]*)[ \t]*(?=[\'"{]|$)/m', $body, $declared, PREG_OFFSET_CAPTURE);

            foreach ([...$assigned[1], ...$declared[1]] as [$name, $offset]) {
                $violations[] = [$this->lineAt($code, $start + $offset), "'{$name}' is defined inside the generated namespace. Define it outside '" . Id::ROOT . "' and relate it, or use extend only for tags, metadata and relations."];
            }
        }

        preg_match_all("/(?<![\\w.-]){$root}\\s*=/", $code, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            $violations[] = [$this->lineAt($code, $offset), "'" . Id::ROOT . "' is reserved for generated elements."];
        }

        preg_match_all("/\\bview\\s+({$root}_[\\w-]*)/", $code, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[1] as [$viewId, $offset]) {
            $violations[] = [$this->lineAt($code, $offset), "View ID '{$viewId}' uses the reserved '" . Id::ROOT . "_' prefix."];
        }

        preg_match_all('/\bview\s+index\b/', $code, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            $violations[] = [$this->lineAt($code, $offset), "View 'index' is the generated Start here view. Give the hand-written view another ID, for example 'context'."];
        }

        return $violations;
    }

    /**
     * @return list<array{int, int}> start and end offsets of the body of each `extend gen…` block
     */
    private function extendBlocks(string $code, string $root): array
    {
        preg_match_all("/\\bextend\\s+{$root}(\\.[\\w.-]+)?\\s*\\{/", $code, $matches, PREG_OFFSET_CAPTURE);
        $blocks = [];

        foreach ($matches[0] as [$text, $offset]) {
            $start = $offset + strlen($text);
            $depth = 1;
            $position = $start;

            while ($depth > 0 && $position < strlen($code)) {
                $depth += match ($code[$position]) {
                    '{' => 1,
                    '}' => -1,
                    default => 0,
                };
                $position++;
            }

            $blocks[] = [$start, $position - 1];
        }

        return $blocks;
    }

    /** The source with comments and strings blanked out; newlines stay, so offsets keep their line. */
    private function code(string $source): string
    {
        return (string) preg_replace_callback(
            "/'''.*?'''|\"\"\".*?\"\"\"|'(?:\\\\.|[^'\\\\])*'|\"(?:\\\\.|[^\"\\\\])*\"|\\/\\/[^\\n]*|\\/\\*.*?\\*\\//s",
            static fn (array $match): string => (string) preg_replace('/[^\n]/', ' ', $match[0]),
            $source,
        );
    }

    private function lineAt(string $code, int $offset): int
    {
        return substr_count($code, "\n", 0, $offset) + 1;
    }
}
