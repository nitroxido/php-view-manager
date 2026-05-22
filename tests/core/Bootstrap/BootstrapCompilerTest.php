<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\Bootstrap;

use PhpViewManager\Bootstrap\BootstrapCompiler;
use PhpViewManager\Compiler\CompilerPipeline;
use PhpViewManager\Compiler\LockManager;
use PhpViewManager\Core\ViewConfig;
use PHPUnit\Framework\TestCase;

final class BootstrapCompilerTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/vm_bootstrap_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/templates', 0o755, true);
        mkdir($this->tmpDir . '/compiled',  0o755, true);
        mkdir($this->tmpDir . '/locks',     0o755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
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

    private function writeTemplate(string $name, string $content): void
    {
        $path = str_replace('.', '/', $name);
        $dir  = dirname($this->tmpDir . '/templates/' . $path . '.view.php');
        if (!is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }
        file_put_contents($this->tmpDir . '/templates/' . $path . '.view.php', $content);
    }

    public function testEmptyDirectoryReturnsEmptyResult(): void
    {
        $compiler = $this->makeBootstrapCompiler();
        $result   = $compiler->bootstrap($this->tmpDir . '/templates', $this->tmpDir . '/compiled', 'development');

        $this->assertTrue($result->success);
        $this->assertSame(0, $result->compiled);
    }

    public function testSimpleTemplateCompiledSuccessfully(): void
    {
        $this->writeTemplate('hello', '<p>Hello World</p>');

        $compiler = $this->makeBootstrapCompiler();
        $result   = $compiler->bootstrap($this->tmpDir . '/templates', $this->tmpDir . '/compiled', 'development');

        $this->assertTrue($result->success, implode(', ', $result->errors));
        $this->assertSame(1, $result->compiled);
    }

    public function testAlreadyCompiledTemplateSkipped(): void
    {
        $this->writeTemplate('hello', '<p>Hello World</p>');

        $compiler = $this->makeBootstrapCompiler();

        // First compile
        $compiler->bootstrap($this->tmpDir . '/templates', $this->tmpDir . '/compiled', 'development');

        // Second compile — should skip
        $result = $compiler->bootstrap($this->tmpDir . '/templates', $this->tmpDir . '/compiled', 'development');
        $this->assertSame(0, $result->compiled);
        $this->assertSame(1, $result->skipped);
    }

    private function makeConfig(): ViewConfig
    {
        return new ViewConfig(
            templatePath:      $this->tmpDir . '/templates',
            compiledPath:      $this->tmpDir . '/compiled',
            mode:              'development',
            i18nEnabled:       false,
            defaultLocale:     'en',
            i18nCatalogPath:   $this->tmpDir . '/lang',
            lockPath:          $this->tmpDir . '/locks',
        );
    }

    private function makeBootstrapCompiler(): BootstrapCompiler
    {
        $config   = $this->makeConfig();
        $pipeline = new CompilerPipeline(
            compiledBasePath:   $config->compiledPath,
            generatedNamespace: $config->generatedNamespace,
            i18nEnabled:        $config->i18nEnabled,
            catalogBasePath:    $config->i18nCatalogPath,
            defaultLocale:      $config->defaultLocale,
            defaultNamespace:   $config->i18nNamespace,
        );
        $lockMgr  = new LockManager($config->lockPath);
        return new BootstrapCompiler($pipeline, $lockMgr, $config->templateExtension);
    }
}
