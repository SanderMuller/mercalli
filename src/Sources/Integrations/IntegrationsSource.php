<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Integrations;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use JsonException;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Model\RelationKind;
use SanderMuller\Mercalli\Sources\AppNamespace;
use SanderMuller\Mercalli\Sources\Laravel\EventListeners;
use SanderMuller\Mercalli\Sources\Laravel\RouteGroups;
use SanderMuller\Mercalli\Sources\Source;
use SplFileInfo;

/**
 * Integrations from installed packages (composer.lock), `services` config keys, and route groups,
 * listener namespaces and app directories named after a known integration. Writes names only:
 * no versions, no config values.
 */
final readonly class IntegrationsSource implements Source
{
    private const array PACKAGES = [
        '24slides/laravel-saml2' => 'SAML',
        'aacotroneo/laravel-saml2' => 'SAML',
        'algolia/algoliasearch-client-php' => 'Algolia',
        'bugsnag/bugsnag-laravel' => 'Bugsnag',
        'codegreencreative/laravel-samlidp' => 'SAML',
        'intercom/intercom-php' => 'Intercom',
        'laravel/cashier' => 'Stripe',
        'laravel/cashier-paddle' => 'Paddle',
        'laravel/nightwatch' => 'Nightwatch',
        'league/flysystem-azure-blob-storage' => 'Azure Blob Storage',
        'meilisearch/meilisearch-php' => 'Meilisearch',
        'microsoft/azure-storage-blob' => 'Azure Blob Storage',
        'mollie/laravel-mollie' => 'Mollie',
        'mollie/mollie-api-php' => 'Mollie',
        'onelogin/php-saml' => 'SAML',
        'openai-php/laravel' => 'OpenAI',
        'packbackbooks/lti-1p3-tool' => 'LTI',
        'pusher/pusher-php-server' => 'Pusher',
        'resend/resend-laravel' => 'Resend',
        'sentry/sentry-laravel' => 'Sentry',
        'stripe/stripe-php' => 'Stripe',
        'symfony/mailgun-mailer' => 'Mailgun',
        'symfony/postmark-mailer' => 'Postmark',
        'twilio/sdk' => 'Twilio',
    ];

    /** `Lab` cases of the Laravel AI SDK whose integration title is not the case name. */
    private const array AI_SDK_PROVIDERS = [
        'Azure' => 'Azure OpenAI',
        'Bedrock' => 'AWS Bedrock',
        'LaravelCloud' => 'Laravel Cloud AI',
        'OpenAICompatible' => 'OpenAI-compatible endpoint',
        'OpenResponses' => 'Open Responses endpoint',
    ];

    /** `services` keys of the Laravel skeleton. They count only when a package of the same integration is installed. */
    private const array SKELETON_SERVICES = ['mailgun', 'postmark', 'resend', 'ses', 'slack'];

    public function __construct(
        private Application $app,
        private Repository $config,
        private RouteGroups $routeGroups,
        private EventListeners $eventListeners,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'integrations';
    }

    #[Override]
    public function isPresent(): bool
    {
        return is_file($this->lockPath());
    }

    #[Override]
    public function absentReason(): string
    {
        return 'no composer.lock in the project root';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $configuredCategories = $this->configuredCategories();
        $integrations = $this->detect();

        if ($integrations === []) {
            return;
        }

        $titles = IntegrationSet::CATEGORIES;

        foreach ($configuredCategories as $category => [$title, $members]) {
            $titles[$category] = $title;

            foreach ($members as $member) {
                ($integrations[Integration::keyOf($member)] ?? null)?->moveTo($category);
            }
        }

        $origin = Origin::source('integrations');
        $builder->element(new Element(Integration::PARENT, 'container', 'Integrations', 'External systems the app uses or that call the app.'), $origin);

        foreach ($integrations as $integration) {
            $category = $integration->category();

            if (! $builder->has(Integration::categoryId($category))) {
                $builder->element(new Element(Integration::categoryId($category), 'container', $titles[$category]), $origin);
            }

            $builder
                ->element(new Element($integration->id(), 'system', $integration->title, tags: $integration->tags(), metadata: $integration->metadata()), $origin)
                ->relation(Id::ROOT . '.app', $integration->id(), 'uses', RelationKind::Request);

            foreach ($integration->routeGroups() as $routeGroup) {
                $builder->relation($integration->id(), $routeGroup, 'calls', RelationKind::Request);
            }
        }
    }

    /**
     * @return array<string, Integration> keyed and sorted by key
     */
    private function detect(): array
    {
        $integrations = new IntegrationSet();
        $packages = [...self::PACKAGES, ...$this->configuredPackages()];

        foreach ($this->installedPackages() as $package) {
            if (isset($packages[$package])) {
                $integrations->add($packages[$package])->addPackage($package);
            }
        }

        foreach ($this->serviceKeys() as $key) {
            $integration = $integrations->existing($key)
                ?? (in_array($key, self::SKELETON_SERVICES, true) ? null : $integrations->add(IntegrationSet::title($key)));
            $integration?->addConfigKey("services.{$key}");
        }

        foreach ($this->aiSdkProviders() as $case) {
            $integrations->add(self::AI_SDK_PROVIDERS[$case] ?? IntegrationSet::title($case))->addAiSdkProvider("Lab::{$case}");
        }

        $this->matchRouteGroups($integrations, $packages);
        $this->matchListeners($integrations);

        foreach ($this->appDirectories() as $namespace => $name) {
            $integrations->named($name)?->addNamespace($namespace);
        }

        return $integrations->all();
    }

    /**
     * @param  array<string, string>  $packages  package → integration title
     */
    private function matchRouteGroups(IntegrationSet $integrations, array $packages): void
    {
        if ($this->config->get('mercalli.sources.routes') !== true) {
            return;
        }

        foreach ($this->routeGroups->all() as $group) {
            if ($group->package !== null && isset($packages[$group->package])) {
                $integrations->existing($packages[$group->package])?->addRouteGroup($group->id());
            }

            foreach (array_unique([strtolower($group->segment), ...$group->namespaceSegments()]) as $name) {
                $integrations->named($name)?->addRouteGroup($group->id());
            }
        }
    }

    private function matchListeners(IntegrationSet $integrations): void
    {
        if ($this->config->get('mercalli.sources.events') !== true) {
            return;
        }

        foreach ($this->eventListeners->all() as $event => $classes) {
            $names = array_unique(array_merge(...array_map($this->namespaceSegments(...), $classes)));

            foreach ($names as $name) {
                $integrations->named($name)?->addListenerEvent($event);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function installedPackages(): array
    {
        try {
            $lock = json_decode((string) file_get_contents($this->lockPath()), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new SourceFailed("composer.lock is not valid JSON: {$jsonException->getMessage()}", previous: $jsonException);
        }

        if (! is_array($lock) || ! is_array($lock['packages'] ?? null)) {
            throw new SourceFailed('composer.lock has no packages list.');
        }

        $packages = $lock['packages'];

        $names = [];

        foreach ($packages as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $names[] = $package['name'];
            }
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    private function configuredPackages(): array
    {
        $configured = $this->config->get('mercalli.integrations', []);

        if (! is_array($configured)) {
            throw new InvalidConfig('mercalli.integrations must map package => integration name.');
        }

        foreach ($configured as $package => $title) {
            if (! is_string($package) || ! is_string($title) || $title === '') {
                throw new InvalidConfig('mercalli.integrations must map package => integration name.');
            }
        }

        return $configured;
    }

    /**
     * mercalli.integration_categories: category title → the integrations (title or key) in it.
     *
     * @return array<string, array{string, list<string>}> category key → [title, members]
     */
    private function configuredCategories(): array
    {
        $configured = $this->config->get('mercalli.integration_categories', []);
        $error = 'mercalli.integration_categories must map a category title to a list of integration names.';

        if (! is_array($configured)) {
            throw new InvalidConfig($error);
        }

        $categories = [];
        $placed = [];

        foreach ($configured as $title => $members) {
            if (! is_string($title) || Integration::keyOf($title) === '' || ! is_array($members) || ! array_is_list($members)) {
                throw new InvalidConfig($error);
            }

            foreach ($members as $member) {
                if (! is_string($member) || Integration::keyOf($member) === '') {
                    throw new InvalidConfig($error);
                }

                $key = Integration::keyOf($member);

                if (isset($placed[$key])) {
                    throw new InvalidConfig("mercalli.integration_categories puts '{$member}' in both '{$placed[$key]}' and '{$title}'.");
                }

                $placed[$key] = $title;
            }

            /** @var list<string> $members */
            $categories[Integration::keyOf($title)] = [$title, $members];
        }

        return $categories;
    }

    /**
     * @return list<string>
     */
    private function serviceKeys(): array
    {
        $services = $this->config->get('services', []);
        $keys = is_array($services) ? array_map(strval(...), array_keys($services)) : [];
        sort($keys);

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function namespaceSegments(string $class): array
    {
        $parts = explode('\\', strtolower($class));
        array_pop($parts);

        return $parts;
    }

    /**
     * The `Lab` cases that the app code names: the providers that agents declare or that code
     * passes when it prompts. A provider that only config/ai.php lists is not in use.
     *
     * @return list<string> sorted
     */
    private function aiSdkProviders(): array
    {
        $cases = [];

        foreach ($this->appFiles() as $file) {
            $code = (string) file_get_contents($file->getPathname());

            if (str_contains($code, 'Laravel\\Ai\\Enums\\Lab') && preg_match_all('/\bLab::([A-Za-z]+)\b/', $code, $matches) > 0) {
                $cases = [...$cases, ...$matches[1]];
            }
        }

        $cases = array_values(array_unique($cases));
        sort($cases);

        return $cases;
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function appFiles(): iterable
    {
        $root = app_path();

        if (! is_dir($root)) {
            return [];
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file;
            }
        }
    }

    /**
     * Directories under the app path, as namespace → lowercase directory name.
     *
     * @return array<string, string>
     */
    private function appDirectories(): array
    {
        $root = app_path();

        if (! is_dir($root)) {
            return [];
        }

        $namespace = rtrim(AppNamespace::of($this->app), '\\');
        $directories = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

        /** @var SplFileInfo $directory */
        foreach ($iterator as $directory) {
            if ($directory->isDir()) {
                $relative = substr($directory->getPathname(), strlen($root) + 1);
                $directories[$namespace . '\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative)] = strtolower($directory->getFilename());
            }
        }

        ksort($directories);

        return $directories;
    }

    private function lockPath(): string
    {
        return $this->app->basePath('composer.lock');
    }
}
