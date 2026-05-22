<?php

declare(strict_types=1);

namespace PhpViewManager\Symfony\Command;

use PhpViewManager\Core\ViewEngine;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'view:compile', description: 'Compile all PhpViewManager templates')]
final class CompileViewsCommand extends Command
{
    public function __construct(private readonly ViewEngine $engine)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Compiling templates...</info>');
        $result = $this->engine->bootstrap();

        if (!$result->success) {
            foreach ($result->errors as $tpl => $err) {
                $output->writeln("<error>  FAIL: {$tpl}: {$err}</error>");
            }
            $output->writeln('<error>Compilation finished with errors.</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            '<info>Done: %d compiled, %d skipped in %.2fs.</info>',
            $result->compiled,
            $result->skipped,
            $result->duration,
        ));

        return Command::SUCCESS;
    }
}
