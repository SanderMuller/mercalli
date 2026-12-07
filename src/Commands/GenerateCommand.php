<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Override;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\MercalliConfig;

final class GenerateCommand extends MercalliCommand
{
    protected $signature = 'mercalli:generate';

    protected $description = 'Write the generated part of the architecture model from the presets and sources';

    public function __construct(
        private readonly Generator $generator,
        private readonly GeneratedDirectory $directory,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function perform(MercalliConfig $config): int
    {
        $result = $this->generator->generate($config);
        $drift = $this->directory->replace($config->generatedPath(), $result->files);
        $target = $this->relativePath($config->generatedPath());

        $this->reportAbsentSources($result);

        if ($drift->isEmpty()) {
            $this->components->info("{$target} is up to date (" . count($result->files) . ' files).');

            return self::SUCCESS;
        }

        $this->reportDrift($drift, removedLabel: 'removed');
        $this->components->info("Wrote {$target}. Run mercalli:validate to check the hand-written files against it.");

        return self::SUCCESS;
    }
}
