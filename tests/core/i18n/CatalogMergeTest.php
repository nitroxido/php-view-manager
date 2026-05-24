<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\I18n;

use PhpViewManager\Compiler\I18n\CatalogWriter;
use PhpViewManager\Compiler\I18n\MessageDescriptor;
use PHPUnit\Framework\TestCase;

final class CatalogMergeTest extends TestCase
{
    private string     $dir;
    private CatalogWriter $writer;

    protected function setUp(): void
    {
        $this->dir    = sys_get_temp_dir() . '/vm_catalog_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0o755, true);
        $this->writer = new CatalogWriter($this->dir);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
    }

    private function removeDir(string $path): void
    {
        foreach (scandir($path) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $full = $path . '/' . $f;
            is_dir($full) ? $this->removeDir($full) : unlink($full);
        }
        rmdir($path);
    }

    private function makeDescriptor(string $key, string $message): MessageDescriptor
    {
        return new MessageDescriptor(
            key:         $key,
            message:     $message,
            placeholders: [],
            sourceFile:  'test.view.php',
            sourceLine:  1,
            flags:       [],
            context:     null,
        );
    }

    public function testNewCatalogCreated(): void
    {
        $descs = [$this->makeDescriptor('app.abc123', 'Hello World')];
        $file = $this->dir . '/en.json';
        $this->writer->merge($file, 'en', $descs);

        $file = $this->dir . '/en.json';
        $this->assertFileExists($file);
        $catalog = json_decode(file_get_contents($file), true);
        $this->assertArrayHasKey('app.abc123', $catalog['messages']);
    }

    public function testExistingKeyNotOverwritten(): void
    {
        $file  = $this->dir . '/en.json';
        $descs = [$this->makeDescriptor('app.abc123', 'Hello World')];
        $this->writer->merge($file, 'en', $descs);

        // Simulate translator providing a translation
        $catalog = json_decode(file_get_contents($file), true);
        $catalog['messages']['app.abc123']['translation'] = 'Hola Mundo';
        file_put_contents($file, json_encode($catalog));

        // Merge same message again (no change)
        $this->writer->merge($file, 'en', $descs);
        $updated = json_decode(file_get_contents($file), true);
        $this->assertSame('Hola Mundo', $updated['messages']['app.abc123']['translation']);
    }

    public function testChangedMessageFlaggedNeedsReview(): void
    {
        $file    = $this->dir . '/en.json';
        $descs   = [$this->makeDescriptor('app.abc123', 'Hello World')];
        $this->writer->merge($file, 'en', $descs);

        // Message source changes
        $newDescs = [$this->makeDescriptor('app.abc123', 'Hello World Updated')];
        $this->writer->merge($file, 'en', $newDescs);

        $catalog = json_decode(file_get_contents($this->dir . '/en.json'), true);
        $this->assertContains('needs-review', $catalog['messages']['app.abc123']['flags']);
    }
}
