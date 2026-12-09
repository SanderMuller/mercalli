<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Presets\FixSteps;

final class FixStepsTest extends TestCase
{
    #[Test]
    public function slow_queries_after_a_deploy_check_the_database_before_a_rollback(): void
    {
        foreach ([FixSteps::vaporDatabase(), FixSteps::cloudDatabase()] as $steps) {
            $this->assertStringContainsString('whether a migration of that deploy still runs', $steps['database']);
            $this->assertStringContainsString('only when the impact is severe', $steps['database']);
            $this->assertStringNotContainsString('SLOW_AFTER_DEPLOY', $steps['database']);
        }
    }
}
