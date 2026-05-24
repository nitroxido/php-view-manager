<?php

declare(strict_types=1);

namespace PhpViewManager\Symfony;

use Symfony\Component\HttpKernel\Bundle\Bundle;

final class PhpViewManagerBundle extends Bundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
