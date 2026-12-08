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

    protected string $description = 'Match a symptom or a pasted error text to the incident categories of the architecture map. Returns per category what to check first, where to look, the parts that can cause it and the viewer paths of its views and flows. The map tells where to look, not what is wrong.';

    public function __construct(private readonly Generator $generator, private readonly Repository $config) {}

    /** @return array<string, mixed> */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'symptom' => $schema->string()->description('What is broken, or the full error text, for example "SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded".')->required(),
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
            $report = new Triage($this->generator->architecture(MercalliConfig::fromRepository($this->config)))->report($symptom, is_int($limit) ? max(1, $limit) : 3);
        } catch (MercalliException $mercalliException) {
            return Response::error($mercalliException->getMessage());
        }

        return new ResponseFactory(Response::text(json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)))
            ->withStructuredContent($report);
    }
}
