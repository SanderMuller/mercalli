<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature\Sources;

use SanderMuller\Mercalli\Tests\TestCase;

final class DisksSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('mercalli.sources', ['disks' => true]);
    }

    public function test_disks_outside_the_project_become_storage_elements_without_their_settings(): void
    {
        config()->set('filesystems.disks', [
            'exports' => ['driver' => 's3', 'bucket' => 'local-bucket-name', 'key' => 'key-secret', 'secret' => 'secret-secret'],
            'elastic-file-system' => ['driver' => 'local', 'root' => '/mnt/local'],
            'local' => ['driver' => 'local', 'root' => storage_path('app')],
            'scratch' => ['driver' => 'local', 'root' => '/tmp/scratch'],
            'relative' => ['driver' => 'local', 'root' => 'storage/app'],
            'partner' => ['driver' => 'sftp', 'host' => 'sftp.example.com', 'password' => 'sftp-secret'],
        ]);

        $this->command('mercalli:generate')->assertSuccessful();
        $app = $this->generated('app.c4');

        $this->assertStringContainsString("exports = storage 'exports'", $app);
        $this->assertStringContainsString("technology 'S3'", $app);
        $this->assertStringContainsString("elastic-file-system = storage 'elastic-file-system'", $app);
        $this->assertStringContainsString("root '/mnt/local'", $app);
        $this->assertStringContainsString("partner = storage 'partner'", $app);
        $this->assertStringNotContainsString('local = storage', $app);
        $this->assertStringNotContainsString('scratch', $app);
        $this->assertStringNotContainsString('relative', $app);

        foreach (['local-bucket-name', 'key-secret', 'secret-secret', 'sftp.example.com', 'sftp-secret'] as $value) {
            $this->assertStringNotContainsString($value, $app);
        }
    }

    public function test_only_project_disks_are_reported_as_absent(): void
    {
        config()->set('filesystems.disks', ['local' => ['driver' => 'local', 'root' => storage_path('app')]]);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('the app has no disks outside the project')
            ->assertSuccessful();
    }
}
