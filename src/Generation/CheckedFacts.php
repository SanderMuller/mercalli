<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use JsonException;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Model\Architecture;

/**
 * The facts of each part on the day the team checked its notes, so mercalli:check can tell when
 * the code changed the part after that: the notes may then no longer match. Mercalli writes the
 * file into `generated/`, and keeps the facts of an entry until its `checked` date changes.
 */
final readonly class CheckedFacts
{
    public const string FILE = 'notes-checked.json';

    /** Metadata from notes.yml, or text from Mercalli itself: neither is a fact of the app. */
    private const array NOT_FACTS = ['note', 'access', Notes::CONTACT, Notes::CHANNEL, Notes::CHECKED];

    /**
     * @param  array<string, array{checked: string, facts: array<string, string>}>  $entries
     */
    private function __construct(private array $entries) {}

    /**
     * The entries of the previous file, with new facts for each entry that has a new date.
     *
     * @param  array<string, string>  $checked  element ID → the date of the last check
     */
    public static function update(?string $previous, array $checked, Architecture $architecture): self
    {
        $old = self::parse($previous);
        $entries = [];

        foreach ($checked as $id => $date) {
            $entries[$id] = ($old[$id]['checked'] ?? null) === $date
                ? $old[$id]
                : ['checked' => $date, 'facts' => self::factsOf($architecture, $id)];
        }

        ksort($entries);

        return new self($entries);
    }

    public static function fromJson(?string $json): self
    {
        return new self(self::parse($json));
    }

    public function toJson(): ?string
    {
        $entries = array_map(static fn (array $entry): array => ['checked' => $entry['checked'], 'facts' => (object) $entry['facts']], $this->entries);

        return $entries === [] ? null : json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * The entries whose part changed after the check.
     *
     * @return array<string, array{checked: string, keys: list<string>}>  element ID → the date of the check and the facts that changed
     */
    public function changed(Architecture $architecture): array
    {
        $changed = [];

        foreach ($this->entries as $id => $entry) {
            $now = self::factsOf($architecture, $id);
            $keys = array_keys(array_diff_assoc($now, $entry['facts']) + array_diff_assoc($entry['facts'], $now));

            if ($keys !== []) {
                sort($keys);
                $changed[$id] = ['checked' => $entry['checked'], 'keys' => array_map(strval(...), $keys)];
            }
        }

        return $changed;
    }

    /**
     * @return array<string, string>
     */
    private static function factsOf(Architecture $architecture, string $id): array
    {
        $element = $architecture->elements[$id];
        $facts = array_diff_key($element->metadata, array_flip(self::NOT_FACTS));

        if ($element->technology !== null) {
            $facts['technology'] = $element->technology;
        }

        ksort($facts);

        return $facts;
    }

    private static function unreadable(?JsonException $previous = null): InvalidConfig
    {
        return new InvalidConfig('generated/' . self::FILE . ' is not valid. Resolve the merge conflict in it, or delete it: the next run then takes the current facts of every checked entry.', previous: $previous);
    }

    /**
     * @param  array<mixed>  $facts
     * @return array<string, string>
     */
    private static function facts(array $facts): array
    {
        $read = [];

        foreach ($facts as $key => $value) {
            if (is_scalar($value)) {
                $read[(string) $key] = (string) $value;
            }
        }

        return $read;
    }

    /**
     * A file that cannot be read stops the run: it holds the facts of earlier checks, and starting
     * again would hide the parts that changed since then. Deleting the file is the reset.
     *
     * @return array<string, array{checked: string, facts: array<string, string>}>
     */
    private static function parse(?string $json): array
    {
        if ($json === null) {
            return [];
        }

        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw self::unreadable($jsonException);
        }

        if (! is_array($data)) {
            throw self::unreadable();
        }

        $entries = [];

        foreach ($data as $id => $entry) {
            if (is_string($id) && is_array($entry) && is_string($entry['checked'] ?? null) && is_array($entry['facts'] ?? null)) {
                $entries[$id] = ['checked' => $entry['checked'], 'facts' => self::facts($entry['facts'])];
            }
        }

        return $entries;
    }
}
