<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources;

use Illuminate\Contracts\Foundation\Application;

/** The root namespace of the app code, `App\` when the project has no composer.json to read it from. */
final class AppNamespace
{
    public static function of(Application $app): string
    {
        return is_file($app->basePath('composer.json')) ? $app->getNamespace() : 'App\\';
    }
}
