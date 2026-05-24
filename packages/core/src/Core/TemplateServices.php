<?php

declare(strict_types=1);

namespace PhpViewManager\Core;

use PhpViewManager\Cache\CacheProvider;
use PhpViewManager\Plugins\PluginRegistry;
use PhpViewManager\Runtime\ComponentRegistry;
use PhpViewManager\Runtime\ContextStack;
use PhpViewManager\Runtime\Escaper;
use PhpViewManager\Runtime\I18n\TranslatorContract;
use PhpViewManager\Runtime\SectionBuffer;

/**
 * Bundle of all runtime services injected into every TemplateBase instance.
 *
 * Using a single VO rather than individual constructor args keeps generated
 * class constructors trivially simple:  new GeneratedClass($this->services)
 */
final readonly class TemplateServices
{
    public function __construct(
        public ViewEngine         $engine,
        public ContextStack       $ctx,
        public Escaper            $escaper,
        public SectionBuffer      $sections,
        public ComponentRegistry  $components,
        public CacheProvider      $cache,
        public TranslatorContract $translator,
        public PluginRegistry     $plugins,
    ) {}
}
