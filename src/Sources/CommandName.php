<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources;

/**
 * The name of a shell or artisan command without its arguments. Arguments can hold secrets
 * (`--password=…`, tokens), so they never reach the model.
 */
final class CommandName
{
    /** Leading `KEY=value` assignments, also with a quoted value that holds spaces, and `env`. */
    private const string ASSIGNMENTS = '/^(?:env\s+)?(?:[A-Za-z_]\w*=(?:\'[^\']*\'|"(?:\\\\.|[^"\\\\])*"|\S*)\s+)*/';

    public static function of(string $commandLine): string
    {
        $name = self::parse((string) preg_replace(self::ASSIGNMENTS, '', trim($commandLine)));

        return preg_match('/^[A-Za-z0-9:._-]+$/', $name) === 1 ? $name : 'command';
    }

    private static function parse(string $commandLine): string
    {
        // Quoted tokens stay whole: the scheduler quotes a PHP binary path that can hold spaces.
        preg_match_all('/\'[^\']*\'|"[^"]*"|\S+/', $commandLine, $matches);
        $tokens = array_values(array_filter($matches[0], static fn (string $token): bool => ! str_contains($token, '=')));
        $tokens = array_map(static fn (string $token): string => trim($token, '\'"'), $tokens);

        $artisan = array_search('artisan', array_map(basename(...), array_slice($tokens, 0, 2)), true);
        $isPhpArtisan = $artisan === 0 || ($artisan === 1 && str_starts_with(basename($tokens[0]), 'php'));

        if ($isPhpArtisan && isset($tokens[$artisan + 1])) {
            return $tokens[$artisan + 1];
        }

        return isset($tokens[0]) ? basename($tokens[0]) : 'command';
    }
}
