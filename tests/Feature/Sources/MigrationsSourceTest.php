<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Support\Facades\File;
use SanderMuller\Mercalli\Tests\TestCase;

final class MigrationsSourceTest extends TestCase
{
    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['migrations' => true]);
        $this->databasePath = sys_get_temp_dir() . '/mercalli-migrations-' . getmypid();
        File::ensureDirectoryExists("{$this->databasePath}/migrations");
        app()->useDatabasePath($this->databasePath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->databasePath);
        parent::tearDown();
    }

    public function test_the_migrations_link_the_deploy_that_runs_them_to_the_database_they_change(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("migrations = component 'Database migrations' {", $this->generated('app.c4'));
        $this->assertStringContainsString("fix_migration '''", $this->generated('app.c4'));
        $this->assertStringContainsString("gen.vapor.cli_lambda -[change]-> gen.app.migrations 'runs when a deploy hook runs migrate'", $this->generated('vapor.c4'));
        $this->assertStringContainsString("gen.app.migrations -[change]-> gen.vapor.database 'changes the schema'", $this->generated('app.c4'));
    }

    public function test_on_laravel_cloud_the_deployer_runs_them(): void
    {
        config()->set('mercalli.hosting.primary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen.cloud.deployer -[change]-> gen.app.migrations 'runs when a deploy command runs migrate'", $this->generated('cloud.c4'));
    }

    public function test_the_vapor_deploy_hooks_show_whether_a_deploy_runs_them(): void
    {
        config()->set('mercalli.sources', ['migrations' => true, 'vapor' => true]);
        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    deploy: ['php artisan migrate --force']\n"]);
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen.vapor.cli_lambda -[change]-> gen.app.migrations 'runs in the migrate deploy hook'", $this->generated('vapor.c4'));

        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    deploy: ['php artisan config:cache']\n"]);
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('-> gen.app.migrations', $this->generated('vapor.c4'));
        $this->assertStringContainsString("gen.app.migrations -[change]-> gen.vapor.database 'changes the schema'", $this->generated('app.c4'));
    }

    public function test_an_app_without_migrations_gets_no_element(): void
    {
        File::deleteDirectory("{$this->databasePath}/migrations");

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('migrations', $this->generated('app.c4'));
    }

    public function test_people_with_database_access_can_change_each_database_by_hand(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $operator = $this->generated('operator.c4');

        $this->assertStringContainsString("operator = actor 'People with database access' {", $operator);
        $this->assertStringContainsString("summary 'Engineers who connect to a database directly: a SQL client, a tunnel or a console.'", $operator);
        $this->assertStringContainsString("gen.operator -[change]-> gen.vapor.database 'runs manual queries and data fixes'", $operator);
        $this->assertStringContainsString("gen.operator -[change]-> gen.cloud.database 'runs manual queries and data fixes'", $operator);
        $this->assertStringContainsString('SHOW FULL PROCESSLIST', $operator);
    }
}
