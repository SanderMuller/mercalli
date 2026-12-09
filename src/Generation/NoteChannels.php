<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/** The `channels` of notes.yml: the chat channels or other feeds that get messages about the app. */
final readonly class NoteChannels
{
    /**
     * @param  array<string, array{url: string, gets: string}>  $channels  name → where it is and what it gets
     */
    private function __construct(private array $channels) {}

    public static function parse(mixed $value): self
    {
        if (! is_array($value)) {
            throw new InvalidConfig(Notes::FILE . ': ' . Notes::CHANNELS . ' must map a channel name to its url and what it gets.');
        }

        $channels = [];

        foreach ($value as $name => $channel) {
            $name = is_string($name) ? trim($name) : '';
            $url = is_array($channel) && is_string($channel['url'] ?? null) ? trim($channel['url']) : '';
            $gets = is_array($channel) && is_string($channel['gets'] ?? null) ? trim($channel['gets']) : '';

            if ($name === '' || ! is_array($channel) || array_diff(array_keys($channel), ['url', 'gets']) !== []) {
                throw new InvalidConfig(Notes::FILE . ': ' . Notes::CHANNELS . ' must map a channel name to its url and what it gets.');
            }

            if (preg_match('#^https?://\S+$#D', $url) !== 1 || $gets === '') {
                throw new InvalidConfig(Notes::FILE . ": the channel '{$name}' under " . Notes::CHANNELS . ' needs an http or https url, and gets: what messages it gets.');
            }

            $channels[$name] = ['url' => $url, 'gets' => str_ends_with($gets, '.') ? $gets : "{$gets}."];
        }

        return new self($channels);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->channels);
    }

    /**
     * The channels as a Markdown list with their link and what they get.
     *
     * @param  list<string>  $names
     */
    public function text(array $names): string
    {
        return implode("\n", array_map(fn (string $name): string => "- [{$name}]({$this->channels[$name]['url']}): {$this->channels[$name]['gets']}", $names));
    }
}
