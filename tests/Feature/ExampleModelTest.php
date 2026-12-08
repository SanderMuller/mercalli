<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\MercalliConfig;
use SanderMuller\Mercalli\Tests\TestCase;

/**
 * The committed example model in examples/basic must match what the generator produces for the
 * fixture project in examples/basic/project plus the routes and tasks below.
 * Regenerate it with UPDATE_EXAMPLE=1 vendor/bin/phpunit --filter ExampleModelTest.
 */
final class ExampleModelTest extends TestCase
{
    private const string EXAMPLE = __DIR__ . '/../../examples/basic';

    public function test_committed_example_matches_the_generator(): void
    {
        config()->set('mercalli.path', self::EXAMPLE);
        config()->set('mercalli.hosting.primary', 'vapor');
        config()->set('mercalli.hosting.secondary', 'laravel-cloud');
        config()->set('mercalli.vapor.region', 'eu-west-1');
        config()->set('services', ['mollie' => ['key' => 'example-key']]);
        config()->set('filesystems.disks', [
            'local' => ['driver' => 'local', 'root' => self::EXAMPLE . '/project/storage/app'],
            'exports' => ['driver' => 's3', 'bucket' => 'example-exports'],
            'elastic-file-system' => ['driver' => 'local', 'root' => '/mnt/local'],
        ]);

        app()->setBasePath(self::EXAMPLE . '/project');
        app()->useAppPath(self::EXAMPLE . '/project/app');

        Route::setRoutes(new RouteCollection());
        Route::get('/', 'App\\Http\\Controllers\\HomeController@index');
        Route::post('saml/acs', 'App\\Http\\Controllers\\Saml\\AssertionController@consume');
        Route::post('lti/launch', 'App\\Http\\Controllers\\Lti\\LaunchController@launch');
        Route::post('webhooks/mollie', 'App\\Http\\Controllers\\Webhooks\\MollieController@handle');
        Route::domain('api.example.com')->get('v2/videos', 'App\\Http\\Controllers\\Api\\VideoController@index');
        resolve(Schedule::class)->command('reports:send')->dailyAt('06:00');
        resolve(Schedule::class)->command('model:prune')->daily();

        $config = MercalliConfig::fromRepository(config());

        $files = resolve(Generator::class)->generate($config)->files;
        $directory = resolve(GeneratedDirectory::class);

        if (getenv('UPDATE_EXAMPLE') === '1') {
            $directory->replace($config->generatedPath(), $files);
        }

        $drift = $directory->drift($config->generatedPath(), $files);

        $this->assertTrue($drift->isEmpty(), 'examples/basic/generated is stale; run UPDATE_EXAMPLE=1 vendor/bin/phpunit --filter ExampleModelTest. Drift: ' . json_encode($drift));
    }
}
