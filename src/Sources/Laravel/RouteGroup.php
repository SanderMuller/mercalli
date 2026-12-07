<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use SanderMuller\Mercalli\Model\Id;

final readonly class RouteGroup
{
    public const string PARENT = Id::ROOT . '.app.http';

    /**
     * @param  list<string>  $controllers  controller classes of the routes, sorted
     */
    public function __construct(
        public ?string $host,
        public string $segment,
        public array $controllers,
    ) {}

    public function id(): string
    {
        $name = $this->segment === '' ? 'root' : $this->segment;

        return Id::child(self::PARENT, $this->host === null ? $name : "{$this->host}_{$name}");
    }

    public function title(): string
    {
        return ($this->host ?? '') . '/' . $this->segment;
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
