<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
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
        $this->assertStringContainsString("api_example_com_lti = component 'api.example.com/lti'", $app);
        $this->assertStringNotContainsString('launch', $app);
        $this->assertStringNotContainsString('Controller', $app);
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
        Route::get('api.example.com_lti/x', 'App\Http\Controllers\Lti\XController@show');
        Route::domain('api.example.com')->get('lti/y', 'App\Http\Controllers\Lti\YController@show');

        $this->command('mercalli:generate')
            ->expectsOutputToContain('both give the ID gen.app.http.api_example_com_lti')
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
