<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Origin;
use SanderMuller\Mercalli\Sources\SourceRegistry;
use SanderMuller\Mercalli\Tests\Fixtures\FakeSource;
use SanderMuller\Mercalli\Tests\TestCase;

final class GenerateCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeSource::reset();
        resolve(SourceRegistry::class)->register('fake', FakeSource::class);
        config()->set('mercalli.sources', ['fake' => true]);
    }

    public function test_it_writes_one_file_per_container_and_never_touches_hand_written_files(): void
    {
        file_put_contents("{$this->workspace}/architecture/model.c4", 'hand-written');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame(['app.c4', 'gen.c4', 'incidents.c4', 'operator.c4', 'specification.c4', 'vapor.c4'], $this->generatedFiles());
        $this->assertSame('hand-written', file_get_contents("{$this->workspace}/architecture/model.c4"));
        $this->assertStringContainsString('dynamic view gen_flow_vapor_deployment {', $this->generated('vapor.c4'));
        $this->assertStringContainsString('include gen.vapor, gen.vapor.*, gen.vapor.**', $this->generated('vapor.c4'));
    }

    public function test_the_first_run_makes_the_viewer_open_the_start_view_and_later_runs_keep_the_teams_file(): void
    {
        config()->set('mercalli.name', 'Sample App');
        $path = "{$this->workspace}/architecture/likec4.config.json";

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame(['name' => 'sample-app', 'title' => 'Sample App', 'landingPage' => ['redirect' => true]], json_decode((string) file_get_contents($path), true));

        file_put_contents($path, '{"name": "ours"}');
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame('{"name": "ours"}', file_get_contents($path));
    }

    public function test_a_project_config_under_another_name_is_kept(): void
    {
        File::ensureDirectoryExists("{$this->workspace}/architecture");
        file_put_contents("{$this->workspace}/architecture/.likec4rc", '{"name": "ours"}');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->workspace}/architecture/likec4.config.json");
    }

    public function test_an_unchanged_rerun_is_byte_equal(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        $first = $this->snapshot();

        $this->command('mercalli:generate')
            ->expectsOutputToContain('is up to date')
            ->assertSuccessful();

        $this->assertSame($first, $this->snapshot());
    }

    public function test_a_present_source_that_fails_writes_nothing_and_keeps_the_last_output(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        $before = $this->snapshot();

        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        FakeSource::$contribute = static function (): never {
            throw new RuntimeException('vapor.yml line 3: mapping values are not allowed');
        };

        $this->command('mercalli:generate')
            ->expectsOutputToContain("Source 'fake' failed: vapor.yml line 3")
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_absent_source_is_reported_and_skipped(): void
    {
        FakeSource::$isPresent = false;
        FakeSource::$contribute = static function (): never {
            throw new RuntimeException('must not run');
        };

        $this->command('mercalli:generate')
            ->expectsOutputToContain('no fake.yml')
            ->assertSuccessful();
    }

    public function test_a_source_fact_overrides_the_preset_placeholder(): void
    {
        FakeSource::$contribute = static function (ArchitectureBuilder $builder): void {
            $builder->element(new Element('gen.vapor.database', 'database', 'production-aurora-8', technology: 'Aurora MySQL'), Origin::source('fake'));
        };

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("database = database 'production-aurora-8' {\n        #incident-database #incident-migration\n        style {\n          color indigo\n          icon tech:aws-aurora\n        }\n        technology 'Aurora MySQL'", $this->generated('vapor.c4'));
    }

    public function test_switching_the_primary_hosting_removes_the_old_preset_files(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        config()->set('mercalli.hosting.primary', 'laravel-cloud');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('vapor.c4')
            ->assertSuccessful();

        $this->assertSame(['app.c4', 'cloud.c4', 'gen.c4', 'incidents.c4', 'operator.c4', 'specification.c4'], $this->generatedFiles());
        $this->assertStringContainsString("description 'Primary hosting.'", $this->generated('cloud.c4'));
    }

    public function test_a_secondary_platform_adds_the_failover_flow_and_category_tag(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString('dynamic view gen_flow_cloud_failover {', $this->generated('cloud.c4'));
        $this->assertStringContainsString("gen.vapor.dns -[failover]-> gen.cloud.edge 'fails over to'", $this->generated('vapor.c4'));
        $this->assertStringContainsString('tag incident-failover', $this->generated('specification.c4'));
    }

    public function test_the_compute_runs_the_route_groups_and_scheduled_tasks_that_the_sources_find(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        config()->set('mercalli.sources', ['routes' => true, 'schedule' => true]);
        Route::setRoutes(new RouteCollection());
        Route::get('lti/launch', 'App\\Http\\Controllers\\Lti\\LaunchController@launch');
        resolve(Schedule::class)->command('reports:send')->daily();

        $this->command('mercalli:generate')->assertSuccessful();
        $models = $this->generated('vapor.c4') . $this->generated('cloud.c4');

        $this->assertStringContainsString("gen.vapor.http_lambda -[request]-> gen.app.http 'runs HTTP requests'", $models);
        $this->assertStringContainsString("gen.vapor.cli_lambda -[async]-> gen.app.scheduler 'runs scheduled tasks'", $models);
        $this->assertStringContainsString("gen.vapor.cli_lambda -[request]-> gen.app 'runs commands'", $models);
        $this->assertStringContainsString("gen.cloud.app_compute -[request]-> gen.app.http 'runs HTTP requests'", $models);
        $this->assertStringContainsString("gen.cloud.scheduler -[async]-> gen.app.scheduler 'runs scheduled tasks'", $models);
        $this->assertStringContainsString("gen.cloud.deploy_trigger -[change]-> gen.cloud.deployer 'starts the deploy'", $models);
        $this->assertStringNotContainsString("gen.vapor.http_lambda -[request]-> gen.app 'runs HTTP requests'", $models);
    }

    public function test_without_routes_the_compute_runs_the_app(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen.vapor.http_lambda -[request]-> gen.app 'runs HTTP requests'", $this->generated('vapor.c4'));
    }

    public function test_an_unknown_source_key_fails_instead_of_switching_the_source_off(): void
    {
        config()->set('mercalli.sources', ['vapour' => true]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain("Unknown key 'vapour' in mercalli.sources")
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->generatedPath());
    }

    public function test_a_blank_app_name_falls_back_when_no_name_is_set(): void
    {
        config()->set('mercalli.name');
        config()->set('app.name', '');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen = system 'Laravel'", $this->generated('gen.c4'));
    }

    public function test_invalid_hosting_config_fails_with_a_clear_message(): void
    {
        config()->set('mercalli.hosting.secondary', 'vapor');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('must be different platforms')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->generatedPath());
    }

    /**
     * @return list<string>
     */
    private function generatedFiles(): array
    {
        $files = scandir($this->generatedPath());
        $this->assertIsArray($files);

        return array_values(array_diff($files, ['.', '..']));
    }
}
