<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Exceptions\InvalidModel;
use SanderMuller\Mercalli\Model\Id;

final class IdTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function slugs(): iterable
    {
        yield 'kept as is' => ['ttsRealtime', 'ttsRealtime'];
        yield 'dash kept' => ['ai-chat', 'ai-chat'];
        yield 'spaces and dots' => ['api.example.com /v2', 'api_example_com_v2'];
        yield 'LikeC4 keyword' => ['title', '_title'];
        yield 'leading digit' => ['1st', '_1st'];
    }

    #[DataProvider('slugs')]
    public function test_slug_derives_a_valid_name(string $name, string $expected): void
    {
        $this->assertSame($expected, Id::slug($name));
    }

    public function test_two_names_can_give_the_same_slug(): void
    {
        $this->assertSame(Id::slug('ai chat'), Id::slug('ai_chat'));
    }

    public function test_slug_rejects_a_name_without_usable_characters(): void
    {
        $this->expectException(InvalidModel::class);

        Id::slug('***');
    }

    public function test_generated_ids_must_be_in_the_gen_namespace(): void
    {
        $this->expectException(InvalidModel::class);
        $this->expectExceptionMessage("must be in the 'gen.*' namespace");

        Id::assertGenerated('app.vapor');
    }
}
