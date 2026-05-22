<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

use PhpViewManager\Compiler\CodeGen\PhpClassGenerator;
use PhpViewManager\Compiler\I18n\CatalogWriter;
use PhpViewManager\Compiler\I18n\I18nExtractionPass;
use PhpViewManager\Compiler\I18n\MessageKeyGenerator;
use PhpViewManager\Core\Exceptions\CompileException;

/**
 * Orchestrates the full compilation of a single template file.
 *
 * Pipeline:
 *   1. Read source file
 *   2. Lex      => Token[]
 *   3. Parse    => TemplateNode AST
 *   4. I18nExtractionPass (mutates AST, returns MessageDescriptors)
 *   5. PhpClassGenerator => PHP source string
 *   6. Write compiled class file
 *   7. (Optional) Merge i18n descriptors into catalog
 */
final class CompilerPipeline
{
    private Lexer               $lexer;
    private Parser              $parser;
    private I18nExtractionPass  $i18nPass;
    private PhpClassGenerator   $codeGen;
    private CatalogWriter       $catalogWriter;

    public function __construct(
        private readonly string $compiledBasePath,
        private readonly string $generatedNamespace,
        private readonly bool   $i18nEnabled,
        private readonly string $catalogBasePath,
        private readonly string $defaultLocale,
        private readonly string $defaultNamespace = '',
    ) {
        $this->lexer         = new Lexer();
        $this->parser        = new Parser();
        $this->i18nPass      = new I18nExtractionPass(new MessageKeyGenerator());
        $this->codeGen       = new PhpClassGenerator($generatedNamespace);
        $this->catalogWriter = new CatalogWriter();
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Compile a single template file.
     *
     * @param  string $templatePath  Absolute path to the source .view.php file.
     * @param  string $templateName  Dot-notation name, e.g. "pages.home".
     * @return string                Absolute path of the written compiled file.
     * @throws CompileException
     */
    public function compile(string $templatePath, string $templateName): string
    {
        // 1. Read source
        $source = $this->readSource($templatePath);

        try {
            // 2. Lex
            $tokens = $this->lexer->tokenize($source, $templatePath);

            // 3. Parse
            $ast = $this->parser->parse($tokens, $templatePath);

            // 4. i18n extraction pass
            $descriptors = $this->i18nEnabled
                ? $this->i18nPass->run($ast, $templatePath, $this->defaultNamespace)
                : [];

            // 5. Generate PHP class source
            $phpSource = $this->codeGen->generate($ast, $templateName);
        } catch (CompileException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new CompileException(
                'Unexpected error during compilation: ' . $e->getMessage(),
                $templatePath,
                0,
                $e,
            );
        }

        // 6. Write compiled file
        $compiledPath = $this->computeCompiledPath($templateName);
        $this->writeCompiled($compiledPath, $phpSource);

        // 7. Merge i18n catalog
        if ($this->i18nEnabled && !empty($descriptors)) {
            $catalogFile = $this->catalogBasePath
                . DIRECTORY_SEPARATOR
                . $this->defaultLocale . '.json';

            $this->catalogWriter->merge($catalogFile, $this->defaultLocale, $descriptors);
        }

        return $compiledPath;
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function readSource(string $path): string
    {
        if (!file_exists($path)) {
            throw new CompileException("Template source file not found", $path);
        }

        $src = file_get_contents($path);
        if ($src === false) {
            throw new CompileException("Cannot read template source file", $path);
        }

        return $src;
    }

    private function writeCompiled(string $path, string $source): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, recursive: true) && !is_dir($dir)) {
            throw new CompileException("Cannot create compiled directory: {$dir}");
        }

        if (file_put_contents($path, $source, LOCK_EX) === false) {
            throw new CompileException("Cannot write compiled file: {$path}");
        }
    }

    /**
     * Convert dot-notation template name to compiled file path.
     * "pages.home" => {compiledBasePath}/Pages/Home.php
     */
    public function computeCompiledPath(string $templateName): string
    {
        $segments = array_map(
            fn(string $s) => ucfirst($s),
            explode('.', $templateName),
        );

        return $this->compiledBasePath
            . DIRECTORY_SEPARATOR
            . implode(DIRECTORY_SEPARATOR, $segments)
            . '.php';
    }
}
