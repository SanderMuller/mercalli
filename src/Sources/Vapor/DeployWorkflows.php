<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Vapor;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The GitHub Actions workflows that run `vapor deploy`, directly or through a local action
 * (`uses: ./.github/actions/…`). File names and triggers only: never inputs, secrets or commands.
 */
final class DeployWorkflows
{
    private const string DEPLOY = '/\bvapor(?:-cli)?\s+deploy\b/';

    /**
     * @return array<string, string> workflow file → its triggers, sorted by file
     */
    public static function in(string $basePath): array
    {
        $files = [...self::glob("{$basePath}/.github/workflows/*.yml"), ...self::glob("{$basePath}/.github/workflows/*.yaml")];
        $workflows = [];

        foreach ($files as $file) {
            $text = (string) file_get_contents($file);

            if (self::deploys($text, $basePath)) {
                $workflows[basename($file)] = self::triggers($text);
            }
        }

        ksort($workflows);

        return $workflows;
    }

    /**
     * @return list<string>
     */
    private static function glob(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }

    private static function deploys(string $text, string $basePath): bool
    {
        if (preg_match(self::DEPLOY, $text) === 1) {
            return true;
        }

        preg_match_all('/uses:\s*[\'"]?\.\/([^\s\'"#]+)/', $text, $matches);

        foreach ($matches[1] as $action) {
            foreach (['action.yml', 'action.yaml'] as $name) {
                $path = "{$basePath}/" . rtrim($action, '/') . "/{$name}";

                if (is_file($path) && preg_match(self::DEPLOY, (string) file_get_contents($path)) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function triggers(string $text): string
    {
        try {
            $workflow = Yaml::parse($text);
        } catch (ParseException) {
            return 'unknown trigger';
        }

        $on = is_array($workflow) ? ($workflow['on'] ?? null) : null;
        $events = match (true) {
            is_string($on) => [$on => null],
            is_array($on) && array_is_list($on) => array_fill_keys(array_filter($on, is_string(...)), null),
            is_array($on) => $on,
            default => [],
        };

        $triggers = array_map(self::trigger(...), array_map(strval(...), array_keys($events)), array_values($events));

        return $triggers === [] ? 'unknown trigger' : implode(', ', $triggers);
    }

    private static function trigger(string $event, mixed $settings): string
    {
        $branches = is_array($settings) && is_array($settings['branches'] ?? null) ? array_filter($settings['branches'], is_string(...)) : [];

        return match ($event) {
            'push' => $branches === [] ? 'push' : 'push to ' . implode(', ', $branches),
            'workflow_dispatch' => 'manual run',
            'workflow_call' => 'called by another workflow',
            default => $event,
        };
    }
}
