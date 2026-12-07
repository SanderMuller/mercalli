<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\Source;

/**
 * The filesystem disks of the app that store files outside the app itself: every disk with a
 * driver other than `local`, and a `local` disk whose root is outside the project and outside
 * /tmp (a mounted volume such as EFS). Disk names, drivers and mount paths only: bucket names
 * and hosts usually come from the local .env, so they would describe this machine.
 */
final readonly class DisksSource implements Source
{
    private const string ID = Id::ROOT . '.app.disks';

    public function __construct(
        private Repository $config,
        private Application $app,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'disks';
    }

    #[Override]
    public function isPresent(): bool
    {
        return $this->disks() !== [];
    }

    #[Override]
    public function absentReason(): string
    {
        return 'the app has no disks outside the project';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $origin = Origin::source('disks');
        $builder->element(new Element(self::ID, 'component', 'Filesystem disks', 'Disks that store files outside the app.', tags: ['incident-storage']), $origin);

        foreach ($this->disks() as $name => $disk) {
            $builder->element(new Element(Id::child(self::ID, $name), 'storage', $name, technology: $disk['technology'], tags: ['incident-storage'], metadata: $disk['metadata']), $origin);
        }
    }

    /**
     * @return array<string, array{technology: string, metadata: array<string, string>}> sorted by disk name
     */
    private function disks(): array
    {
        $configured = $this->config->get('filesystems.disks', []);
        $disks = [];

        foreach (is_array($configured) ? $configured : [] as $name => $disk) {
            $driver = is_array($disk) ? ($disk['driver'] ?? null) : null;

            if (! is_string($name) || ! is_string($driver)) {
                continue;
            }

            if ($driver !== 'local') {
                $disks[$name] = ['technology' => $driver === 's3' ? 'S3' : $driver, 'metadata' => ['driver' => $driver]];

                continue;
            }

            $root = $disk['root'] ?? null;

            if (is_string($root) && $this->isMounted($root)) {
                $disks[$name] = ['technology' => 'Mounted filesystem', 'metadata' => ['driver' => $driver, 'root' => $root]];
            }
        }

        ksort($disks);

        return $disks;
    }

    private function isMounted(string $root): bool
    {
        if (! str_starts_with($root, '/')) {
            return false;
        }

        foreach ([$this->app->basePath(), sys_get_temp_dir(), '/tmp'] as $local) {
            $local = rtrim($local, '/');

            if ($root === $local || str_starts_with($root, "{$local}/")) {
                return false;
            }
        }

        return true;
    }
}
