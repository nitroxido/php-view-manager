<?php

declare(strict_types=1);

namespace PhpViewManager\Bootstrap;

use PhpViewManager\Compiler\ChangeDetector;
use PhpViewManager\Compiler\CompilerPipeline;
use PhpViewManager\Compiler\DependencyGraph;
use PhpViewManager\Compiler\Lexer;
use PhpViewManager\Compiler\LockManager;
use PhpViewManager\Compiler\Parser;
use PhpViewManager\Core\Exceptions\CompileException;
use PhpViewManager\Core\Exceptions\CircularDependencyException;

/**
 * Scans the template directory, builds the dependency graph, and compiles
 * any stale or missing templates in dependency-safe order.
 *
 * Concurrent invocations are safe: a file-based lock is held per template.
 */
final class BootstrapCompiler
{
    private Lexer           $lexer;
    private Parser          $parser;
    private ChangeDetector  $changeDetector;

    public function __construct(
        private readonly CompilerPipeline $pipeline,
        private readonly LockManager      $lockManager,
        private readonly string           $templateExtension = '.view.php',
    ) {
        $this->lexer          = new Lexer();
        $this->parser         = new Parser();
        $this->changeDetector = new ChangeDetector();
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Discover and compile all stale templates under $templateDir.
     *
     * @param string $templateDir   Root directory containing .view.php files.
     * @param string $compiledDir   Root directory for compiled PHP class files.
     * @param string $mode          'development' | 'production'
     */
    public function bootstrap(
        string $templateDir,
        string $compiledDir,
        string $mode = 'development',
    ): BootstrapResult {
        $start = microtime(as_float: true);

        // 1. Discover all template files
        $templateFiles = $this->discoverTemplates($templateDir);
        if (empty($templateFiles)) {
            return new BootstrapResult(0, 0, [], true, 0.0);
        }

        // 2. Build dependency graph (best-effort parse)
        $graph          = new DependencyGraph();
        $parsedAsts     = [];
        $nameToPath     = [];

        foreach ($templateFiles as $path) {
            $name                = $this->pathToTemplateName($path, $templateDir);
            $nameToPath[$name]   = $path;

            try {
                $source = file_get_contents($path);
                if ($source === false) {
                    continue;
                }
                $tokens            = $this->lexer->tokenize($source, $path);
                $ast               = $this->parser->parse($tokens, $path);
                $parsedAsts[$name] = $ast;
                $graph->add($name, $ast);
            } catch (\Throwable) {
                // Parse errors are reported during actual compilation
                $graph->add($name, new \PhpViewManager\Compiler\Ast\TemplateNode(
                    null, [], null, null, 1, $path
                ));
            }
        }

        // 3. Topological sort
        try {
            $orderedNames = $graph->topologicalOrder();
        } catch (CircularDependencyException $e) {
            return new BootstrapResult(0, 0, ['_graph' => $e->getMessage()], false, 0.0);
        }

        // 4. Compile stale templates
        $compiled = 0;
        $skipped  = 0;
        $errors   = [];

        foreach ($orderedNames as $name) {
            $path = $nameToPath[$name] ?? null;
            if ($path === null) {
                continue; // dependency on a template outside this dir
            }

            $compiledPath = $this->pipeline->computeCompiledPath($name);
            $deps         = array_filter(
                array_map(fn(string $d) => $nameToPath[$d] ?? null, $graph->dependenciesOf($name)),
            );

            $needsCompile = $this->changeDetector->needsCompile($path, $compiledPath, $deps);

            if (!$needsCompile) {
                $skipped++;
                continue;
            }

            if (!$this->lockManager->acquireLock($path)) {
                // Another process is compiling this – skip and let it finish
                $skipped++;
                continue;
            }

            try {
                $this->pipeline->compile($path, $name);
                $compiled++;
            } catch (CompileException $e) {
                $errors[$name] = $e->getMessage();
            } catch (\Throwable $e) {
                $errors[$name] = $e->getMessage();
            } finally {
                $this->lockManager->releaseLock($path);
            }
        }

        $duration = microtime(as_float: true) - $start;

        return new BootstrapResult(
            compiled: $compiled,
            skipped:  $skipped,
            errors:   $errors,
            success:  empty($errors),
            duration: $duration,
        );
    }

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    /**
     * Recursively discover all template files under $dir.
     *
     * @return string[]
     */
    private function discoverTemplates(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );

        $files = [];
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (str_ends_with($file->getPathname(), $this->templateExtension)) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Convert an absolute file path to a dot-notation template name.
     * E.g. /views/pages/home.view.php => pages.home
     */
    private function pathToTemplateName(string $path, string $templateDir): string
    {
        $relative = ltrim(str_replace(
            [$templateDir, DIRECTORY_SEPARATOR],
            ['', '.'],
            $path,
        ), '.');

        // Strip extension
        $ext = '.' . ltrim($this->templateExtension, '.');
        if (str_ends_with($relative, $ext)) {
            $relative = substr($relative, 0, -strlen($ext));
        }

        // Also strip a leading dot that may have been left
        return ltrim($relative, '.');
    }
}
