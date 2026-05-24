<?php

declare(strict_types=1);

namespace PhpViewManager\Core\Exceptions;

use RuntimeException;

final class TemplateNotFoundException extends RuntimeException
{
    public function __construct(
        public readonly string $templateName,
        string $resolvedPath = '',
    ) {
        $path = $resolvedPath !== '' ? " (looked for: {$resolvedPath})" : '';
        parent::__construct("Template not found: '{$templateName}'{$path}");
    }
}
