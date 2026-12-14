<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use SanderMuller\Mercalli\Tests\TestCase;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Secrets in hook arguments, build commands, URLs, schedule arguments and config values must never
 * reach the generated model or the built viewer.
 */
final class SecretLeakTest extends TestCase
{
    private const string BINARY = __DIR__ . '/../../../node_modules/.bin/likec4';

    private const array SECRETS = ['hook-secret', 'build-secret', 'url-secret', 'schedule-secret', 'config-secret', 'quoted-secret', 'exec-secret'];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['vapor' => true, 'routes' => true, 'schedule' => true, 'events' => true, 'integrations' => true]);
        config()->set('services', ['mollie' => ['key' => 'config-secret', 'webhook' => 'https://user:config-secret@example.com']]);
        Route::setRoutes(new RouteCollection());
        Route::post('mollie/webhook', 'App\Http\Controllers\Mollie\WebhookController@handle');
        resolve(Schedule::class)->command('sync:lms --api-key=schedule-secret')->hourly();
        resolve(Schedule::class)->command('reports:send --password schedule-secret "\'--schedule-secret\'"', ['schedule-secret', '--msg' => "it's --schedule-secret"])->daily();
        resolve(Schedule::class)->exec('TOKEN="Bearer exec-secret" ./sync.sh')->daily();

        $this->project([
            'composer.lock' => (string) json_encode(['packages' => [['name' => 'mollie/laravel-mollie', 'version' => '3.0.0']]]),
            'vapor.yml' => <<<'YAML'
                environments:
                  production:
                    domain: app.example.com
                    build:
                      - 'COMPOSER_AUTH=build-secret composer install'
                      - 'TOKEN="Bearer quoted-secret" ./notify.sh'
                      - 'curl -s https://build.example.com/notify?token=url-secret'
                    deploy:
                      - 'php artisan migrate --force --password=hook-secret'
                      - 'php artisan cache:warm "hook-secret"'
                YAML,
        ]);
    }

    public function test_no_secret_reaches_the_generated_model(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();
        $model = implode("\n", $this->snapshot());

        $this->assertStringContainsString("deployHooks 'migrate, cache:warm'", $model);
        $this->assertStringContainsString("command 'reports:send --password … --msg=…'", $model);

        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $model);
        }
    }

    public function test_no_secret_reaches_the_built_viewer(): void
    {
        if (! is_executable(self::BINARY) || new ExecutableFinder()->find('node') === null) {
            self::markTestSkipped('Needs Node.js on the PATH and `npm ci`.');
        }

        config()->set('mercalli.likec4.binary', realpath(self::BINARY));
        $output = "{$this->workspace}/viewer";

        $this->command('mercalli:generate')->assertSuccessful();
        $this->command('mercalli:build', ['--output' => $output])->assertSuccessful();
        $html = file_get_contents("{$output}/map.html") . file_get_contents("{$output}/index.html") . file_get_contents("{$output}/incident.html");

        $this->assertStringContainsString('cache:warm', $html);

        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }
}
