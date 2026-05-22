<?php

/**
 * Vanilla PHP bootstrap for PhpViewManager.
 *
 * Copy this file to your project root and adjust paths as needed.
 */

require_once __DIR__ . '/vendor/autoload.php';

use PhpViewManager\Core\ViewConfig;
use PhpViewManager\Core\ViewEngine;

$config = new ViewConfig(
    templatePath:      __DIR__ . '/templates',
    compiledPath:      __DIR__ . '/cache/compiled',
    mode:              getenv('APP_ENV') === 'production' ? 'production' : 'development',
    i18nEnabled:       true,
    defaultLocale:     'en',
    i18nCatalogPath:   __DIR__ . '/lang',
    i18nNamespace:     'app',
    cacheDriver:       'filesystem',
    cachePath:         __DIR__ . '/cache/fragments',
    lockPath:          __DIR__ . '/cache/locks',
);

$engine = new ViewEngine($config);

// Pre-compile all templates (recommended in production deploy step)
// $engine->bootstrap();

return $engine;
