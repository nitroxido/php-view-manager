<?php

declare(strict_types=1);

namespace PhpViewManager\Core;

use PhpViewManager\Cache\CacheProvider;
use PhpViewManager\Core\Exceptions\RenderException;
use PhpViewManager\Plugins\PluginRegistry;
use PhpViewManager\Runtime\ComponentRegistry;
use PhpViewManager\Runtime\ContextStack;
use PhpViewManager\Runtime\Escaper;
use PhpViewManager\Runtime\I18n\TranslatorContract;
use PhpViewManager\Runtime\SectionBuffer;

/**
 * Abstract base class for all generated template classes.
 *
 * The code generator emits subclasses that implement render() and
 * call the helpers defined here.
 *
 * Dependency injection is done through a single TemplateServices VO so that
 * the generated class constructors remain stable regardless of what services
 * are added later.
 */
abstract class TemplateBase
{
    protected readonly ViewEngine         $engine;
    protected readonly ContextStack       $ctx;
    protected readonly Escaper            $escaper;
    protected readonly SectionBuffer      $sections;
    protected readonly ComponentRegistry  $components;
    protected readonly CacheProvider      $cache;
    protected readonly TranslatorContract $translator;
    protected readonly PluginRegistry     $plugins;
    protected readonly TemplateServices   $services;

    public function __construct(TemplateServices $services)
    {
        $this->services   = $services;
        $this->engine     = $services->engine;
        $this->ctx        = $services->ctx;
        $this->escaper    = $services->escaper;
        $this->sections   = $services->sections;
        $this->components = $services->components;
        $this->cache      = $services->cache;
        $this->translator = $services->translator;
        $this->plugins    = $services->plugins;
    }

    // -----------------------------------------------------------------------
    // Contract for generated classes
    // -----------------------------------------------------------------------

    /** @param array<string, mixed> $data */
    abstract public function render(array $data = []): string;

    // -----------------------------------------------------------------------
    // Output helpers used by generated code
    // -----------------------------------------------------------------------

    /**
     * HTML-escape a value (default context).
     */
    protected function escape(mixed $value, string $context = 'html'): string
    {
        return $this->escaper->escape($value, $context);
    }

    /**
     * Return a value unescaped (trust the developer to have sanitised it).
     */
    protected function raw(mixed $value): string
    {
        return (string)$value;
    }

    // -----------------------------------------------------------------------
    // i18n
    // -----------------------------------------------------------------------

    /**
     * @param array<string, mixed> $params
     */
    protected function trans(string $key, array $params = [], ?string $locale = null): string
    {
        return $this->translator->trans($key, $params, $locale);
    }

    // -----------------------------------------------------------------------
    // Include / Component
    // -----------------------------------------------------------------------

    /**
     * Render and return the output of another template.
     *
     * @param array<string, mixed> $data
     */
    protected function include(string $templateName, array $data = []): string
    {
        try {
            return $this->engine->render($templateName, array_merge($this->ctx->all(), $data));
        } catch (\Throwable $e) {
            throw new RenderException(
                "Failed to render included template '{$templateName}': " . $e->getMessage(),
                $templateName,
                $e,
            );
        }
    }

    /**
     * Render a component, pre-populating its sections with the given slot content.
     *
     * @param array<string, mixed> $props
     * @param array<string, string> $slots  Maps slot name to rendered HTML.
     */
    protected function component(string $name, array $props = [], array $slots = []): string
    {
        $fqcn     = $this->components->resolve($name);
        $instance = new $fqcn($this->services);

        // Inject named slots into the section buffer before rendering
        foreach ($slots as $slotName => $slotContent) {
            $this->sections->start("__slot__{$slotName}");
            echo $slotContent;
            $this->sections->end();
        }

        return $instance->render($props);
    }

    // -----------------------------------------------------------------------
    // Fragment cache helper
    // -----------------------------------------------------------------------

    /**
     * Retrieve or generate a cached fragment.
     *
     * @param string[]  $tags
     * @param callable(): string $fn
     */
    protected function cachedFragment(
        string   $key,
        callable $fn,
        ?int     $ttl  = null,
        array    $tags = [],
    ): string {
        // Append locale to key to prevent cross-locale cache bleed
        $locale      = $this->translator->getLocale();
        $localedKey  = "{$key}:{$locale}";

        $cached = $this->cache->get($localedKey);
        if ($cached !== null) {
            return $cached;
        }

        $content = $fn();
        $this->cache->put($localedKey, $content, $ttl, $tags);

        return $content;
    }
}
