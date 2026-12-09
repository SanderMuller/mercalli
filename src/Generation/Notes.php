<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use DateTimeImmutable;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * `notes.yml` next to the model: what the team knows about a generated part and code cannot show —
 * a note, how to get access, links to documentation, and the app's own steps to fix an incident.
 * The file lives in the repository, so the notes are reviewed and shared like the model.
 *
 * The reserved key `contacts` names the people to contact per area, the owner first. A part names
 * its areas under `contact`, and its child parts take the same contacts unless they name their own.
 * The reserved key `channels` names the chat channels or other feeds that get messages about the
 * app; a part names them under `channel`, and its child parts take them the same way.
 */
final readonly class Notes
{
    public const string FILE = 'notes.yml';

    public const string CONTACTS = 'contacts';

    /** The metadata key of the people to contact for a part. */
    public const string CONTACT = 'contact';

    public const string CHANNELS = 'channels';

    /** The metadata key of the channels with messages about a part, as a Markdown list. */
    public const string CHANNEL = 'channel';

    /** The metadata key of the date that the team last checked the notes of a part. */
    public const string CHECKED = 'checked';

    /** Metadata from notes.yml that says nothing about what is broken, so triage does not match on it. */
    public const array NOT_SYMPTOMS = [self::CONTACT, self::CHANNEL, self::CHECKED];

    private const array FIELDS = ['note', 'access', 'contact', 'channel', 'checked', 'links', 'fix'];

    /**
     * @param  array<string, array{note: string, access: string, contact: list<string>|null, channel: list<string>|null, checked: string, links: array<string, string>, fix: array<string, string>, replace: list<string>}>  $entries  element ID → notes
     * @param  array<string, non-empty-list<string>>  $contacts  area → people to contact, the owner first
     */
    private function __construct(private array $entries, private array $contacts, private NoteChannels $channels) {}

    public static function fromFile(string $path): self
    {
        if (! is_file($path)) {
            return new self([], [], NoteChannels::parse([]));
        }

        try {
            $data = Yaml::parseFile($path) ?? [];
        } catch (ParseException $parseException) {
            throw new InvalidConfig(self::FILE . " is not valid YAML: {$parseException->getMessage()}", previous: $parseException);
        }

        if (! is_array($data)) {
            throw new InvalidConfig(self::FILE . ' must map element IDs to notes.');
        }

        $contacts = self::contacts($data[self::CONTACTS] ?? []);
        $channels = NoteChannels::parse($data[self::CHANNELS] ?? []);
        unset($data[self::CONTACTS], $data[self::CHANNELS]);
        $entries = [];

        foreach ($data as $id => $entry) {
            if (! is_string($id) || ! is_array($entry)) {
                throw new InvalidConfig(self::FILE . ' must map element IDs to notes.');
            }

            $entries[$id] = self::entry($id, $entry);
            $unknown = array_diff($entries[$id]['contact'] ?? [], array_keys($contacts));

            if ($unknown !== []) {
                throw new InvalidConfig(self::FILE . " entry {$id}: contact names unknown areas: " . implode(', ', $unknown) . '. Add them under ' . self::CONTACTS . ', or use one of: ' . ($contacts === [] ? 'none yet' : implode(', ', array_keys($contacts))) . '.');
            }

            $unknown = array_diff($entries[$id][self::CHANNEL] ?? [], $channels->names());

            if ($unknown !== []) {
                throw new InvalidConfig(self::FILE . " entry {$id}: channel names unknown channels: " . implode(', ', $unknown) . '. Add them under ' . self::CHANNELS . ', or use one of: ' . ($channels->names() === [] ? 'none yet' : implode(', ', $channels->names())) . '.');
            }
        }

        return new self($entries, $contacts, $channels);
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

            $nothing = array_diff($entry['replace'], array_keys($element->fixes));

            if ($nothing !== []) {
                throw new InvalidConfig(self::FILE . " entry {$id}: the part has no general steps to replace under " . implode(', ', $nothing) . '. Remove replace: true, or put the steps on the part that has them.');
            }

            $elements[$id] = $element
                ->withTags(array_map(static fn (string $slug): string => $architecture->incidents->categories[$slug]->tag(), array_map(strval(...), array_keys($entry['fix']))))
                ->withMetadata(array_filter(['note' => $entry['note'], 'access' => $entry['access'], self::CHECKED => $entry['checked']], static fn (string $value): bool => $value !== ''))
                ->withNotes($entry['fix'], $entry['links'], $entry['replace']);
        }

        $architecture = $elements === [] ? $architecture : $architecture->withElements($elements);

        $architecture = $architecture->withElements($this->inherited($architecture, self::CONTACT, $this->contactText(...), addParents: false));

        return $architecture->withElements($this->inherited($architecture, self::CHANNEL, $this->channels->text(...), addParents: true));
    }

    /**
     * Every part under a part that names contacts or channels, itself included, gets them. Contacts
     * come from the nearest part that names them; channels add up from the part to the root. An
     * empty list on a part stops that: the part and its child parts get none from above it.
     *
     * @param  self::CONTACT|self::CHANNEL  $key
     * @param  callable(list<string>): string  $text
     * @return array<string, Element>
     */
    private function inherited(Architecture $architecture, string $key, callable $text, bool $addParents): array
    {
        $names = array_filter(array_map(static fn (array $entry): ?array => $entry[$key], $this->entries), static fn (?array $names): bool => $names !== null);

        if ($names === []) {
            return [];
        }

        $elements = [];

        foreach ($architecture->elements as $id => $element) {
            $found = $this->namesFrom($id, $names, $addParents);

            if ($found !== []) {
                $elements[$id] = $element->withMetadata([$key => $text($found)]);
            }
        }

        return $elements;
    }

    /**
     * @param  array<string, list<string>>  $names  element ID → the names that the entry gives
     * @return list<string>
     */
    private function namesFrom(string $id, array $names, bool $addParents): array
    {
        $found = [];

        for ($owner = $id; $owner !== null; $owner = Id::parent($owner)) {
            if (! isset($names[$owner])) {
                continue;
            }

            $found = [...$found, ...$names[$owner]];

            if ($names[$owner] === [] || ! $addParents) {
                break;
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @param  list<string>  $areas
     */
    private function contactText(array $areas): string
    {
        return implode(' ', array_map(function (string $area): string {
            $owner = $this->contacts[$area][0];
            $fallbacks = array_slice($this->contacts[$area], 1);

            return "{$area}: {$owner}." . ($fallbacks === [] ? '' : ' If not reachable: ' . implode(', then ', $fallbacks) . '.');
        }, $areas));
    }

    /**
     * @return array<string, non-empty-list<string>>
     */
    private static function contacts(mixed $value): array
    {
        $error = self::FILE . ': ' . self::CONTACTS . ' must map an area to the people to contact, the owner first.';

        if (! is_array($value)) {
            throw new InvalidConfig($error);
        }

        $contacts = [];

        foreach ($value as $area => $people) {
            $area = is_string($area) ? trim($area) : $area;
            $people = is_array($people) ? $people : [$people];
            $names = array_values(array_filter(
                array_map(static fn (mixed $person): string => is_string($person) ? trim($person) : '', $people),
                static fn (string $name): bool => $name !== '',
            ));

            if (! is_string($area) || $area === '') {
                throw new InvalidConfig($error);
            }

            if (! array_is_list($people) || $names === [] || count($names) !== count($people)) {
                throw new InvalidConfig(self::FILE . ": the area '{$area}' under " . self::CONTACTS . ' must name one person or a list of people, the owner first.');
            }

            $contacts[$area] = $names;
        }

        return $contacts;
    }

    /**
     * @param  array<mixed>  $entry
     * @return array{note: string, access: string, contact: list<string>|null, channel: list<string>|null, checked: string, links: array<string, string>, fix: array<string, string>, replace: list<string>}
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

        [$fixes, $replace] = NoteFixes::parse(self::FILE . " entry {$id}", $entry['fix'] ?? []);

        return [
            'note' => self::text($id, $entry, 'note'),
            'access' => self::text($id, $entry, 'access'),
            self::CONTACT => self::names($id, $entry, self::CONTACT, 'an area under ' . self::CONTACTS),
            self::CHANNEL => self::names($id, $entry, self::CHANNEL, 'a channel under ' . self::CHANNELS),
            'checked' => self::checked($id, $entry),
            'links' => $links,
            'fix' => $fixes,
            'replace' => $replace,
        ];
    }

    /**
     * @return array<string, string>  element ID → the date of the last check, for the entries that have one
     */
    public function checkedDates(): array
    {
        return array_filter(array_map(static fn (array $entry): string => $entry['checked'], $this->entries), static fn (string $checked): bool => $checked !== '');
    }

    /**
     * The entries that the team checked more than `$maxAgeDays` days before `$today`.
     *
     * @return array<string, string>  element ID → the date of the last check
     */
    public function stale(DateTimeImmutable $today, int $maxAgeDays): array
    {
        $limit = $today->modify("-{$maxAgeDays} days")->format('Y-m-d');

        return array_filter($this->checkedDates(), static fn (string $checked): bool => $checked < $limit);
    }

    /**
     * The date the team last checked the entry, as YYYY-MM-DD. YAML reads an unquoted date as a
     * timestamp at midnight UTC; a number or a date with a time is not a date, so it stops the run.
     *
     * @param  array<mixed>  $entry
     */
    private static function checked(string $id, array $entry): string
    {
        $value = $entry['checked'] ?? null;

        if ($value === null) {
            return '';
        }

        $date = is_int($value) && $value % 86400 === 0 ? gmdate('Y-m-d', $value) : $value;

        $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidConfig(self::FILE . " entry {$id}: checked must be a date, for example 2026-12-08.");
        }

        return $date;
    }

    /**
     * @param  array<mixed>  $entry
     * @return list<string>|null  null when the entry does not have the key, an empty list when it clears the inherited names
     */
    private static function names(string $id, array $entry, string $key, string $what): ?array
    {
        if (! array_key_exists($key, $entry)) {
            return null;
        }

        $value = $entry[$key] ?? [];
        $areas = is_array($value) ? $value : [$value];
        $names = array_values(array_filter(
            array_map(static fn (mixed $area): string => is_string($area) ? trim($area) : '', $areas),
            static fn (string $area): bool => $area !== '',
        ));

        if (! array_is_list($areas) || count($names) !== count($areas)) {
            throw new InvalidConfig(self::FILE . " entry {$id}: {$key} must name {$what}, or a list of them.");
        }

        return array_values(array_unique($names));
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
