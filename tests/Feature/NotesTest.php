<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\Triage;
use SanderMuller\Mercalli\MercalliConfig;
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

    public function test_replace_shows_only_the_team_steps_for_that_category(): void
    {
        $this->notes(<<<'YAML'
            gen.vapor.database:
              fix:
                database:
                  replace: true
                  steps: Fix forward. Never roll back.
                migration: Guard each step.
            YAML);

        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, steps: string|null}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $steps = array_column($report['matches'][0]['parts'], 'steps', 'id');

        $this->assertSame("**Team steps. They replace the general steps.**\n\nFix forward. Never roll back.", $steps['gen.vapor.database'] ?? null);

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertMatchesRegularExpression("/fix_migration '''\n\s*Guard each step\.\n\n\s*\*\*General steps:\*\*/", $this->generated('vapor.c4'));
        $this->assertDoesNotMatchRegularExpression('/view gen_incident_database_vapor \{[^}]*CALL mysql\.rds_kill/s', $this->generated('incidents.c4'));
    }

    public function test_replace_on_a_part_without_general_steps_stops_the_run(): void
    {
        $this->notes("gen.vapor.sqs:\n  fix:\n    deploy:\n      replace: true\n      steps: Fix forward.\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('entry gen.vapor.sqs: the part has no general steps to replace under deploy.')
            ->assertFailed();
    }

    public function test_a_fix_mapping_names_the_category_in_its_errors(): void
    {
        $this->notes("gen.vapor.database:\n  fix:\n    database:\n      step: Typo.\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('entry gen.vapor.database: fix database has unknown keys: step. Known: steps, replace.')
            ->assertFailed();
    }

    public function test_replace_must_be_true_or_false(): void
    {
        $this->notes("gen.vapor.database:\n  fix:\n    database:\n      replace: yes please\n      steps: Fix forward.\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('entry gen.vapor.database: fix database: replace must be true or false.')
            ->assertFailed();
    }

    public function test_contacts_reach_the_part_and_its_child_parts_unless_a_child_names_its_own(): void
    {
        $this->notes(<<<'YAML'
            contacts:
              Hosting: [Ada Owner, Ben Second, Cy Third]
              Data: Dee Owner
            gen.vapor:
              contact: Hosting
            gen.vapor.database:
              contact: [Data, Hosting]
            YAML);

        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, contact: string}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $contacts = array_column($report['matches'][0]['parts'], 'contact', 'id');

        $this->assertSame('Data: Dee Owner. Hosting: Ada Owner. If not reachable: Ben Second, then Cy Third.', $contacts['gen.vapor.database'] ?? null);
        $this->assertSame('', $contacts['gen.operator'] ?? null);

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertMatchesRegularExpression("/sqs = (?:(?! = ).)*?contact 'Hosting: Ada Owner\\. If not reachable: Ben Second, then Cy Third\\.'/s", $this->generated('vapor.c4'));
    }

    public function test_the_contacts_do_not_count_as_words_of_the_part_in_triage(): void
    {
        $this->notes("contacts:\n  Hosting: Zebulon Owner\ngen.vapor:\n  contact: Hosting\n");

        $architecture = resolve(Generator::class)->generate(MercalliConfig::fromRepository(config()))->architecture;
        $words = new Triage($architecture, null, 'map.html#')->partWords($architecture->elements['gen.vapor.sqs']);

        $this->assertStringContainsString('Zebulon Owner', $architecture->elements['gen.vapor.sqs']->metadata['contact'] ?? '');
        $this->assertArrayNotHasKey('zebulon', $words);
        $this->assertArrayNotHasKey('hosting', $words);
    }

    public function test_an_empty_contact_clears_the_contacts_for_the_part_and_its_child_parts(): void
    {
        $this->notes("contacts:\n  Hosting: Ada Owner\ngen:\n  contact: Hosting\ngen.vapor:\n  contact: []\n");

        $architecture = resolve(Generator::class)->generate(MercalliConfig::fromRepository(config()))->architecture;

        $this->assertSame('Hosting: Ada Owner.', $architecture->elements['gen.operator']->metadata['contact'] ?? null);
        $this->assertArrayNotHasKey('contact', $architecture->elements['gen.vapor.sqs']->metadata);
    }

    public function test_the_incident_views_show_the_contacts_before_the_access(): void
    {
        $this->notes("contacts:\n  Data: [Dee Owner, ' Ben Second ']\ngen.vapor.database:\n  contact: [' Data', Data]\n  access: Ask the platform team.\n");

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertMatchesRegularExpression('/\*\*Contact:\*\* Data: Dee Owner\. If not reachable: Ben Second\.\n\n(?:.*\n\n)?\s*\*\*Access:\*\* Ask the platform team\./', $this->generated('incidents.c4'));
    }

    public function test_a_contact_must_name_areas_as_text(): void
    {
        $this->notes("contacts:\n  Hosting: Ada Owner\ngen.vapor.database:\n  contact: {team: Hosting}\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('entry gen.vapor.database: contact must name an area under contacts, or a list of them.')
            ->assertFailed();
    }

    public function test_the_checked_date_shows_in_triage_but_is_not_a_triage_word(): void
    {
        $this->notes("gen.vapor.database:\n  checked: 2026-11-30\n");

        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, checked: string, facts: array<string, string>}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $part = $report['matches'][0]['parts'][0];

        $this->assertSame('gen.vapor.database', $part['id']);
        $this->assertSame('2026-11-30', $part['checked']);
        $this->assertArrayNotHasKey('checked', $part['facts']);

        $architecture = resolve(Generator::class)->generate(MercalliConfig::fromRepository(config()))->architecture;
        $this->assertArrayNotHasKey('2026', new Triage($architecture)->partWords($architecture->elements['gen.vapor.database']));
    }

    #[DataProvider('notDates')]
    public function test_checked_must_be_a_date(string $checked): void
    {
        $this->notes("gen.vapor.database:\n  checked: {$checked}\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('entry gen.vapor.database: checked must be a date, for example 2026-12-08.')
            ->assertFailed();
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function notDates(): Iterator
    {
        yield 'text' => ['last week'];
        yield 'a quoted impossible date' => ["'2026-02-30'"];
        yield 'a number' => ['20261208'];
        yield 'a date with a time' => ['2026-12-08 23:30:00'];
    }

    public function test_a_contact_must_name_a_known_area(): void
    {
        $this->notes("contacts:\n  Hosting: Ada Owner\ngen.vapor.database:\n  contact: Hostin\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain('contact names unknown areas: Hostin. Add them under contacts, or use one of: Hosting.')
            ->assertFailed();
    }

    public function test_an_area_must_name_at_least_one_person(): void
    {
        $this->notes("contacts:\n  Hosting: []\n");

        $this->command('mercalli:generate')
            ->expectsOutputToContain("the area 'Hosting' under contacts must name one person or a list of people, the owner first.")
            ->assertFailed();
    }

    public function test_channels_reach_the_part_and_its_child_parts_in_the_views_and_triage(): void
    {
        $this->notes(<<<'YAML'
            channels:
              '#ops-alerts':
                url: https://chat.example.com/ops-alerts
                gets: Downtime alerts of the platform
              '#deploys':
                url: https://chat.example.com/deploys
                gets: A message per deploy.
              '#incidents':
                url: https://chat.example.com/incidents
                gets: Talk about a running incident.
            gen:
              channel: '#incidents'
            gen.vapor:
              channel: ['#ops-alerts', '#deploys', '#incidents']
            gen.vapor.sqs:
              channel: []
            YAML);
        $list = "- [#ops-alerts](https://chat.example.com/ops-alerts): Downtime alerts of the platform.\n- [#deploys](https://chat.example.com/deploys): A message per deploy.\n- [#incidents](https://chat.example.com/incidents): Talk about a running incident.";

        $architecture = resolve(Generator::class)->generate(MercalliConfig::fromRepository(config()))->architecture;
        $this->assertSame($list, $architecture->elements['gen.vapor.database']->metadata['channel'] ?? null);
        $this->assertArrayNotHasKey('channel', $architecture->elements['gen.vapor.sqs']->metadata);
        $this->assertSame('- [#incidents](https://chat.example.com/incidents): Talk about a running incident.', $architecture->elements['gen.operator']->metadata['channel'] ?? null);
        $this->assertArrayNotHasKey('downtime', new Triage($architecture, null, 'map.html#')->partWords($architecture->elements['gen.vapor.database']));

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertStringContainsString('**Channels:**', $this->generated('incidents.c4'));
        $this->assertStringContainsString('- [#deploys](https://chat.example.com/deploys): A message per deploy.', $this->generated('incidents.c4'));

        Artisan::call('mercalli:triage', ['symptom' => ['deadlock found'], '--json' => true]);
        /** @var array{matches: list<array{parts: list<array{id: string, channels: string, facts: array<string, string>}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $parts = array_column($report['matches'][0]['parts'], null, 'id');
        $this->assertSame($list, $parts['gen.vapor.database']['channels'] ?? null);
        $this->assertArrayNotHasKey('channel', $parts['gen.vapor.database']['facts'] ?? []);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidChannels(): iterable
    {
        yield 'an unknown channel' => ["channels:\n  '#ops':\n    url: https://chat.example.com/ops\n    gets: Alerts.\ngen.vapor:\n  channel: '#opz'\n", 'entry gen.vapor: channel names unknown channels: #opz. Add them under channels, or use one of: #ops.'];
        yield 'a channel without what it gets' => ["channels:\n  '#ops':\n    url: https://chat.example.com/ops\n", "the channel '#ops' under channels needs an http or https url, and gets: what messages it gets."];
        yield 'a channel with a url that is not http' => ["channels:\n  '#ops':\n    url: slack://ops\n    gets: Alerts.\n", "the channel '#ops' under channels needs an http or https url"];
        yield 'a channel as text' => ["channels:\n  '#ops': https://chat.example.com/ops\n", 'channels must map a channel name to its url and what it gets.'];
        yield 'a typo in a channel key' => ["channels:\n  '#ops':\n    link: https://chat.example.com/ops\n    gets: Alerts.\n", 'channels must map a channel name to its url and what it gets.'];
        yield 'a channel that is not text' => ["channels:\n  '#ops':\n    url: https://chat.example.com/ops\n    gets: Alerts.\ngen.vapor:\n  channel: {name: '#ops'}\n", 'entry gen.vapor: channel must name a channel under channels, or a list of them.'];
    }

    #[DataProvider('invalidChannels')]
    public function test_invalid_channels_stop_the_run(string $yaml, string $message): void
    {
        $this->notes($yaml);

        $this->command('mercalli:generate')
            ->expectsOutputToContain($message)
            ->assertFailed();
    }

    private function notes(string $yaml): void
    {
        file_put_contents("{$this->workspace}/architecture/notes.yml", $yaml);
    }
}
