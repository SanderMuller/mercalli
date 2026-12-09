<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

/**
 * General steps to fix an incident in a part of Laravel Cloud, per part and incident category.
 * They hold for every app on Laravel Cloud; the app's own organization and names come from notes.yml.
 */
final class CloudFixSteps
{
    private const string COMPUTE = <<<'MD'
        1. Open the environment in the Laravel Cloud dashboard. The metrics of the cluster show CPU, memory and replicas; the logs show each failed request or job.
        2. CPU or memory at the limit: scale the cluster to a larger size, or allow more replicas.
        3. Slow first requests after a quiet period: the environment hibernates. Turn hibernation off for production.
        4. Errors that started with a deploy: deploy a fix. Deploy the previous commit again when the impact is severe and the fix takes too long.
        MD;

    private const array PARTS = [
        'edge' => [
            'timeout' => <<<'MD'
                1. The edge returns a 504 when the app does not answer in time. Find the slow request in the Sentry performance traces: a slow query, an outbound call without a timeout, or a large export.
                2. Move work that can take longer to a queued job, and let the page poll for the result.
                MD,
        ],
        'app_compute' => [
            'compute' => self::COMPUTE,
            'timeout' => <<<'MD'
                1. Find the slow request in the Sentry performance traces and the logs of the environment.
                2. Make it faster, or move the work to a queued job. Give every outbound HTTP call a timeout.
                MD,
        ],
        'workers' => [
            'compute' => self::COMPUTE,
            'queue' => <<<'MD'
                1. Open the environment in the Laravel Cloud dashboard: the queue workers show their processes and logs.
                2. A queue that never empties: check that a worker listens on it. A job dispatched to a queue without a worker waits forever.
                3. Too slow: add worker processes or replicas. Mind the database: each extra process opens its own connection.
                4. FAILED_JOBS
                5. A job that runs twice: it ran longer than the `retry_after` of the queue connection, so the queue delivered it again. Keep the job `timeout` below `retry_after`.
                MD,
            'timeout' => <<<'MD'
                1. A job stops at its `timeout` (the job class or the worker setting). Keep it below the `retry_after` of the queue connection, or the job runs twice.
                2. Split long work into smaller jobs.
                MD,
        ],
        'scheduler' => [
            'scheduler' => <<<'MD'
                1. Check in the dashboard that the scheduler is on for the environment. Run `php artisan schedule:list` in the Commands tab for the tasks and their next run.
                2. A task that did not run: an earlier task ran too long, or `withoutOverlapping()` holds a lock that a crashed run left behind. It expires after its expiry time.
                3. A task that ran twice: use `onOneServer()` with a cache store that all replicas share.
                MD,
        ],
        'queue' => [
            'queue' => <<<'MD'
                1. Compare the size of the queue and the age of the oldest job with the start of the incident.
                2. A growing backlog has its cause in the queue workers: see their queue steps.
                MD,
        ],
        'cache' => [
            'cache' => <<<'MD'
                1. Open the cache of the environment in the Laravel Cloud dashboard. Compare memory and connections with the start of the incident.
                2. Memory at the limit: scale the cache to a larger size.
                3. Connection errors from every request: the cache is down; the app needs a fallback, or wait until it is back.
                MD,
        ],
        'bucket' => [
            'storage' => <<<'MD'
                1. Open the bucket in the Laravel Cloud dashboard. Check that the file exists under the path that the app asks for.
                2. 403 on download: the file is private, so the app must sign the URL. 403 on upload from the browser: the CORS rules must allow the domain of the app.
                MD,
        ],
        'deploy_trigger' => [
            'deploy' => <<<'MD'
                1. The deployments list of the environment in the Laravel Cloud dashboard shows whether a deploy started, and how.
                2. No deploy after a push: push-to-deploy is off for the branch, or the CI job that starts the deploy failed.
                MD,
        ],
        'deployer' => [
            'deploy' => <<<'MD'
                1. Open the deployment in the Laravel Cloud dashboard: the build log and the output of each deploy command. The first step that fails stops the deploy, and the old release keeps serving.
                2. Build fails: the build commands fail the same way on your machine with the same lock files.
                3. Errors start right after the deploy: deploy the previous commit again. The database keeps the migrations that ran.
                MD,
        ],
    ];

    /**
     * How to reach a part when notes.yml says nothing: the team's own access notes replace this.
     */
    public static function access(string $part): string
    {
        $base = 'Laravel Cloud dashboard → the organization → the application → the environment. Ask an owner of the organization for access.';

        return match ($part) {
            'cloud' => '',
            'database' => "{$base} The database page shows the connection details for a SQL client.",
            default => $base,
        };
    }

    /**
     * @return array<string, string> incident category slug → steps for the part of the Laravel Cloud preset
     */
    public static function for(string $part, ?QueueDashboard $queueDashboard): array
    {
        if ($part === 'database') {
            return FixSteps::cloudDatabase();
        }

        $failedJobs = $queueDashboard?->failedJobsStep() ?? 'Failed jobs: run `php artisan queue:failed` in the Commands tab of the environment, and `queue:retry <id>` after the fix.';

        return array_map(static fn (string $steps): string => str_replace('FAILED_JOBS', $failedJobs, $steps), self::PARTS[$part] ?? []);
    }
}
