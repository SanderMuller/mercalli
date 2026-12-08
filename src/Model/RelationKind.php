<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Model;

/** What a relation carries. The map draws each kind with its own line, so a reader can tell a request from a queued job or a deploy step. */
enum RelationKind: string
{
    /** A synchronous call: a request, an invocation, a DNS answer. */
    case Request = 'request';

    /** Work handed over through a queue or a schedule. */
    case Async = 'async';

    /** Reads and writes of a store: a database, a cache, files. */
    case Data = 'data';

    /** A change to the running system: a deploy, a migration, a manual fix. */
    case Change = 'change';

    /** Traffic that moves to the secondary platform. */
    case Failover = 'failover';

    /** An incident category that a part can cause. */
    case Cause = 'cause';
}
