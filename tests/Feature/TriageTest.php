<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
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
        $this->assertContains('Database (AWS via Vapor)', $report['matches'][0]['parts']);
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
    }

    public function test_the_limit_caps_the_matches_and_counts_the_rest(): void
    {
        $report = $this->triage('deploy timeout', 1);

        $this->assertCount(1, $report['matches']);
        $this->assertGreaterThan(0, $report['more']);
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
     * @return array{matches: list<array{category: string, matched: list<string>, parts: list<string>, views: list<string>, flows: list<string>}>, more: int}
     */
    private function triage(string $text, int $limit = 3): array
    {
        $this->assertSame(0, Artisan::call('mercalli:triage', ['symptom' => [$text], '--json' => true, '--limit' => $limit]));

        /** @var array{matches: list<array{category: string, matched: list<string>, parts: list<string>, views: list<string>, flows: list<string>}>, more: int} */
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
