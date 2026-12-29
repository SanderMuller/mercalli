<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\SourceRegistry;
use SanderMuller\Mercalli\Tests\Fixtures\FakeSource;
use SanderMuller\Mercalli\Tests\TestCase;

final class IncidentCatalogOutputTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeSource::reset();
        resolve(SourceRegistry::class)->register('fake', FakeSource::class);
        config()->set('mercalli.sources', ['fake' => true]);
    }

    public function test_each_category_is_an_element_with_symptoms_checks_flows_and_views(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("migration = incidentCategory 'Migration' {", $incidents);
        $this->assertStringContainsString("summary 'Deploy fails or hangs in the migrate hook, lock wait timeout exceeded during deploy, metadata lock on a table…'", $incidents);
        $this->assertStringContainsString("description 'Symptoms: Deploy fails or hangs in the migrate hook, lock wait timeout exceeded during deploy", $incidents);
        $this->assertStringContainsString("incidentTag 'incident-migration'", $incidents);
        $this->assertStringContainsString("relatedFlows 'gen_flow_vapor_deployment'", $incidents);
        $this->assertStringContainsString("highlightViews 'gen_incident_migration, gen_incident_migration_operator, gen_incident_migration_vapor'", $incidents);
        $this->assertStringContainsString('exclude gen.incidents', $this->generated('gen.c4'));
    }

    public function test_highlight_views_color_the_tagged_elements_and_their_parents(): void
    {
        FakeSource::$contribute = static function (ArchitectureBuilder $builder): void {
            $builder
                ->element(new Element('gen.app.scheduler', 'component', 'Scheduled tasks'), Origin::source('fake'))
                ->element(new Element('gen.app.scheduler.reports', 'component', 'reports:send', tags: ['incident-scheduler']), Origin::source('fake'));
        };

        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("view gen_incident_scheduler {\n    title 'Incidents / Scheduler / All areas'\n    description '''\n      Red: the parts that can cause a Scheduler incident.", $incidents);
        $this->assertStringContainsString("      Back to [[view:gen_incidents]]\n    '''\n    include gen, gen.*, * -> gen.*, gen.* -> *, gen <-> *\n    exclude gen.incidents\n    include gen.app with { navigateTo gen_incident_scheduler_app }\n    include gen.vapor with { navigateTo gen_incident_scheduler_vapor }\n    style gen.app, gen.vapor {", $incidents);
        $this->assertStringContainsString("view gen_incident_scheduler_app {\n    title 'Incidents / Scheduler / Laravel app'", $incidents);
        $this->assertMatchesRegularExpression('/view gen_incident_scheduler_app \\{.*?\\n    include gen\\.app\\.scheduler(, [\\w.]+)*\\n    style gen\\.app\\.scheduler \\{/s', $incidents);
        $this->assertStringContainsString('style element.tag = #incident-scheduler {', $incidents);
    }

    public function test_a_tagged_area_without_tagged_children_is_itself_the_red_part_and_shows_what_is_inside(): void
    {
        FakeSource::$contribute = static function (ArchitectureBuilder $builder): void {
            $builder
                ->element(new Element('gen.reports', 'system', 'Reports', tags: ['incident-scheduler']), Origin::source('fake'))
                ->element(new Element('gen.reports.mailer', 'component', 'Mailer'), Origin::source('fake'));
        };

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertMatchesRegularExpression('/view gen_incident_scheduler_reports \\{.*?\n    include gen\\.reports, gen\\.reports\\.\\*\n    style gen\\.reports \\{/s', $this->generated('incidents.c4'));
    }

    public function test_a_category_that_spans_two_areas_gets_a_view_per_area_plus_l0(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("highlightViews 'gen_incident_failover, gen_incident_failover_cloud, gen_incident_failover_vapor'", $incidents);
        $this->assertStringContainsString("style gen.vapor.api_gateway, gen.vapor.dns {\n      color red", $incidents);
        $this->assertStringContainsString("style gen.cloud.edge {\n      color red", $incidents);
    }

    public function test_a_category_without_tagged_elements_gets_only_the_l0_view(): void
    {
        config()->set('mercalli.incidents', ['sso' => ['title' => 'Authentication / SSO', 'symptoms' => 'SAML login fails.', 'related_flows' => ['gen_flow_sso']]]);

        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("highlightViews 'gen_incident_sso'", $incidents);
        $this->assertStringContainsString("relatedFlows 'gen_flow_sso'", $incidents);
        $this->assertStringNotContainsString('view gen_incident_sso_', $incidents);
    }

    public function test_renaming_or_removing_a_category_rewrites_its_element_and_views_without_node(): void
    {
        config()->set('mercalli.incidents', ['sso' => ['title' => 'SSO', 'symptoms' => 'SAML login fails.']]);
        $this->command('mercalli:generate')->assertSuccessful();

        config()->set('mercalli.incidents', ['login' => ['title' => 'Login', 'symptoms' => 'SAML login fails.'], 'cache' => false]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('incidents.c4')
            ->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("login = incidentCategory 'Login'", $incidents);
        $this->assertStringNotContainsString('gen_incident_sso', $incidents);
        $this->assertStringNotContainsString('sso = incidentCategory', $incidents);
        $this->assertStringNotContainsString('gen_incident_cache', $incidents);
        $this->assertStringNotContainsString('cache = incidentCategory', $incidents);
    }

    public function test_an_empty_catalog_writes_no_incident_file(): void
    {
        config()->set('mercalli.incidents', array_fill_keys(['ai', 'database', 'migration', 'deploy', 'compute', 'queue', 'scheduler', 'cache', 'storage', 'timeout'], false));

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->generatedPath()}/incidents.c4");
        $this->assertStringNotContainsString('exclude', $this->generated('gen.c4'));
    }

    public function test_a_category_relates_to_its_parts_and_only_the_picker_shows_the_categories(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString("gen.incidents.database -[cause]-> gen.vapor.database 'can be caused by'", $incidents);
        $this->assertMatchesRegularExpression('/view gen_incidents of gen\\.incidents \\{\\n    title [^\\n]+\\n    description [^\\n]+\\n    include gen\\.incidents\\.ai with/', $incidents);
        $this->assertStringContainsString("view gen_vapor of gen.vapor {\n    title 'Areas / AWS via Vapor'\n    include *\n    exclude gen.incidents, gen.incidents.*", $this->generated('vapor.c4'));
        $this->assertStringContainsString('exclude gen.incidents -> *', $this->generated('gen.c4'));
    }

    public function test_a_source_cannot_take_the_incident_container_id(): void
    {
        FakeSource::$contribute = static function (ArchitectureBuilder $builder): void {
            $builder->element(new Element('gen.incidents', 'container', 'Mine'), Origin::source('fake'));
        };

        $this->command('mercalli:generate')
            ->expectsOutputToContain("'gen.incidents' is reserved for the incident catalog.")
            ->assertFailed();
    }
}
