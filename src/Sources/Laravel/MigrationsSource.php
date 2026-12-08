<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Presets\FixSteps;
use SanderMuller\Mercalli\Sources\Source;

/**
 * The database migrations: the code that a deploy runs against the live database. The hosting
 * presets link the part that runs them and the database they change. No count and no file names:
 * those change with every migration, and the map would drift on each one.
 */
final readonly class MigrationsSource implements Source
{
    public const string ID = Id::ROOT . '.app.migrations';

    public function __construct(private Application $app) {}

    #[Override]
    public function key(): string
    {
        return 'migrations';
    }

    #[Override]
    public function isPresent(): bool
    {
        return is_dir($this->app->databasePath('migrations'));
    }

    #[Override]
    public function absentReason(): string
    {
        return 'no database/migrations directory';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $builder->element(new Element(
            self::ID,
            'component',
            'Database migrations',
            'The schema changes in database/migrations. A deploy runs them against the live database before or while the new release takes traffic. MySQL commits each schema change on its own, so a migration that fails halfway leaves part of its changes behind.',
            'Laravel migrations',
            ['incident-deploy', 'incident-migration'],
            fixes: FixSteps::migrations(),
        ), Origin::source('migrations'));
    }
}
