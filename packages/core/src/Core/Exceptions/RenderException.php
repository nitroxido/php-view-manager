<?php

declare(strict_types=1);

namespace PhpViewManager\Core\Exceptions;

use RuntimeException;

final class RenderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $templateName = '',
        ?\Throwable $previous = null,
    ) {
        $ctx = $templateName !== '' ? " (template: {$templateName})" : '';
        parent::__construct($message . $ctx, 0, $previous);
    }
}
