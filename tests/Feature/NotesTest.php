<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use SanderMuller\Mercalli\Tests\TestCase;

final class NotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', []);
    }

    public function test_notes_add_a_note_access_links_and_fix_steps_to_a_generated_element(): void
    {
        $this->notes(<<<'YAML'
            gen.vapor.database:
              note: Aurora MySQL 8.
              access: Ask the platform team for the AWS role.
              links:
                Runbook: https://example.com/runbook
              fix:
                database: Post in the incident channel first.
            YAML);

        $this->command('mercalli:generate')->assertSuccessful();
        $vapor = $this->generated('vapor.c4');

        $this->assertStringContainsString("link https://example.com/runbook 'Runbook'", $vapor);
        $this->assertStringContainsString("note 'Aurora MySQL 8.'", $vapor);
        $this->assertStringContainsString("access 'Ask the platform team for the AWS role.'", $vapor);
        $this->assertStringContainsString("fix_database '''\n            Post in the incident channel first.\n\n            **General steps:**\n\n            1. Open the database in the AWS console", $vapor);
    }

    public function test_the_area_incident_view_shows_only_the_red_parts_and_how_to_fix_them(): void
    {
        $this->notes("gen.vapor.database:\n  access: Ask the platform team.\n");

        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertMatchesRegularExpression('/view gen_incident_database_vapor \\{.*### Database \\(AWS RDS\\).*\\*\\*Access:\\*\\* Ask the platform team\\..*CALL mysql\\.rds_kill.*include gen\\.vapor\\.database, gen\\.operator, gen\\.vapor\\.cli_lambda, gen\\.vapor\\.http_lambda, gen\\.vapor\\.queue_lambda\\n    style/s', $incidents);
    }

    public function test_triage_returns_the_fix_steps_of_the_parts(): void
    {
        $this->notes("gen.vapor.database:\n  access: Ask the platform team.\n");

        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, title: string, steps: string|null, access: string}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $fix = $report['matches'][0]['parts'][0];

        $this->assertSame('gen.vapor.database', $fix['id']);
        $this->assertSame('Database (AWS via Vapor)', $fix['title']);
        $this->assertSame('Ask the platform team.', $fix['access']);
        $this->assertStringContainsString('CALL mysql.rds_kill', $fix['steps'] ?? '');
    }

    public function test_fix_steps_for_another_category_put_the_part_in_that_category(): void
    {
        $this->notes("gen.vapor.s3:\n  fix:\n    database: Restore the export bucket first.\n");

        $this->command('mercalli:generate')->assertSuccessful();
        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, steps: string|null}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $parts = array_column($report['matches'][0]['parts'], 'steps', 'id');

        $this->assertSame('Restore the export bucket first.', $parts['gen.vapor.s3'] ?? null);
        $this->assertStringContainsString('gen.incidents.database -[cause]-> gen.vapor.s3', $this->generated('incidents.c4'));
    }

    public function test_notes_for_an_element_that_is_not_in_the_model_stop_the_run(): void
    {
        $this->notes("gen.vapor.redis:\n  note: Gone.\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain("notes.yml has notes for 'gen.vapor.redis', which is not in the generated model.")
            ->assertFailed();
    }

    public function test_fix_steps_under_an_unknown_category_stop_the_run(): void
    {
        $this->notes("gen.vapor.database:\n  fix:\n    databse: Typo.\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('under unknown incident categories: databse.')
            ->assertFailed();
    }

    public function test_a_link_must_be_an_http_url(): void
    {
        $this->notes("gen.vapor.database:\n  links:\n    Vault: op://team/db\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain("link 'Vault' must be an http or https URL.")
            ->assertFailed();
    }

    private function notes(string $yaml): void
    {
        file_put_contents("{$this->workspace}/architecture/notes.yml", $yaml);
    }
}
