<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\IncidentGuide;
use SanderMuller\Mercalli\MercalliConfig;
use SanderMuller\Mercalli\Tests\TestCase;
use Symfony\Component\Process\ExecutableFinder;

final class IncidentGuideTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', []);
    }

    public function test_text_from_the_model_cannot_break_out_of_the_page(): void
    {
        config()->set('mercalli.name', '<b>App</b>');
        config()->set('mercalli.incidents', ['xss' => ['title' => '</script><script>alert(1)</script>', 'symptoms' => 'It breaks.']]);

        $html = $this->guide();

        $this->assertStringContainsString('<title>Something is broken? · &lt;b&gt;App&lt;/b&gt;</title>', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertSame(2, substr_count($html, '</script>'));
    }

    public function test_the_data_holds_what_the_page_scores_and_shows(): void
    {
        $html = $this->guide();

        $this->assertStringContainsString('["Timeout",["timeout"]]', $html);
        $this->assertStringContainsString('["504",["504"]]', $html);
        $this->assertStringContainsString('"map.html#/view/gen_incident_timeout_vapor/":"Timeout / AWS via Vapor"', $html);
        $this->assertStringContainsString('"id":"gen.vapor.api_gateway"', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function incidents(): iterable
    {
        yield 'lock wait' => ['SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded'];
        yield 'gateway' => ['users get a 504 on the player'];
        yield 'queue' => ['jobs pile up, horizon is not deployed'];
        yield 'manual change' => ['data in the videos table changed overnight, nothing was deployed'];
        yield 'deploy' => ['the build failed while deploying'];
        yield 'synonyms' => ['the db hangs, not redis'];
        yield 'function name' => ['vapor-shop-production-queue keeps failing'];
        yield 'domain' => ['502 on app.example.com'];
        yield 'name inside a longer name' => ['shop-aurora-replica is down'];
        yield 'named part past the first eight' => ['production_zips is stuck'];
    }

    #[DataProvider('incidents')]
    public function test_the_page_ranks_like_the_triage_command(string $incident): void
    {
        config()->set('mercalli.sources', ['vapor' => true]);
        $this->project(['vapor.yml' => "name: shop\nenvironments:\n  production:\n    database: shop-aurora\n    domain: [app.example.com]\n    queues: [production_default, production_mail, production_video, production_exports, production_imports, production_webhooks, production_search, production_zips]\n"]);

        $node = new ExecutableFinder()->find('node');

        if ($node === null) {
            self::markTestSkipped('Node.js runs the script of the page.');
        }

        $file = tempnam(sys_get_temp_dir(), 'guide');
        file_put_contents($file, $this->guide());
        $page = json_decode(Process::run([$node, __DIR__ . '/../Guide/rank.mjs', $file, $incident])->throw()->output(), true, flags: JSON_THROW_ON_ERROR);
        File::delete($file);

        Artisan::call('mercalli:triage', ['symptom' => [$incident], '--json' => true]);
        /** @var array{matches: list<array{title: string, parts: list<array{id: string}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['titles' => array_column($report['matches'], 'title'), 'parts' => array_column($report['matches'][0]['parts'], 'id')], $page);
    }

    public function test_the_page_ranks_again_when_the_address_changes(): void
    {
        $node = new ExecutableFinder()->find('node');

        if ($node === null) {
            self::markTestSkipped('Node.js runs the script of the page.');
        }

        $file = tempnam(sys_get_temp_dir(), 'guide');
        file_put_contents($file, $this->guide());
        $page = json_decode(Process::run([$node, __DIR__ . '/../Guide/rank.mjs', $file, 'deadlock found', 'the build failed while deploying'])->throw()->output(), true, flags: JSON_THROW_ON_ERROR);
        File::delete($file);

        Artisan::call('mercalli:triage', ['symptom' => ['the build failed while deploying'], '--json' => true]);
        /** @var array{matches: list<array{title: string, parts: list<array{id: string}>}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotSame('Database', $report['matches'][0]['title']);
        $this->assertSame(['titles' => array_column($report['matches'], 'title'), 'parts' => array_column($report['matches'][0]['parts'], 'id')], $page);
    }

    private function guide(): string
    {
        $config = MercalliConfig::fromRepository(config());

        return new IncidentGuide(resolve(Generator::class)->architecture($config), null, 'map.html#')->html();
    }
}
