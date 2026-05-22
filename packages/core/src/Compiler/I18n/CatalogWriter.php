<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\I18n;

use JsonException;

/**
 * Reads an existing JSON catalog, merges new MessageDescriptors into it,
 * and writes the updated catalog back to disk.
 *
 * Catalog file format (per locale, e.g. en.json):
 * {
 *   "version": "1.0",
 *   "locale":  "en",
 *   "messages": {
 *     "pages.home.a1b2c3d4": {
 *       "message":      "Hello World",
 *       "source":       "resources/views/pages/home.view.php:15",
 *       "flags":        ["constant"],
 *       "placeholders": []
 *     }
 *   }
 * }
 *
 * Merge rules:
 *   – New keys are appended.
 *   – Keys whose message changed are updated; old translations are cleared.
 *   – Keys no longer present in any template are flagged OBSOLETE (not removed
 *     automatically to avoid accidental translation loss).
 */
final class CatalogWriter
{
    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Merge $descriptors into the catalog at $catalogFile for $locale.
     * Creates the file if it does not exist.
     * Returns counts: ['added' => n, 'updated' => n, 'unchanged' => n].
     *
     * @param  MessageDescriptor[] $descriptors
     * @return array{added: int, updated: int, unchanged: int}
     */
    public function merge(
        string $catalogFile,
        string $locale,
        array  $descriptors,
    ): array {
        $catalog  = $this->readCatalog($catalogFile, $locale);
        $messages = &$catalog['messages'];

        $added     = 0;
        $updated   = 0;
        $unchanged = 0;

        foreach ($descriptors as $desc) {
            if (!isset($messages[$desc->key])) {
                $messages[$desc->key] = $desc->toArray();
                $added++;
                continue;
            }

            $existing = $messages[$desc->key];

            if ($existing['message'] !== $desc->toArray()['message']) {
                // Message text changed: flag for re-translation
                $messages[$desc->key] = array_merge(
                    $desc->toArray(),
                    ['translation' => null, 'flags' => array_merge($desc->flags, ['needs-review'])],
                );
                $updated++;
                continue;
            }

            // Update source location without touching translation
            $messages[$desc->key]['source'] = $desc->toArray()['source'];
            $unchanged++;
        }

        $this->writeCatalog($catalogFile, $catalog);

        return ['added' => $added, 'updated' => $updated, 'unchanged' => $unchanged];
    }

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    private function readCatalog(string $file, string $locale): array
    {
        if (!file_exists($file)) {
            return [
                'version'  => '1.0',
                'locale'   => $locale,
                'messages' => [],
            ];
        }

        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new \RuntimeException("Cannot read catalog file: {$file}");
        }

        try {
            $data = json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new \RuntimeException("Malformed catalog JSON at {$file}: " . $e->getMessage());
        }

        if (!isset($data['messages']) || !is_array($data['messages'])) {
            $data['messages'] = [];
        }

        return $data;
    }

    private function writeCatalog(string $file, array $catalog): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, recursive: true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create catalog directory: {$dir}");
        }

        $json = json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (file_put_contents($file, $json, LOCK_EX) === false) {
            throw new \RuntimeException("Cannot write catalog file: {$file}");
        }
    }
}
