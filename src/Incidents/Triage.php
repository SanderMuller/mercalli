<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

use SanderMuller\Mercalli\Generation\Generator;
use SanderMuller\Mercalli\Generation\Notes;
use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Flow;
use SanderMuller\Mercalli\Model\Id;

/**
 * Matches a symptom or a pasted error text to the incident categories. Unlike LikeC4 search, a match
 * needs no exact phrase: every symptom of a category whose words all occur in the text counts most,
 * a single shared word counts a little, and so does the name of a part that the category involves.
 *
 * @phpstan-import-type TriageReportData from TriageReport
 */
final readonly class Triage
{
    public const array NEGATIONS = ['no', 'not', 'nothing', 'without', 'never', 'none', 'nobody'];

    public const array STOP_WORDS = [
        'and', 'are', 'but', 'can', 'for', 'from', 'has', 'have', 'into', 'its', 'off', 'on',
        'that', 'the', 'then', 'this', 'was', 'were', 'when', 'with', 'error', 'errors', 'fail', 'fails',
        'failed', 'general', 'app', 'laravel', 'our', 'all', 'any', 'out', 'after', 'during', 'right',
    ];

    /**
     * Words that people type for a word of the catalog: `db` and `mysql` mean the database. A
     * synonym adds the catalog word; the typed word still counts on its own.
     */
    public const array SYNONYMS = [
        'database' => ['db', 'mysql', 'mariadb', 'postgres', 'postgresql', 'pgsql', 'sql', 'rds', 'aurora', 'query', 'queries'],
        'timeout' => ['hang', 'hangs', 'hanging', 'hung', 'stuck', 'freeze', 'freezes', 'frozen', 'unresponsive', 'slow'],
        'memory' => ['oom', 'exhausted'],
        'scheduler' => ['cron', 'cronjob', 'crontab', 'nightly'],
        'deploy' => ['release', 'rollout', 'rollback', 'ship', 'shipped', 'pipeline', 'ci'],
        'queue' => ['sqs', 'horizon', 'worker', 'workers'],
        'cache' => ['redis', 'valkey', 'memcached', 'elasticache', 'dynamodb'],
        'storage' => ['s3', 'bucket', 'blob', 'cloudfront'],
        'provider' => ['openai', 'anthropic', 'claude', 'gpt', 'gemini', 'mistral', 'llm', 'elevenlabs', 'assemblyai'],
        'function' => ['lambda'],
        'down' => ['outage', 'unavailable', 'offline'],
    ];

    /** Metadata that names a resource: a name in the text points straight at its part. */
    public const array NAME_KEYS = ['names', 'domains', 'assetDomain', 'cluster', 'cache'];

    /** A resource name counts more than a whole symptom of two words. */
    private const int NAME_SCORE = 6;

    /**
     * @param  string|null  $secondary  the container of the secondary hosting: its parts come last
     * @param  string  $viewerUrl  the base URL of the viewer, or '' for paths
     */
    public function __construct(private Architecture $architecture, private ?string $secondary = null, private string $viewerUrl = '') {}

    /**
     * @return list<TriageMatch> best match first; empty when nothing matches
     */
    public function match(string $text): array
    {
        $words = self::words($text);

        if ($words === []) {
            return [];
        }

        $matches = [];

        foreach ($this->architecture->incidents->categories as $category) {
            $match = $this->score($category, $words, strtolower($text));

            if ($match->score > 0) {
                $matches[] = $match;
            }
        }

        usort($matches, static fn (TriageMatch $a, TriageMatch $b): int => [$b->score, $a->category->slug] <=> [$a->score, $b->category->slug]);

        return $matches;
    }

    /**
     * Every category with its parts, views and flows, unscored, in catalog order.
     *
     * @return list<TriageMatch>
     */
    public function all(): array
    {
        return array_values(array_map(fn (IncidentCategory $category): TriageMatch => $this->score($category, [], ''), $this->architecture->incidents->categories));
    }

    /**
     * @param  array<string, string>  $words
     * @param  string  $text  the text in lowercase, to find resource names in
     */
    private function score(IncidentCategory $category, array $words, string $text): TriageMatch
    {
        $score = 0;
        $matched = [];
        $sharedWords = [];

        foreach (self::phrases($category) as $symptom) {
            $symptomWords = self::words($symptom);
            $shared = array_intersect_key($words, $symptomWords);

            if ($symptomWords !== [] && count($shared) === count($symptomWords)) {
                $score += 2 * count($symptomWords) + 1;
                $matched[] = trim($symptom);
            } else {
                // A shared number is an HTTP status or an error code: `502` alone says more than a word.
                $score += count($shared) + 2 * count(array_filter(array_keys($shared), static fn (int|string $word): bool => ctype_digit((string) $word)));
                $sharedWords += $shared;
            }
        }

        $parts = $this->parts($category, $words, $text);

        foreach ($parts as $part) {
            $name = $this->nameIn($text, self::resourceNames($part));

            if ($name !== null) {
                $score += self::NAME_SCORE;
                $matched[] = $name;
            }

            $partWords = self::words($part->title);

            if ($partWords !== [] && array_diff_key($partWords, $words) === []) {
                $score += 2;
                $matched[] = $part->title;
            }
        }

        // Without a whole symptom, the shared words are the reason for the match.
        $matched = $matched === [] ? array_values(array_unique($sharedWords)) : array_values(array_unique($matched));

        return new TriageMatch($category, $score, $matched, $parts, $this->views($category), $this->flows($category));
    }

    /**
     * @param  array<string, string>  $words  the words of the text: a part that the text names comes first
     * @return list<Element> the elements that carry the tag of the category
     */
    private function parts(IncidentCategory $category, array $words, string $text): array
    {
        $parts = array_values(array_filter(
            $this->architecture->elements,
            static fn (Element $element): bool => in_array($category->tag(), $element->tags, true),
        ));

        $key = fn (Element $part): array => [$this->nameIn($text, self::resourceNames($part)) === null, $this->isSecondary($part), -$this->mentions($part, $words), $this->rank($part, $category)];
        usort($parts, static fn (Element $a, Element $b): int => $key($a) <=> $key($b));

        return $parts;
    }

    /**
     * How many words of the text the part, or a part that calls it, holds in its title,
     * description or facts: the domains of API Gateway tie "the player" to the HTTP function.
     *
     * @param  array<string, string>  $words
     */
    private function mentions(Element $part, array $words): int
    {
        return count(array_intersect_key($this->partWords($part), $words));
    }

    /**
     * The words of the part and of the parts that call it. Not the people to contact or the date of
     * the last check: they say nothing about what is broken.
     *
     * @return array<int|string, string>
     */
    public function partWords(Element $part): array
    {
        $texts = [];

        foreach ([$part, ...$this->callers($part)] as $element) {
            $texts = [...$texts, $element->title, $element->description ?? '', ...array_values(array_diff_key($element->metadata, array_flip(Notes::NOT_SYMPTOMS)))];
        }

        return self::words(implode(' ', $texts));
    }

    /**
     * @return list<Element>
     */
    private function callers(Element $part): array
    {
        $callers = [];

        foreach ($this->architecture->relations as $relation) {
            $caller = $this->architecture->elements[$relation->from] ?? null;

            // People and incident categories describe themselves, not the part they relate to.
            if ($relation->to === $part->id && $caller !== null && $caller->kind !== 'actor' && $caller->kind !== 'incidentCategory') {
                $callers[] = $caller;
            }
        }

        return $callers;
    }

    /** A part of the secondary hosting: it only matters after a failover, so it comes last. */
    public function isSecondary(Element $part): bool
    {
        return Id::container($part->id) === $this->secondary;
    }

    /**
     * Among parts that the text names equally: the parts with fix steps first, then the other
     * parts, then the people with direct access, then the secondary hosting.
     */
    public function rank(Element $part, IncidentCategory $category): int
    {
        return match (true) {
            $this->isSecondary($part) => 3,
            $part->id === Generator::OPERATOR => 2,
            isset($part->fixes[$category->slug]) => 0,
            default => 1,
        };
    }

    /**
     * @return list<string>
     */
    private function views(IncidentCategory $category): array
    {
        return array_map(static fn (HighlightView $view): string => $view->id, HighlightViews::of($this->architecture, $category));
    }

    /**
     * @return list<string> the view IDs of the related flows in the model
     */
    private function flows(IncidentCategory $category): array
    {
        return array_map(strval(...), array_keys(array_filter(
            $this->architecture->flows,
            static fn (Flow $flow, string $viewId): bool => in_array($flow->name, $category->relatedFlows, true) || in_array($viewId, $category->relatedFlows, true),
            ARRAY_FILTER_USE_BOTH,
        )));
    }

    /**
     * The resource names of a part in lowercase, from `production: vapor-app-production · staging: …`
     * and lists such as `a.example.com, b.example.com`, without a type such as `shop-db (mysql)`.
     * Wildcards and short names are skipped.
     *
     * @return list<string>
     */
    public static function resourceNames(Element $part): array
    {
        $names = [];

        foreach (self::NAME_KEYS as $key) {
            foreach (self::split('/ · |, /', $part->metadata[$key] ?? '') as $entry) {
                $name = strtolower(trim((string) preg_replace(['/^[\w-]+: /', '/ \(.*\)$/'], '', $entry)));

                if (strlen($name) >= 4 && preg_match('/^[a-z0-9][a-z0-9._\/-]*$/', $name) === 1) {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  list<string>  $names
     */
    private function nameIn(string $text, array $names): ?string
    {
        // Whole names only: `vapor-app-production` must not match inside `vapor-app-production-cli`.
        return array_find($names, static fn (string $name): bool => preg_match('/(?<![\w.-])' . preg_quote($name, '/') . '(?![\w-]|\.\w)/', $text) === 1);
    }

    /**
     * The title and each symptom of the category: a phrase whose words all occur in the text matches.
     *
     * @return list<string>
     */
    public static function phrases(IncidentCategory $category): array
    {
        return [$category->title, ...self::split('/[,;.]+/', $category->symptoms)];
    }

    /**
     * Lowercase words of three or more characters (or numbers such as 429), without stop words and
     * stemmed, so that `deadlocks` matches `deadlock`, plus the catalog words of synonyms (`db` adds
     * `database`). As array keys, numbers become integers.
     *
     * @return array<string, string> stem → the word as the text has it, to show why a category matches
     */
    public static function words(string $text): array
    {
        $words = [];
        $negated = false;

        foreach (self::split('/[^a-z0-9]+/', strtolower($text)) as $word) {
            // "nothing was deployed" says that the deploy is not the cause: skip the word it negates.
            if (in_array($word, self::NEGATIONS, true)) {
                $negated = true;

                continue;
            }

            $synonyms = self::synonymsOf($word);
            $isWord = (strlen($word) >= 3 || ctype_digit($word)) && ! in_array($word, self::STOP_WORDS, true);

            if (! $isWord && $synonyms === []) {
                continue;
            }

            if (! $negated) {
                foreach ($isWord ? [$word, ...$synonyms] : $synonyms as $counted) {
                    $words[self::stem($counted)] ??= $word;
                }
            }

            $negated = false;
        }

        return $words;
    }

    /**
     * @return list<string> the catalog words that the word stands for
     */
    private static function synonymsOf(string $word): array
    {
        return array_keys(array_filter(self::SYNONYMS, static fn (array $typed): bool => in_array($word, $typed, true)));
    }

    /**
     * A rough stem, the same on both sides of a match: `deploys`, `deployed` and `deploying` all
     * become `deploy`, `changed` and `change` both become `chang`. The incident guide does the same.
     */
    private static function stem(string $word): string
    {
        if (ctype_digit($word)) {
            return $word;
        }

        foreach ([['s', 4], ['ing', 5], ['ed', 5], ['e', 4]] as [$suffix, $minimum]) {
            if (strlen($word) > $minimum && str_ends_with($word, $suffix)) {
                $word = substr($word, 0, -strlen($suffix));
            }
        }

        return $word;
    }

    /**
     * The best matches as plain data, for the console and the MCP tool.
     *
     * @return TriageReportData
     */
    public function report(string $text, int $limit = 3): array
    {
        return new TriageReport($this->architecture, $this->viewerUrl, $this->secondary)->build($text, $this->match($text), $limit);
    }

    /**
     * @return list<string> the non-empty parts
     */
    private static function split(string $pattern, string $text): array
    {
        $parts = preg_split($pattern, $text, flags: PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : $parts;
    }
}
