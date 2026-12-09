<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Override;
use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Incidents\Triage;
use SanderMuller\Mercalli\Incidents\TriageReport;
use SanderMuller\Mercalli\MercalliConfig;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @phpstan-import-type TriagePart from TriageReport
 * @phpstan-import-type TriageMatchData from TriageReport
 */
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
        $report = new Triage($this->generator->architecture($config), $config->secondary?->container(), $config->mapUrl())->report(implode(' ', $symptom), $limit);

        if ($this->option('json')) {
            // Raw: the console formatter would eat the backslashes of escaped class names.
            $this->output->writeln(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }

        if ($report['matches'] === []) {
            $this->components->warn('No incident category matches. Try other key words: the error class, the HTTP status or the failing step.');
            $this->components->bulletList($report['categories']);

            return self::SUCCESS;
        }

        foreach ($report['matches'] as $position => $match) {
            $this->match($position + 1, $match, $position === 0);
        }

        $this->newLine();

        if ($report['more'] > 0) {
            $this->line("{$report['more']} more categories match a little. Use --limit to show them.");
        }

        $this->line($config->mapUrl() === ''
            ? 'Run php artisan mercalli:build for the offline map and incident guide; the view links are then complete. Or set mercalli.viewer_url.'
            : 'Open a view link above in a browser.');

        return self::SUCCESS;
    }

    /**
     * The first part, and the steps of the first part that has them, for the best match only: more steps hide the list.
     *
     * @param  TriageMatchData  $match
     */
    private function match(int $number, array $match, bool $withSteps): void
    {
        $this->newLine();
        $this->line("<options=bold>{$number}. {$match['title']}</>" . ($match['matched'] === [] ? '' : ' — matches: ' . OutputFormatter::escape(implode(', ', $match['matched']))));
        $this->components->twoColumnDetail('Check first', OutputFormatter::escape($match['checks']));
        $this->components->twoColumnDetail('Where to look', OutputFormatter::escape($match['whereToLook']));

        foreach ($match['parts'] as $part) {
            $detail = implode(' · ', array_filter([$part['names'], $part['steps'] === null ? '' : 'has fix steps'], static fn (string $text): bool => $text !== ''));
            $this->components->twoColumnDetail(OutputFormatter::escape("{$part['title']} [{$part['id']}]"), OutputFormatter::escape($detail));
        }

        if ($match['moreParts'] > 0) {
            $this->components->twoColumnDetail("… {$match['moreParts']} more parts", 'see the views');
        }

        foreach ($match['risks'] as $risk) {
            $this->components->twoColumnDetail('Risk', OutputFormatter::escape($risk));
        }

        $this->links('Views', $match['views']);
        $this->links('Flows', $match['flows']);

        if (! $withSteps) {
            return;
        }

        $first = $match['parts'][0] ?? null;
        $fix = array_find($match['parts'], static fn (array $part): bool => $part['steps'] !== null);

        // The part that the text names comes first: where to find it matters even without steps.
        if ($first !== null && $first !== $fix) {
            $this->detail('Start here', $first);
        }

        if ($fix !== null) {
            $this->detail('How to fix', $fix);
        }
    }

    /**
     * Plain lines, because the console components shorten paths under the base path, which breaks a file:// link.
     *
     * @param  list<string>  $urls
     */
    private function links(string $label, array $urls): void
    {
        if ($urls === []) {
            return;
        }

        $this->line("  {$label}");

        foreach ($urls as $url) {
            $this->line('    ' . OutputFormatter::escape($url));
        }
    }

    /**
     * @param  TriagePart  $part
     */
    private function detail(string $heading, array $part): void
    {
        $this->newLine();
        $this->line("   <options=bold>{$heading}: " . OutputFormatter::escape($part['title']) . '</>');

        foreach (['Contact' => $part['contact'], 'Channels' => str_replace("\n", ' ', $part['channels']), 'Access' => $part['access'], 'Note' => $part['note'], 'Notes checked' => $part['checked']] as $label => $text) {
            if ($text !== '') {
                $this->line("   {$label}: " . OutputFormatter::escape($text));
            }
        }

        foreach ($part['facts'] as $key => $value) {
            $this->line('   ' . OutputFormatter::escape("{$key}: {$value}"));
        }

        foreach ($part['links'] as $title => $url) {
            $this->line('   ' . OutputFormatter::escape("{$title}: {$url}"));
        }

        foreach (explode("\n", $part['steps'] ?? '') as $line) {
            $this->line('   ' . OutputFormatter::escape($line));
        }
    }
}
