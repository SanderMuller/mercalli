<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Override;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\MercalliConfig;

final class GenerateCommand extends MercalliCommand
{
    protected $signature = 'mercalli:generate';

    protected $description = 'Write the generated part of the architecture model from the presets and sources';

    private const string PROJECT_CONFIG = 'likec4.config.json';

    /** Every file name that LikeC4 reads as the project config: a team may already have one of the others. */
    private const array PROJECT_CONFIGS = ['.likec4rc', '.likec4.config.json', 'likec4.config.json', 'likec4.config.js', 'likec4.config.mjs', 'likec4.config.cjs', 'likec4.config.ts', 'likec4.config.mts', 'likec4.config.cts'];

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
        $this->writeProjectConfig($config);

        if ($drift->isEmpty()) {
            $this->components->info("{$target} is up to date (" . count($result->files) . ' files).');

            return self::SUCCESS;
        }

        $this->reportDrift($drift, removedLabel: 'removed');
        $this->components->info("Wrote {$target}. Run mercalli:validate to check the hand-written files against it.");

        return self::SUCCESS;
    }

    /**
     * The viewer opens the Start here view instead of a grid of every view. Written once, next to
     * the model: the team owns the file after that, so Mercalli never changes it.
     */
    private function writeProjectConfig(MercalliConfig $config): void
    {
        $directory = rtrim($config->path, '/');
        $path = "{$directory}/" . self::PROJECT_CONFIG;

        if (array_any(self::PROJECT_CONFIGS, static fn (string $file): bool => is_file("{$directory}/{$file}"))) {
            return;
        }

        $slug = Str::slug($config->name);
        $project = ['name' => $slug === '' ? 'architecture' : $slug, 'title' => $config->name, 'landingPage' => ['redirect' => true]];
        File::ensureDirectoryExists($config->path);
        File::put($path, json_encode($project, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
        $this->components->info('Wrote ' . $this->relativePath($path) . ': the viewer opens the Start here view.');
    }
}
