<?php

declare(strict_types=1);

namespace PhpViewManager\Laravel;

use Illuminate\Support\ServiceProvider;
use PhpViewManager\Core\ViewConfig;
use PhpViewManager\Core\ViewEngine;

final class ViewManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/php-view-manager.php', 'php-view-manager');

        $this->app->singleton(ViewEngine::class, function ($app) {
            $cfg = $app['config']['php-view-manager'];

            $config = new ViewConfig(
                templatePath:       $cfg['template_path'] ?? resource_path('views'),
                compiledPath:       $cfg['compiled_path'] ?? storage_path('framework/views/compiled'),
                mode:               $app->environment('production') ? 'production' : 'development',
                generatedNamespace: $cfg['namespace']        ?? 'Generated',
                i18nEnabled:        $cfg['i18n']['enabled']  ?? true,
                defaultLocale:      $app->getLocale(),
                i18nCatalogPath:    $cfg['i18n']['catalog_path'] ?? resource_path('lang/vm'),
                i18nNamespace:      $cfg['i18n']['namespace']    ?? 'app',
                cacheDriver:        $cfg['cache']['driver']      ?? 'array',
                cachePath:          $cfg['cache']['path']        ?? storage_path('framework/views/cache'),
                lockPath:           storage_path('framework/views/locks'),
                templateExtension:  $cfg['template_extension'] ?? '.view.php',
            );

            $translator = new I18n\LaravelTranslatorBridge($app['translator']);

            return new ViewEngine($config, $translator);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/php-view-manager.php' => config_path('php-view-manager.php'),
        ], 'php-view-manager-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\CompileViewsCommand::class,
                Console\CheckI18nCatalogCommand::class,
            ]);
        }
    }
}
