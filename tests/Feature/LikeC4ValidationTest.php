<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Process;
use SanderMuller\Mercalli\Tests\TestCase;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the real pinned LikeC4 from node_modules. Skipped when Node or `npm ci` is missing; the
 * likec4 workflow runs it in CI.
 */
final class LikeC4ValidationTest extends TestCase
{
    private const string BINARY = __DIR__ . '/../../node_modules/.bin/likec4';

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_executable(self::BINARY) || new ExecutableFinder()->find('node') === null) {
            self::markTestSkipped('Needs Node.js on the PATH and `npm ci`.');
        }
        config()->set('mercalli.likec4.binary', realpath(self::BINARY));
        copy(__DIR__ . '/../../examples/basic/model.c4', "{$this->workspace}/architecture/model.c4");
    }

    public function test_the_example_model_validates_on_the_pinned_version(): void
    {
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:validate')->assertSuccessful();
    }

    public function test_a_hand_written_reference_to_a_removed_generated_element_fails_validation(): void
    {
        config()->set('mercalli.hosting.primary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:validate')
            ->expectsOutputToContain("Could not resolve reference to Referenceable named 'vapor'")
            ->assertFailed();
    }

    public function test_the_animations_of_the_pinned_version_can_be_removed(): void
    {
        config()->set('mercalli.animations', false);
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        $this->command('mercalli:generate')->assertSuccessful();

        $this->command('mercalli:build', ['--output' => "{$this->workspace}/viewer"])
            ->doesntExpectOutputToContain('The map still moves')
            ->assertSuccessful();

        $this->assertStringContainsString('skipAnimations:!0,...', (string) file_get_contents("{$this->workspace}/viewer/map.html"));
    }

    public function test_drill_down_opens_an_incident_view_only_from_the_symptom_picker(): void
    {
        $export = "{$this->workspace}/export.json";
        Process::run([self::BINARY, 'export', 'json', '-o', $export, __DIR__ . '/../../examples/basic'])->throw();

        /** @var array{views: array<string, array{nodes?: list<array{id: string, navigateTo?: string|null}>}>} $model */
        $model = json_decode((string) file_get_contents($export), true, flags: JSON_THROW_ON_ERROR);
        $targets = [];

        foreach ($model['views'] as $viewId => $view) {
            foreach ($view['nodes'] ?? [] as $node) {
                $targets["{$viewId}: {$node['id']}"] = $node['navigateTo'] ?? null;
            }
        }

        $this->assertSame('gen_vapor', $targets['gen: gen.vapor']);
        $this->assertSame('gen_vapor', $targets['index: gen.vapor']);
        $this->assertSame('gen_incidents', $targets['index: gen.incidents']);
        $this->assertSame('gen_incident_database', $targets['gen_incidents: gen.incidents.database']);
        $this->assertSame('gen_incident_database_vapor', $targets['gen_incident_database: gen.vapor']);
        $this->assertSame([], array_filter(
            $targets,
            static fn (?string $target, string $node): bool => $target !== null && str_starts_with($target, 'gen_incident_') && ! str_starts_with($node, 'gen_incident'),
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
