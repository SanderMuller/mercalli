<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use SanderMuller\Mercalli\Exceptions\MercalliException;
use SanderMuller\Mercalli\Generation\Drift;
use SanderMuller\Mercalli\Generation\GenerationResult;
use SanderMuller\Mercalli\LikeC4\LikeC4;
use SanderMuller\Mercalli\MercalliConfig;
use Symfony\Component\Process\ExecutableFinder;

abstract class MercalliCommand extends Command
{
    public function handle(Repository $config): int
    {
        try {
            return $this->perform(MercalliConfig::fromRepository($config));
        } catch (MercalliException $mercalliException) {
            $this->components->error($mercalliException->getMessage());

            return self::FAILURE;
        }
    }

    abstract protected function perform(MercalliConfig $config): int;

    protected function likeC4(MercalliConfig $config): LikeC4
    {
        return new LikeC4($config, $this->laravel->make(ExecutableFinder::class));
    }

    protected function relativePath(string $path): string
    {
        $base = rtrim(base_path(), '/') . '/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    protected function reportAbsentSources(GenerationResult $result): void
    {
        foreach ($result->absentSources as $key => $reason) {
            $this->components->twoColumnDetail("Source <fg=yellow>{$key}</> skipped", $reason);
        }
    }

    protected function reportDrift(Drift $drift, string $removedLabel): void
    {
        foreach (['changed' => $drift->changed, 'new' => $drift->new, $removedLabel => $drift->obsolete] as $label => $paths) {
            foreach ($paths as $path) {
                $this->components->twoColumnDetail($path, $label);
            }
        }
    }
}
