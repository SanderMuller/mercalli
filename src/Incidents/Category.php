<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Incidents;

/**
 * The slugs of the built-in incident categories. Config that names a category, such as
 * mercalli.dev_page.shows or mercalli.incidents, can use them as keys: Category::Deploy->value.
 * A category of the app's own keeps a plain string slug.
 */
enum Category: string
{
    case Ai = 'ai';
    case Database = 'database';
    case Migration = 'migration';
    case Deploy = 'deploy';
    case Compute = 'compute';
    case Queue = 'queue';
    case Scheduler = 'scheduler';
    case Cache = 'cache';
    case Storage = 'storage';
    case Timeout = 'timeout';

    /** Only with a secondary hosting platform. */
    case Failover = 'failover';
}
