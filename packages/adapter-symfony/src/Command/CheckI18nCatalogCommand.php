<?php

declare(strict_types=1);

namespace PhpViewManager\Symfony\Command;

use PhpViewManager\Core\ViewConfig;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'view:check-i18n', description: 'Check PhpViewManager i18n catalogs for missing or obsolete translations')]
final class CheckI18nCatalogCommand extends Command
{
    public function __construct(private readonly ViewConfig $config)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('locale', InputArgument::OPTIONAL, 'Locale to check', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $locale = $input->getArgument('locale') ?? $this->config->defaultLocale;
        $file   = rtrim($this->config->i18nCatalogPath, '/') . '/' . $locale . '.json';

        if (!file_exists($file)) {
            $io->warning("Catalog file not found: {$file}");
            return Command::SUCCESS;
        }

        $catalog  = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $messages = $catalog['messages'] ?? [];

        $missing  = 0;
        $obsolete = 0;

        foreach ($messages as $key => $entry) {
            $flags = $entry['flags'] ?? [];
            if (in_array('needs-review', $flags, true)) {
                $io->warning("  needs-review  {$key}");
                $missing++;
            }
            if (in_array('obsolete', $flags, true)) {
                $io->note("  obsolete      {$key}");
                $obsolete++;
            }
        }

        $io->success("Catalog check for [{$locale}]: {$missing} needs-review, {$obsolete} obsolete.");

        return Command::SUCCESS;
    }
}
