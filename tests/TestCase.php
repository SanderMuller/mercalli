<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Testing\PendingCommand;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Override;
use SanderMuller\Mercalli\MercalliServiceProvider;

abstract class TestCase extends Orchestra
{
    protected string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = sys_get_temp_dir() . '/mercalli-test-' . bin2hex(random_bytes(6));
        mkdir($this->workspace . '/architecture', 0o777, true);
        config()->set('mercalli.path', "{$this->workspace}/architecture");
        config()->set('mercalli.name', 'Sample App');
        config()->set('mercalli.likec4.binary');
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->workspace);
        parent::tearDown();
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, MercalliServiceProvider::class];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    protected function generatedPath(): string
    {
        return "{$this->workspace}/architecture/generated";
    }

    /**
     * Points the app at a fixture project in the workspace, with these files (path → contents).
     *
     * @param  array<string, string>  $files
     */
    protected function project(array $files = []): string
    {
        $root = "{$this->workspace}/project";

        foreach ([...$files, 'app/.gitkeep' => ''] as $path => $contents) {
            if (! is_dir(dirname("{$root}/{$path}"))) {
                mkdir(dirname("{$root}/{$path}"), 0o777, true);
            }

            file_put_contents("{$root}/{$path}", $contents);
        }

        app()->setBasePath($root);
        app()->useAppPath("{$root}/app");

        return $root;
    }

    protected function generated(string $file): string
    {
        return (string) file_get_contents("{$this->generatedPath()}/{$file}");
    }

    /**
     * @return array<string, string> file → contents of every generated file
     */
    protected function snapshot(): array
    {
        $snapshot = [];

        $files = glob("{$this->generatedPath()}/*.c4");

        foreach ($files === false ? [] : $files as $file) {
            $snapshot[basename($file)] = (string) file_get_contents($file);
        }

        return $snapshot;
    }
}
