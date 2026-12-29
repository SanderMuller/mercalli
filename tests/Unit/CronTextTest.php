<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Sources\Laravel\CronText;

final class CronTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function expressions(): iterable
    {
        yield 'every second' => ['* * * * * every 1s', 'every second'];
        yield 'every 30 seconds' => ['* * * * * every 30s', 'every 30 seconds'];
        yield 'every minute' => ['* * * * *', 'every minute'];
        yield 'every minute as a step' => ['*/1 * * * *', 'every minute'];
        yield 'every 15 minutes' => ['*/15 * * * *', 'every 15 minutes'];
        yield 'hourly' => ['0 * * * *', 'every hour'];
        yield 'hourly past the hour' => ['5 * * * *', 'every hour at :05'];
        yield 'every 3 hours' => ['0 */3 * * *', 'every 3 hours'];
        yield 'every 6 hours past the hour' => ['20 */6 * * *', 'every 6 hours at :20'];
        yield 'daily' => ['45 3 * * *', 'daily at 03:45 (Europe/Amsterdam)'];
        yield 'weekly' => ['0 8 * * 1', 'every Monday at 08:00 (Europe/Amsterdam)'];
        yield 'weekly on day 7' => ['0 8 * * 7', 'every Sunday at 08:00 (Europe/Amsterdam)'];
        yield 'monthly' => ['0 0 1 * *', 'monthly on day 1 at 00:00 (Europe/Amsterdam)'];
        yield 'step that does not divide the hour' => ['*/7 * * * *', 'on `*/7 * * * *` (Europe/Amsterdam)'];
        yield 'step that does not divide the day' => ['0 */5 * * *', 'on `0 */5 * * *` (Europe/Amsterdam)'];
        yield 'every minute of a stepped hour' => ['* */3 * * *', 'on `* */3 * * *` (Europe/Amsterdam)'];
        yield 'twice daily' => ['0 1,13 * * *', 'on `0 1,13 * * *` (Europe/Amsterdam)'];
        yield 'weekdays' => ['0 8 * * 1-5', 'every weekday at 08:00 (Europe/Amsterdam)'];
        yield 'some days of the week' => ['0 8 * * 1,3', 'on `0 8 * * 1,3` (Europe/Amsterdam)'];
        yield 'day of the month or of the week' => ['0 0 1 * 1', 'on `0 0 1 * 1` (Europe/Amsterdam)'];
        yield 'yearly' => ['0 0 1 1 *', 'on `0 0 1 1 *` (Europe/Amsterdam)'];
    }

    #[DataProvider('expressions')]
    public function test_a_common_expression_reads_as_words_and_any_other_stays_as_it_is(string $expression, string $text): void
    {
        $this->assertSame($text, CronText::of($expression, 'Europe/Amsterdam'));
    }
}
