<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Override;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\LikeC4\HandWrittenGuard;

final class HandWrittenGuardTest extends TestCase
{
    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/mercalli-guard-' . bin2hex(random_bytes(6));
        mkdir("{$this->path}/generated", 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->path);
    }

    public function test_tags_metadata_and_relations_on_generated_elements_are_allowed(): void
    {
        file_put_contents("{$this->path}/model.c4", <<<'C4'
            model {
              // gen = system 'commented out'
              note = actor 'Note' { description 'gen = system inside a string' }
              extend gen.vapor.database {
                #incident-database
                metadata { engine 'Aurora = MySQL' }
                metadata {
                  owner 'platform team'
                }
                -> note 'pages'
              }
              gen.app -> note 'notifies'
            }
            C4);

        $this->assertSame([], $this->violations());
    }

    public function test_an_element_declared_kind_first_inside_extend_gen_is_a_violation(): void
    {
        file_put_contents("{$this->path}/model.c4", "model {\n  extend gen.app {\n    component extra 'Extra'\n  }\n}\n");

        $violations = $this->violations();

        $this->assertCount(1, $violations);
        $this->assertStringContainsString("'extra' is defined inside the generated namespace", $violations[0]);
    }

    public function test_an_element_defined_inside_extend_gen_is_a_violation(): void
    {
        file_put_contents("{$this->path}/model.c4", "model {\n  extend gen.vapor {\n    redis = database 'Redis'\n  }\n}\n");

        $violations = $this->violations();

        $this->assertCount(1, $violations);
        $this->assertStringStartsWith("model.c4:3: 'redis' is defined inside the generated namespace", $violations[0]);
    }

    public function test_a_top_level_gen_element_and_a_gen_view_are_violations(): void
    {
        file_put_contents("{$this->path}/model.c4", "model {\n  gen = system 'Mine'\n}\nviews {\n  view gen_mine {\n    include *\n  }\n}\n");

        $this->assertSame([
            "model.c4:2: 'gen' is reserved for generated elements.",
            "model.c4:5: View ID 'gen_mine' uses the reserved 'gen_' prefix.",
        ], $this->violations());
    }

    public function test_a_hand_written_index_view_is_a_violation(): void
    {
        file_put_contents("{$this->path}/model.c4", "views {\n  view index {\n    include *\n  }\n}\n");

        $this->assertSame(["model.c4:2: View 'index' is the generated Start here view. Give the hand-written view another ID, for example 'context'."], $this->violations());
    }

    public function test_generated_files_are_not_scanned(): void
    {
        file_put_contents("{$this->path}/generated/gen.c4", "model {\n  gen = system 'App'\n}\n");

        $this->assertSame([], $this->violations());
    }

    /**
     * @return list<string>
     */
    private function violations(): array
    {
        return new HandWrittenGuard(new Filesystem())->violations($this->path, "{$this->path}/generated");
    }
}
