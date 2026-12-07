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
        $this->assertStringContainsString("gen.integrations.saml -> gen.app.http.saml 'calls'", $integrations);
        $this->assertStringContainsString("gen.app -> gen.integrations.saml 'uses'", $this->generated('app.c4') . $integrations);
        $this->assertStringNotContainsString('5.2.1', $integrations);
    }

    public function test_routes_of_an_integration_package_are_called_by_that_integration(): void
    {
        $this->project(['composer.lock' => $this->lock(['laravel/framework' => '12.0.0'])]);
        config()->set('mercalli.integrations', ['laravel/framework' => 'Payments']);
        Route::post('payments/webhook', Str::random(...));

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("gen.integrations.payments -> gen.app.http.package_laravel_framework 'calls'", $this->generated('integrations.c4'));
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
        $this->assertStringContainsString("gen.integrations.openid_connect -> gen.app.http.oidc 'calls'", $integrations);
        $this->assertStringContainsString("lti = system 'LTI'", $integrations);
        $this->assertStringContainsString("gen.integrations.lti -> gen.app.http.launch 'calls'", $integrations);
        $this->assertStringContainsString("xapi = system 'xAPI'", $integrations);
        $this->assertStringContainsString("namespaces 'App\\\\Services\\\\Xapi'", $integrations);
        $this->assertStringContainsString("assemblyai = system 'Assemblyai'", $integrations);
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

    /**
     * @param  array<string, string>  $packages  name → version
     */
    private function lock(array $packages): string
    {
        $entries = array_map(static fn (string $name, string $version): array => ['name' => $name, 'version' => $version], array_keys($packages), $packages);

        return (string) json_encode(['packages' => $entries, 'packages-dev' => []], JSON_PRETTY_PRINT);
    }
}
