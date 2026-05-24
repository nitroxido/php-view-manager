<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @yield('name') or @yield('name', 'default') */
final class YieldNode extends Node
{
    public function __construct(
        public readonly string  $name,
        public readonly ?string $default,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
