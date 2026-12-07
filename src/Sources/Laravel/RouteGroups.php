<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use SanderMuller\Mercalli\Exceptions\InvalidModel;

/**
 * Groups the app's routes by host and first URI segment. Single routes never reach the model, so
 * a new route inside an existing group changes nothing, unless its controller namespace names an
 * integration.
 */
final readonly class RouteGroups
{
    public function __construct(private Router $router) {}

    /**
     * @return array<string, RouteGroup> keyed and sorted by element ID
     */
    public function all(): array
    {
        $controllers = [];

        /** @var Route $route */
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $host = $route->getDomain();
            $host = is_string($host) && $host !== '' ? $host : null;
            $segment = explode('/', trim($route->uri(), '/'))[0];
            $key = ($host ?? '') . '/' . $segment;

            $controllers[$key] ??= ['host' => $host, 'segment' => $segment, 'classes' => []];
            $controller = $this->controller($route);

            if ($controller !== null) {
                $controllers[$key]['classes'][$controller] = true;
            }
        }

        $groups = [];

        foreach ($controllers as $entry) {
            $classes = array_keys($entry['classes']);
            sort($classes);
            $group = new RouteGroup($entry['host'], $entry['segment'], $classes);

            if (isset($groups[$group->id()])) {
                throw new InvalidModel("Route groups '{$groups[$group->id()]->title()}' and '{$group->title()}' both give the ID {$group->id()}.");
            }

            $groups[$group->id()] = $group;
        }

        ksort($groups);

        return $groups;
    }

    private function controller(Route $route): ?string
    {
        $uses = $route->getAction('uses');

        if (! is_string($uses)) {
            return null;
        }

        return explode('@', $uses)[0];
    }
}
