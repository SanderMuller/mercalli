<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Override;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\IncidentGuide;
use SanderMuller\Mercalli\MercalliConfig;
use SanderMuller\Mercalli\Viewer\Animations;
use SanderMuller\Mercalli\Viewer\MapPatch;
use SanderMuller\Mercalli\Viewer\StartPage;

final class BuildCommand extends MercalliCommand
{
    public function __construct(
        private readonly Generator $generator,
        private readonly GeneratedDirectory $directory,
    ) {
        parent::__construct();
    }

    protected $signature = 'mercalli:build {--output= : Output directory (default: mercalli.build_path)}';

    protected $description = 'Build the offline viewer: one HTML file that opens without a server';

    #[Override]
    protected function perform(MercalliConfig $config): int
    {
        $output = $this->option('output');
        $output = is_string($output) && $output !== '' ? $output : $config->buildPath;

        $command = $this->likeC4($config)->command([
            'build', '--output-single-file', '--use-hash-history', '--base', './', '-o', $output, $config->path,
        ]);
        // likec4 builds the map from the files on disk, and the guide comes from the model: both must be the same.
        $generated = $this->generator->generate($config);

        if (! $this->directory->drift($config->generatedPath(), $generated->files)->isEmpty()) {
            $this->components->error('The generated model is not current. Run mercalli:generate first, so the map and the incident guide show the same model.');

            return self::FAILURE;
        }

        $result = Process::forever()->run($command, function (string $type, string $line): void {
            $this->output->write($line);
        });

        if (! $result->successful()) {
            return self::FAILURE;
        }

        $directory = rtrim($output, '/');
        $architecture = $generated->architecture;
        File::ensureDirectoryExists($directory);

        // likec4 writes the viewer as index.html: the start page takes that name, so opening the
        // folder or its URL lets a person choose between an incident and the map.
        if (File::exists("{$directory}/" . StartPage::FILE)) {
            $views = $this->views($config);

            if ($views === null) {
                return self::FAILURE;
            }

            File::move("{$directory}/" . StartPage::FILE, "{$directory}/" . StartPage::MAP);

            if (! $config->hasAnimations) {
                $this->removeAnimations("{$directory}/" . StartPage::MAP);
            }

            // Appended, not put before </head>: the viewer scripts hold a literal </head> too.
            File::append("{$directory}/" . StartPage::MAP, new MapPatch($views, $config->hasAnimations)->html());
        }

        File::put("{$directory}/" . StartPage::FILE, new StartPage($architecture)->html());
        File::put("{$directory}/" . IncidentGuide::FILE, new IncidentGuide($architecture, $config->secondary?->container(), StartPage::MAP . '#')->html());

        $this->components->info("Written to {$this->relativePath($output)}: index.html (start here), " . StartPage::MAP . ' (the map) and ' . IncidentGuide::FILE . ' (the incident guide). They open over file:// without network access.');

        return self::SUCCESS;
    }

    private function removeAnimations(string $map): void
    {
        $still = Animations::remove(File::get($map));

        if ($still === null) {
            $this->components->warn('The map still moves when you switch views or zoom: Mercalli does not know the code of this LikeC4 version. Use the default of mercalli.likec4.version.');

            return;
        }

        File::put($map, $still);
    }

    /**
     * @return array<mixed>|null the views as LikeC4 computes them, or null when the export fails
     */
    private function views(MercalliConfig $config): ?array
    {
        $file = sys_get_temp_dir() . '/mercalli-model-' . bin2hex(random_bytes(6)) . '.json';

        try {
            $result = Process::forever()->run($this->likeC4($config)->command(['export', 'json', '--skip-layout', '-o', $file, $config->path]));
            $views = $result->successful() && File::exists($file) ? File::json($file)['views'] ?? null : null;

            if (! is_array($views)) {
                $this->components->error('LikeC4 could not export the model. ' . trim($result->errorOutput()));

                return null;
            }

            return $views;
        } finally {
            File::delete($file);
        }
    }
}
