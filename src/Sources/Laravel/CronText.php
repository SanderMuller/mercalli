<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Laravel;

/**
 * A cron expression in words, for the common patterns of the Laravel scheduler. Any other
 * expression stays as it is, because a wrong translation is worse than none.
 */
final class CronText
{
    private const array DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** @param  string  $timezone  the timezone of the task: shown with a clock time, because it differs per task */
    public static function of(string $expression, string $timezone): string
    {
        if (preg_match('/^\* \* \* \* \* every (\d+)s$/', $expression, $match) === 1) {
            return $match[1] === '1' ? 'every second' : "every {$match[1]} seconds";
        }

        $other = "on `{$expression}` ({$timezone})";

        if (preg_match('/^(\S+) (\S+) (\S+) (\S+) (\S+)$/', $expression, $match) !== 1) {
            return $other;
        }

        [, $minute, $hour, $day, $month, $weekday] = $match;
        $time = ctype_digit($minute) && ctype_digit($hour) ? sprintf('%02d:%02d (%s)', (int) $hour, (int) $minute, $timezone) : null;

        return match (true) {
            $month !== '*' => $other,
            $time !== null && $day === '*' && $weekday === '*' => "daily at {$time}",
            $time !== null && $day === '*' && ctype_digit($weekday) && isset(self::DAYS[(int) $weekday]) => 'every ' . self::DAYS[(int) $weekday] . " at {$time}",
            $time !== null && $day === '*' && $weekday === '1-5' => "every weekday at {$time}",
            $time !== null && ctype_digit($day) && $weekday === '*' => "monthly on day {$day} at {$time}",
            $day !== '*' || $weekday !== '*' => $other,
            $hour === '*' => self::minutes($minute) ?? $other,
            ctype_digit($minute) && ($hours = self::step($hour, 24)) !== null => $hours === 1 ? self::hourly($minute) : "every {$hours} hours" . self::past($minute),
            default => $other,
        };
    }

    private static function minutes(string $minute): ?string
    {
        if (ctype_digit($minute)) {
            return self::hourly($minute);
        }

        return match ($step = $minute === '*' ? 1 : self::step($minute, 60)) {
            null => null,
            1 => 'every minute',
            default => "every {$step} minutes",
        };
    }

    private static function hourly(string $minute): string
    {
        return 'every hour' . self::past($minute);
    }

    private static function past(string $minute): string
    {
        return (int) $minute === 0 ? '' : sprintf(' at :%02d', (int) $minute);
    }

    /** The step of a field like "every 15". Null when it does not divide the range: then the last interval is shorter. */
    private static function step(string $field, int $range): ?int
    {
        return preg_match('#^\*/([1-9]\d?)$#', $field, $match) === 1 && $range % (int) $match[1] === 0 ? (int) $match[1] : null;
    }
}
