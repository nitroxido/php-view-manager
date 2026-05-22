<?php

declare(strict_types=1);

namespace PhpViewManager\Laravel\Console;

use Illuminate\Console\Command;

/**
 * Validates the i18n catalogs: reports missing translations and obsolete keys.
 */
final class CheckI18nCatalogCommand extends Command
{
    protected $signature   = 'view:check-i18n {locale? : Locale to check (defaults to app locale)}';
    protected $description = 'Check PhpViewManager i18n catalogs for missing or obsolete translations';

    public function handle(): int
    {
        $locale      = $this->argument('locale') ?? config('app.locale', 'en');
        $catalogPath = config('php-view-manager.i18n.catalog_path', resource_path('lang/vm'));
        $file        = $catalogPath . DIRECTORY_SEPARATOR . $locale . '.json';

        if (!file_exists($file)) {
            $this->warn("Catalog file not found: {$file}");
            return self::SUCCESS;
        }

        $catalog  = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $messages = $catalog['messages'] ?? [];

        $missing   = 0;
        $obsolete  = 0;

        foreach ($messages as $key => $entry) {
            $flags = $entry['flags'] ?? [];
            if (in_array('needs-review', $flags, true)) {
                $this->warn("  needs-review  {$key}");
                $missing++;
            }
            if (in_array('obsolete', $flags, true)) {
                $this->line("  obsolete      {$key}");
                $obsolete++;
            }
        }

        $this->info("Catalog check for [{$locale}]: {$missing} needs-review, {$obsolete} obsolete.");

        return self::SUCCESS;
    }
}
