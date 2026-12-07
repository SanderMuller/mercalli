<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Vapor;

use BackedEnum;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Finder\SplFileInfo;
use UnitEnum;

/**
 * Finds the queue of each queued class by reading its source: `$queue = '…'`, `$this->onQueue('…')`
 * or `$this->onQueue(Enum::Case)`. Classes without an explicit queue use the default queue and are skipped.
 */
final readonly class JobQueueScanner
{
    /** `$this->onQueue()` only: `Other::dispatch()->onQueue()` names the queue of another job. */
    private const string LITERAL = '/(?:\$queue\s*=|\$this->onQueue\()\s*[\'"]([^\'"]+)[\'"]/';

    private const string ENUM_CASE = '/(?:\$queue\s*=|\$this->onQueue\()\s*(\\\\?[A-Z][\w\\\\]*)::([A-Za-z_]\w*)/';

    public function __construct(private Filesystem $files) {}

    /**
     * @return array<string, list<string>> queue name → job families (namespace below the app namespace), sorted
     */
    public function scan(string $directory, string $appNamespace): array
    {
        if (! $this->files->isDirectory($directory)) {
            return [];
        }

        $families = [];

        /** @var SplFileInfo $file */
        foreach ($this->files->allFiles($directory) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = $this->withoutComments($file->getContents());

            if (! str_contains($source, 'ShouldQueue')) {
                continue;
            }

            $family = $this->family($source, $appNamespace);

            foreach ($this->queues($source) as $queue) {
                $families[$queue][$family] = true;
            }
        }

        ksort($families);

        return array_map(static function (array $names): array {
            $names = array_keys($names);
            sort($names);

            return $names;
        }, $families);
    }

    /**
     * @return list<string>
     */
    private function queues(string $source): array
    {
        preg_match_all(self::LITERAL, $source, $literals);
        preg_match_all(self::ENUM_CASE, $source, $cases, PREG_SET_ORDER);

        $queues = $literals[1];

        foreach ($cases as [, $enum, $case]) {
            $value = $this->enumValue($this->resolveClass($source, $enum), $case);

            if ($value !== null) {
                $queues[] = $value;
            }
        }

        return array_values(array_unique($queues));
    }

    private function enumValue(string $enum, string $case): ?string
    {
        if (! enum_exists($enum) || ! defined("{$enum}::{$case}")) {
            return null;
        }

        $value = constant("{$enum}::{$case}");

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value instanceof UnitEnum ? $value->name : null;
    }

    private function resolveClass(string $source, string $name): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }

        $short = explode('\\', $name)[0];

        if (preg_match('/^use\s+([\w\\\\]+\\\\' . preg_quote($short, '/') . ')\s*;/m', $source, $use) === 1) {
            return $use[1] . substr($name, strlen($short));
        }

        if (preg_match('/^use\s+([\w\\\\]+)\s+as\s+' . preg_quote($short, '/') . '\s*;/m', $source, $alias) === 1) {
            return $alias[1] . substr($name, strlen($short));
        }

        return ltrim($this->namespace($source) . '\\' . $name, '\\');
    }

    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_string($token)) {
                $code .= $token;
            } elseif ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT) {
                $code .= $token[1];
            }
        }

        return $code;
    }

    private function family(string $source, string $appNamespace): string
    {
        $namespace = $this->namespace($source);
        $prefix = rtrim($appNamespace, '\\') . '\\';

        return str_starts_with($namespace, $prefix) ? substr($namespace, strlen($prefix)) : $namespace;
    }

    private function namespace(string $source): string
    {
        return preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', $source, $match) === 1 ? $match[1] : '';
    }
}
