<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Brain;

use Illuminate\Contracts\Foundation\Application;
use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\AppNamespace;
use SanderMuller\Mercalli\Sources\Integrations\IntegrationSet;
use SanderMuller\Mercalli\Sources\Source;

/**
 * Optional facts from laravel-brain: job, listener and observer families, admin panels, outbound
 * HTTP by config key, and AI agents by provider. Never URLs or hosts. Jobs, listeners and observers
 * are namespace families, so a new class in an existing family changes nothing.
 */
final readonly class BrainSource implements Source
{
    /** Brain node type → [element name, title, description, tags]. */
    private const array FAMILIES = [
        'job' => ['jobs', 'Queued jobs', 'Job classes by namespace.', ['incident-queue']],
        'listener' => ['listeners', 'Event listeners', 'Listener classes by namespace.', []],
        'observer' => ['observers', 'Model observers', 'Observer classes by namespace.', []],
    ];

    private const string APP = Id::ROOT . '.app';

    public function __construct(
        private Application $app,
        private BrainGraph $graph,
    ) {}

    #[Override]
    public function key(): string
    {
        return 'brain';
    }

    #[Override]
    public function isPresent(): bool
    {
        return $this->graph->isAvailable();
    }

    #[Override]
    public function absentReason(): string
    {
        return 'laramint/laravel-brain is not installed';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        $nodes = $this->graph->nodes($this->app->basePath());

        foreach (self::FAMILIES as $type => [$name, $title, $description, $tags]) {
            $this->group($builder, $name, $title, $description, $tags, $this->families($nodes, $type));
        }

        $this->group($builder, 'admin', 'Admin panels', 'Filament panels.', [], $this->values($nodes, 'filament_panel', 'panelId'));
        $this->group($builder, 'outbound', 'Outbound HTTP', 'HTTP calls by the config key of their URL.', ['incident-timeout'], $this->outboundConfigKeys($nodes));
        $this->aiAgents($builder, $nodes);
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, array<string, string>>  $children  name → metadata
     */
    private function group(ArchitectureBuilder $builder, string $name, string $title, string $description, array $tags, array $children): void
    {
        if ($children === []) {
            return;
        }

        $origin = Origin::source('brain');
        $id = Id::child(self::APP, $name);
        $builder->element(new Element($id, 'component', $title, $description, tags: $tags), $origin);
        ksort($children);

        foreach ($children as $child => $metadata) {
            $builder->element(new Element(Id::child($id, (string) $child), 'component', (string) $child, tags: $tags, metadata: $metadata), $origin);
        }
    }

    /**
     * The namespaces (below the app namespace) of the classes of one node type.
     *
     * @param  list<BrainNode>  $nodes
     * @return array<string, array<string, string>>
     */
    private function families(array $nodes, string $type): array
    {
        $prefix = rtrim(AppNamespace::of($this->app), '\\') . '\\';
        $families = [];

        foreach ($this->values($nodes, $type, 'fqcn') as $class => $metadata) {
            $namespace = substr($class, 0, (int) strrpos($class, '\\'));
            $family = str_starts_with("{$namespace}\\", $prefix) ? substr($namespace, strlen($prefix)) : $namespace;
            $families[$family === '' ? 'root' : $family] = $metadata;
        }

        return $families;
    }

    /**
     * @param  list<BrainNode>  $nodes
     * @return array<string, array<string, string>> the distinct values of one data key
     */
    private function values(array $nodes, string $type, string $key): array
    {
        $values = [];

        foreach ($nodes as $node) {
            $value = $node->type === $type ? $node->string($key) : null;

            if ($value !== null) {
                $values[$value] = [];
            }
        }

        return $values;
    }

    /**
     * Config keys of outbound HTTP URLs (`services.mollie.url`). Literal and dynamic URLs are
     * skipped: a literal URL can hold a token.
     *
     * @param  list<BrainNode>  $nodes
     * @return array<string, array<string, string>>
     */
    private function outboundConfigKeys(array $nodes): array
    {
        $keys = [];

        foreach ($nodes as $node) {
            $calls = $node->data['httpCalls'] ?? [];

            foreach (is_array($calls) ? $calls : [] as $call) {
                $key = is_array($call) ? ($call['configKey'] ?? null) : null;

                if (is_string($key) && $key !== '') {
                    $keys[$key] = [];
                }
            }
        }

        return $keys;
    }

    /**
     * @param  list<BrainNode>  $nodes
     */
    private function aiAgents(ArchitectureBuilder $builder, array $nodes): void
    {
        $providers = [];

        foreach ($nodes as $node) {
            $class = $node->type === 'ai_agent' ? $node->string('fqcn') : null;

            if ($class !== null) {
                $provider = $node->string('provider');
                $providers[$provider === null ? 'provider chosen at runtime' : IntegrationSet::title($provider) . ' (declared)'][] = class_basename($class);
            }
        }

        $this->group($builder, 'ai', 'AI agents', 'AI agents by the provider that their class declares. Code that passes a provider or model when it prompts can still choose another one at run time.', ['incident-ai'], array_map(static function (array $agents): array {
            sort($agents);

            return ['agents' => implode(', ', array_unique($agents))];
        }, $providers));
    }
}
