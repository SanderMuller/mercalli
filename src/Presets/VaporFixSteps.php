<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

/**
 * General steps to fix an incident in a part of Laravel Vapor, per part and incident category.
 * They hold for every app on Vapor; the app's own account, region and names come from notes.yml.
 */
final class VaporFixSteps
{
    private const string LAMBDA_METRICS = 'Open the function in the AWS console (Lambda → Functions: search for `vapor-<project>-<environment>`; the CLI and Queue functions end in `-cli` and `-queue`) or the environment in the Vapor dashboard. On the Monitoring tab, compare Errors, Throttles, Duration and ConcurrentExecutions with the start of the incident. The log group `/aws/lambda/<function name>` in CloudWatch holds each failed invocation.';

    private const string COMPUTE = <<<'MD'
        1. LAMBDA_METRICS
        2. Out of memory: the log shows `Runtime exited` or a `Max Memory Used` equal to the memory size. Raise `MEMORY_KEY` in vapor.yml and deploy.
        3. Throttles: all functions in the AWS account and region share one concurrency limit. One function that scales up can starve the others. Cap the busy function in vapor.yml (`concurrency` for HTTP, `queue-concurrency` for the queue), or ask AWS for a higher limit in Service Quotas.
        4. Errors that started with a deploy: deploy a fix. Roll back with `vapor rollback <environment>` when the impact is severe and the fix takes too long.
        MD;

    private const array PARTS = [
        'api_gateway' => [
            'timeout' => <<<'MD'
                1. API Gateway stops waiting for the HTTP function after 29 seconds (REST API) or 30 seconds (HTTP API) and returns a 504, whatever `timeout` in vapor.yml says. In CloudWatch, an IntegrationLatency close to that limit confirms it.
                2. Find the slow request in the Sentry performance traces: a slow query, an outbound call without a timeout, or a large export.
                3. Move work that can take longer to a queued job, and let the page poll for the result. Give every outbound HTTP call a timeout below the gateway limit.
                MD,
        ],
        'http_lambda' => [
            'compute' => self::COMPUTE . "\n" . <<<'MD'
                5. A 502 with no error in the app: the response is larger than the 6 MB that Lambda allows, or the function crashed before it answered. Stream large files from storage instead of returning them.
                6. Slow first requests after a quiet period: cold starts. Keep containers warm with `warm` in vapor.yml.
                MD,
            'timeout' => <<<'MD'
                1. The HTTP function stops at `timeout` in vapor.yml, and API Gateway stops waiting after 29 or 30 seconds: a longer timeout on the function does not help a web request.
                2. Find the slow part in the Sentry performance traces, then move it to a queued job or make it faster.
                MD,
        ],
        'queue_lambda' => [
            'compute' => self::COMPUTE,
            'queue' => <<<'MD'
                1. Open the queue in the AWS console (SQS → Queues). ApproximateNumberOfMessagesVisible is the backlog, ApproximateAgeOfOldestMessage is how long the oldest job waits. In the Monitoring tab of the Queue function, Throttles above zero means it cannot take more jobs.
                2. A queue that never empties: check that `queues:` in vapor.yml lists it. Vapor only runs the queues that vapor.yml lists, so a job dispatched to another queue waits forever.
                3. Too slow: raise `queue-concurrency` in vapor.yml. Mind the database: each extra container opens its own connection.
                4. FAILED_JOBS
                5. A job that runs twice: it ran longer than `queue-timeout`, so SQS delivered it again. Raise `queue-timeout`, or split the job.
                MD,
            'timeout' => <<<'MD'
                1. A job stops at `queue-timeout` in vapor.yml (at most 15 minutes, the Lambda limit), and SQS then delivers it again.
                2. Raise `queue-timeout` and the `timeout` of the job class together, or split the work into smaller jobs.
                MD,
        ],
        'cli_lambda' => [
            'compute' => self::COMPUTE,
            'deploy' => <<<'MD'
                1. Open the deployment in the Vapor dashboard: it shows the output of each deploy hook. The first hook that fails stops the deploy, and the old release keeps serving.
                2. HOOK_ERROR
                3. A hook that stops without an error ran into `cli-timeout` in vapor.yml.
                MD,
            'scheduler' => <<<'MD'
                1. SCHEDULE_LIST
                2. A task that did not run: an earlier task in the same minute ran longer than `cli-timeout`, or `withoutOverlapping()` holds a lock that a crashed run left behind. The lock lives in the cache store, and expires after its expiry time.
                3. A task that ran twice: use `onOneServer()`, and a cache store that all containers share (DynamoDB or Redis, not `array` or `file`).
                MD,
            'timeout' => <<<'MD'
                1. Commands, scheduled tasks and deploy hooks stop at `cli-timeout` in vapor.yml (at most 15 minutes).
                2. Move long work out of the command into queued jobs, or raise `cli-timeout`.
                MD,
        ],
        'scheduler' => [
            'scheduler' => <<<'MD'
                1. In the AWS console, EventBridge → Rules: the rule of the environment must be enabled. `scheduler: false` in vapor.yml turns it off.
                2. When the rule fires but tasks do not run, the cause is in the CLI function: see its scheduler steps.
                MD,
        ],
        'sqs' => [
            'queue' => <<<'MD'
                1. SQS → Queues in the AWS console: compare ApproximateNumberOfMessagesVisible and ApproximateAgeOfOldestMessage with the start of the incident. A dead-letter queue, when there is one, holds the messages that failed too often.
                2. A growing backlog has its cause in the Queue function: see its queue steps.
                MD,
        ],
        'cache' => [
            'cache' => <<<'MD'
                1. Open the cache in the Vapor dashboard (Caches) or in the AWS console (ElastiCache). Compare CPU, memory, Evictions and CurrConnections with the start of the incident.
                2. Evictions or memory at the limit: scale the cache to a larger node type in the Vapor dashboard.
                3. Connection errors from every request: the cache is down or fails over; the app needs a fallback, or wait for the failover to finish.
                MD,
        ],
        'dynamodb' => [
            'cache' => <<<'MD'
                1. Open the cache table in the AWS console (DynamoDB → Tables). On the Monitoring tab, throttled requests or system errors point to the table.
                2. An item cannot be larger than 400 KB: a large cached value fails to write. Cache less, or use another store for it.
                3. Locks that never release: a crashed run left them behind. They expire after their expiry time.
                MD,
        ],
        's3' => [
            'storage' => <<<'MD'
                1. Open the bucket in the AWS console (S3). Check that the file exists under the path that the app asks for.
                2. 403 on upload from the browser: the CORS rules of the bucket must allow the domain of the app. 403 on download: the file is private, so the app must sign the URL.
                MD,
        ],
        'assets' => [
            'storage' => <<<'MD'
                1. 404 on assets right after a deploy: the asset upload step of the deployment failed, or a page still links to the assets of the old release. Check the deployment in the Vapor dashboard.
                2. The asset URL comes from `ASSET_URL`, which Vapor sets per release: do not hard-code it.
                MD,
        ],
        'cloudfront' => [
            'storage' => <<<'MD'
                1. CloudFront serves an old file: the file kept its name, so the CDN cache still holds it. Use versioned names (the build tool does this), or create an invalidation in the AWS console.
                2. CORS errors on fonts or scripts: the response of the asset must allow the domain of the app.
                MD,
        ],
        'deployer' => [
            'deploy' => <<<'MD'
                1. Read the failing step in the deployment of the Vapor dashboard, or in the CI log that ran `vapor deploy`: build, asset upload, hooks or activation.
                2. Build fails: the build steps of vapor.yml (composer, npm) fail the same way on your machine with the same lock files.
                3. The release is too large for Lambda: deploy as a Docker image (`runtime: docker` in vapor.yml), or remove files from the build.
                4. Errors start right after the deploy: deploy a fix. When the impact is severe and the fix takes too long, `vapor rollback <environment>` brings back the previous release. The database keeps the migrations that ran.
                MD,
        ],
    ];

    /**
     * How to reach a part when notes.yml says nothing: the team's own access notes replace this.
     */
    public static function access(string $part): string
    {
        $base = 'Vapor dashboard → the project → the environment. The AWS resources live in the AWS account that the team linked to Vapor: ask the team for a Vapor seat or an AWS role.';

        return match ($part) {
            'vapor' => '',
            'database' => "{$base} To run SQL: a SQL client on the endpoint of the database, through a jumpbox (`vapor jump`) when the database is private.",
            default => $base,
        };
    }

    /**
     * @param  bool  $commands  whether a step may tell people to run `vapor command`
     * @return array<string, string> incident category slug → steps for the part of the Vapor preset
     */
    public static function for(string $part, ?QueueDashboard $queueDashboard, bool $commands): array
    {
        if ($part === 'database') {
            return FixSteps::vaporDatabase();
        }

        $steps = self::PARTS[$part] ?? [];

        foreach ($steps as $slug => $text) {
            $steps[$slug] = strtr($text, [
                'LAMBDA_METRICS' => self::LAMBDA_METRICS,
                'MEMORY_KEY' => ['http_lambda' => 'memory', 'queue_lambda' => 'queue-memory', 'cli_lambda' => 'cli-memory'][$part] ?? 'memory',
                'FAILED_JOBS' => $queueDashboard?->failedJobsStep() ?? ($commands ? 'Failed jobs: `vapor command <environment> --command="queue:failed"` lists them, `queue:retry <id>` runs one again after the fix.' : FixSteps::FAILED_JOBS_TABLE),
                'HOOK_ERROR' => $commands ? 'Run the hook again by hand to read the full error: `vapor command <environment> --command="<the hook>"`.' : 'The CloudWatch log of the CLI function has the full error: the deploy hooks run there.',
                'SCHEDULE_LIST' => $commands ? '`vapor command <environment> --command="schedule:list"` shows the tasks and their next run. The CloudWatch log of the CLI function shows each `schedule:run`.' : 'The CloudWatch log of the CLI function shows each `schedule:run` and the tasks it started. The schedule itself is in `routes/console.php` or the console kernel.',
            ]);
        }

        return $steps;
    }
}
