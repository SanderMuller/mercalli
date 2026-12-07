<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Commands;

use Illuminate\Filesystem\Filesystem;
use JsonException;
use Override;
use SanderMuller\Mercalli\Exceptions\InvalidConfig;
use SanderMuller\Mercalli\MercalliConfig;
use stdClass;

final class McpCommand extends MercalliCommand
{
    private const string SERVER = 'mercalli';

    protected $signature = 'mercalli:mcp {--write : Add the server to .mcp.json in the project root}';

    protected $description = 'Print (or write) the .mcp.json entry for the LikeC4 MCP server on this model';

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    #[Override]
    protected function perform(MercalliConfig $config): int
    {
        $command = $this->likeC4($config)->command(['mcp', '--stdio', $this->relativePath($config->path)]);
        $server = ['command' => $command[0], 'args' => array_slice($command, 1)];

        if (! $this->option('write')) {
            $this->line($this->json(['mcpServers' => [self::SERVER => $server]]));

            return self::SUCCESS;
        }

        $path = base_path('.mcp.json');
        // Objects, not arrays: an array round trip turns another server's `"env": {}` into `[]`.
        $existing = $this->files->exists($path) ? $this->decode($this->files->get($path)) : new stdClass();
        $servers = $existing->mcpServers ?? null;
        $servers = $servers instanceof stdClass ? $servers : new stdClass();
        $servers->mercalli = $server;

        $existing->mcpServers = $servers;

        $this->files->put($path, $this->json($existing) . "\n");
        $this->components->info("Added the '" . self::SERVER . "' server to .mcp.json.");

        return self::SUCCESS;
    }

    private function decode(string $json): stdClass
    {
        try {
            $decoded = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new InvalidConfig(".mcp.json is not valid JSON: {$jsonException->getMessage()}", previous: $jsonException);
        }

        if (! $decoded instanceof stdClass) {
            throw new InvalidConfig('.mcp.json must hold a JSON object.');
        }

        return $decoded;
    }

    /**
     * @param  array<mixed>|stdClass  $data
     */
    private function json(array|stdClass $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
