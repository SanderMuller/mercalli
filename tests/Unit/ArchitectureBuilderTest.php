<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\DeploymentEnvironment;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Model\RelationKind;

final class ArchitectureBuilderTest extends TestCase
{
    public function test_two_sources_with_the_same_id_stop_the_run_and_name_both(): void
    {
        $builder = $this->base()
            ->element(new Element('gen.app.ai_chat', 'queue', 'ai chat'), Origin::source('vapor'));

        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("'gen.app.ai_chat' is produced by both source vapor and source brain");

        $builder->element(new Element('gen.app.ai_chat', 'queue', 'ai_chat'), Origin::source('brain'));
    }

    public function test_two_names_of_one_source_with_the_same_id_are_both_named(): void
    {
        $builder = $this->base()
            ->element(new Element('gen.app.ai_chat', 'queue', 'ai chat'), Origin::source('vapor'));

        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("('ai chat' and 'ai_chat')");

        $builder->element(new Element('gen.app.ai_chat', 'queue', 'ai_chat'), Origin::source('vapor'));
    }

    public function test_two_environment_names_with_the_same_slug_are_rejected(): void
    {
        $builder = $this->base()
            ->platform('app', 'Platform')
            ->environment(new DeploymentEnvironment('app', 'staging.eu', ['gen.app']), Origin::source('vapor'))
            ->environment(new DeploymentEnvironment('app', 'staging_eu', ['gen.app']), Origin::source('vapor'));

        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("Environments 'staging.eu' and 'staging_eu' of app both give the ID");

        $builder->build($this->catalog());
    }

    public function test_a_source_fact_overrides_the_preset_default_and_keeps_its_tags(): void
    {
        $architecture = $this->base()
            ->element(new Element('gen.app.database', 'database', 'Database', tags: ['incident-database']), Origin::preset('vapor'))
            ->element(new Element('gen.app.database', 'database', 'production-aurora', tags: ['incident-migration']), Origin::source('vapor'))
            ->build($this->catalog());

        $database = $architecture->elements['gen.app.database'];
        $this->assertSame('production-aurora', $database->title);
        $this->assertSame(['incident-database', 'incident-migration'], $database->tags);
    }

    public function test_source_environments_replace_the_preset_environments_of_that_platform(): void
    {
        $architecture = $this->base()
            ->platform('app', 'Platform')
            ->environment(new DeploymentEnvironment('app', 'production', ['gen.app']), Origin::preset('vapor'))
            ->environment(new DeploymentEnvironment('app', 'staging', ['gen.app']), Origin::source('vapor'))
            ->build($this->catalog());

        $this->assertSame(['app.staging'], array_map(static fn (DeploymentEnvironment $environment): string => $environment->key(), $architecture->environments));
    }

    public function test_a_relation_to_an_unknown_element_is_rejected(): void
    {
        $builder = $this->base()->relation('gen.app', 'gen.vapor.sqs', 'dispatches', RelationKind::Async);

        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("Unknown element 'gen.vapor.sqs'");

        $builder->build($this->catalog());
    }

    public function test_an_element_without_its_parent_is_rejected(): void
    {
        $builder = $this->base()->element(new Element('gen.vapor.sqs', 'queue', 'SQS'), Origin::preset('vapor'));

        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("Unknown element 'gen.vapor' in the parent of gen.vapor.sqs");

        $builder->build($this->catalog());
    }

    private function base(): ArchitectureBuilder
    {
        return new ArchitectureBuilder()
            ->element(new Element('gen', 'system', 'App'), Origin::preset('mercalli'))
            ->element(new Element('gen.app', 'container', 'Laravel app'), Origin::preset('mercalli'));
    }

    private function catalog(): IncidentCatalog
    {
        return IncidentCatalog::fromConfig([], hasFailover: false);
    }
}
