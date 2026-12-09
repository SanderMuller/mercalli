<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

/**
 * General steps to fix an incident in a hosting part, per incident category. They hold for every
 * app on the platform; the app's own steps (account, region, names) come from notes.yml.
 */
final class FixSteps
{
    /** The failed-job step when there is no dashboard and the team runs no commands on the server. */
    public const string FAILED_JOBS_TABLE = 'Failed jobs: the failed jobs table of the database (`failed_jobs` by default) lists them, with their exception.';

    private const string MYSQL_LOCKS = <<<'MD'
        Lock waits or deadlocks: connect to the database and run `SHOW FULL PROCESSLIST;` for the queries that run and wait, and `SHOW ENGINE INNODB STATUS;` (sections TRANSACTIONS and LATEST DETECTED DEADLOCK) for the transaction that holds the lock. On PostgreSQL: `SELECT pid, state, wait_event, query FROM pg_stat_activity;`.
        MD;

    private const string SLOW_AFTER_DEPLOY = 'Slow queries that started with a deploy: check first with step 2 whether a migration of that deploy still runs, or another long query loads the database. A rollback does not stop a running query or migration, and it does not undo a migration. When the new code causes the slow queries, deploy a fix: the query or an index.';

    private const string HALFWAY_MIGRATION = <<<'MD'
        1. Read the output of the failing step in the deployment log: the migration and the SQL error.
        2. A hanging deploy: `SHOW FULL PROCESSLIST;` shows the `ALTER TABLE` and the queries in state `Waiting for table metadata lock`. A long transaction or a long query on that table holds the lock. Stop that one, or stop the `ALTER TABLE`.
        3. A migration that stopped halfway: compare the table with the migration. MySQL commits each DDL statement on its own, so part of it can be done while the `migrations` table has no row for it. Guard each step (`Schema::hasColumn`, `Schema::hasIndex`) and deploy again; do not edit the `migrations` table by hand.
        4. A migration that cannot finish in the deploy window (a large table): move the work out of the deploy, for example to a queued job.
        MD;

    public const string VAPOR_DATABASE = <<<'MD'
        1. Open the database in the AWS console: RDS → Databases → the database of the environment. On the Monitoring tab, compare CPU, DatabaseConnections and FreeableMemory with the start of the incident. Performance Insights, when it is on, shows the top SQL and the wait events.
        2. MYSQL_LOCKS On RDS MySQL, stop a query of another user with `CALL mysql.rds_kill(<id>);`.
        3. Too many connections: every Lambda container holds its own connection, so the concurrency of the HTTP, queue and CLI functions together can pass `max_connections`. Lower `concurrency` or `queue-concurrency` in vapor.yml, or put an RDS Proxy in front of the database.
        4. CPU or memory at the limit: scale the database to a larger instance class in the Vapor dashboard. Expect a short failover or restart.
        5. SLOW_AFTER_DEPLOY Roll back with `vapor rollback <environment>` only when the impact is severe and the fix takes too long.
        MD;

    public const string VAPOR_MIGRATION = self::HALFWAY_MIGRATION . "\n" . <<<'MD'
        5. On Vapor the deploy hooks run in the CLI function, so its `cli-timeout` in vapor.yml caps a migration. On RDS MySQL, stop a statement with `CALL mysql.rds_kill(<id>);`.
        MD;

    public const string CLOUD_DATABASE = <<<'MD'
        1. Open the environment in the Laravel Cloud dashboard and then its database: compare CPU, connections and storage with the start of the incident.
        2. MYSQL_LOCKS Stop a query with `KILL <id>;` (PostgreSQL: `SELECT pg_terminate_backend(<pid>);`).
        3. Too many connections, or CPU at the limit: scale the database in the dashboard, or lower the number of app replicas and queue workers.
        4. SLOW_AFTER_DEPLOY Deploy the previous commit again only when the impact is severe and the fix takes too long.
        MD;

    public const string CLOUD_MIGRATION = self::HALFWAY_MIGRATION . "\n" . <<<'MD'
        5. On Laravel Cloud the deploy commands run before the new release gets traffic: the old release keeps serving while a migration holds a lock.
        MD;

    public const string MANUAL_DATABASE = <<<'MD'
        1. Ask the team who ran a query, a data fix or a script on this database in the incident window. Check the tickets and the chat for an approved data fix.
        2. Running now: `SHOW FULL PROCESSLIST;` shows each connection with its `User`, `Host` and running time. A long transaction from a person's SQL client, a tunnel or a bastion host can hold locks that block the app. PostgreSQL: `SELECT usename, client_addr, state, xact_start, query FROM pg_stat_activity;`.
        3. Already done: search the audit log or the general log of the database, when it is on, by user and time. Compare `updated_at` on the changed rows with the deploy and job times: a change that no deploy or job explains points to a manual query.
        4. Rows changed in error: restore a point-in-time copy to a new database and copy the rows back. Do not restore over the live database.
        5. Prevent the next one: put a data fix in a reviewed migration or command, and give people read-only access by default.
        MD;

    public const string MANUAL_MIGRATION = <<<'MD'
        1. A schema change that no deploy made: compare the `migrations` table (the `batch` and the order) with the deployment log, and the tables with the migrations. A row with no deploy, or a column with no migration, points to `php artisan migrate` or DDL run by hand.
        2. Ask the team who ran it, and on which environment. A command run from a laptop with the wrong environment settings changes the wrong database.
        3. Bring the schema and the `migrations` table back in line with a new, guarded migration (`Schema::hasColumn`, `Schema::hasIndex`) that the next deploy runs. Do not edit the `migrations` table by hand.
        MD;

    /**
     * @return array<string, string> incident category slug → steps
     */
    public static function migrations(): array
    {
        return ['migration' => self::HALFWAY_MIGRATION];
    }

    /**
     * @return array<string, string> incident category slug → steps
     */
    public static function manualDatabaseAccess(): array
    {
        return ['database' => self::MANUAL_DATABASE, 'migration' => self::MANUAL_MIGRATION];
    }

    /**
     * @return array<string, string> incident category slug → steps
     */
    public static function vaporDatabase(): array
    {
        return ['database' => self::expand(self::VAPOR_DATABASE), 'migration' => self::VAPOR_MIGRATION];
    }

    /**
     * @return array<string, string> incident category slug → steps
     */
    public static function cloudDatabase(): array
    {
        return ['database' => self::expand(self::CLOUD_DATABASE), 'migration' => self::CLOUD_MIGRATION];
    }

    private static function expand(string $steps): string
    {
        return str_replace(['MYSQL_LOCKS', 'SLOW_AFTER_DEPLOY'], [self::MYSQL_LOCKS, self::SLOW_AFTER_DEPLOY], $steps);
    }
}
