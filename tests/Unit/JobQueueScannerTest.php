<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Sources\Vapor\JobQueueScanner;
use SanderMuller\Mercalli\Tests\Fixtures\Queue;

final class JobQueueScannerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/mercalli-jobs-' . bin2hex(random_bytes(6));
        mkdir("{$this->directory}/Jobs/Mail", 0o777, true);
        mkdir("{$this->directory}/Jobs/Speech", 0o777, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_it_maps_literal_and_enum_queues_to_job_families_and_skips_jobs_without_a_queue(): void
    {
        $this->job('Jobs/Mail/SendDigest.php', 'App\Jobs\Mail', "public \$queue = 'mail';");
        $this->job('Jobs/Mail/SendReceipt.php', 'App\Jobs\Mail', "public function __construct() { \$this->onQueue('mail'); }");
        $this->job('Jobs/Speech/Synthesize.php', 'App\Jobs\Speech', 'public function __construct() { $this->onQueue(Queue::Speech); }', 'use ' . Queue::class . ';');
        $this->job('Jobs/Mail/Unqueued.php', 'App\Jobs\Mail', '');
        file_put_contents("{$this->directory}/Jobs/NotAJob.php", "<?php\nfinal class NotAJob { public \$queue = 'ignored'; }");

        $families = new JobQueueScanner(new Filesystem())->scan($this->directory, 'App\\');

        $this->assertSame(['mail' => ['Jobs\Mail'], 'tts' => ['Jobs\Speech']], $families);
    }

    public function test_fully_qualified_and_aliased_enums_resolve_and_a_dispatched_job_does_not_count(): void
    {
        $this->job('Jobs/Speech/Synthesize.php', 'App\Jobs\Speech', 'public function __construct() { $this->onQueue(\\' . Queue::class . '::Speech); }');
        $this->job('Jobs/Mail/SendDigest.php', 'App\Jobs\Mail', 'public function __construct() { $this->onQueue(Queues::Speech); }', 'use ' . Queue::class . ' as Queues;');
        $this->job('Jobs/Mail/Report.php', 'App\Jobs\Mail', "public function handle() { Other::dispatch()->onQueue('stats'); }");
        $this->job('Jobs/Mail/Old.php', 'App\Jobs\Mail', "// \$this->onQueue('legacy');\n/* public \$queue = 'legacy'; */");

        $families = new JobQueueScanner(new Filesystem())->scan($this->directory, 'App\\');

        $this->assertSame(['tts' => ['Jobs\Mail', 'Jobs\Speech']], $families);
    }

    public function test_a_missing_directory_gives_no_families(): void
    {
        $this->assertSame([], new JobQueueScanner(new Filesystem())->scan("{$this->directory}/missing", 'App\\'));
    }

    private function job(string $path, string $namespace, string $body, string $use = ''): void
    {
        file_put_contents("{$this->directory}/{$path}", <<<PHP
            <?php
            namespace {$namespace};
            use Illuminate\\Contracts\\Queue\\ShouldQueue;
            {$use}
            final class Job implements ShouldQueue { {$body} }
            PHP);
    }
}
