<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\Mercalli\Emission\ElementStyle;
use SanderMuller\Mercalli\Incidents\IncidentCatalog;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;

final class ElementStyleTest extends TestCase
{
    /**
     * @return iterable<string, array{Element, list<string>}>
     */
    public static function elements(): iterable
    {
        yield 'a part of the app keeps the default style' => [new Element('gen.app.http', 'component', 'HTTP entry points'), []];
        yield 'a person is green' => [new Element('gen.operator', 'actor', 'Database operators'), ['color green']];
        yield 'a hosting part has the platform color and its service icon' => [new Element('gen.vapor.sqs', 'queue', 'Queues', technology: 'AWS SQS'), ['color indigo', 'icon tech:aws-sqs']];
        yield 'a specific service wins over the platform that hosts it' => [new Element('gen.vapor.database', 'database', 'production', technology: 'Aurora MySQL'), ['color indigo', 'icon tech:aws-aurora']];
        yield 'an integration is muted and takes its icon from the title' => [new Element('gen.integrations.payments.stripe', 'system', 'Stripe'), ['color external', 'icon tech:stripe']];
        yield 'shared storage is muted' => [new Element('gen.storage.azure_blob_storage', 'system', 'Azure Blob Storage'), ['color external', 'icon tech:microsoft-azure']];
        yield 'an unknown technology gets no icon' => [new Element('gen.integrations.other.kuiper', 'system', 'Kuiper'), ['color external']];
        yield 'a word inside another word is no match' => [new Element('gen.integrations.other.cards3d', 'system', 'Cards3d'), ['color external']];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('elements')]
    public function test_the_style_follows_the_realm_and_the_technology(Element $element, array $expected): void
    {
        $architecture = new Architecture([], [], [], [], ['vapor' => 'Laravel Vapor'], IncidentCatalog::fromConfig([], hasFailover: false));

        $this->assertSame($expected, ElementStyle::of($element, $architecture)->lines());
    }
}
