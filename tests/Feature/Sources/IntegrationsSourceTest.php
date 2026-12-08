<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use SanderMuller\Mercalli\Tests\TestCase;

final class IntegrationsSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['routes' => true, 'integrations' => true]);
        config()->set('services', []);
        Route::setRoutes(new RouteCollection());
    }

    public function test_without_composer_lock_the_source_is_reported(): void
    {
        $this->project();

        $this->command('mercalli:generate')
            ->expectsOutputToContain('no composer.lock in the project root')
            ->assertSuccessful();
    }

    public function test_a_package_and_a_route_group_of_one_integration_give_one_element(): void
    {
        $this->project(['composer.lock' => $this->lock(['codegreencreative/laravel-samlidp' => '5.2.1'])]);
        Route::post('saml/acs', 'App\Http\Controllers\Saml\AssertionController@consume');

        $this->command('mercalli:generate')->assertSuccessful();
        $integrations = $this->generated('integrations.c4');

        $this->assertSame(1, substr_count($integrations, '= system'));
        $this->assertStringContainsString("saml = system 'SAML'", $integrations);
        $this->assertStringContainsString("packages 'codegreencreative/laravel-samlidp'", $integrations);
        $this->assertStringContainsString("gen.integrations.identity.saml -[request]-> gen.app.http.saml 'calls'", $integrations);
        $this->assertStringContainsString("gen.app -[request]-> gen.integrations.identity.saml 'uses'", $this->generated('app.c4') . $integrations);
        $this->assertStringNotContainsString('5.2.1', $integrations);
    }

    public function test_routes_of_an_integration_package_are_called_by_that_integration(): void
    {
        $this->project(['composer.lock' => $this->lock(['laravel/framework' => '12.0.0'])]);
        config()->set('mercalli.integrations', ['laravel/framework' => 'Payments']);
        Route::post('payments/webhook', Str::random(...));

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen.integrations.other.payments -[request]-> gen.app.http.packages.laravel_framework 'calls'", $this->generated('integrations.c4'));
    }

    public function test_an_invalid_composer_lock_stops_the_run_and_keeps_the_last_output(): void
    {
        $root = $this->project(['composer.lock' => $this->lock(['mollie/laravel-mollie' => '3.0.0'])]);
        $this->command('mercalli:generate')->assertSuccessful();
        $before = $this->snapshot();

        file_put_contents("{$root}/composer.lock", '{not json');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('composer.lock is not valid JSON')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_composer_lock_without_a_packages_list_stops_the_run(): void
    {
        $this->project(['composer.lock' => '{"packages": null}']);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('composer.lock has no packages list')
            ->assertFailed();
    }

    public function test_an_integration_map_that_is_not_package_to_name_stops_the_run(): void
    {
        $this->project(['composer.lock' => $this->lock([])]);
        config()->set('mercalli.integrations', ['acme/lms-client']);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.integrations must map package => integration name')
            ->assertFailed();
    }

    public function test_a_composer_version_bump_gives_no_drift(): void
    {
        $root = $this->project(['composer.lock' => $this->lock(['mollie/laravel-mollie' => '2.0.0'])]);
        $this->command('mercalli:generate')->assertSuccessful();

        file_put_contents("{$root}/composer.lock", $this->lock(['mollie/laravel-mollie' => '3.1.0']));

        $this->command('mercalli:check')->assertSuccessful();
    }

    public function test_integrations_without_a_package_come_from_route_groups_namespaces_and_config_keys(): void
    {
        $this->project([
            'composer.lock' => $this->lock([]),
            'app/Services/Xapi/StatementSender.php' => '<?php',
        ]);
        Route::get('oidc/callback', 'App\Http\Controllers\Auth\OidcController@callback');
        Route::get('launch/{id}', 'App\Http\Controllers\Lti\LaunchController@launch');
        config()->set('services.assemblyai', ['key' => 'aai-secret']);
        config()->set('services.postmark', ['token' => 'skeleton-default']);

        $this->command('mercalli:generate')->assertSuccessful();
        $integrations = $this->generated('integrations.c4');

        $this->assertStringContainsString("openid_connect = system 'OpenID Connect'", $integrations);
        $this->assertStringContainsString("gen.integrations.identity.openid_connect -[request]-> gen.app.http.oidc 'calls'", $integrations);
        $this->assertStringContainsString("lti = system 'LTI'", $integrations);
        $this->assertStringContainsString("gen.integrations.learning.lti -[request]-> gen.app.http.launch 'calls'", $integrations);
        $this->assertStringContainsString("xapi = system 'xAPI'", $integrations);
        $this->assertStringContainsString("namespaces 'App\\\\Services\\\\Xapi'", $integrations);
        $this->assertStringContainsString("assemblyai = system 'AssemblyAI'", $integrations);
        $this->assertStringContainsString("configKeys 'services.assemblyai'", $integrations);
        $this->assertStringNotContainsString('postmark', $integrations);
        $this->assertStringNotContainsString('secret', $integrations);
    }

    public function test_listeners_are_matched_only_when_the_events_source_is_on(): void
    {
        $this->project(['composer.lock' => $this->lock(['packbackbooks/lti-1p3-tool' => '6.0.0'])]);
        Event::listen('App\Events\AttemptFinished', ['App\Listeners\Lti\SendGrade', 'handle']);

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertStringNotContainsString('listenerEvents', $this->generated('integrations.c4'));

        config()->set('mercalli.sources.events', true);

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertStringContainsString("listenerEvents 'App\\\\Events\\\\AttemptFinished'", $this->generated('integrations.c4'));
    }

    public function test_a_configured_package_map_adds_an_integration(): void
    {
        $this->project(['composer.lock' => $this->lock(['acme/lms-client' => '1.0.0'])]);
        config()->set('mercalli.integrations', ['acme/lms-client' => 'Acme LMS']);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("acme_lms = system 'Acme LMS'", $this->generated('integrations.c4'));
    }

    public function test_ai_sdk_providers_that_the_app_code_names_become_ai_integrations(): void
    {
        $this->project([
            'composer.lock' => $this->lock([]),
            'app/Ai/Agents/QuizAgent.php' => "<?php\nuse Laravel\\Ai\\Enums\\Lab;\n#[Provider(Lab::OpenAI)]\nfinal class QuizAgent { public function eu() { return [Lab::Mistral, Lab::OpenAICompatible]; } }",
            'app/Support/Other.php' => "<?php\nfinal class Other { const X = 'Lab::Gemini'; }",
        ]);
        config()->set('services.openai', ['key' => 'openai-secret']);

        $this->command('mercalli:generate')->assertSuccessful();
        $integrations = $this->generated('integrations.c4');

        $this->assertStringContainsString("ai = container 'AI'", $integrations);
        $this->assertMatchesRegularExpression("/openai = system 'OpenAI' \\{\\s+#incident-ai\\s+style \\{\\s+color external\\s+icon tech:openai\\s+\\}\\s+metadata \\{\\s+access '[^']+'\\s+aiSdkProviders 'Lab::OpenAI'\\s+configKeys 'services.openai'/", $integrations);
        $this->assertStringContainsString("mistral = system 'Mistral'", $integrations);
        $this->assertStringContainsString("openai_compatible_endpoint = system 'OpenAI-compatible endpoint'", $integrations);
        $this->assertStringNotContainsString('Gemini', $integrations);
        $this->assertStringNotContainsString('openai-secret', $integrations);
    }

    public function test_known_vendors_get_their_category_name_and_incident_tag(): void
    {
        $this->project(['composer.lock' => $this->lock(['microsoft/azure-storage-blob' => '1.5.0'])]);
        config()->set('services.elevenlabs', ['key' => 'x']);
        config()->set('services.jw_player', ['key' => 'x']);

        $this->command('mercalli:generate')->assertSuccessful();
        $integrations = $this->generated('integrations.c4');

        $this->assertMatchesRegularExpression("/storage = container 'File storage' \\{\\s+style \\{\\s+color external\\s+\\}\\s+azure_blob_storage = system 'Azure Blob Storage' \\{\\s+#incident-storage/", implode("\n", $this->snapshot()));
        $this->assertMatchesRegularExpression("/elevenlabs = system 'ElevenLabs' \\{\\s+#incident-ai/", $integrations);
        $this->assertStringContainsString("video = container 'Video platforms'", $integrations);
        $this->assertStringContainsString("jw_player = system 'JW Player'", $integrations);
    }

    public function test_shared_storage_shows_on_l0_and_every_hosting_platform_uses_it(): void
    {
        $this->project(['composer.lock' => $this->lock(['microsoft/azure-storage-blob' => '1.5.0'])]);
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');

        $this->command('mercalli:generate')->assertSuccessful();
        $all = implode("\n", $this->snapshot());

        $this->assertMatchesRegularExpression('/view gen of gen \\{\\s+title \'[^\']+\'\\s+include \\*\\s+include gen.storage.azure_blob_storage\\s/', $this->generated('gen.c4'));
        $this->assertStringContainsString("gen.vapor.http_lambda -[data]-> gen.storage.azure_blob_storage 'reads/writes files'", $all);
        $this->assertStringContainsString("gen.cloud.app_compute -[data]-> gen.storage.azure_blob_storage 'reads/writes files'", $all);
        $this->assertStringContainsString("gen.vapor.queue_lambda -[data]-> gen.storage.azure_blob_storage 'reads/writes files'", $all);
        $this->assertStringContainsString("gen.cloud.workers -[data]-> gen.storage.azure_blob_storage 'reads/writes files'", $all);
    }

    public function test_configured_categories_win_over_the_built_in_ones(): void
    {
        $this->project(['composer.lock' => $this->lock([])]);
        config()->set('services', ['movir' => ['key' => 'x'], 'asr_aov' => ['key' => 'x'], 'stripe' => ['key' => 'x'], 'kuiper' => ['key' => 'x']]);
        config()->set('mercalli.integration_categories', ['Insurers' => ['Movir', 'asr_aov'], 'Billing' => ['Stripe']]);

        $this->command('mercalli:generate')->assertSuccessful();
        $integrations = $this->generated('integrations.c4');

        $this->assertMatchesRegularExpression("/insurers = container 'Insurers' \\{\\s+style \\{\\s+color external\\s+\\}\\s+asr_aov = system 'Asr Aov'.*movir = system 'Movir'/s", $integrations);
        $this->assertStringContainsString("gen.app -[request]-> gen.integrations.billing.stripe 'uses'", $this->generated('app.c4') . $integrations);
        $this->assertStringContainsString('gen.integrations.other.kuiper', $this->generated('app.c4') . $integrations);
        $this->assertStringNotContainsString('payments = container', $integrations);
    }

    public function test_an_integration_in_two_configured_categories_stops_the_run(): void
    {
        $this->project(['composer.lock' => $this->lock([])]);
        config()->set('mercalli.integration_categories', ['Insurers' => ['Movir'], 'Partners' => ['movir']]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain("puts 'movir' in both 'Insurers' and 'Partners'")
            ->assertFailed();
    }

    /**
     * @param  array<string, string>  $packages  name → version
     */
    private function lock(array $packages): string
    {
        $entries = array_map(static fn (string $name, string $version): array => ['name' => $name, 'version' => $version], array_keys($packages), $packages);

        return (string) json_encode(['packages' => $entries, 'packages-dev' => []], JSON_PRETTY_PRINT);
    }
}
