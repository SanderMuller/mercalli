<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('mercalli-triage')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
Incident triage on the Mercalli architecture map of this Laravel app. Pass the symptom or the full
error text to the triage tool; it needs no key words. It returns the matching incident categories with
what to check first, where to look, the known risks, and per part: the resource names per environment,
how to get access, its facts and the steps to fix it. Lead with the first part that has steps, and quote
its access text: the person on call may not know the system. The map tells where
to look, not what is wrong: confirm with the logs, Sentry and the hosting dashboards. For the elements,
relations and views themselves, use the LikeC4 MCP server (`mercalli`).
TEXT)]
final class MercalliServer extends Server
{
    /** The handle for `php artisan mcp:start`. */
    public const string MCP_HANDLE = 'mercalli-triage';

    protected array $tools = [
        TriageTool::class,
    ];
}
