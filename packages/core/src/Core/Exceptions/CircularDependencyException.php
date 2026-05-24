<?php

declare(strict_types=1);

namespace PhpViewManager\Core\Exceptions;

use RuntimeException;

final class CircularDependencyException extends RuntimeException
{
    /** @param string[] $cycle */
    public function __construct(public readonly array $cycle)
    {
        parent::__construct('Circular template dependency detected: ' . implode(' => ', $cycle));
    }
}
