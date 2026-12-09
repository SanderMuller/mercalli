<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use SanderMuller\Mercalli\Mcp\MercalliServer;
use SanderMuller\Mercalli\Mcp\TriageTool;
use SanderMuller\Mercalli\Tests\TestCase;

final class TriageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', []);
    }

    public function test_a_raw_error_text_finds_every_category_whose_symptom_it_holds(): void
    {
        $report = $this->triage('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded');

        $this->assertSame(['database', 'migration'], array_slice(array_column($report['matches'], 'category'), 0, 2));
        $this->assertContains('lock wait timeout exceeded', $report['matches'][0]['matched']);
        $this->assertContains('Database (AWS via Vapor)', array_column($report['matches'][0]['parts'], 'title'));
        $this->assertContains('/view/gen_incident_database/', $report['matches'][0]['views']);
        $this->assertContains('/view/gen_flow_vapor_http_request/', $report['matches'][0]['flows']);
    }

    public function test_the_name_of_a_part_finds_its_category(): void
    {
        $report = $this->triage('messages pile up in SQS');

        $this->assertSame('queue', $report['matches'][0]['category']);
    }

    public function test_an_http_status_finds_its_category(): void
    {
        $this->assertSame('compute', $this->triage('users get 502 bad gateway on the player')['matches'][0]['category']);
    }

    public function test_a_shared_number_counts_more_than_a_word(): void
    {
        $match = $this->triage('we see 503')['matches'][0];

        $this->assertSame('compute', $match['category']);
        $this->assertSame(3, $match['score']);
    }

    public function test_a_negated_word_does_not_count(): void
    {
        $categories = array_column($this->triage('jobs pile up, horizon is not deployed', 5)['matches'], 'category');

        $this->assertSame('queue', $categories[0]);
        $this->assertNotContains('deploy', $categories);
    }

    public function test_other_forms_of_a_word_match_the_symptom(): void
    {
        $this->assertSame('deploy', $this->triage('the build failed while deploying')['matches'][0]['category']);
    }

    public function test_the_matched_words_are_shown_as_typed(): void
    {
        $match = $this->triage('the spinner keeps loading')['matches'][0];

        $this->assertSame('timeout', $match['category']);
        $this->assertSame(['spinner', 'keeps', 'loading'], $match['matched']);
    }

    public function test_a_synonym_counts_as_the_word_of_the_catalog(): void
    {
        $match = $this->triage('the db is slow')['matches'][0];

        $this->assertSame('database', $match['category']);
        $this->assertContains('Database', $match['matched']);
        $this->assertSame('cache', $this->triage('redis refuses connections')['matches'][0]['category']);
    }

    public function test_a_negated_synonym_does_not_count(): void
    {
        $this->assertNotContains('cache', array_column($this->triage('not redis, the page hangs')['matches'], 'category'));
    }

    public function test_a_resource_name_points_to_its_part(): void
    {
        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    database: shop-aurora\n    queues: [production_default]\n"]);

        $match = $this->triage('errors on vapor-shop-production-cli since noon')['matches'][0];

        $this->assertContains('vapor-shop-production-cli', $match['matched']);
        $this->assertSame('gen.vapor.cli_lambda', $match['parts'][0]['id']);
        $this->assertSame('gen.vapor.database', $this->triage('shop-aurora is at 100% cpu')['matches'][0]['parts'][0]['id']);
    }

    public function test_a_resource_name_inside_a_log_group_or_url_counts(): void
    {
        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    database: shop-aurora\n"]);

        $this->assertSame('gen.vapor.cli_lambda', $this->triage('errors in /aws/lambda/vapor-shop-production-cli')['matches'][0]['parts'][0]['id']);
        $this->assertSame('gen.vapor.database', $this->triage('see https://console.aws.amazon.com/rds/shop-aurora/monitoring')['matches'][0]['parts'][0]['id']);
    }

    public function test_a_resource_name_inside_a_longer_name_does_not_count(): void
    {
        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    database: shop-aurora\n"]);

        foreach ($this->triage('shop-aurora-replica is down')['matches'] as $match) {
            $this->assertNotContains('shop-aurora', $match['matched']);
        }
    }

    public function test_plural_words_match_the_singular_symptom(): void
    {
        $this->assertSame('database', $this->triage('we see deadlocks')['matches'][0]['category']);
    }

    public function test_text_that_matches_nothing_lists_the_categories(): void
    {
        $this->command('mercalli:triage', ['symptom' => ['the', 'logo', 'is', 'purple']])
            ->expectsOutputToContain('No incident category matches')
            ->expectsOutputToContain('Migration')
            ->assertSuccessful();
    }

    public function test_the_console_shows_checks_parts_and_views(): void
    {
        $this->command('mercalli:triage', ['symptom' => ['deadlock found']])
            ->expectsOutputToContain('1. Database — matches: deadlock found')
            ->expectsOutputToContain('Connections, CPU and slow queries of the database')
            ->expectsOutputToContain('/view/gen_incident_database/')
            ->assertSuccessful();

        $this->command('mercalli:triage', ['symptom' => ['504 gateway timeout']])
            ->expectsOutputToContain('Flows')
            ->assertSuccessful();
    }

    public function test_the_limit_caps_the_matches_and_counts_the_rest(): void
    {
        $report = $this->triage('deploy timeout', 1);

        $this->assertCount(1, $report['matches']);
        $this->assertGreaterThan(0, $report['more']);
    }

    public function test_the_parts_of_the_secondary_hosting_come_last(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $parts = array_column($this->triage('deadlock found')['matches'][0]['parts'], 'title');

        $this->assertSame('Database (AWS via Vapor)', $parts[0]);
        $this->assertSame('Database (Laravel Cloud, secondary)', $parts[array_key_last($parts)]);
    }

    public function test_the_json_keeps_the_backslashes_of_class_names(): void
    {
        config()->set('mercalli.incidents', ['jobs' => ['title' => 'App\\Jobs\\Upload', 'symptoms' => 'Upload job fails.']]);

        $this->assertSame('App\\Jobs\\Upload', $this->triage('upload job fails')['matches'][0]['title']);
    }

    public function test_a_part_carries_its_id_and_the_steps_to_fix_it(): void
    {
        $parts = $this->triage('jobs pile up, queue backlog grows')['matches'][0]['parts'];

        $this->assertSame('gen.vapor.queue_lambda', $parts[0]['id']);
        $this->assertStringContainsString('queue-concurrency', $parts[0]['steps'] ?? '');
    }

    public function test_the_part_that_the_text_names_comes_first(): void
    {
        $this->assertSame('gen.vapor.http_lambda', $this->triage('web requests get a 502')['matches'][0]['parts'][0]['id']);
        $this->assertSame('gen.vapor.cli_lambda', $this->triage('artisan command out of memory')['matches'][0]['parts'][0]['id']);
    }

    public function test_a_change_without_a_deploy_points_to_the_people_with_database_access(): void
    {
        $matches = $this->triage('data in the videos table changed overnight, nothing was deployed')['matches'];

        $this->assertSame(['database', 'scheduler'], array_column(array_slice($matches, 0, 2), 'category'));
        $this->assertSame('gen.operator', $matches[0]['parts'][0]['id']);
        $this->assertStringContainsString('ask the team who holds credentials', $matches[0]['parts'][0]['access']);
    }

    public function test_the_risk_notes_of_the_related_flows_come_with_the_match(): void
    {
        $match = $this->triage('504 gateway timeout')['matches'][0];

        $this->assertSame('timeout', $match['category']);
        $this->assertNotSame([], $match['risks']);
    }

    public function test_the_failover_brings_the_risks_of_its_own_flow(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $match = $this->triage('the failover to the secondary hosting')['matches'][0];

        $this->assertSame('failover', $match['category']);
        $this->assertContains('Failover to the secondary hosting: the secondary must run the same release as the primary.', $match['risks']);
    }

    public function test_a_viewer_url_makes_the_view_links_complete(): void
    {
        config()->set('mercalli.viewer_url', 'https://architecture.example.com/');

        $this->assertContains('https://architecture.example.com/view/gen_incident_database/', $this->triage('deadlock found')['matches'][0]['views']);
    }

    public function test_without_a_viewer_url_the_links_open_the_local_build(): void
    {
        $build = sys_get_temp_dir() . '/mercalli build-' . getmypid();
        File::ensureDirectoryExists($build);
        File::put("{$build}/map.html", '');
        config()->set('mercalli.build_path', $build);

        $views = $this->triage('deadlock found')['matches'][0]['views'];
        File::deleteDirectory($build);

        $this->assertContains('file://' . realpath(sys_get_temp_dir()) . '/mercalli%20build-' . getmypid() . '/map.html#/view/gen_incident_database/', $views);
    }

    public function test_the_console_shows_the_full_path_of_a_build_under_the_base_path(): void
    {
        $build = base_path('mercalli-build-' . getmypid());
        File::ensureDirectoryExists($build);
        File::put("{$build}/map.html", '');
        config()->set('mercalli.build_path', $build);

        try {
            $this->command('mercalli:triage', ['symptom' => ['deadlock found']])
                ->expectsOutputToContain('file://' . implode('/', array_map(rawurlencode(...), explode('/', (string) realpath($build)))) . '/map.html#/view/gen_incident_database/')
                ->assertSuccessful();
        } finally {
            File::deleteDirectory($build);
        }
    }

    public function test_the_console_shows_the_steps_of_the_best_match(): void
    {
        $this->command('mercalli:triage', ['symptom' => ['deadlock found']])
            ->expectsOutputToContain('How to fix: Database (AWS via Vapor)')
            ->expectsOutputToContain('SHOW ENGINE INNODB STATUS')
            ->assertSuccessful();
    }

    public function test_the_console_shows_where_to_find_the_part_that_the_text_names(): void
    {
        config()->set('mercalli.sources', ['schedule' => true]);
        resolve(Schedule::class)->command('reports:send')->daily();

        $this->command('mercalli:triage', ['symptom' => ['reports:send did not run']])
            ->expectsOutputToContain('Start here: reports:send (Laravel app)')
            ->expectsOutputToContain('Access: The task `reports:send` in the schedule of the app')
            ->expectsOutputToContain('How to fix: CLI function (AWS via Vapor)')
            ->assertSuccessful();
    }

    public function test_the_mcp_tool_returns_the_same_report(): void
    {
        MercalliServer::tool(TriageTool::class, ['symptom' => 'Lock wait timeout exceeded'])
            ->assertOk()
            ->assertSee('"category":"database"')
            ->assertSee('/view/gen_incident_migration/');
    }

    public function test_the_mcp_tool_rejects_an_empty_symptom(): void
    {
        MercalliServer::tool(TriageTool::class, ['symptom' => ' '])->assertHasErrors(['The symptom argument must be a non-empty string.']);
    }

    /**
     * @return array{matches: list<array{category: string, title: string, score: int, matched: list<string>, parts: list<array{id: string, title: string, access: string, steps: string|null}>, risks: list<string>, views: list<string>, flows: list<string>}>, more: int}
     */
    private function triage(string $text, int $limit = 3): array
    {
        $this->assertSame(0, Artisan::call('mercalli:triage', ['symptom' => [$text], '--json' => true, '--limit' => $limit]));

        /** @var array{matches: list<array{category: string, title: string, score: int, matched: list<string>, parts: list<array{id: string, title: string, access: string, steps: string|null}>, risks: list<string>, views: list<string>, flows: list<string>}>, more: int} */
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
