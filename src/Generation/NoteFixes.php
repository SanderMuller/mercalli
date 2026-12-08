<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/** The `fix` of an entry in notes.yml: the team's steps per incident category. */
final readonly class NoteFixes
{
    /**
     * Steps per incident category: text, or `steps` with `replace: true` to show only these steps
     * and not the general steps of the preset, for a team that does not follow one of them.
     *
     * @param  string  $entry  where the steps are, for the errors: `notes.yml entry <id>`
     * @return array{array<string, string>, list<string>}  the steps per category, and the categories they replace
     */
    public static function parse(string $entry, mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidConfig("{$entry}: fix must map an incident category to steps.");
        }

        $fixes = [];
        $replace = [];

        foreach ($value as $slug => $fix) {
            $where = "{$entry}: fix {$slug}";

            if (! is_string($slug)) {
                throw new InvalidConfig("{$entry}: fix must map an incident category to steps.");
            }

            if (is_array($fix)) {
                $unknown = array_diff(array_keys($fix), ['steps', 'replace']);

                if ($unknown !== []) {
                    throw new InvalidConfig("{$where} has unknown keys: " . implode(', ', $unknown) . '. Known: steps, replace.');
                }

                if (array_key_exists('replace', $fix) && ! is_bool($fix['replace'])) {
                    throw new InvalidConfig("{$where}: replace must be true or false.");
                }

                if (($fix['replace'] ?? false) === true) {
                    $replace[] = $slug;
                }

                $fix = $fix['steps'] ?? null;
            }

            if (! is_string($fix) || trim($fix) === '') {
                throw new InvalidConfig("{$where} needs steps: text, or a mapping with steps.");
            }

            $fixes[$slug] = trim($fix);
        }

        return [$fixes, $replace];
    }
}
