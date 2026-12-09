<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Carbon\CarbonImmutable;
use Override;
use SanderMuller\Mercalli\Generation\CheckedFacts;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\GenerationResult;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Generation\Notes;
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
        $this->reportStaleNotes($config);
        $this->reportChangedParts($result);

        if ($drift->isEmpty()) {
            $this->components->info('No drift.');

            return self::SUCCESS;
        }

        $this->reportDrift($drift, removedLabel: 'obsolete');
        $this->components->warn('The generated model has drifted. Run mercalli:generate, then update the hand-written files it affects.');

        return self::FAILURE;
    }

    /** A warning only, like old notes: the change may not touch what the notes say. */
    private function reportChangedParts(GenerationResult $result): void
    {
        $changed = CheckedFacts::fromJson($result->files[CheckedFacts::FILE] ?? null)->changed($result->architecture);

        foreach ($changed as $id => $entry) {
            $this->components->warn(Notes::FILE . " entry {$id} was checked on {$entry['checked']}, and the part changed after that: " . implode(', ', $entry['keys']) . '. Check the notes, then update the checked date.');
        }
    }

    /** A warning only: old notes may still be right, and a review must not block an unrelated change. */
    private function reportStaleNotes(MercalliConfig $config): void
    {
        if ($config->notesMaxAgeDays === null) {
            return;
        }

        $stale = Notes::fromFile(rtrim($config->path, '/') . '/' . Notes::FILE)->stale(CarbonImmutable::today(), $config->notesMaxAgeDays);

        foreach ($stale as $id => $checked) {
            $this->components->warn(Notes::FILE . " entry {$id} was last checked on {$checked}, more than {$config->notesMaxAgeDays} days ago. Check it, then update its checked date.");
        }
    }
}
