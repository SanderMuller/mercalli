<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use SanderMuller\Mercalli\Sources\Brain\BrainGraph;
use SanderMuller\Mercalli\Sources\Brain\BrainNode;
use SanderMuller\Mercalli\Sources\Brain\LaravelBrainGraph;
use SanderMuller\Mercalli\Tests\Fixtures\FakeBrainGraph;
use SanderMuller\Mercalli\Tests\TestCase;

final class BrainSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeBrainGraph::reset();
        $this->app?->bind(BrainGraph::class, FakeBrainGraph::class);
        config()->set('mercalli.sources', ['brain' => true]);
        $this->project();
    }

    public function test_brain_facts_become_families_panels_config_keys_and_providers(): void
    {
        FakeBrainGraph::$nodes = $this->fixtureNodes();

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("jobs = component 'Queued jobs'", $app);
        $this->assertStringContainsString("Jobs_Mail = component 'Jobs\\\\Mail'", $app);
        $this->assertStringContainsString("Jobs_Speech = component 'Jobs\\\\Speech'", $app);
        $this->assertStringContainsString("Listeners_Lti = component 'Listeners\\\\Lti'", $app);
        $this->assertStringContainsString("Observers = component 'Observers'", $app);
        $this->assertStringContainsString("admin = component 'Admin panels'", $app);
        $this->assertStringContainsString("backoffice = component 'backoffice'", $app);
        $this->assertStringContainsString("services_mollie_url = component 'services.mollie.url'", $app);
        $this->assertStringContainsString("OpenAI_declared = component 'OpenAI (declared)'", $app);
        $this->assertStringContainsString("agents 'FeedbackAgent, QuizAgent'", $app);
        $this->assertStringContainsString("provider_chosen_at_runtime = component 'provider chosen at runtime'", $app);
        $this->assertStringNotContainsString('SendDigest', $app);
        $this->assertStringNotContainsString('url-secret', $app);
        $this->assertStringNotContainsString('api.example.com', $app);
    }

    public function test_a_new_class_in_an_existing_family_gives_no_drift(): void
    {
        FakeBrainGraph::$nodes = $this->fixtureNodes();
        $this->command('mercalli:generate')->assertSuccessful();

        FakeBrainGraph::$nodes[] = new BrainNode('job', ['fqcn' => 'App\Jobs\Mail\SendReminder']);

        $this->command('mercalli:check')->assertSuccessful();
    }

    public function test_installed_but_switched_off_has_no_effect(): void
    {
        FakeBrainGraph::$nodes = $this->fixtureNodes();
        config()->set('mercalli.sources', ['brain' => false]);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertSame(0, FakeBrainGraph::$scans);
        $this->assertStringNotContainsString('Queued jobs', $this->generated('app.c4'));
    }

    public function test_switched_on_but_not_installed_is_reported(): void
    {
        FakeBrainGraph::$isAvailable = false;

        $this->command('mercalli:generate')
            ->expectsOutputToContain('laramint/laravel-brain is not installed')
            ->assertSuccessful();
    }

    public function test_the_real_brain_graph_reads_a_project(): void
    {
        $root = $this->project([
            'composer.json' => (string) json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]),
            'app/Models/Video.php' => <<<'PHP'
                <?php
                namespace App\Models;
                use Illuminate\Database\Eloquent\Model;
                final class Video extends Model {}
                PHP,
        ]);

        $nodes = new LaravelBrainGraph()->nodes($root);

        $this->assertContainsOnlyInstancesOf(BrainNode::class, $nodes);
        $this->assertContains('model', array_map(static fn (BrainNode $node): string => $node->type, $nodes));
    }

    /**
     * @return list<BrainNode>
     */
    private function fixtureNodes(): array
    {
        return [
            new BrainNode('job', ['fqcn' => 'App\Jobs\Mail\SendDigest']),
            new BrainNode('job', ['fqcn' => 'App\Jobs\Speech\Synthesize', 'httpCalls' => [
                ['url' => 'https://api.example.com/v1?token=url-secret', 'host' => 'api.example.com', 'urlSource' => 'literal', 'configKey' => ''],
                ['url' => '', 'host' => '', 'urlSource' => 'config', 'configKey' => 'services.mollie.url'],
            ]]),
            new BrainNode('listener', ['fqcn' => 'App\Listeners\Lti\SendGrade']),
            new BrainNode('observer', ['fqcn' => 'App\Observers\VideoObserver']),
            new BrainNode('filament_panel', ['panelId' => 'backoffice', 'fqcn' => 'App\Providers\Filament\BackofficePanelProvider']),
            new BrainNode('ai_agent', ['fqcn' => 'App\Ai\Agents\QuizAgent', 'provider' => 'openai']),
            new BrainNode('ai_agent', ['fqcn' => 'App\Ai\Agents\FeedbackAgent', 'provider' => 'openai']),
            new BrainNode('ai_agent', ['fqcn' => 'App\Ai\Agents\SummaryAgent']),
            new BrainNode('route', ['uri' => 'videos']),
        ];
    }
}
