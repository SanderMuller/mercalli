<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources;

/**
 * The name of a shell or artisan command, and for an artisan command its long option names. Values
 * and other arguments can hold secrets (`--password=…`, tokens), so they never reach the model.
 */
final class CommandName
{
    /** The token after which every token is an argument, also a token that starts with `--`. */
    private const string END_OF_OPTIONS = '--';

    /** A long option name at the start of an unquoted word: `--force`, or `--token` in `--token=x`. */
    private const string OPTION = '/^--\w[\w-]*(?==|$)/';

    /** Quoted parts and escaped characters: what is left holds the shell syntax of a line. */
    private const string QUOTED = '/\'[^\']*\'|"(?:\\\\.|[^"\\\\])*"|\\\\./';

    /**
     * A shell word: a run of quoted parts, escaped characters and other characters. In
     * `--msg='a --b'` and `--msg=a\ --b`, `--b` is part of the value and not an option name.
     */
    private const string WORD = '/(?:\'[^\']*\'|"(?:\\\\.|[^"\\\\])*"|\\\\.|[^\s\'"\\\\])+/';

    /** Leading `KEY=value` assignments, also with a quoted value that holds spaces, and `env`. */
    private const string ASSIGNMENTS = '/^(?:env\s+)?(?:[A-Za-z_]\w*=(?:\'[^\']*\'|"(?:\\\\.|[^"\\\\])*"|\S*)\s+)*/';

    public static function of(string $commandLine): string
    {
        $name = self::parse((string) preg_replace(self::ASSIGNMENTS, '', trim($commandLine)));

        return preg_match('/^[A-Za-z0-9:._-]+$/', $name) === 1 ? $name : 'command';
    }

    /**
     * The name and the long option names of an artisan command. One `…` replaces each run of values
     * and other arguments. An option name names a setting of the command and holds no data, so it
     * holds no secret. For a shell command, or a line with more shell syntax than words (a quote
     * without its pair, a comment, an operator, a substitution, a second line), one `…` replaces all
     * arguments.
     */
    public static function withOptions(string $commandLine): string
    {
        $line = (string) preg_replace(self::ASSIGNMENTS, '', trim($commandLine));

        preg_match_all(self::WORD, $line, $matches);
        $words = $matches[0];
        $tokens = array_map(static fn (string $word): string => trim($word, '\'"'), $words);
        $artisan = self::artisanIndex($tokens);
        $keepsOptions = $artisan !== null && preg_match('/[\'"#;&|<>()`$\n\r]/', (string) preg_replace(self::QUOTED, '', $line)) === 0;
        $start = $artisan === null ? 1 : $artisan + 1;
        $arguments = array_slice($words, $start, preserve_keys: true);
        $name = $artisan === null ? false : array_search(self::parse($line), array_slice($tokens, $start, preserve_keys: true), true);

        if ($name !== false) {
            unset($arguments[$name]);
        }

        $parts = [self::of($commandLine)];

        foreach ($arguments as $word) {
            $part = match (true) {
                ! $keepsOptions => '…',
                str_replace(['\\', "'", '"'], '', $word) === self::END_OF_OPTIONS => self::END_OF_OPTIONS,
                preg_match(self::OPTION, $word, $option) === 1 => $option[0] . (str_contains($word, '=') ? '=…' : ''),
                default => '…',
            };

            if ($part !== '…' || end($parts) !== '…') {
                $parts[] = $part;
            }

            if ($part === self::END_OF_OPTIONS) {
                $keepsOptions = false;
            }
        }

        return implode(' ', $parts);
    }

    private static function parse(string $commandLine): string
    {
        // Quoted tokens stay whole: the scheduler quotes a PHP binary path that can hold spaces.
        preg_match_all('/\'[^\']*\'|"[^"]*"|\S+/', $commandLine, $matches);
        $tokens = array_values(array_filter($matches[0], static fn (string $token): bool => ! str_contains($token, '=')));
        $tokens = array_map(static fn (string $token): string => trim($token, '\'"'), $tokens);

        $artisan = self::artisanIndex($tokens);

        if ($artisan !== null && isset($tokens[$artisan + 1])) {
            return $tokens[$artisan + 1];
        }

        return isset($tokens[0]) ? basename($tokens[0]) : 'command';
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function artisanIndex(array $tokens): ?int
    {
        $artisan = array_search('artisan', array_map(basename(...), array_slice($tokens, 0, 2)), true);

        return $artisan === 0 || ($artisan === 1 && str_starts_with(basename($tokens[0]), 'php')) ? $artisan : null;
    }
}
