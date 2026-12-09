<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

use SanderMuller\Mercalli\Model\ArchitectureBuilder;

interface Preset
{
    /** The top-level container under `gen` (`vapor` → `gen.vapor`). */
    public function container(): string;

    public function contribute(ArchitectureBuilder $builder, HostingRole $role): void;

    /** The element that receives traffic from outside; the failover flow switches between these. */
    public function entryId(): string;

    /** The element that runs the app's HTTP requests. */
    public function computeId(): string;

    /** The element that runs the migrations during a deploy. */
    public function migrationRunnerId(): string;

    /**
     * The label of the link from the runner to the migrations, from what the config shows: null when
     * the config shows that a deploy does not run them.
     */
    public function migrationRunLabel(ArchitectureBuilder $builder): ?string;

    /** The page in the app for failed jobs, when the app has one. */
    public function queueDashboard(): ?QueueDashboard;

    /** How to run an artisan command in an environment of this platform, as Markdown; null when the team runs no commands there. */
    public function artisan(string $command): ?string;

    /** The element that runs queued jobs. */
    public function workerId(): string;

    public function databaseId(): string;

    /** The DNS zone that points the domains at the entry, when the platform manages the DNS. */
    public function dnsId(): ?string;

    /** Runs after the sources: links the compute to the entry points that the sources found. */
    public function linkEntryPoints(ArchitectureBuilder $builder): void;
}
