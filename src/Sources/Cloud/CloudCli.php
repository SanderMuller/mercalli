<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Cloud;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Process\Factory;
use Illuminate\Support\Str;
use JsonException;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs read-only `cloud … --json` commands of the Laravel Cloud CLI. Never with
 * `--show-sensitive`: the CLI then prints connection secrets and environment variables.
 */
final readonly class CloudCli
{
    public function __construct(
        private Repository $config,
        private Factory $process,
    ) {}

    public function isInstalled(): bool
    {
        return $this->executable() !== null;
    }

    /**
     * @param  list<string>  $arguments
     * @return array<mixed>
     */
    public function json(string $command, array $arguments = []): array
    {
        $decoded = json_decode($this->run($command, $arguments), true);

        if (! is_array($decoded)) {
            throw new SourceFailed("`cloud {$command}` did not return a JSON object or list.");
        }

        return $decoded;
    }

    /**
     * @param  list<string>  $arguments
     * @return list<mixed>
     */
    public function jsonList(string $command, array $arguments = []): array
    {
        $output = $this->run($command, $arguments);
        $decoded = json_decode($output, true);

        // `{}` and `[]` both decode to an empty array; only the raw output tells them apart.
        if (! is_array($decoded) || ! array_is_list($decoded) || ! str_starts_with(ltrim($output), '[')) {
            throw new SourceFailed("`cloud {$command}` did not return a JSON list.");
        }

        return $decoded;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(string $command, array $arguments): string
    {
        $result = $this->process->newPendingProcess()->timeout(60)->run([(string) $this->executable(), $command, ...$arguments, '--json', '--no-interaction']);

        if ($result->failed()) {
            throw new SourceFailed("`cloud {$command}` failed: {$this->errorMessage($result->errorOutput())}");
        }

        try {
            json_decode($result->output(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new SourceFailed("`cloud {$command}` did not return JSON: {$jsonException->getMessage()}", previous: $jsonException);
        }

        return $result->output();
    }

    private function executable(): ?string
    {
        $binary = $this->config->get('mercalli.cloud.binary', 'cloud');

        if (! is_string($binary) || $binary === '') {
            return null;
        }

        if (str_contains($binary, '/')) {
            return is_executable($binary) ? $binary : null;
        }

        return new ExecutableFinder()->find($binary);
    }

    /** The CLI writes `{"error": true, "message": …}` to stderr in JSON mode. */
    private function errorMessage(string $errorOutput): string
    {
        $decoded = json_decode(trim($errorOutput), true);

        if (is_array($decoded) && is_string($decoded['message'] ?? null)) {
            return $decoded['message'];
        }

        $firstLine = strtok(trim($errorOutput), "\n");

        return $firstLine === false ? 'no error output' : Str::limit($firstLine, 200);
    }
}
