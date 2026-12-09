<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

final class DefaultCatalog
{
    /**
     * @return array<string, IncidentCategory>
     */
    public static function categories(bool $hasFailover): array
    {
        $categories = [
            new IncidentCategory(
                Category::Ai->value,
                'AI providers',
                'AI feature fails, 429 rate limit, quota exceeded, insufficient credits, provider timeout, overloaded, invalid API key, model not found, content filter, empty or malformed structured output, transcription or text to speech fails.',
                'Status page and rate limits of the provider; the API key and model per environment; which provider the failing call chose at run time.',
                'Sentry issues of agents and AI jobs; the usage dashboard of the provider; failed_jobs.',
                ['http_request', 'queue_job'],
            ),
            new IncidentCategory(
                Category::Database->value,
                'Database',
                'SQLSTATE errors, too many connections, lock wait timeout exceeded, deadlock found, slow queries, requests that wait on the database, data changed overnight or without a deploy by a manual query or data fix.',
                'Connections, CPU and slow queries of the database; recent deploys that changed queries or indexes; manual queries or data fixes in the incident window.',
                'Sentry issues with SQLSTATE; database monitoring in the hosting dashboard; application logs.',
                ['http_request', 'queue_job'],
            ),
            new IncidentCategory(
                Category::Migration->value,
                'Migration',
                'Deploy fails or hangs in the migrate hook, lock wait timeout exceeded during deploy, metadata lock on a table, duplicate column name on a retried migration, schema differs from the migrations, a migration ran by hand outside a deploy.',
                'Deploy hook output; running DDL and metadata locks in the database process list; state of the migrations table.',
                'Deployment log of the hosting platform; database process list; Sentry issues in the deploy window.',
                ['deployment'],
            ),
            new IncidentCategory(
                Category::Deploy->value,
                'Deploy',
                'Deploy fails, build fails, asset upload fails, deploy hook fails, new release not active, errors start right after a deploy.',
                'Deployment log and the failing step; the hooks that ran; differences between the old and new release.',
                'Deployment log of the hosting platform; Sentry issues by release; CI build log.',
                ['deployment'],
            ),
            new IncidentCategory(
                Category::Compute->value,
                'Compute',
                'Function or instance errors, out of memory, cold starts, 502 and 503 responses, throttling, concurrency limit reached.',
                'Memory and concurrency settings; error rate and duration per function or instance; recent traffic peaks.',
                'Hosting dashboard metrics; function or instance logs; Sentry.',
                ['http_request', 'queue_job', 'scheduler'],
            ),
            new IncidentCategory(
                Category::Queue->value,
                'Queue',
                'Jobs pile up, queue backlog grows, jobs fail or time out, jobs run twice, failed jobs table grows.',
                'Queue depth and age of the oldest message; failed jobs; queue timeout compared to the visibility timeout; worker concurrency.',
                'Queue metrics in the hosting dashboard; failed_jobs table; Sentry issues of jobs.',
                ['queue_job'],
            ),
            new IncidentCategory(
                Category::Scheduler->value,
                'Scheduler',
                'Scheduled task did not run, ran twice or overlapped, schedule:run fails or times out, data changed overnight by a nightly task.',
                'schedule:list; overlap and single-server settings of the task; CLI timeout; scheduler logs.',
                'CLI function or scheduler logs; Sentry issues of commands.',
                ['scheduler'],
            ),
            new IncidentCategory(
                Category::Cache->value,
                'Cache',
                'Cache misses, stale data, cache connection errors, lock errors, sessions lost.',
                'Cache store health and memory; cache keys and TTLs that the change touched; lock usage.',
                'Cache metrics in the hosting dashboard; application logs; Sentry.',
                ['http_request'],
            ),
            new IncidentCategory(
                Category::Storage->value,
                'Storage and CDN',
                'Files or assets missing, 403 or 404 on assets, upload fails, CDN serves an old version, CORS errors.',
                'Bucket and disk configuration; asset URL and CDN cache; bucket permissions and CORS rules.',
                'Object storage console; CDN logs; browser network tab; Sentry.',
                ['http_request', 'deployment'],
            ),
            new IncidentCategory(
                Category::Timeout->value,
                'Timeout',
                'Gateway timeout, 504, task timed out, maximum execution time exceeded, request or job stops halfway, page or spinner keeps loading.',
                'Timeout settings per entry point (HTTP, queue, CLI); slow queries or outbound calls in the trace.',
                'Sentry performance traces; function or instance logs; hosting dashboard.',
                ['http_request', 'queue_job', 'scheduler'],
            ),
        ];

        if ($hasFailover) {
            $categories[] = new IncidentCategory(
                Category::Failover->value,
                'Failover',
                'Primary hosting down, traffic switch to the secondary hosting, secondary environment out of date or without data.',
                'Status of the primary platform; DNS and traffic switch; release and data state on the secondary platform.',
                'Status pages of the hosting platforms; DNS provider; dashboards of both platforms.',
                ['failover'],
            );
        }

        $keyed = [];

        foreach ($categories as $category) {
            $keyed[$category->slug] = $category;
        }

        return $keyed;
    }
}
