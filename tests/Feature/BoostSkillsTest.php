<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use SanderMuller\BoostCore\Discovery\VendorScanner;
use SanderMuller\BoostCore\Skills\FrontmatterParser;
use SanderMuller\BoostCore\Skills\Skill;
use SanderMuller\BoostCore\Skills\SkillLoader;
use SanderMuller\BoostCore\Sync\InstalledPackages;
use SanderMuller\BoostCore\Sync\PackageInfo;
use SanderMuller\Mercalli\Tests\TestCase;

/**
 * The shipped skills as boost-core sees them in a consumer that allowlists this package: the same
 * discovery and loading `vendor/bin/boost sync` runs.
 */
final class BoostSkillsTest extends TestCase
{
    private const string PACKAGE_ROOT = __DIR__ . '/../..';

    public function test_boost_discovers_and_loads_the_three_skills(): void
    {
        $skills = $this->skills();

        $this->assertSame(['mercalli-setup', 'mercalli-triage', 'mercalli-update'], array_keys($skills));

        foreach ($skills as $skill) {
            $this->assertNotSame('', trim((string) $skill->description), "{$skill->name} has no description");
            $this->assertSame('sandermuller/mercalli', $skill->sourceVendor);
        }

        $this->assertTrue($skills['mercalli-setup']->frontmatter['disable-model-invocation'] ?? false, 'setup must be invoke-only');
    }

    public function test_the_skills_name_only_commands_that_exist(): void
    {
        $commands = array_keys(Artisan::all());

        foreach ($this->skills() as $skill) {
            preg_match_all('/mercalli:[a-z-]+/', $skill->body, $matches);

            foreach (array_unique($matches[0]) as $command) {
                $this->assertContains($command, $commands, "{$skill->name} names the unknown command {$command}");
            }
        }
    }

    public function test_update_names_its_triggers_and_triage_follows_the_contract(): void
    {
        $skills = $this->skills();
        $update = "{$skills['mercalli-update']->description}\n{$skills['mercalli-update']->body}";

        foreach (['vapor.yml', 'queues', 'schedule', 'route groups', 'integrations', 'deploy hooks', 'incident catalog', 'mercalli:validate', 'extend'] as $trigger) {
            $this->assertStringContainsString($trigger, $update);
        }

        $triage = $skills['mercalli-triage']->body;

        foreach (['kind:incidentCategory', 'search-element', 'read-element', 'query-by-tags', 'checks', 'whereToLook', 'relatedFlows', 'highlightViews', 'incidentTag'] as $step) {
            $this->assertStringContainsString($step, $triage);
        }
    }

    /**
     * @return array<string, Skill> sorted by name
     */
    private function skills(): array
    {
        $root = (string) realpath(self::PACKAGE_ROOT);
        $scanner = new VendorScanner(new InstalledPackages(['sandermuller/mercalli' => new PackageInfo('sandermuller/mercalli', 'dev-main', $root)]));
        $vendors = iterator_to_array($scanner->discover(), false);

        $this->assertCount(1, $vendors);
        $this->assertSame("{$root}/resources/boost/skills", $vendors[0]->skillsPath);

        $errors = [];
        $warnings = [];
        $skills = [];

        foreach (new SkillLoader(new FrontmatterParser())->load($vendors[0]->skillsPath, 'sandermuller/mercalli', errors: $errors, warnings: $warnings) as $skill) {
            $skills[$skill->name] = $skill;
        }

        $this->assertSame([], [...$errors, ...$warnings]);
        ksort($skills);

        return $skills;
    }
}
