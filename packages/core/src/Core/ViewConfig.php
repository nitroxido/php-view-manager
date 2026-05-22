<?php

declare(strict_types=1);

namespace PhpViewManager\Core;

/**
 * Immutable configuration value object for the view engine.
 */
final readonly class ViewConfig
{
    /**
     * @param string $templatePath       Root directory for .view.php source files.
     * @param string $compiledPath       Directory where compiled PHP classes are written.
     * @param string $mode               'development' | 'production'
     * @param string $generatedNamespace Root PHP namespace for generated classes.
     * @param bool   $i18nEnabled        Whether i18n extraction/lookup is active.
     * @param string $defaultLocale      Default locale tag (e.g. 'en').
     * @param string $i18nCatalogPath    Directory holding locale JSON catalog files.
     * @param string $i18nNamespace      Default catalog namespace for auto-extracted keys.
     * @param string $cacheDriver        'filesystem' | 'array' | 'null'
     * @param string $cachePath          Root directory for filesystem cache entries.
     * @param string $lockPath           Directory for compiler lock files.
     * @param string $templateExtension  Template file extension (default '.view.php').
     */
    public function __construct(
        public string $templatePath,
        public string $compiledPath,
        public string $mode               = 'development',
        public string $generatedNamespace = 'Generated',
        public bool   $i18nEnabled        = true,
        public string $defaultLocale      = 'en',
        public string $i18nCatalogPath    = '',
        public string $i18nNamespace      = '',
        public string $cacheDriver        = 'array',
        public string $cachePath          = '',
        public string $lockPath           = '',
        public string $templateExtension  = '.view.php',
    ) {}

    public function isDevelopment(): bool
    {
        return $this->mode === 'development';
    }

    public function isProduction(): bool
    {
        return $this->mode === 'production';
    }
}
