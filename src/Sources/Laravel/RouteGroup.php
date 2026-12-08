<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use SanderMuller\Mercalli\Model\Id;

final readonly class RouteGroup
{
    public const string PARENT = Id::ROOT . '.app.http';

    /** Package routes sit one level lower, so a dozen packages do not widen the HTTP view. */
    public const string PACKAGES = self::PARENT . '.packages';

    /**
     * @param  string|null  $host  the first label of the route domain (see hostLabel())
     * @param  list<string>  $controllers  controller classes of the routes, sorted
     * @param  string|null  $package  the package that registers the routes; host and segment are then empty
     */
    public function __construct(
        public ?string $host,
        public string $segment,
        public array $controllers,
        public ?string $package = null,
    ) {}

    public function id(): string
    {
        if ($this->package !== null) {
            return Id::child(self::PACKAGES, $this->package);
        }

        $name = $this->segment === '' ? 'root' : $this->segment;

        return Id::child($this->host === null ? self::PARENT : self::hostId($this->host), $name);
    }

    /**
     * The first label of a route domain (`api.example.com` → `api`). The rest of the domain
     * usually comes from config, which differs per machine (`api.example.test` locally).
     */
    public static function hostLabel(string $domain): string
    {
        return explode('.', $domain)[0];
    }

    /** The element that holds the route groups of one host, so a multi-host app keeps a narrow HTTP view. */
    public static function hostId(string $label): string
    {
        return Id::child(self::PARENT, "host_{$label}");
    }

    public static function hostTitle(string $label): string
    {
        return "{$label}.*";
    }

    public function title(): string
    {
        if ($this->package !== null) {
            return $this->package;
        }

        return ($this->host === null ? '' : self::hostTitle($this->host)) . '/' . $this->segment;
    }

    /**
     * The lowercase namespace segments of the controllers (`App\Http\Controllers\Lti\X` → `app`, `http`, `controllers`, `lti`).
     *
     * @return list<string>
     */
    public function namespaceSegments(): array
    {
        $segments = [];

        foreach ($this->controllers as $controller) {
            $parts = explode('\\', strtolower($controller));
            array_pop($parts);
            $segments = [...$segments, ...$parts];
        }

        return array_values(array_unique($segments));
    }
}
