<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;

/**
 * The environment whose schedule the map shows. The schedule is code that runs once per process and
 * asks for the environment, so a second artisan process loads it. In that process the app boots as
 * usual, with the settings of this machine, and gets the other environment name just before Laravel
 * loads the schedule: it never reads the dotenv file of the other environment.
 */
final readonly class ScheduleEnvironment
{
    /** Set in the second process only. */
    public const string VARIABLE = 'MERCALLI_SCHEDULE_ENVIRONMENT';

    /**
     * @param  array<string, mixed>  $config  config key → value in that environment
     */
    private function __construct(public string $name, private array $config) {}

    public static function fromConfig(Repository $config): ?self
    {
        $name = $config->get('mercalli.schedule.environment');
        $overrides = $config->get('mercalli.schedule.config', []);

        if ($name !== null && (! is_string($name) || $name === '')) {
            throw new InvalidConfig('mercalli.schedule.environment must be the name of an environment, or null.');
        }

        if (! is_array($overrides) || ! array_all($overrides, static fn (mixed $value, int|string $key): bool => is_string($key))) {
            throw new InvalidConfig('mercalli.schedule.config must be an array of config key => value.');
        }

        /** @var array<string, mixed> $overrides */
        return $name === null ? null : new self($name, $overrides);
    }

    public function apply(Application $app): void
    {
        $app->instance('env', $this->name);
        $app->make(Repository::class)->set(['app.env' => $this->name, ...$this->config]);
    }
}
