<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\Source;

final readonly class RoutesSource implements Source
{
    public function __construct(private RouteGroups $groups) {}

    #[Override]
    public function key(): string
    {
        return 'routes';
    }

    #[Override]
    public function isPresent(): bool
    {
        return $this->groups->all() !== [];
    }

    #[Override]
    public function absentReason(): string
    {
        return 'the app has no routes';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $origin = Origin::source('routes');
        $builder->element(new Element(RouteGroup::PARENT, 'component', 'HTTP entry points', 'Route groups by first URI segment, below their host when the route has a domain, and by package for package routes.'), $origin);

        foreach ($this->groups->all() as $group) {
            if ($group->host !== null && ! $builder->has(RouteGroup::hostId($group->host))) {
                $builder->element(new Element(RouteGroup::hostId($group->host), 'component', RouteGroup::hostTitle($group->host), "Routes on the hosts whose name starts with {$group->host}."), $origin);
            }

            if ($group->package !== null && ! $builder->has(RouteGroup::PACKAGES)) {
                $builder->element(new Element(RouteGroup::PACKAGES, 'component', 'Package routes', 'Routes that installed packages register, by package.'), $origin);
            }

            $description = $group->package === null ? "Routes under {$group->title()}." : "Routes that the {$group->package} package registers.";
            $builder->element(new Element($group->id(), 'component', $group->title(), $description), $origin);
        }
    }
}
