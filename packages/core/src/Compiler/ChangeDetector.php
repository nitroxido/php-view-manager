<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

/**
 * Decides whether a template needs recompilation by comparing modification
 * timestamps of the template source file, all its dependencies, and the
 * compiled output file.
 */
final class ChangeDetector
{
    /**
     * Returns true if the compiled file is missing or older than any of the
     * input files (template + dependencies).
     *
     * @param string[] $dependencyPaths  Absolute paths of dependency template files.
     */
    public function needsCompile(
        string $templatePath,
        string $compiledPath,
        array  $dependencyPaths = [],
    ): bool {
        if (!file_exists($compiledPath)) {
            return true;
        }

        $compiledMtime = filemtime($compiledPath);
        if ($compiledMtime === false) {
            return true;
        }

        $sources = [$templatePath, ...$dependencyPaths];

        foreach ($sources as $source) {
            if (!file_exists($source)) {
                // Missing dependency: force recompile (compile step will report the error)
                return true;
            }

            $mtime = filemtime($source);
            if ($mtime === false || $mtime > $compiledMtime) {
                return true;
            }
        }

        return false;
    }
}
