<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;

final class IncidentCatalogTest extends TestCase
{
    public function test_defaults_include_failover_only_with_a_secondary_platform(): void
    {
        $this->assertArrayNotHasKey('failover', IncidentCatalog::fromConfig([], hasFailover: false)->categories);
        $this->assertArrayHasKey('failover', IncidentCatalog::fromConfig([], hasFailover: true)->categories);
    }

    public function test_config_adds_changes_and_removes_categories(): void
    {
        $catalog = IncidentCatalog::fromConfig([
            'sso' => ['title' => 'Authentication / SSO', 'symptoms' => 'SAML login fails', 'related_flows' => ['http_request']],
            'queue' => ['checks' => 'Horizon dashboard'],
            'cache' => false,
        ], hasFailover: false);

        $this->assertSame('Authentication / SSO', $catalog->categories['sso']->title);
        $this->assertSame('incident-sso', $catalog->categories['sso']->tag());
        $this->assertSame('Horizon dashboard', $catalog->categories['queue']->checks);
        $this->assertSame('Queue', $catalog->categories['queue']->title);
        $this->assertArrayNotHasKey('cache', $catalog->categories);
    }

    public function test_a_new_category_needs_a_title_and_symptoms(): void
    {
        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage('mercalli.incidents.sso needs a title and symptoms');

        IncidentCatalog::fromConfig(['sso' => ['title' => 'SSO']], hasFailover: false);
    }

    public function test_unknown_keys_are_rejected(): void
    {
        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage('unknown keys: whereToLook');

        IncidentCatalog::fromConfig(['queue' => ['whereToLook' => 'x']], hasFailover: false);
    }

    public function test_a_slug_must_be_kebab_case(): void
    {
        $this->expectException(InvalidConfig::class);

        IncidentCatalog::fromConfig(['Single Sign On' => ['title' => 'SSO', 'symptoms' => 'x']], hasFailover: false);
    }
}
