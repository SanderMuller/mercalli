<?php declare(strict_types=1);

namespace SanderMuller\Mercalli;

use Illuminate\Contracts\Foundation\Application;
use Override;
use SanderMuller\Mercalli\Commands\BuildCommand;
use SanderMuller\Mercalli\Commands\CheckCommand;
use SanderMuller\Mercalli\Commands\GenerateCommand;
use SanderMuller\Mercalli\Commands\McpCommand;
use SanderMuller\Mercalli\Commands\ValidateCommand;
use SanderMuller\Mercalli\Sources\Brain\BrainGraph;
use SanderMuller\Mercalli\Sources\Brain\BrainSource;
use SanderMuller\Mercalli\Sources\Brain\LaravelBrainGraph;
use SanderMuller\Mercalli\Sources\Cloud\CloudSource;
use SanderMuller\Mercalli\Sources\Integrations\IntegrationsSource;
use SanderMuller\Mercalli\Sources\Laravel\DisksSource;
use SanderMuller\Mercalli\Sources\Laravel\RoutesSource;
use SanderMuller\Mercalli\Sources\Laravel\ScheduleSource;
use SanderMuller\Mercalli\Sources\SourceRegistry;
use SanderMuller\Mercalli\Sources\Vapor\VaporSource;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class MercalliServiceProvider extends PackageServiceProvider
{
    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name('mercalli')
            ->hasConfigFile()
            ->hasCommands([
                GenerateCommand::class,
                CheckCommand::class,
                ValidateCommand::class,
                BuildCommand::class,
                McpCommand::class,
            ]);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->bind(BrainGraph::class, LaravelBrainGraph::class);
        $this->app->singleton(SourceRegistry::class, static function (Application $app): SourceRegistry {
            $registry = new SourceRegistry($app);
            $registry->register('vapor', VaporSource::class);
            $registry->register('routes', RoutesSource::class);
            $registry->register('schedule', ScheduleSource::class);
            $registry->register('disks', DisksSource::class);
            $registry->register('integrations', IntegrationsSource::class);
            $registry->register('brain', BrainSource::class);
            $registry->register('cloud', CloudSource::class);

            return $registry;
        });
    }
}
