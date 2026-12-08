<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Mcp;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;
use SanderMuller\Mercalli\Exceptions\MercalliException;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\Triage;
use SanderMuller\Mercalli\MercalliConfig;

#[IsReadOnly]
final class TriageTool extends Tool
{
    protected string $name = 'triage';

    protected string $description = 'Match a symptom or a pasted error text to the incident categories of the architecture map. Returns per category, best first: a score, the matched symptoms, what to check first, where to look, the known risks of its flows, the views, and the parts that can cause it. Each part has its element ID, the resource name per environment, the people to contact, how to get access, facts such as timeouts and memory, links, and the steps to fix it (null when there are none). The part that the text names comes first: a resource name in the text (a function, database, queue, bucket or domain) counts most. Common words such as db, redis, cron or stuck count as the catalog words. The map tells where to look, not what is wrong.';

    public function __construct(private readonly Generator $generator, private readonly Repository $config) {}

    /** @return array<string, mixed> */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'symptom' => $schema->string()->description('What is broken, or the full error text, with the resource name when known, for example "SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded on production-aurora".')->required(),
            'limit' => $schema->integer()->description('How many categories to return. Default 3.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $symptom = $request->get('symptom');
        $limit = $request->get('limit', 3);

        if (! is_string($symptom) || trim($symptom) === '') {
            return Response::error('The symptom argument must be a non-empty string.');
        }

        try {
            $config = MercalliConfig::fromRepository($this->config);
            $report = new Triage($this->generator->architecture($config), $config->secondary?->container(), $config->mapUrl())->report($symptom, is_int($limit) ? max(1, $limit) : 3);
        } catch (MercalliException $mercalliException) {
            return Response::error($mercalliException->getMessage());
        }

        return new ResponseFactory(Response::text(json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)))
            ->withStructuredContent($report);
    }
}
