<?php

declare(strict_types=1);

namespace PhpViewManager\Core\Exceptions;

use RuntimeException;

class CompileException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $templateFile = '',
        public readonly int    $templateLine = 0,
        ?\Throwable $previous = null,
    ) {
        $location = $templateFile !== '' ? " in {$templateFile}:{$templateLine}" : '';
        parent::__construct($message . $location, 0, $previous);
    }
}
