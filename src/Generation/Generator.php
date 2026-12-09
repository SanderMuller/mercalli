<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use SanderMuller\Mercalli\Emission\C4Emitter;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Exceptions\MercalliException;
use SanderMuller\Mercalli\Exceptions\SourceFailed;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;
use SanderMuller\Mercalli\Incidents\IncidentElements;
use SanderMuller\Mercalli\Incidents\PartAccess;
use SanderMuller\Mercalli\MercalliConfig;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\FlowStep;
use SanderMuller\Mercalli\Model\Id;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Model\RelationKind;
use SanderMuller\Mercalli\Presets\FixSteps;
use SanderMuller\Mercalli\Presets\HostingRole;
use SanderMuller\Mercalli\Presets\Preset;
use SanderMuller\Mercalli\Sources\Laravel\MigrationsSource;
use SanderMuller\Mercalli\Sources\SourceRegistry;
use Throwable;

/** Builds the whole generated model in memory. Nothing here writes a file. */
final readonly class Generator
{
    public const string OPERATOR = Id::ROOT . '.operator';

    public function __construct(
        private SourceRegistry $sources,
        private C4Emitter $emitter,
    ) {}

    public function generate(MercalliConfig $config): GenerationResult
    {
        [$architecture, $absent, $notes] = $this->build($config);
        $files = $this->emitter->emit($architecture);
        $previous = $config->generatedPath() . '/' . CheckedFacts::FILE;
        $checked = CheckedFacts::update(is_file($previous) ? (string) file_get_contents($previous) : null, $notes->checkedDates(), $architecture)->toJson();

        if ($checked !== null) {
            $files[CheckedFacts::FILE] = $checked;
            ksort($files);
        }

        return new GenerationResult($files, $absent, $architecture);
    }

    /** The model as `generate` writes it, without the hand-written files. */
    public function architecture(MercalliConfig $config): Architecture
    {
        return $this->build($config)[0];
    }

    /**
     * @return array{Architecture, array<string, string>, Notes} the model, the absent sources and the notes
     */
    private function build(MercalliConfig $config): array
    {
        $builder = new ArchitectureBuilder();
        $builder
            ->element(new Element(Id::ROOT, 'system', $config->name), Origin::preset('mercalli'))
            ->element(new Element(Id::ROOT . '.app', 'container', 'Laravel app', 'The code of the app: entry points, jobs, commands and integrations.', 'Laravel'), Origin::preset('mercalli'));

        $config->primary?->contribute($builder, HostingRole::Primary);
        $config->secondary?->contribute($builder, HostingRole::Secondary);

        if ($config->primary !== null && $config->secondary !== null) {
            $this->addFailover($builder, $config->primary, $config->secondary);
        }

        $absent = $this->runSources($config, $builder);
        $config->primary?->linkEntryPoints($builder);
        $config->secondary?->linkEntryPoints($builder);

        $this->linkDatabases($builder, array_values(array_filter([$config->primary, $config->secondary])));

        foreach ($builder->idsTagged(Element::SHARED_STORAGE_TAG) as $storage) {
            foreach (array_filter([$config->primary, $config->secondary]) as $preset) {
                $builder
                    ->relation($preset->computeId(), $storage, 'reads/writes files', RelationKind::Data)
                    ->relation($preset->workerId(), $storage, 'reads/writes files', RelationKind::Data);
            }
        }

        // Notes come before the incident catalog: fix steps for a category put the part in that category.
        $notes = Notes::fromFile(rtrim($config->path, '/') . '/' . Notes::FILE);
        $architecture = $notes->applyTo($builder->build(IncidentCatalog::fromConfig($config->incidents, $config->secondary !== null)->withDevPage($config->devPage)));

        return [PartAccess::addTo(IncidentElements::addTo($architecture), $config->primary, $config->queueDashboard), $absent, $notes];
    }

    /**
     * @return array<string, string>
     */
    private function runSources(MercalliConfig $config, ArchitectureBuilder $builder): array
    {
        $absent = [];
        $this->assertKnownSources($config);

        foreach ($this->sources->enabled($config->isSourceEnabled(...)) as $source) {
            try {
                if (! $source->isPresent()) {
                    $absent[$source->key()] = $source->absentReason();

                    continue;
                }

                $source->contribute($builder);
            } catch (MercalliException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                throw new SourceFailed("Source '{$source->key()}' failed: {$exception->getMessage()}", previous: $exception);
            }
        }

        ksort($absent);

        return $absent;
    }

    /** `events` is no source: it lets the integrations source match listeners. */
    private function assertKnownSources(MercalliConfig $config): void
    {
        $known = [...$this->sources->keys(), 'events'];
        $unknown = array_diff(array_keys($config->sources), $known);

        if ($unknown !== []) {
            throw new InvalidConfig("Unknown key '" . implode("', '", $unknown) . "' in mercalli.sources. Known: " . implode(', ', $known) . '.');
        }
    }

    /**
     * The two ways into a database besides the app: the migrations that a deploy runs, and the
     * people who run queries by hand. Both change the database without a request in the logs.
     *
     * @param  list<Preset>  $presets
     */
    private function linkDatabases(ArchitectureBuilder $builder, array $presets): void
    {
        if ($presets === []) {
            return;
        }

        $builder->element(new Element(
            self::OPERATOR,
            'actor',
            'People with database access',
            'Engineers who connect to a database directly: a SQL client, a tunnel or a console. A manual query, data fix or migration changes the data or the schema outside a deploy, with no review and often no record.',
            tags: ['incident-database', 'incident-migration'],
            fixes: FixSteps::manualDatabaseAccess(),
        ), Origin::preset('mercalli'));

        foreach ($presets as $preset) {
            $builder->relation(self::OPERATOR, $preset->databaseId(), 'runs manual queries and data fixes', RelationKind::Change);

            if (! $builder->has(MigrationsSource::ID)) {
                continue;
            }

            $builder->relation(MigrationsSource::ID, $preset->databaseId(), 'changes the schema', RelationKind::Change);
            $label = $preset->migrationRunLabel($builder);

            if ($label !== null) {
                $builder->relation($preset->migrationRunnerId(), MigrationsSource::ID, $label, RelationKind::Change);
            }
        }
    }

    private function addFailover(ArchitectureBuilder $builder, Preset $primary, Preset $secondary): void
    {
        $origin = Origin::preset('mercalli');
        $switch = $primary->dnsId() ?? $primary->entryId();

        if ($primary->dnsId() !== null) {
            $builder->tag($primary->dnsId(), 'incident-failover');
        }

        $builder
            ->tag($primary->entryId(), 'incident-failover')
            ->tag($secondary->entryId(), 'incident-failover')
            ->relation($switch, $secondary->entryId(), 'fails over to', RelationKind::Failover)
            ->flow(new Flow('failover', $secondary->container(), 'Failover to the secondary hosting', [
                new FlowStep($switch, $secondary->entryId(), 'switch traffic', 'Risk: DNS TTL delays the switch; sessions and cache are not shared between the platforms.'),
                new FlowStep($secondary->entryId(), $secondary->computeId(), 'serve requests', 'Risk: the secondary must run the same release as the primary.'),
                new FlowStep($secondary->computeId(), $secondary->databaseId(), 'read/write', 'Risk: the secondary database must hold current data. Describe the data path in a hand-written flow.'),
            ]), $origin);
    }
}
