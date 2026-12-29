<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use SanderMuller\Mercalli\Tests\TestCase;

final class RoutesSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['routes' => true]);
        Route::setRoutes(new RouteCollection());
    }

    public function test_without_routes_the_source_is_reported(): void
    {
        $this->command('mercalli:generate')
            ->expectsOutputToContain('the app has no routes')
            ->assertSuccessful();
    }

    public function test_routes_are_grouped_by_host_and_first_segment(): void
    {
        Route::get('/', 'App\Http\Controllers\HomeController@index');
        Route::get('lti/launch', 'App\Http\Controllers\Lti\LaunchController@launch');
        Route::post('lti/grades', 'App\Http\Controllers\Lti\GradeController@store');
        Route::domain('api.example.com')->get('lti/jwks', 'App\Http\Controllers\Api\JwksController@show');

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("http = component 'HTTP entry points'", $app);
        $this->assertStringContainsString("root = component '/'", $app);
        $this->assertStringContainsString("lti = component '/lti'", $app);
        $this->assertMatchesRegularExpression("/host_api = component 'api\\.\\*' \\{.*?lti = component 'api\\.\\*\\/lti'/s", $app);
        $this->assertStringNotContainsString('example.com', $app);
        $this->assertStringNotContainsString('launch', $app);
        $this->assertStringNotContainsString('Controller', $app);
    }

    public function test_routes_of_a_package_are_grouped_by_package_name_and_never_by_uri(): void
    {
        Route::get('livewire-4aeeedbb/update', Str::random(...));
        Route::get('storage/{path}', Str::random(...));
        Route::get('tools', 'Spatie\LaravelPackageTools\Package@name');
        Route::get('shops', 'App\Http\Controllers\ShopController@index');
        Route::get('shops/flux.js', Str::random(...));
        Route::get('docs', static fn (): string => 'declared by the app');
        Route::domain('laravel')->get('framework', 'App\Http\Controllers\FrameworkController@show');

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("packages = component 'Package routes'", $app);
        $this->assertStringContainsString("laravel_framework = component 'laravel/framework'", $app);
        $this->assertStringContainsString("spatie_laravel-package-tools = component 'spatie/laravel-package-tools'", $app);
        $this->assertStringNotContainsString('livewire', $app);
        $this->assertStringNotContainsString('storage', $app);
        $this->assertStringContainsString("shops = component '/shops'", $app);
        $this->assertStringContainsString("docs = component '/docs'", $app);
    }

    public function test_a_long_list_of_routes_gets_the_smallest_cards_without_the_host(): void
    {
        foreach (range(1, 12) as $number) {
            Route::domain('api.example.com')->get("v{$number}/orders", 'App\Http\Controllers\OrderController@index');
            Route::domain('shop.example.com')->get("v{$number}/orders", 'App\Http\Controllers\OrderController@index');
        }

        Route::domain('shop.example.com')->get('/', 'App\Http\Controllers\HomeController@index');

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("v1 = component 'shop.*/v1'", $app);
        $this->assertStringContainsString("include gen.app.http.host_shop.v1 with { title '/v1' }", $app);
        $this->assertStringContainsString("include gen.app.http.host_shop.root with { title '/' }", $app);
        $this->assertMatchesRegularExpression('/style gen\\.app\\.http\\.host_shop\\.\\* \\{\n\\s+size xsmall\n/', $app);
        $this->assertStringNotContainsString('gen.app.http.host_api.v1 with', $app);
        $this->assertStringNotContainsString('style gen.app.http.host_api.*', $app);
    }

    public function test_cached_routes_stop_the_run_with_a_clear_message(): void
    {
        Route::get('storage/{path}', ['uses' => 'O:47:"Laravel\SerializableClosure\SerializableClosure":0:{}']);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('The routes are cached (route:cache). Run route:clear first')
            ->assertFailed();
    }

    public function test_routes_of_a_dev_package_are_left_out(): void
    {
        Route::get('_testbench/setup', 'Orchestra\Testbench\TestCase@setUp');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('the app has no routes')
            ->assertSuccessful();
    }

    public function test_view_redirect_and_livewire_page_routes_stay_app_routes(): void
    {
        Route::view('pricing', 'welcome');
        Route::redirect('settings', 'settings/profile');
        Route::get('dashboard', ['uses' => Str::class . '@random', 'livewire_component' => 'App\Livewire\Dashboard']);

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("pricing = component '/pricing'", $app);
        $this->assertStringContainsString("settings = component '/settings'", $app);
        $this->assertStringContainsString("dashboard = component '/dashboard'", $app);
    }

    public function test_the_same_routes_on_another_base_domain_give_no_drift(): void
    {
        Route::domain('api.example.com')->get('v2/videos', 'App\Http\Controllers\Api\VideoController@index');
        Route::domain('studio.example.com')->get('dashboard', 'App\Http\Controllers\DashboardController@index');
        $this->command('mercalli:generate')->assertSuccessful();

        Route::setRoutes(new RouteCollection());
        Route::domain('api.example.test')->get('v2/videos', 'App\Http\Controllers\Api\VideoController@index');
        Route::domain('studio.example.test')->get('dashboard', 'App\Http\Controllers\DashboardController@index');

        $this->command('mercalli:check')->assertSuccessful();
    }

    public function test_a_new_route_inside_a_group_gives_no_drift(): void
    {
        Route::get('lti/launch', 'App\Http\Controllers\Lti\LaunchController@launch');
        $this->command('mercalli:generate')->assertSuccessful();

        Route::get('lti/deep-link', 'App\Http\Controllers\Lti\DeepLinkController@show');

        $this->command('mercalli:check')->assertSuccessful();
    }

    public function test_two_groups_with_the_same_id_stop_the_run_and_name_both(): void
    {
        Route::get('lti.v1/x', 'App\Http\Controllers\Lti\XController@show');
        Route::get('lti_v1/y', 'App\Http\Controllers\Lti\YController@show');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('both give the ID gen.app.http.lti_v1')
            ->assertFailed();
    }

    public function test_a_controller_namespace_change_gives_no_drift_in_the_group(): void
    {
        Route::get('lti/launch', 'App\Http\Controllers\Lti\LaunchController@launch');
        $this->command('mercalli:generate')->assertSuccessful();

        Route::setRoutes(new RouteCollection());
        Route::get('lti/launch', 'App\Http\Controllers\Learning\LaunchController@launch');

        $this->command('mercalli:check')->assertSuccessful();
    }
}
