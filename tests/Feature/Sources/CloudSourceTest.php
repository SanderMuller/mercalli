<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Tests\TestCase;

final class CloudSourceTest extends TestCase
{
    private const string ENVIRONMENT = 'env-9f2a';

    protected function setUp(): void
    {
        parent::setUp();
        $root = $this->project(['bin/cloud' => "#!/bin/sh\n"]);
        chmod("{$root}/bin/cloud", 0o755);

        config()->set('mercalli.hosting', ['primary' => 'vapor', 'secondary' => 'laravel-cloud']);
        config()->set('mercalli.sources', ['cloud' => true]);
        config()->set('mercalli.cloud', ['environment' => self::ENVIRONMENT, 'binary' => "{$root}/bin/cloud"]);
    }

    public function test_environment_instances_database_and_cache_become_metadata(): void
    {
        $this->fakeCloud();

        $this->command('mercalli:generate')->assertSuccessful();
        $cloud = $this->generated('cloud.c4');

        $this->assertStringContainsString("environment 'production'", $cloud);
        $this->assertStringContainsString("php '8.4'", $cloud);
        $this->assertStringContainsString("instances 'web (flex.c-2vcpu-4gb, 2–4 replicas)'", $cloud);
        $this->assertStringContainsString("instances 'jobs (managed.small, 1 replica)'", $cloud);
        $this->assertStringContainsString("instances 'workers (flex.c-1vcpu-1gb, 1 replica)'", $cloud);
        $this->assertStringContainsString("runsOn 'web'", $cloud);
        $this->assertStringContainsString("cluster 'main-db (laravel_mysql_84)'", $cloud);
        $this->assertStringContainsString("cache 'app-cache (laravel_valkey)'", $cloud);
        $this->assertStringNotContainsString('other-app-cache', $cloud);

        foreach (['db-password-secret', 'cache-password-secret', 'app-key-secret', 'example.cloud'] as $secret) {
            $this->assertStringNotContainsString($secret, $cloud);
        }

        Process::assertRan(static fn (PendingProcess $process): bool => is_array($process->command) && in_array('--json', $process->command, true));
        Process::assertDidntRun(static fn (PendingProcess $process): bool => is_array($process->command) && in_array('--show-sensitive', $process->command, true));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function brokenPayloads(): iterable
    {
        yield 'database of the environment not in the cluster list' => ['*database-cluster:list*', '[]', '`cloud database-cluster:list` has no cluster with the database of the environment (db-schema-1)'];
        yield 'cache of the environment not in the cache list' => ['*cache:list*', '[{"id":"cache-0","name":"other","type":"laravel_valkey"}]', '`cloud cache:list` has no cache with the ID of the environment (cache-1)'];
        yield 'instance without a name' => ['*instance:list*', '[{"type":"service"}]', "`cloud instance:list` returned no 'name'"];
        yield 'instance list is a JSON object' => ['*instance:list*', '{}', '`cloud instance:list` did not return a JSON list'];
        yield 'instance list is JSON null' => ['*instance:list*', 'null', '`cloud instance:list` did not return a JSON list'];
    }

    #[DataProvider('brokenPayloads')]
    public function test_a_broken_later_answer_stops_the_run_and_keeps_the_last_output(string $command, string $output, string $message): void
    {
        $this->fakeCloud();
        $this->command('mercalli:generate')->assertSuccessful();
        $before = $this->snapshot();

        Process::swap(new Factory());
        $this->fakeCloud();
        Process::fake([$command => Process::result($output)]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_installed_but_switched_off_has_no_effect(): void
    {
        $this->fakeCloud();
        config()->set('mercalli.sources', ['cloud' => false]);

        $this->command('mercalli:generate')->assertSuccessful();

        Process::assertNothingRan();
        $this->assertStringNotContainsString("cluster '", $this->generated('cloud.c4'));
    }

    public function test_switched_on_but_not_installed_is_reported(): void
    {
        $this->fakeCloud();
        config()->set('mercalli.cloud.binary', "{$this->workspace}/missing/cloud");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('the Laravel Cloud CLI (cloud) is not installed')
            ->assertSuccessful();

        Process::assertNothingRan();
    }

    public function test_lost_authentication_stops_the_run_and_keeps_the_last_output(): void
    {
        $this->fakeCloud();
        $this->command('mercalli:generate')->assertSuccessful();
        $before = $this->snapshot();

        Process::swap(new Factory());
        Process::fake(['*' => Process::result(errorOutput: '{"error":true,"message":"Unauthenticated. Run `cloud auth`."}', exitCode: 1)]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('`cloud environment:get` failed: Unauthenticated.')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_output_that_is_not_json_stops_the_run(): void
    {
        Process::fake(['*' => Process::result('Update available!')]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('`cloud environment:get` did not return JSON')
            ->assertFailed();
    }

    public function test_a_missing_environment_id_stops_the_run(): void
    {
        $this->fakeCloud();
        config()->set('mercalli.cloud.environment', 'production');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.cloud.environment must be the ID of the Laravel Cloud environment')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_hosting_without_laravel_cloud_stops_the_run(): void
    {
        $this->fakeCloud();
        config()->set('mercalli.hosting', ['primary' => 'vapor', 'secondary' => null]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.hosting has no laravel-cloud platform')
            ->assertFailed();
    }

    /** Fixture output in the shape of laravel/cloud-cli `--json` (camelCase keys, masked secrets). */
    private function fakeCloud(): void
    {
        $json = static fn (array $data): string => (string) json_encode($data);

        Process::fake([
            '*environment:get*' => Process::result($json([
                'id' => self::ENVIRONMENT,
                'name' => 'production',
                'url' => 'https://sample.example.cloud',
                'phpMajorVersion' => '8.4',
                'environmentVariables' => [['key' => 'APP_KEY', 'value' => 'app-key-secret']],
                'databaseSchemaId' => 'db-schema-1',
                'cacheId' => 'cache-1',
            ])),
            '*instance:list*' => Process::result($json([
                ['id' => 'inst-1', 'name' => 'web', 'type' => 'app', 'size' => 'flex.c-2vcpu-4gb', 'minReplicas' => 2, 'maxReplicas' => 4, 'usesScheduler' => true],
                ['id' => 'inst-3', 'name' => 'workers', 'type' => 'service', 'size' => 'flex.c-1vcpu-1gb', 'minReplicas' => 1, 'maxReplicas' => 1, 'usesScheduler' => false],
                ['id' => 'inst-2', 'name' => 'jobs', 'type' => 'managed_queue', 'size' => 'managed.small', 'minReplicas' => 1, 'maxReplicas' => 1, 'usesScheduler' => false],
            ])),
            '*database-cluster:list*' => Process::result($json([
                ['id' => 'cluster-0', 'name' => 'other-db', 'type' => 'laravel_mysql_84', 'schemas' => [['id' => 'db-schema-9', 'name' => 'other']]],
                ['id' => 'cluster-1', 'name' => 'main-db', 'type' => 'laravel_mysql_84', 'connection' => ['password' => 'db-password-secret'], 'schemas' => [['id' => 'db-schema-1', 'name' => 'main']]],
            ])),
            '*cache:list*' => Process::result($json([
                ['id' => 'cache-0', 'name' => 'other-app-cache', 'type' => 'laravel_valkey'],
                ['id' => 'cache-1', 'name' => 'app-cache', 'type' => 'laravel_valkey', 'connection' => ['password' => 'cache-password-secret']],
            ])),
        ]);
    }
}
