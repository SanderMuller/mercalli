<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Sources\CommandName;

final class CommandNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function commands(): iterable
    {
        yield 'artisan with options' => ['php artisan migrate --force', 'migrate'];
        yield 'quoted artisan from the scheduler' => ["'/usr/bin/php' 'artisan' reports:send --token=secret", 'reports:send'];
        yield 'env assignment before the binary' => ['COMPOSER_AUTH=secret composer install', 'composer'];
        yield 'absolute binary with arguments' => ['/usr/bin/backup --password secret', 'backup'];
        yield 'quoted env value with a space' => ['TOKEN="Bearer ghp_SECRET123" ./notify.sh', 'notify.sh'];
        yield 'single-quoted env value with a space' => ["API_KEY='abc def-SECRET' node scripts/x.js", 'node'];
        yield 'env prefix' => ['env APP_ENV=production php artisan optimize', 'optimize'];
        yield 'name outside the allowed characters' => ['deploy;curl evil', 'command'];
        yield 'php binary path with a space' => ["'/Users/me/Library/Application Support/Herd/bin/php85' 'artisan' reports:send", 'reports:send'];
        yield 'artisan as an argument of another command' => ['bash deploy.sh artisan example-token', 'bash'];
        yield 'empty line' => ['', 'command'];
    }

    #[DataProvider('commands')]
    public function test_it_keeps_only_the_command_name(string $line, string $expected): void
    {
        $this->assertSame($expected, CommandName::of($line));
    }
}
