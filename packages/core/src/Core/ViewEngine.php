<?php

declare(strict_types=1);

namespace PhpViewManager\Core;

use PhpViewManager\Bootstrap\BootstrapCompiler;
use PhpViewManager\Bootstrap\BootstrapResult;
use PhpViewManager\Cache\ArrayCache;
use PhpViewManager\Cache\CacheProvider;
use PhpViewManager\Cache\FilesystemCache;
use PhpViewManager\Compiler\ChangeDetector;
use PhpViewManager\Compiler\CompilerPipeline;
use PhpViewManager\Compiler\LockManager;
use PhpViewManager\Core\Exceptions\CompileException;
use PhpViewManager\Core\Exceptions\RenderException;
use PhpViewManager\Core\Exceptions\TemplateNotFoundException;
use PhpViewManager\Plugins\PluginRegistry;
use PhpViewManager\Runtime\ComponentRegistry;
use PhpViewManager\Runtime\ContextStack;
use PhpViewManager\Runtime\Escaper;
use PhpViewManager\Runtime\I18n\IcuCatalogLoader;
use PhpViewManager\Runtime\I18n\NullTranslator;
use PhpViewManager\Runtime\I18n\TranslatorContract;
use PhpViewManager\Runtime\SectionBuffer;

/**
 * Main entry point.
 *
 * Usage:
 *   $engine = ViewEngine::create(new ViewConfig(
 *       templatePath: '/app/resources/views',
 *       compiledPath: '/app/storage/framework/views',
 *   ));
 *   echo $engine->render('pages.home', ['title' => 'Hello']);
 */
final class ViewEngine
{
    private readonly TemplateServices  $services;
    private readonly CompilerPipeline  $compiler;
    private readonly ChangeDetector    $changeDetector;

    /** @var array<string, class-string<TemplateBase>> */
    private array $classMap = [];

    // -----------------------------------------------------------------------
    // Factory / construction
    // -----------------------------------------------------------------------

    public function __construct(
        private readonly ViewConfig        $config,
        ?TranslatorContract                $translator   = null,
        ?CacheProvider                     $cache        = null,
        ?PluginRegistry                    $plugins      = null,
        ?ComponentRegistry                 $components   = null,
    ) {
        $translator ??= $this->buildDefaultTranslator();
        $cache      ??= $this->buildDefaultCache();
        $plugins    ??= new PluginRegistry();
        $components ??= new ComponentRegistry();

        // Bootstrap the component auto-resolver to use dot-notation names
        $components->setAutoResolver(fn(string $name) => $this->resolveCompiledFqcn($name));

        $this->compiler       = $this->buildCompilerPipeline();
        $this->changeDetector = new ChangeDetector();

        $this->services = new TemplateServices(
            engine:     $this,
            ctx:        new ContextStack(),
            escaper:    new Escaper(),
            sections:   new SectionBuffer(),
            components: $components,
            cache:      $cache,
            translator: $translator,
            plugins:    $plugins,
        );
    }

    /** Convenience factory. */
    public static function create(ViewConfig $config, mixed ...$deps): self
    {
        return new self($config, ...$deps);
    }

    // -----------------------------------------------------------------------
    // Bootstrap
    // -----------------------------------------------------------------------

    /**
     * Pre-compile all stale templates at bootstrap time.
     * Call this once during application startup.
     */
    public function bootstrap(): BootstrapResult
    {
        $lockManager = new LockManager(
            $this->config->lockPath ?: sys_get_temp_dir() . '/phpvm_locks',
        );

        $bootstrapper = new BootstrapCompiler($this->compiler, $lockManager, $this->config->templateExtension);

        return $bootstrapper->bootstrap(
            $this->config->templatePath,
            $this->config->compiledPath,
            $this->config->mode,
        );
    }

    // -----------------------------------------------------------------------
    // Rendering
    // -----------------------------------------------------------------------

    /**
     * Render a template by dot-notation name.
     *
     * @param  array<string, mixed> $data
     * @throws TemplateNotFoundException
     * @throws RenderException
     */
    public function render(string $name, array $data = []): string
    {
        $this->validateTemplateName($name);

        // Reset section buffer for top-level renders
        $this->services->sections->reset();

        $class = $this->loadTemplateClass($name);

        try {
            /** @var TemplateBase $instance */
            $instance = new $class($this->services);
            return $instance->render($data);
        } catch (RenderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RenderException(
                'Render failed: ' . $e->getMessage(),
                $name,
                $e,
            );
        }
    }

    // -----------------------------------------------------------------------
    // Getters (for adapter use)
    // -----------------------------------------------------------------------

    public function getConfig(): ViewConfig
    {
        return $this->config;
    }

    public function getServices(): TemplateServices
    {
        return $this->services;
    }

    // -----------------------------------------------------------------------
    // Template class loading
    // -----------------------------------------------------------------------

    /**
     * Ensure the compiled class is loaded and return its FQCN.
     *
     * @return class-string<TemplateBase>
     * @throws TemplateNotFoundException
     * @throws CompileException
     */
    private function loadTemplateClass(string $name): string
    {
        if (isset($this->classMap[$name])) {
            return $this->classMap[$name];
        }

        $compiledPath = $this->compiler->computeCompiledPath($name);
        $templatePath = $this->resolveTemplatePath($name);

        // In development mode: compile on demand
        if ($this->config->isDevelopment()) {
            $needsCompile = $this->changeDetector->needsCompile($templatePath, $compiledPath);
            if ($needsCompile) {
                if (!file_exists($templatePath)) {
                    throw new TemplateNotFoundException($name, $templatePath);
                }
                $this->compiler->compile($templatePath, $name);
            }
        } elseif (!file_exists($compiledPath)) {
            throw new TemplateNotFoundException($name, $compiledPath);
        }

        if (!file_exists($compiledPath)) {
            throw new TemplateNotFoundException($name, $compiledPath);
        }

        require_once $compiledPath;

        $fqcn = $this->resolveCompiledFqcn($name);

        if (!class_exists($fqcn)) {
            throw new RenderException(
                "Compiled class '{$fqcn}' was not found after loading '{$compiledPath}'",
                $name,
            );
        }

        /** @var class-string<TemplateBase> $fqcn */
        return $this->classMap[$name] = $fqcn;
    }

    /**
     * Validate that a template name contains only safe characters.
     *
     * Allowed: alphanumerics, dots, hyphens, underscores.
     * Rejected: path separators, null bytes, ".." traversal sequences.
     *
     * @throws \InvalidArgumentException
     */
    private function validateTemplateName(string $name): void
    {
        if ($name === '') {
            throw new \InvalidArgumentException('Template name must not be empty.');
        }

        if (!preg_match('/^[a-zA-Z0-9._\-]+$/', $name)) {
            throw new \InvalidArgumentException(
                "Invalid template name '{$name}': only alphanumerics, dots, hyphens, and underscores are allowed."
            );
        }

        if (str_contains($name, '..')) {
            throw new \InvalidArgumentException(
                "Template name '{$name}' must not contain '..'."
            );
        }
    }

    /** Resolve dot-notation template name to the source file path. */
    private function resolveTemplatePath(string $name): string
    {
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $name);
        return $this->config->templatePath
            . DIRECTORY_SEPARATOR
            . $relative
            . $this->config->templateExtension;
    }

    /**
     * Convert dot-notation template name to the expected FQCN of the compiled class.
     * "pages.home" => "{generatedNamespace}\Pages\Home"
     */
    private function resolveCompiledFqcn(string $name): string
    {
        $parts     = array_map(fn(string $s) => ucfirst($s), explode('.', $name));
        $className = array_pop($parts);
        $ns        = implode('\\', $parts);

        $base = rtrim($this->config->generatedNamespace, '\\');

        return $ns !== ''
            ? "{$base}\\{$ns}\\{$className}"
            : "{$base}\\{$className}";
    }

    // -----------------------------------------------------------------------
    // Service construction helpers
    // -----------------------------------------------------------------------

    private function buildDefaultTranslator(): TranslatorContract
    {
        if ($this->config->i18nEnabled && $this->config->i18nCatalogPath !== '') {
            return new IcuCatalogLoader(
                $this->config->i18nCatalogPath,
                $this->config->defaultLocale,
            );
        }

        return new NullTranslator($this->config->defaultLocale);
    }

    private function buildDefaultCache(): CacheProvider
    {
        return match ($this->config->cacheDriver) {
            'filesystem' => new FilesystemCache(
                $this->config->cachePath ?: sys_get_temp_dir() . '/phpvm_cache',
            ),
            default => new ArrayCache(),
        };
    }

    private function buildCompilerPipeline(): CompilerPipeline
    {
        return new CompilerPipeline(
            compiledBasePath:   $this->config->compiledPath,
            generatedNamespace: $this->config->generatedNamespace,
            i18nEnabled:        $this->config->i18nEnabled,
            catalogBasePath:    $this->config->i18nCatalogPath,
            defaultLocale:      $this->config->defaultLocale,
            defaultNamespace:   $this->config->i18nNamespace,
        );
    }
}
