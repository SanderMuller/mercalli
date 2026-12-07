<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Fixtures;

use Closure;
use Override;
use SanderMuller\Mercalli\Model\ArchitectureBuilder;
use SanderMuller\Mercalli\Sources\Source;

/** A source whose presence and contribution a test sets. */
final class FakeSource implements Source
{
    public static bool $isPresent = true;

    /** @var (Closure(ArchitectureBuilder): void)|null */
    public static ?Closure $contribute = null;

    public static function reset(): void
    {
        self::$isPresent = true;
        self::$contribute = null;
    }

    #[Override]
    public function key(): string
    {
        return 'fake';
    }

    #[Override]
    public function isPresent(): bool
    {
        return self::$isPresent;
    }

    #[Override]
    public function absentReason(): string
    {
        return 'no fake.yml';
    }

    #[Override]
    public function contribute(ArchitectureBuilder $builder): void
    {
        if (self::$contribute instanceof Closure) {
            (self::$contribute)($builder);
        }
    }
}
