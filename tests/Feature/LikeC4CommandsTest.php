<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Tests\TestCase;
use Symfony\Component\Process\ExecutableFinder;

final class LikeC4CommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Process::fake();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nodeCommands(): iterable
    {
        yield 'validate' => ['mercalli:validate'];
        yield 'build' => ['mercalli:build'];
        yield 'mcp' => ['mercalli:mcp'];
    }

    #[DataProvider('nodeCommands')]
    public function test_it_fails_with_an_install_hint_when_node_is_missing(string $command): void
    {
        $this->withNode(false);

        $this->command($command)
            ->expectsOutputToContain('install it from https://nodejs.org')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_validate_runs_the_pinned_likec4_on_the_model(): void
    {
        $this->withNode(true);

        $this->command('mercalli:validate')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['npx', '--yes', 'likec4@1.61.1', 'validate', "{$this->workspace}/architecture"]);
    }

    public function test_validate_rejects_a_hand_written_element_in_gen_before_running_likec4(): void
    {
        $this->withNode(true);
        file_put_contents("{$this->workspace}/architecture/model.c4", "model {\n  extend gen.vapor {\n    redis = database 'Redis'\n  }\n}\n");

        $this->command('mercalli:validate')
            ->expectsOutputToContain("model.c4:3: 'redis' is defined inside the generated namespace")
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_build_writes_a_single_offline_file(): void
    {
        $this->withNode(true);
        $this->command('mercalli:generate')->assertSuccessful();

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => $process->command === [
            'npx', '--yes', 'likec4@1.61.1', 'build', '--output-single-file', '--use-hash-history', '--base', './',
            '-o', "{$this->workspace}/viewer", "{$this->workspace}/architecture",
        ]);
        $guide = (string) file_get_contents("{$this->workspace}/viewer/incident.html");
        $this->assertStringContainsString('"views":["map.html#/view/gen_incident_database/"', $guide);
        $this->assertStringContainsString('"steps":"1. Open the database in the AWS console', $guide);
    }

    public function test_build_refuses_a_model_that_is_not_current(): void
    {
        $this->withNode(true);

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->expectsOutputToContain('Run mercalli:generate first')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_build_puts_a_start_page_in_front_of_the_map(): void
    {
        $this->withNode(true);
        config()->set('mercalli.name', '<b>Shop</b>');
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build();

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])->assertSuccessful();

        $map = File::get("{$this->workspace}/viewer/map.html");
        $this->assertStringStartsWith('the likec4 viewer', $map);
        $this->assertStringNotContainsString('animation: none', $map);
        $this->assertStringContainsString('html:not([data-view^="gen_incident"]) .likec4-element-tags { display: none; }', $map);
        $this->assertStringContainsString('[data-likec4-node-title] { overflow-wrap: anywhere;', $map);
        $this->assertStringContainsString('.react-flow__node:is([data-id="gen.incidents"],[data-id^="gen.incidents."])\')?.querySelector(\'button[aria-label="Navigate to view"]\')?.click();', $map);
        $start = File::get("{$this->workspace}/viewer/index.html");
        $this->assertStringContainsString('<h1>What do you need?</h1>', $start);
        $this->assertStringContainsString('&lt;b&gt;Shop&lt;/b&gt;', $start);
        $this->assertStringContainsString('<a href="incident.html#q=Database">Database</a>', $start);
        $this->assertStringContainsString('<a href="map.html#/view/index/">', $start);
        $this->assertStringContainsString('<a href="map.html#/view/gen_vapor/">AWS via Vapor</a>', $start);
        $this->assertStringContainsString('<a href="map.html#/view/gen_flow_vapor_http_request/">HTTP request on Vapor</a>', $start);
    }

    public function test_build_hides_the_relations_button_of_an_element_without_relations_in_the_view(): void
    {
        $this->withNode(true);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build([
            'gen_incidents' => ['nodes' => [
                ['id' => 'gen.incidents.cache', 'inEdges' => [], 'outEdges' => []],
                ['id' => 'gen.incidents.database', 'inEdges' => [], 'outEdges' => []],
            ]],
            'index' => ['nodes' => [
                ['id' => 'gen.app', 'inEdges' => [], 'outEdges' => ['e1']],
                ['id' => 'gen.incidents', 'inEdges' => [], 'outEdges' => []],
                ['id' => 'gen.vapor', 'inEdges' => ['e1'], 'outEdges' => []],
            ]],
            'gen_storage' => ['nodes' => [['id' => 'gen.storage', 'inEdges' => ['e2'], 'outEdges' => []]]],
        ]);

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])->assertSuccessful();

        $map = File::get("{$this->workspace}/viewer/map.html");
        $this->assertStringContainsString('html[data-view="gen_incidents"] :is([data-id="gen.incidents.cache"],[data-id="gen.incidents.database"]) button[aria-label^="Browse "]', $map);
        $this->assertStringContainsString('html[data-view="index"] :is([data-id="gen.incidents"]) button[aria-label^="Browse "]', $map);
        $this->assertStringNotContainsString('data-view="gen_storage"', $map);
    }

    public function test_build_fails_when_likec4_cannot_export_the_model(): void
    {
        $this->withNode(true);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build();
        Process::fake(['*' => fn (PendingProcess $process): ProcessResult => Process::result(exitCode: in_array('export', (array) $process->command, true) ? 1 : 0)]);

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->expectsOutputToContain('LikeC4 could not export the model.')
            ->assertFailed();
    }

    public function test_build_leaves_the_map_still_when_animations_are_off(): void
    {
        $this->withNode(true);
        config()->set('mercalli.animations', false);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build(viewer: 'J.jsx(jke,{reducedMotion:e,...r});a=typeof n==`number`&&n>0;return a||i();c>0?zA(this).transition().duration(c):0;');

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->doesntExpectOutputToContain('The map still moves')
            ->assertSuccessful();

        $map = File::get("{$this->workspace}/viewer/map.html");
        $this->assertStringStartsWith('J.jsx(jke,{reducedMotion:`always`,skipAnimations:!0,...r});a=!1;return a||i();!1?zA(this).transition().duration(c):0;', $map);
        $this->assertStringContainsString('animation: none !important', $map);
        $this->assertStringContainsString('transition: none !important', $map);
    }

    public function test_build_warns_when_it_cannot_remove_the_animations_of_another_likec4_version(): void
    {
        $this->withNode(true);
        config()->set('mercalli.animations', false);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build();

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->expectsOutputToContain('The map still moves when you switch views or zoom')
            ->assertSuccessful();

        $this->assertStringStartsWith('the likec4 viewer', File::get("{$this->workspace}/viewer/map.html"));
    }

    public function test_build_groups_the_cards_of_the_relationships_window(): void
    {
        $this->withNode(true);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build(viewer: 's=nGe(ePe(e,i,n,r),r===`view`?o:null,{withNavigateButtons:a});K={nodeWidth:330,nodeHeight:180,spacerHeight:0};');

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->doesntExpectOutputToContain('The relationships window')
            ->assertSuccessful();

        $map = File::get("{$this->workspace}/viewer/map.html");
        $this->assertStringStartsWith('s=nGe(globalThis.mercalliGroupRelations(ePe(e,i,n,r)),r===`view`?o:null,{withNavigateButtons:a});K={nodeWidth:330,nodeHeight:160,spacerHeight:0};', $map);
        $this->assertStringContainsString('globalThis.mercalliGroupRelations = (data) =>', $map);
    }

    public function test_build_warns_when_it_cannot_group_the_relationships_of_another_likec4_version(): void
    {
        $this->withNode(true);
        $this->command('mercalli:generate')->assertSuccessful();
        $this->fakeLikeC4Build();

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->expectsOutputToContain('The relationships window of a large part shows too many cards to read')
            ->assertSuccessful();
    }

    public function test_build_rejects_an_animations_setting_that_is_not_a_bool(): void
    {
        $this->withNode(true);
        config()->set('mercalli.animations', 'off');

        $this->command('mercalli:build')
            ->expectsOutputToContain('mercalli.animations must be true or false.')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_mcp_merges_its_server_into_an_existing_mcp_json(): void
    {
        $this->withNode(true);
        app()->setBasePath($this->workspace);
        config()->set('mercalli.path', "{$this->workspace}/architecture");
        file_put_contents("{$this->workspace}/.mcp.json", '{"mcpServers": {"other": {"command": "other", "env": {}}}}');

        $this->command('mercalli:mcp', ['--write' => true])->assertSuccessful();

        $this->assertStringContainsString('"env": {}', (string) file_get_contents("{$this->workspace}/.mcp.json"));
        $this->assertSame([
            'mcpServers' => [
                'other' => ['command' => 'other', 'env' => []],
                'mercalli' => ['command' => 'npx', 'args' => ['--yes', 'likec4@1.61.1', 'mcp', '--stdio', 'architecture']],
                'mercalli-triage' => ['command' => 'php', 'args' => ['artisan', 'mcp:start', 'mercalli-triage']],
            ],
        ], json_decode((string) file_get_contents("{$this->workspace}/.mcp.json"), true));
    }

    /**
     * @param  array<string, array{nodes: list<array{id: string, inEdges: list<string>, outEdges: list<string>}>}>  $views
     */
    private function fakeLikeC4Build(array $views = [], string $viewer = 'the likec4 viewer'): void
    {
        File::ensureDirectoryExists("{$this->workspace}/viewer");
        File::put("{$this->workspace}/viewer/index.html", $viewer);

        Process::fake(['*' => function (PendingProcess $process) use ($views): ProcessResult {
            $command = array_values((array) $process->command);

            if (in_array('export', $command, true)) {
                File::put($command[(int) array_search('-o', $command, true) + 1], (string) json_encode(['views' => $views]));
            }

            return Process::result();
        }]);
    }

    private function withNode(bool $isInstalled): void
    {
        app()->instance(ExecutableFinder::class, new class ($isInstalled) extends ExecutableFinder {
            public function __construct(private readonly bool $isInstalled) {}

            /**
             * @param  array<mixed>  $extraDirs
             */
            #[Override]
            public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
            {
                return $this->isInstalled ? "/usr/local/bin/{$name}" : null;
            }
        });
    }
}
