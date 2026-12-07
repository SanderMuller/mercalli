<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Generation;

use Illuminate\Filesystem\Filesystem;
use SanderMuller\Mercalli\Exceptions\WriteFailed;
use Symfony\Component\Finder\SplFileInfo;

/** The `generated/` directory of the model. Only Mercalli writes here. */
final readonly class GeneratedDirectory
{
    public function __construct(private Filesystem $files) {}

    /**
     * @param  array<string, string>  $files  path relative to the directory → contents
     */
    public function drift(string $directory, array $files): Drift
    {
        $current = $this->read($directory);

        $changed = array_keys(array_filter($files, static fn (string $contents, string $path): bool => isset($current[$path]) && $current[$path] !== $contents, ARRAY_FILTER_USE_BOTH));
        $new = array_keys(array_diff_key($files, $current));
        $obsolete = array_keys(array_diff_key($current, $files));

        sort($changed);
        sort($new);
        sort($obsolete);

        return new Drift($changed, $new, $obsolete);
    }

    /**
     * Replaces the directory with exactly these files. The new files are written next to it first
     * and swapped in with renames, so a failure leaves the old directory in place.
     *
     * @param  array<string, string>  $files
     */
    public function replace(string $directory, array $files): Drift
    {
        $drift = $this->drift($directory, $files);

        if ($drift->isEmpty()) {
            return $drift;
        }

        $staging = "{$directory}.mercalli-new";
        $previous = "{$directory}.mercalli-old";
        $this->refuseLinks($directory, $staging, $previous);

        if (! $this->files->isDirectory($directory) && $this->files->isDirectory($previous)) {
            $this->files->moveDirectory($previous, $directory);
        }

        $this->files->deleteDirectory($staging);
        $this->files->deleteDirectory($previous);

        foreach ($files as $path => $contents) {
            $this->files->ensureDirectoryExists(dirname("{$staging}/{$path}"));
            $this->files->put("{$staging}/{$path}", $contents);
        }

        if ($this->files->isDirectory($directory) && ! $this->files->moveDirectory($directory, $previous)) {
            throw new WriteFailed("Cannot move {$directory} aside.");
        }

        if (! $this->files->moveDirectory($staging, $directory)) {
            $restored = ! $this->files->isDirectory($previous) || $this->files->moveDirectory($previous, $directory);

            throw new WriteFailed($restored ? "Cannot move the new files into {$directory}." : "Cannot move the new files into {$directory}, and the old files stay in {$previous}.");
        }

        if (! $this->files->deleteDirectory($previous) && $this->files->isDirectory($previous)) {
            throw new WriteFailed("The new files are in place, but {$previous} cannot be removed. Remove it: LikeC4 reads it too.");
        }

        return $drift;
    }

    /** Laravel's deleteDirectory() empties the target of a symlink, which can be outside the model. */
    private function refuseLinks(string ...$paths): void
    {
        foreach ($paths as $path) {
            if (is_link($path)) {
                throw new WriteFailed("{$path} is a symbolic link. Mercalli does not write through links.");
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function read(string $directory): array
    {
        if (! $this->files->isDirectory($directory)) {
            return [];
        }

        $contents = [];

        /** @var SplFileInfo $file */
        foreach ($this->files->allFiles($directory) as $file) {
            $contents[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        return $contents;
    }
}
