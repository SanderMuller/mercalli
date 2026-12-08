<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Override;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\MercalliConfig;

final class CheckCommand extends MercalliCommand
{
    protected $signature = 'mercalli:check';

    protected $description = 'Report drift between the committed generated model and what mercalli:generate produces now';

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
        $drift = $this->directory->drift($config->generatedPath(), $result->files);

        $this->reportAbsentSources($result);

        if ($drift->isEmpty()) {
            $this->components->info('No drift.');

            return self::SUCCESS;
        }

        $this->reportDrift($drift, removedLabel: 'obsolete');
        $this->components->warn('The generated model has drifted. Run mercalli:generate, then update the hand-written files it affects.');

        return self::FAILURE;
    }
}
