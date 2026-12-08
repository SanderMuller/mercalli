<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Override;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\Triage;
use SanderMuller\Mercalli\MercalliConfig;

final class TriageCommand extends MercalliCommand
{
    protected $signature = 'mercalli:triage
        {symptom* : What is broken, or the error text}
        {--limit=3 : How many categories to show}
        {--json : Print the result as JSON}';

    protected $description = 'Find the incident categories, parts and views that match a symptom or an error text';

    public function __construct(private readonly Generator $generator)
    {
        parent::__construct();
    }

    #[Override]
    protected function perform(MercalliConfig $config): int
    {
        /** @var list<string> $symptom */
        $symptom = $this->argument('symptom');
        $limit = max(1, (int) $this->option('limit'));
        $report = new Triage($this->generator->architecture($config))->report(implode(' ', $symptom), $limit);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        if ($report['matches'] === []) {
            $this->components->warn('No incident category matches. Try other key words: the error class, the HTTP status or the failing step.');
            $this->components->bulletList($report['categories']);

            return self::SUCCESS;
        }

        foreach ($report['matches'] as $position => $match) {
            $this->newLine();
            $this->line('<options=bold>' . ($position + 1) . ". {$match['title']}</>" . ($match['matched'] === [] ? '' : ' — matches: ' . implode(', ', $match['matched'])));
            $this->components->twoColumnDetail('Check first', $match['checks']);
            $this->components->twoColumnDetail('Where to look', $match['whereToLook']);
            $this->components->twoColumnDetail('Parts', implode(', ', $match['parts']));
            $this->components->twoColumnDetail('Views', implode(' ', $match['views']));
            $this->components->twoColumnDetail('Flows', implode(' ', $match['flows']));
        }

        $this->newLine();

        if ($report['more'] > 0) {
            $this->line("{$report['more']} more categories match a little. Use --limit to show them.");
        }

        $this->line('Open a view in the viewer (php artisan mercalli:build, or likec4 start on the model) at the path above.');

        return self::SUCCESS;
    }
}
