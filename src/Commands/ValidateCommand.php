<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Support\Facades\Process;
use Override;
use SanderMuller\Mercalli\LikeC4\HandWrittenGuard;
use SanderMuller\Mercalli\MercalliConfig;

final class ValidateCommand extends MercalliCommand
{
    protected $signature = 'mercalli:validate';

    protected $description = 'Validate the whole model (generated and hand-written) with the pinned LikeC4';

    public function __construct(private readonly HandWrittenGuard $guard)
    {
        parent::__construct();
    }

    #[Override]
    protected function perform(MercalliConfig $config): int
    {
        $violations = $this->guard->violations($config->path, $config->generatedPath());

        if ($violations !== []) {
            $this->components->error('Hand-written files define parts of the generated namespace:');
            $this->components->bulletList($violations);

            return self::FAILURE;
        }

        $command = $this->likeC4($config)->command(['validate', $config->path]);
        $result = Process::forever()->run($command, function (string $type, string $output): void {
            $this->output->write($output);
        });

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
