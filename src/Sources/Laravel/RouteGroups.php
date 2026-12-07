<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\ViewController;
use ReflectionClass;
use ReflectionFunction;
use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use Throwable;

/**
 * Groups the app's routes by host and first URI segment. Single routes never reach the model, so
 * a new route inside an existing group changes nothing, unless its controller namespace names an
 * integration.
 *
 * A route whose handler belongs to an installed package is grouped by package name, never by URI:
 * package URIs can differ per environment (Livewire's prefix is a hash of APP_KEY). Routes of dev
 * packages are left out, because they exist only where dev packages are installed.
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
        $packages = $this->packagePaths();

        /** @var Route $route */
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $package = $this->package($route, $packages);

            if ($package === false) {
                continue;
            }

            $host = $route->getDomain();
            $host = $package === null && is_string($host) && $host !== '' ? RouteGroup::hostLabel($host) : null;
            $segment = $package === null ? explode('/', trim($route->uri(), '/'))[0] : '';
            $key = $package === null ? ($host ?? '') . '/' . $segment : "package:{$package}";

            $controllers[$key] ??= ['host' => $host, 'segment' => $segment, 'package' => $package, 'classes' => []];
            $controller = $this->controller($route);

            if ($controller !== null) {
                $controllers[$key]['classes'][$controller] = true;
            }
        }

        $groups = [];

        foreach ($controllers as $entry) {
            $classes = array_keys($entry['classes']);
            sort($classes);
            $group = new RouteGroup($entry['host'], $entry['segment'], $classes, $entry['package']);

            if (isset($groups[$group->id()])) {
                throw new InvalidModel("Route groups '{$groups[$group->id()]->title()}' and '{$group->title()}' both give the ID {$group->id()}.");
            }

            $groups[$group->id()] = $group;
        }

        ksort($groups);

        return $groups;
    }

    /**
     * The production package that holds the route's handler, false for a dev package, null for the app.
     *
     * @param  array<string, string>  $packages
     */
    private function package(Route $route, array $packages): string|false|null
    {
        $file = $this->handlerFile($route);
        $file = is_string($file) ? realpath($file) : false;

        if ($file === false) {
            return null;
        }

        foreach ($packages as $path => $name) {
            if (str_starts_with($file, $path)) {
                return InstalledVersions::isInstalled($name, includeDevRequirements: false) ? $name : false;
            }
        }

        return null;
    }

    private function handlerFile(Route $route): string|false|null
    {
        $uses = $route->getAction('uses');

        if ($uses instanceof Closure) {
            return new ReflectionFunction($uses)->getFileName();
        }

        if (is_string($uses) && str_contains($uses, 'SerializableClosure')) {
            throw new SourceFailed('The routes are cached (route:cache). Run route:clear first: a cached closure route does not show which package registers it.');
        }

        $class = $this->controller($route);

        // Route::view() and Route::redirect() are declared by the app, with a framework controller.
        if (in_array($class, [null, ViewController::class, RedirectController::class], true) || ! $this->classExists($class)) {
            return null;
        }

        return new ReflectionClass($class)->getFileName();
    }

    /**
     * A controller whose parent class is not installed fails to load; it is then not a package class.
     *
     * @phpstan-assert-if-true class-string $class
     */
    private function classExists(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Install directories of the installed packages, the root package excluded, longest first so
     * a nested package wins over the package around it.
     *
     * @return array<string, string> directory with a trailing separator → package name
     */
    private function packagePaths(): array
    {
        $root = InstalledVersions::getRootPackage()['name'];
        $paths = [];

        foreach (InstalledVersions::getInstalledPackages() as $name) {
            $path = $name === $root ? null : InstalledVersions::getInstallPath($name);
            $path = is_string($path) ? realpath($path) : false;

            if ($path !== false) {
                $paths[$path . DIRECTORY_SEPARATOR] = $name;
            }
        }

        uksort($paths, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $paths;
    }

    /** The controller class, or the Livewire component of a Route::livewire() page. */
    private function controller(Route $route): ?string
    {
        $component = $route->getAction('livewire_component');

        if (is_string($component)) {
            return $component;
        }

        $uses = $route->getAction('uses');

        if (! is_string($uses)) {
            return null;
        }

        return ltrim(explode('@', $uses)[0], '\\');
    }
}
