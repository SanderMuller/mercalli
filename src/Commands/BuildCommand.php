<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Support\Facades\Process;
use Override;
use SanderMuller\Mercalli\MercalliConfig;

final class BuildCommand extends MercalliCommand
{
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
        $result = Process::forever()->run($command, function (string $type, string $line): void {
            $this->output->write($line);
        });

        if (! $result->successful()) {
            return self::FAILURE;
        }

        $this->components->info("Viewer written to {$this->relativePath($output)}/index.html. It opens over file:// without network access.");

        return self::SUCCESS;
    }
}
