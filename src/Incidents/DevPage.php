<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/** A page of the app with the facts of the running instance, such as its release and its connections. */
final readonly class DevPage
{
    /**
     * @param  array<string, string>  $shows  incident category slug → what the page shows for it
     */
    private function __construct(public string $url, public array $shows) {}

    public static function fromConfig(mixed $config): ?self
    {
        if ($config === null) {
            return null;
        }

        if (! is_array($config)) {
            throw new InvalidConfig('mercalli.dev_page must be an array with url and shows, or null.');
        }

        $unknown = array_diff(array_keys($config), ['url', 'shows']);

        if ($unknown !== []) {
            throw new InvalidConfig('mercalli.dev_page has unknown keys: ' . implode(', ', $unknown) . '. Known: url, shows.');
        }

        $url = $config['url'] ?? null;

        if ($url === null || $url === '') {
            return null;
        }

        if (! is_string($url) || preg_match('#^(https?://[^\s/?\#]+([/?\#]\S*)?|/(?!/)\S*)$#D', $url) !== 1) {
            throw new InvalidConfig('mercalli.dev_page.url must be an http or https URL, or a path that starts with /.');
        }

        return new self($url, self::shows($config['shows'] ?? []));
    }

    /** The first sentence of where to look for a category, as plain text. */
    public function whereToLook(string $slug): ?string
    {
        return isset($this->shows[$slug]) ? "The dev page ({$this->url}): {$this->shows[$slug]}" : null;
    }

    /**
     * @return array<string, string>
     */
    private static function shows(mixed $shows): array
    {
        if (! is_array($shows) || $shows === []) {
            throw new InvalidConfig('mercalli.dev_page.shows must map one or more incident categories to what the page shows for them.');
        }

        $texts = [];

        foreach ($shows as $slug => $text) {
            if (! is_string($slug) || ! is_string($text) || trim($text) === '') {
                throw new InvalidConfig('mercalli.dev_page.shows must map one or more incident categories to what the page shows for them.');
            }

            $text = trim($text);
            $texts[$slug] = str_ends_with($text, '.') ? $text : "{$text}.";
        }

        return $texts;
    }
}
