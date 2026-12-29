<?php declare(strict_types=1);

namespace SanderMuller\Mercalli;

use Illuminate\Contracts\Config\Repository;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Incidents\DevPage;
use SanderMuller\Mercalli\Presets\LaravelCloudPreset;
use SanderMuller\Mercalli\Presets\Preset;
use SanderMuller\Mercalli\Presets\QueueDashboard;
use SanderMuller\Mercalli\Presets\VaporPreset;
use SanderMuller\Mercalli\Viewer\StartPage;

final readonly class MercalliConfig
{
    private const array PRESETS = [
        'vapor' => VaporPreset::class,
        'laravel-cloud' => LaravelCloudPreset::class,
    ];

    /**
     * @param  array<string, bool>  $sources
     * @param  array<mixed>  $incidents
     */
    public function __construct(
        public string $path,
        public string $name,
        public ?Preset $primary,
        public ?Preset $secondary,
        public array $sources,
        public array $incidents,
        public string $likec4Version,
        public ?string $likec4Binary,
        public string $buildPath,
        public ?string $viewerUrl = null,
        public ?int $notesMaxAgeDays = 180,
        public ?DevPage $devPage = null,
        public ?QueueDashboard $queueDashboard = null,
        public bool $hasAnimations = true,
    ) {}

    public static function fromRepository(Repository $config): self
    {
        $queueDashboard = QueueDashboard::fromConfig($config);
        $commands = self::bool($config, 'mercalli.vapor.commands', true);
        $primary = self::preset($config->get('mercalli.hosting.primary'), 'primary', $queueDashboard, $commands);
        $secondary = self::preset($config->get('mercalli.hosting.secondary'), 'secondary', $queueDashboard, $commands);

        if ($queueDashboard?->isHorizon() === true && $primary instanceof VaporPreset && ! $secondary instanceof LaravelCloudPreset) {
            throw new InvalidConfig("mercalli.queue_dashboard is 'horizon', but Horizon sees only Redis queues and Vapor runs SQS. Use 'queue-insights' or null.");
        }

        if ($primary === null && $secondary !== null) {
            throw new InvalidConfig('mercalli.hosting.secondary needs a primary platform.');
        }

        if ($primary !== null && $secondary !== null && $primary::class === $secondary::class) {
            throw new InvalidConfig('mercalli.hosting.primary and secondary must be different platforms.');
        }

        $binary = $config->get('mercalli.likec4.binary');

        return new self(
            self::string($config, 'mercalli.path'),
            self::name($config),
            $primary,
            $secondary,
            self::sources($config->get('mercalli.sources', [])),
            self::array($config, 'mercalli.incidents'),
            self::string($config, 'mercalli.likec4.version'),
            is_string($binary) && $binary !== '' ? $binary : null,
            self::string($config, 'mercalli.build_path'),
            self::viewerUrl($config->get('mercalli.viewer_url')),
            self::maxAge($config->get('mercalli.notes_max_age_days', 180)),
            DevPage::fromConfig($config->get('mercalli.dev_page')),
            $queueDashboard,
            self::bool($config, 'mercalli.animations', true),
        );
    }

    /** Null turns the warning off. A number from env() is a string, so a whole-number string counts. */
    private static function maxAge(mixed $days): ?int
    {
        if ($days === null) {
            return null;
        }

        $days = filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($days === false) {
            throw new InvalidConfig('mercalli.notes_max_age_days must be a whole number of days, 1 or more, or null to turn the warning off.');
        }

        return $days;
    }

    private static function viewerUrl(mixed $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (! is_string($url) || preg_match('#^https?://[^\s/]+(/\S*)?$#', $url) !== 1) {
            throw new InvalidConfig('mercalli.viewer_url must be an http or https URL, or null.');
        }

        return rtrim($url, '/');
    }

    /**
     * The address that view links start with: the configured viewer, else the local build of
     * mercalli:build when it exists, so a link opens without setup. Empty when neither exists.
     */
    public function mapUrl(): string
    {
        if ($this->viewerUrl !== null) {
            return $this->viewerUrl;
        }

        $map = realpath(rtrim($this->buildPath, '/') . '/' . StartPage::MAP);

        return $map === false ? '' : 'file://' . implode('/', array_map(rawurlencode(...), explode('/', $map))) . '#';
    }

    public function generatedPath(): string
    {
        return rtrim($this->path, '/') . '/generated';
    }

    public function isSourceEnabled(string $key): bool
    {
        return $this->sources[$key] ?? false;
    }

    private static function bool(Repository $config, string $key, bool $default): bool
    {
        $value = $config->get($key, $default);

        if (! is_bool($value)) {
            throw new InvalidConfig("{$key} must be true or false.");
        }

        return $value;
    }

    private static function preset(mixed $key, string $role, ?QueueDashboard $queueDashboard, bool $vaporCommands): ?Preset
    {
        if ($key === null) {
            return null;
        }

        if (! is_string($key) || ! isset(self::PRESETS[$key])) {
            $known = implode("', '", array_keys(self::PRESETS));

            throw new InvalidConfig("mercalli.hosting.{$role} must be '{$known}' or null.");
        }

        return $key === 'vapor' ? new VaporPreset($queueDashboard, $vaporCommands) : new (self::PRESETS[$key])($queueDashboard);
    }

    /**
     * @return array<string, bool>
     */
    private static function sources(mixed $sources): array
    {
        if (! is_array($sources)) {
            throw new InvalidConfig('mercalli.sources must be an array of source => bool.');
        }

        $enabled = [];

        foreach ($sources as $key => $isEnabled) {
            if (! is_string($key) || ! is_bool($isEnabled)) {
                throw new InvalidConfig('mercalli.sources must be an array of source => bool.');
            }

            $enabled[$key] = $isEnabled;
        }

        return $enabled;
    }

    private static function name(Repository $config): string
    {
        $name = $config->get('mercalli.name') ?? $config->get('app.name');

        return is_string($name) && $name !== '' ? $name : 'Laravel';
    }

    private static function string(Repository $config, string $key, ?string $default = null): string
    {
        $value = $config->get($key) ?? $default;

        if (! is_string($value) || $value === '') {
            throw new InvalidConfig("{$key} must be a non-empty string.");
        }

        return $value;
    }

    /**
     * @return array<mixed>
     */
    private static function array(Repository $config, string $key): array
    {
        $value = $config->get($key, []);

        if (! is_array($value)) {
            throw new InvalidConfig("{$key} must be an array.");
        }

        return $value;
    }
}
