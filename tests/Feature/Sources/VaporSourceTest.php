<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Tests\TestCase;

final class VaporSourceTest extends TestCase
{
    private const string MANIFEST = <<<'YAML'
        id: 1
        name: sample
        asset-domain: assets.example.com
        environments:
          production:
            memory: 1024
            cli-timeout: 120
            timeout: 30
            runtime: docker-arm
            database: production-aurora
            cache: production-cache
            domain: [app.example.com]
            queues:
              - production_default
              - production-stats: 5
            firewall:
              rate-limit: 1000
              bot-control: [CategoryAdvertising]
            build:
              - 'composer install --no-dev'
            deploy:
              - 'php artisan migrate --force'
              - 'php artisan deployment:successful --vapor'
          staging:
            memory: 512
            cli-timeout: 120
            timeout: 30
            runtime: docker-arm
            database: staging-db
            scheduler: false
            queues: [staging_default]
        YAML;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['vapor' => true]);
    }

    public function test_a_region_links_each_function_to_its_page_and_logs_in_the_aws_console(): void
    {
        config()->set('mercalli.vapor.region', 'eu-west-1');
        $this->project(['vapor.yml' => self::MANIFEST]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("link https://eu-west-1.console.aws.amazon.com/lambda/home?region=eu-west-1#/functions/vapor-sample-production 'Function, production'", $vapor);
        $this->assertStringContainsString("link https://eu-west-1.console.aws.amazon.com/cloudwatch/home?region=eu-west-1#logsV2:log-groups/log-group/\$252Faws\$252Flambda\$252Fvapor-sample-staging-cli 'Logs, staging'", $vapor);
        $this->assertStringContainsString("#/functions/vapor-sample-staging-queue 'Function, staging'", $vapor);
        $this->assertStringContainsString("log-group/\$252Faws\$252Flambda\$252Fvapor-sample-production 'Logs, production'", $vapor);
    }

    public function test_without_a_project_name_there_are_no_console_links(): void
    {
        config()->set('mercalli.vapor.region', 'eu-west-1');
        $this->project(['vapor.yml' => "id: 1\nenvironments:\n  production:\n    memory: 1024\n"]);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('console.aws.amazon.com', $this->generated('vapor.c4'));
    }

    public function test_an_environment_with_queues_off_has_no_queue_function_links(): void
    {
        config()->set('mercalli.vapor.region', 'eu-west-1');
        $this->project(['vapor.yml' => "id: 1\nname: sample\nenvironments:\n  production:\n    queues: false\n"]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString('#/functions/vapor-sample-production-cli', $vapor);
        $this->assertStringNotContainsString('functions/vapor-sample-production-queue', $vapor);
    }

    public function test_without_a_region_there_are_no_console_links(): void
    {
        $this->project(['vapor.yml' => self::MANIFEST]);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('console.aws.amazon.com', $this->generated('vapor.c4'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function wrongRegions(): iterable
    {
        yield 'a name' => ['Ireland'];
        yield 'a URL' => ['https://eu-west-1.console.aws.amazon.com'];
        yield 'a list' => [['eu-west-1']];
        yield 'a China region' => ['cn-north-1'];
        yield 'a GovCloud region' => ['us-gov-west-1'];
    }

    #[DataProvider('wrongRegions')]
    public function test_a_wrong_region_stops_the_run(mixed $region): void
    {
        config()->set('mercalli.vapor.region', $region);
        $this->project(['vapor.yml' => self::MANIFEST]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.vapor.region must be a commercial AWS region such as eu-west-1, or null.')
            ->assertFailed();
    }

    public function test_without_vapor_yml_the_source_is_reported_and_the_preset_stays(): void
    {
        $this->project();

        $this->command('mercalli:generate')
            ->expectsOutputToContain('no vapor.yml in the project root')
            ->assertSuccessful();

        $this->assertStringContainsString("sqs = queue 'SQS'", $this->generated('vapor.c4'));
        $this->assertStringNotContainsString("names '", $this->generated('vapor.c4'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongShapes(): iterable
    {
        yield 'no environments key' => ["id: 1\n", 'vapor.yml has no environments map'];
        yield 'environments is a string' => ["environments: oops\n", 'vapor.yml has no environments map'];
        yield 'environments is a list' => ["environments:\n  - production\n", 'must be a map of name → settings'];
        yield 'domain is a URL with credentials' => ["environments:\n  production:\n    domain: 'https://user:pass@app.example.com'\n", 'vapor.yml domain of environment production must be a host name'];
        yield 'deploy hook is a map' => ["environments:\n  production:\n    deploy:\n      - { run: migrate }\n", 'vapor.yml deploy of environment production must be a list of commands'];
    }

    #[DataProvider('wrongShapes')]
    public function test_valid_yaml_of_the_wrong_shape_stops_the_run(string $manifest, string $message): void
    {
        $this->project(['vapor.yml' => $manifest]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->generatedPath());
    }

    public function test_a_yaml_error_does_not_print_the_broken_line(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    build:\n    - COMPOSER_AUTH=yaml-secret composer install\n   bad: [\n"]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('vapor.yml cannot be read: invalid YAML at line')
            ->doesntExpectOutputToContain('yaml-secret')
            ->assertFailed();
    }

    public function test_queues_switched_off_leave_sqs_and_the_queue_lambda_out_of_the_environment(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    queues: false\n"]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString('instanceOf gen.vapor.http_lambda', $vapor);
        $this->assertStringNotContainsString('instanceOf gen.vapor.sqs', $vapor);
        $this->assertStringNotContainsString('instanceOf gen.vapor.queue_lambda', $vapor);
    }

    public function test_every_environment_has_the_dynamodb_cache_table_and_only_a_declared_cache_cluster(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    cache: production-cache\n  staging:\n    memory: 512\n"]);

        $this->command('mercalli:generate')->assertSuccessful();
        $environments = explode('staging = environment', $this->generated('vapor.c4'));

        $this->assertStringContainsString('instanceOf gen.vapor.cache', $environments[0]);
        $this->assertStringContainsString('instanceOf gen.vapor.dynamodb', $environments[0]);
        $this->assertStringNotContainsString('instanceOf gen.vapor.cache', $environments[1]);
        $this->assertStringContainsString('instanceOf gen.vapor.dynamodb', $environments[1]);
    }

    public function test_the_storage_bucket_is_separate_from_the_asset_bucket(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    storage: app-uploads\n  staging:\n    memory: 512\n"]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');
        $environments = explode('staging = environment', $vapor);

        $this->assertStringContainsString("names 'production: app-uploads'", $vapor);
        $this->assertStringContainsString("gen.vapor.cloudfront -[request]-> gen.vapor.assets 'serves assets from'", $vapor);
        $this->assertStringContainsString("gen.vapor.deployer -> gen.vapor.assets 'upload the release assets'", $vapor);
        $this->assertStringContainsString('instanceOf gen.vapor.s3', $environments[0]);
        $this->assertStringContainsString('instanceOf gen.vapor.assets', $environments[0]);
        $this->assertStringNotContainsString('instanceOf gen.vapor.s3', $environments[1]);
        $this->assertStringContainsString('instanceOf gen.vapor.assets', $environments[1]);
    }

    public function test_tmp_storage_sizes_reach_their_function(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    tmp-storage: 1024\n    cli-tmp-storage: 2048\n    queue-tmp-storage: 4096\n"]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertMatchesRegularExpression("/http_lambda = component(?:style \\{[^}]*\\}|[^}])*tmpStorage '1024 MB'/s", $vapor);
        $this->assertMatchesRegularExpression("/cli_lambda = component(?:style \\{[^}]*\\}|[^}])*tmpStorage '2048 MB'/s", $vapor);
        $this->assertMatchesRegularExpression("/queue_lambda = component(?:style \\{[^}]*\\}|[^}])*tmpStorage '4096 MB'/s", $vapor);
    }

    public function test_github_workflows_that_run_vapor_deploy_start_the_deployment(): void
    {
        $this->project([
            'vapor.yml' => "environments:\n  staging:\n    memory: 512\n",
            '.github/workflows/deploy.yml' => "on:\n  push:\n    branches: [staging]\njobs:\n  deploy:\n    steps:\n      - uses: ./.github/actions/vapor-deploy\n        with:\n          vapor_token: \${{ secrets.VAPOR_API_TOKEN }}\n",
            '.github/workflows/manual.yaml' => "on:\n  workflow_dispatch:\njobs:\n  deploy:\n    steps:\n      - run: vapor deploy production --commit=abc\n",
            '.github/workflows/tests.yml' => "on: [push, pull_request]\njobs:\n  test:\n    steps:\n      - run: vendor/bin/phpunit\n",
            '.github/actions/vapor-deploy/action.yml' => "runs:\n  using: composite\n  steps:\n    - run: vapor deploy staging\n      shell: bash\n",
        ]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("github_actions = component 'GitHub Actions'", $vapor);
        $this->assertStringContainsString("workflows 'deploy.yml: push to staging · manual.yaml: manual run'", $vapor);
        $this->assertStringContainsString("gen.vapor.github_actions -[change]-> gen.vapor.deployer 'runs vapor deploy'", $vapor);
        $this->assertMatchesRegularExpression("/dynamic view gen_flow_vapor_deployment \\{\\s+title 'How it works \\/ Deployment on Vapor'\\s+gen.vapor.github_actions -> gen.vapor.deployer 'run vapor deploy'/", $vapor);
        $this->assertStringNotContainsString('tests.yml', $vapor);
        $this->assertStringNotContainsString('VAPOR_API_TOKEN', $vapor);
    }

    public function test_route_53_resolves_the_domains_and_switches_traffic_on_failover(): void
    {
        $this->project();
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("technology 'AWS Route 53'", $vapor);
        $this->assertStringContainsString("gen.vapor.dns -[request]-> gen.vapor.api_gateway 'resolves the app domains to'", $vapor);
        $this->assertStringContainsString("gen.vapor.dns -[failover]-> gen.cloud.edge 'fails over to'", $vapor);
        $this->assertDoesNotMatchRegularExpression('/gen\.vapor\.api_gateway -\[\w+\]-> gen\.cloud\.edge/', $vapor);
    }

    public function test_two_queues_with_the_same_id_stop_the_run_and_name_both(): void
    {
        $this->project(['vapor.yml' => "environments:\n  production:\n    queues: ['ai chat', ai_chat]\n"]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain("('ai chat' and 'ai_chat')")
            ->assertFailed();
    }

    public function test_a_broken_vapor_yml_stops_the_run_and_keeps_the_last_output(): void
    {
        $root = $this->project(['vapor.yml' => self::MANIFEST]);
        $this->command('mercalli:generate')->assertSuccessful();
        $before = $this->snapshot();

        file_put_contents("{$root}/vapor.yml", "environments:\n  production: [\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('vapor.yml cannot be read')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_removed_queue_drops_its_element(): void
    {
        $root = $this->project(['vapor.yml' => self::MANIFEST]);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertStringContainsString("stats = queue 'stats'", $this->generated('vapor.c4'));

        file_put_contents("{$root}/vapor.yml", str_replace("      - production-stats: 5\n", '', self::MANIFEST));

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString("stats = queue 'stats'", $this->generated('vapor.c4'));
        $this->assertStringContainsString("default = queue 'default'", $this->generated('vapor.c4'));
    }

    public function test_each_environment_is_a_deployment_environment_and_queues_carry_their_prefixed_names(): void
    {
        $this->project(['vapor.yml' => self::MANIFEST]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("production = environment 'production'", $vapor);
        $this->assertStringContainsString("staging = environment 'staging'", $vapor);
        $this->assertStringContainsString("names 'production: production_default · staging: staging_default'", $vapor);
        $this->assertStringContainsString("names 'production: production_default, production-stats · staging: staging_default'", $vapor);
        $this->assertStringContainsString("memory 'production: 1024 MB · staging: 512 MB'", $vapor);
        $this->assertStringContainsString("cliTimeout '120 s'", $vapor);
        $this->assertStringContainsString("names 'production: production-aurora · staging: staging-db'", $vapor);
        $this->assertStringContainsString("names 'production: vapor-sample-production · staging: vapor-sample-staging'", $vapor);
        $this->assertStringContainsString("names 'production: vapor-sample-production-cli · staging: vapor-sample-staging-cli'", $vapor);
        $this->assertStringContainsString("names 'production: vapor-sample-production-queue · staging: vapor-sample-staging-queue'", $vapor);
        $this->assertStringContainsString("enabledIn 'production: on · staging: off'", $vapor);
        $this->assertStringContainsString("firewall 'production: rate limit 1000, 1 bot-control rules'", $vapor);
        $this->assertStringContainsString("assetDomain 'assets.example.com'", $vapor);
    }

    public function test_a_migrate_hook_adds_the_risk_note_to_the_deploy_flow(): void
    {
        $this->project(['vapor.yml' => self::MANIFEST]);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("title 'How it works / Deployment on Vapor (production hooks)'", $vapor);
        $this->assertStringContainsString("gen.vapor.deployer -> gen.vapor.cli_lambda 'deploy hook: migrate'", $vapor);
        $this->assertStringContainsString("gen.vapor.cli_lambda -> gen.vapor.database 'migrate'", $vapor);
        $this->assertStringContainsString('the CLI timeout (120 s) can stop a migration halfway', $vapor);
        $this->assertStringContainsString("'deploy hook: deployment:successful'", $vapor);
        $this->assertStringContainsString("deployHooks 'production: migrate, deployment:successful'", $vapor);
        $this->assertStringNotContainsString('--force', $vapor);
        $this->assertStringNotContainsString('--no-dev', $vapor);
    }

    public function test_the_queue_of_a_job_family_comes_from_the_job_source(): void
    {
        $this->project([
            'vapor.yml' => self::MANIFEST,
            'app/Jobs/Stats/AggregateViews.php' => <<<'PHP'
                <?php
                namespace App\Jobs\Stats;
                use Illuminate\Contracts\Queue\ShouldQueue;
                final class AggregateViews implements ShouldQueue
                {
                    public $queue = 'stats';
                }
                PHP,
        ]);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("jobFamilies 'Jobs\\\\Stats'", $this->generated('vapor.c4'));
    }

    public function test_local_drivers_from_the_app_config_never_reach_the_model(): void
    {
        $this->project(['vapor.yml' => self::MANIFEST]);
        config()->set('cache.default', 'redis');
        config()->set('queue.default', 'beanstalkd');
        config()->set('database.default', 'sqlite');

        $this->command('mercalli:generate')->assertSuccessful();
        $output = implode("\n", $this->snapshot());

        foreach (['redis', 'beanstalkd', 'sqlite'] as $driver) {
            $this->assertStringNotContainsString($driver, $output);
        }
    }

    public function test_vapor_yml_without_a_vapor_platform_in_the_config_fails_with_a_clear_message(): void
    {
        $this->project(['vapor.yml' => self::MANIFEST]);
        config()->set('mercalli.hosting.primary', 'laravel-cloud');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.hosting has no vapor platform')
            ->assertFailed();
    }
}
