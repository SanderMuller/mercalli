<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Exceptions\WriteFailed;
use SanderMuller\Mercalli\Generation\GeneratedDirectory;

final class GeneratedDirectoryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/mercalli-dir-' . bin2hex(random_bytes(6));
        mkdir("{$this->root}/victim", 0o777, true);
        file_put_contents("{$this->root}/victim/keep.txt", 'keep');
        mkdir("{$this->root}/architecture");
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->root);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function links(): iterable
    {
        yield 'the generated directory' => ['generated'];
        yield 'the old copy' => ['generated.mercalli-old'];
        yield 'the staging directory' => ['generated.mercalli-new'];
    }

    #[DataProvider('links')]
    public function test_a_symbolic_link_is_refused_and_its_target_stays_intact(string $link): void
    {
        symlink("{$this->root}/victim", "{$this->root}/architecture/{$link}");

        try {
            new GeneratedDirectory(new Filesystem())->replace("{$this->root}/architecture/generated", ['gen.c4' => 'model {}']);
            self::fail('Expected WriteFailed.');
        } catch (WriteFailed $writeFailed) {
            $this->assertStringContainsString('is a symbolic link', $writeFailed->getMessage());
        }

        $this->assertFileExists("{$this->root}/victim/keep.txt");
    }

    public function test_hidden_files_are_no_drift(): void
    {
        mkdir("{$this->root}/architecture/generated");
        file_put_contents("{$this->root}/architecture/generated/gen.c4", 'model {}');
        file_put_contents("{$this->root}/architecture/generated/.DS_Store", '');

        $drift = new GeneratedDirectory(new Filesystem())->drift("{$this->root}/architecture/generated", ['gen.c4' => 'model {}']);

        $this->assertTrue($drift->isEmpty());
    }
}
