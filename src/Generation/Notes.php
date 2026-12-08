<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Model\Architecture;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * `notes.yml` next to the model: what the team knows about a generated part and code cannot show —
 * a note, how to get access, links to documentation, and the app's own steps to fix an incident.
 * The file lives in the repository, so the notes are reviewed and shared like the model.
 */
final readonly class Notes
{
    public const string FILE = 'notes.yml';

    private const array FIELDS = ['note', 'access', 'links', 'fix'];

    /**
     * @param  array<string, array{note: string, access: string, links: array<string, string>, fix: array<string, string>}>  $entries  element ID → notes
     */
    private function __construct(private array $entries) {}

    public static function fromFile(string $path): self
    {
        if (! is_file($path)) {
            return new self([]);
        }

        try {
            $data = Yaml::parseFile($path) ?? [];
        } catch (ParseException $parseException) {
            throw new InvalidConfig(self::FILE . " is not valid YAML: {$parseException->getMessage()}", previous: $parseException);
        }

        if (! is_array($data)) {
            throw new InvalidConfig(self::FILE . ' must map element IDs to notes.');
        }

        $entries = [];

        foreach ($data as $id => $entry) {
            if (! is_string($id) || ! is_array($entry)) {
                throw new InvalidConfig(self::FILE . ' must map element IDs to notes.');
            }

            $entries[$id] = self::entry($id, $entry);
        }

        return new self($entries);
    }

    public function applyTo(Architecture $architecture): Architecture
    {
        $elements = [];
        $slugs = array_keys($architecture->incidents->categories);

        foreach ($this->entries as $id => $entry) {
            $element = $architecture->elements[$id] ?? throw new InvalidConfig(self::FILE . " has notes for '{$id}', which is not in the generated model. Use the ID of a generated element, or remove the entry.");
            $unknown = array_diff(array_keys($entry['fix']), $slugs);

            if ($unknown !== []) {
                throw new InvalidConfig(self::FILE . " has fix steps for {$id} under unknown incident categories: " . implode(', ', $unknown) . '. Known: ' . implode(', ', $slugs) . '.');
            }

            $elements[$id] = $element
                ->withTags(array_map(static fn (string $slug): string => $architecture->incidents->categories[$slug]->tag(), array_map(strval(...), array_keys($entry['fix']))))
                ->withMetadata(array_filter(['note' => $entry['note'], 'access' => $entry['access']], static fn (string $value): bool => $value !== ''))
                ->withNotes($entry['fix'], $entry['links']);
        }

        return $elements === [] ? $architecture : $architecture->withElements($elements);
    }

    /**
     * @param  array<mixed>  $entry
     * @return array{note: string, access: string, links: array<string, string>, fix: array<string, string>}
     */
    private static function entry(string $id, array $entry): array
    {
        $unknown = array_diff(array_keys($entry), self::FIELDS);

        if ($unknown !== []) {
            throw new InvalidConfig(self::FILE . " entry {$id} has unknown keys: " . implode(', ', $unknown) . '. Known: ' . implode(', ', self::FIELDS) . '.');
        }

        $links = self::map($id, $entry, 'links');

        foreach ($links as $title => $url) {
            if (preg_match('#^https?://\S+$#', $url) !== 1) {
                throw new InvalidConfig(self::FILE . " entry {$id}: link '{$title}' must be an http or https URL.");
            }
        }

        return [
            'note' => self::text($id, $entry, 'note'),
            'access' => self::text($id, $entry, 'access'),
            'links' => $links,
            'fix' => self::map($id, $entry, 'fix'),
        ];
    }

    /**
     * @param  array<mixed>  $entry
     */
    private static function text(string $id, array $entry, string $field): string
    {
        $value = $entry[$field] ?? '';

        if (! is_string($value)) {
            throw new InvalidConfig(self::FILE . " entry {$id}: {$field} must be text.");
        }

        return trim($value);
    }

    /**
     * @param  array<mixed>  $entry
     * @return array<string, string>
     */
    private static function map(string $id, array $entry, string $field): array
    {
        $value = $entry[$field] ?? [];
        $error = self::FILE . " entry {$id}: {$field} must map a name to text.";

        if (! is_array($value)) {
            throw new InvalidConfig($error);
        }

        $map = [];

        foreach ($value as $key => $text) {
            if (! is_string($key) || ! is_string($text) || trim($text) === '') {
                throw new InvalidConfig($error);
            }

            $map[$key] = trim($text);
        }

        return $map;
    }
}
