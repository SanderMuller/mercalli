<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\LikeC4;

use SanderMuller\Mercalli\Exceptions\NodeMissing;
use SanderMuller\Mercalli\MercalliConfig;
use Symfony\Component\Process\ExecutableFinder;

final readonly class LikeC4
{
    public function __construct(
        private MercalliConfig $config,
        private ExecutableFinder $finder = new ExecutableFinder(),
    ) {}

    /**
     * @param  list<string>  $arguments
     * @return list<string>
     */
    public function command(array $arguments): array
    {
        $this->assertAvailable();

        if ($this->config->likec4Binary !== null) {
            return [$this->config->likec4Binary, ...$arguments];
        }

        return ['npx', '--yes', "likec4@{$this->config->likec4Version}", ...$arguments];
    }

    private function assertAvailable(): void
    {
        $required = $this->config->likec4Binary === null ? ['node', 'npx'] : ['node'];

        foreach ($required as $executable) {
            if ($this->finder->find($executable) === null) {
                throw new NodeMissing(
                    "'{$executable}' is not on the PATH. LikeC4 needs Node.js 22 or later: install it from https://nodejs.org. "
                    . 'mercalli:generate and mercalli:check do not need Node.',
                );
            }
        }

        if ($this->config->likec4Binary !== null && ! is_executable($this->config->likec4Binary)) {
            throw new NodeMissing("The LikeC4 binary '{$this->config->likec4Binary}' (mercalli.likec4.binary) is not executable.");
        }
    }
}
