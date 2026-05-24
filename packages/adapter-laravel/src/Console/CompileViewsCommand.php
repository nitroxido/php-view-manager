<?php

declare(strict_types=1);

namespace PhpViewManager\Laravel\Console;

use Illuminate\Console\Command;
use PhpViewManager\Core\ViewEngine;

final class CompileViewsCommand extends Command
{
    protected $signature   = 'view:compile {--force : Force recompilation of all templates}';
    protected $description = 'Compile all PhpViewManager templates';

    public function handle(ViewEngine $engine): int
    {
        $this->info('Compiling templates...');
        $result = $engine->bootstrap();

        if (!$result->success) {
            foreach ($result->errors as $tpl => $err) {
                $this->error("  FAIL: {$tpl}: {$err}");
            }
            $this->error('Compilation finished with errors.');
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Done: %d compiled, %d skipped in %.2fs.',
            $result->compiled,
            $result->skipped,
            $result->duration,
        ));

        return self::SUCCESS;
    }
}
