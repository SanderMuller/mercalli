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

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function commandsWithOptions(): iterable
    {
        yield 'artisan without arguments' => ["'/usr/bin/php' 'artisan' reports:send", 'reports:send'];
        yield 'artisan option without a value' => ["'/usr/bin/php' 'artisan' site-stats:generate --dispatch", 'site-stats:generate --dispatch'];
        yield 'artisan option with a value' => ["'/usr/bin/php' 'artisan' reports:send --token=secret --force", 'reports:send --token=… --force'];
        yield 'artisan option value after a space' => ["'/usr/bin/php' 'artisan' db:backup --password secret", 'db:backup --password …'];
        yield 'quoted artisan option value with a space' => ["'/usr/bin/php' 'artisan' reports:send --queue='low priority'", 'reports:send --queue=…'];
        yield 'artisan arguments' => ["'/usr/bin/php' 'artisan' tenant:sync acme secret --force", 'tenant:sync … --force'];
        yield 'artisan short option with its value' => ["'/usr/bin/php' 'artisan' mail:send -psecret", 'mail:send …'];
        yield 'artisan arguments after a double dash' => ["'/usr/bin/php' 'artisan' reports:send -- --secret", 'reports:send -- …'];
        yield 'artisan option name that starts with a digit' => ["'/usr/bin/php' 'artisan' auth:check --2fa", 'auth:check --2fa'];
        yield 'quotes inside a quoted argument' => ["'/usr/bin/php' 'artisan' reports:send \"'--secret'\"", 'reports:send …'];
        yield 'escaped double dash' => ["'/usr/bin/php' 'artisan' reports:send \\-\\- --secret", 'reports:send -- …'];
        yield 'newline before another command' => ["'/usr/bin/php' 'artisan' reports:send --force\nother --secret", 'reports:send …'];
        yield 'shell comment' => ["'/usr/bin/php' 'artisan' reports:send --force # --secret", 'reports:send …'];
        yield 'command substitution' => ["'/usr/bin/php' 'artisan' reports:send $(echo --secret )", 'reports:send …'];
        yield 'artisan option before the name' => ["'/usr/bin/php' 'artisan' --env=secret reports:send", 'reports:send --env=…'];
        yield 'escaped double quote inside a value' => ["'/usr/bin/php' 'artisan' reports:send --msg=\"a \\\" --secret\"", 'reports:send --msg=…'];
        yield 'escaped space inside a value' => ["'/usr/bin/php' 'artisan' reports:send --msg=a\\ --secret", 'reports:send --msg=…'];
        yield 'value with a quote as the scheduler escapes it' => ["'/usr/bin/php' 'artisan' reports:send --msg='it'\\''s --secret' --force", 'reports:send --msg=… --force'];
        yield 'two runs of arguments' => ["'/usr/bin/php' 'artisan' tenant:sync a b --force c d --dry-run", 'tenant:sync … --force … --dry-run'];
        yield 'quote without its pair' => ["'/usr/bin/php' 'artisan' reports:send --msg=\"a --secret", 'reports:send …'];
        yield 'shell command with options' => ['/usr/bin/backup --verbose --password=secret', 'backup …'];
        yield 'shell command without arguments' => ['/usr/bin/backup', 'backup'];
    }

    #[DataProvider('commandsWithOptions')]
    public function test_it_keeps_the_option_names_of_an_artisan_command_and_no_values(string $line, string $expected): void
    {
        $this->assertSame($expected, CommandName::withOptions($line));
    }
}
