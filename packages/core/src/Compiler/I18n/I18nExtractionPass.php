<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\I18n;

use PhpViewManager\Compiler\Ast\EchoNode;
use PhpViewManager\Compiler\Ast\ForeachNode;
use PhpViewManager\Compiler\Ast\ForNode;
use PhpViewManager\Compiler\Ast\I18nMetaNode;
use PhpViewManager\Compiler\Ast\I18nSkipNode;
use PhpViewManager\Compiler\Ast\IfNode;
use PhpViewManager\Compiler\Ast\Node;
use PhpViewManager\Compiler\Ast\SectionNode;
use PhpViewManager\Compiler\Ast\TemplateNode;
use PhpViewManager\Compiler\Ast\TextNode;
use PhpViewManager\Compiler\Ast\TransNode;
use PhpViewManager\Compiler\Ast\TryNode;
use PhpViewManager\Compiler\Ast\WhileNode;
use PhpViewManager\Compiler\Ast\CacheNode;
use PhpViewManager\Compiler\Ast\ComponentNode;
use PhpViewManager\Compiler\Ast\SlotNode;

/**
 * AST visitor pass: extracts translatable messages and replaces matching
 * node sequences with TransNode instances.
 *
 * Extraction rules:
 *
 * 1. A standalone TextNode whose trimmed content is at least MIN_WORD_LEN characters
 *    and contains at least one alphabetic character is treated as a constant message.
 *
 * 2. A consecutive run of (TextNode, EchoNode, TextNode...) where the combined
 *    text content satisfies rule 1 becomes a parametric ICU message with
 *    {placeholder} slots. Variable name extraction: "$foo->bar" => "fooBar",
 *    "$items[0]" => "items0", plain "$name" => "name".
 *
 * 3. Nodes inside an I18nSkipNode are never extracted.
 *
 * The pass mutates the body arrays in-place on the TemplateNode and returns
 * the list of MessageDescriptors it extracted.
 */
final class I18nExtractionPass
{
    private const MIN_WORD_LEN = 3;

    /** @var MessageDescriptor[] */
    private array $descriptors = [];

    private MessageKeyGenerator $keyGen;
    private string  $namespace;
    private ?string $context;
    private string  $templateFile;

    public function __construct(MessageKeyGenerator $keyGen)
    {
        $this->keyGen = $keyGen;
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Run the extraction pass on an AST.
     *
     * @return MessageDescriptor[]
     */
    public function run(TemplateNode $ast, string $templateFile, string $defaultNamespace = ''): array
    {
        $this->descriptors  = [];
        $this->templateFile = $templateFile;
        $this->namespace    = $defaultNamespace;
        $this->context      = null;

        if ($ast->i18nMeta !== null) {
            if ($ast->i18nMeta->namespace !== '') {
                $this->namespace = $ast->i18nMeta->namespace;
            }
            $this->context = $ast->i18nMeta->context;
        }

        $ast->body = $this->processNodes($ast->body);

        return $this->descriptors;
    }

    // -----------------------------------------------------------------------
    // Node list processing
    // -----------------------------------------------------------------------

    /**
     * Walk a node list, grouping consecutive (Text, Echo, Text, ...) runs and
     * replacing them with TransNode when they contain translatable content.
     *
     * @param Node[] $nodes
     * @return Node[]
     */
    private function processNodes(array $nodes): array
    {
        $result = [];
        $run    = [];       // current TextNode/EchoNode run
        $line   = 0;

        foreach ($nodes as $node) {
            if ($node instanceof TextNode) {
                if (empty($run)) {
                    $line = $node->line;
                }
                $run[] = $node;
                continue;
            }

            if ($node instanceof EchoNode && !$node->raw) {
                if (empty($run)) {
                    // Standalone echo: not extracted
                    $result[] = $node;
                    continue;
                }
                $run[] = $node;
                continue;
            }

            // Any other node type: flush the current run first
            $this->flushRun($result, $run, $line);

            // Recurse into child bodies
            $result[] = $this->recurse($node);
        }

        $this->flushRun($result, $run, $line);

        return $result;
    }

    /**
     * @param Node[] $result
     * @param Node[] $run
     */
    private function flushRun(array &$result, array &$run, int $line): void
    {
        if ($run === []) {
            return;
        }

        $transNodes = $this->tryExtractRun($run, $line);
        $result     = array_merge($result, $transNodes);
        $run        = [];
    }

    // -----------------------------------------------------------------------
    // Run extraction
    // -----------------------------------------------------------------------

    /**
     * Given a run of TextNode/EchoNode, determine if it contains translatable
     * content and emit TransNode(s) or pass through unchanged.
     *
     * @param Node[] $run
     * @return Node[]
     */
    private function tryExtractRun(array $run, int $line): array
    {
        // Split run into segments at boundaries where text is "blank" (whitespace-only)
        // so we don't group across paragraph breaks.
        $segments = $this->splitRunAtBlanks($run);
        $result   = [];

        foreach ($segments as $segment) {
            $extracted = $this->extractSegment($segment, $line);
            $result    = array_merge($result, $extracted);
        }

        return $result;
    }

    /**
     * Split a run at blank TextNodes to avoid grouping across logical gaps.
     *
     * @param Node[] $run
     * @return array<Node[]>
     */
    private function splitRunAtBlanks(array $run): array
    {
        $segments = [];
        $current  = [];

        foreach ($run as $node) {
            if ($node instanceof TextNode && $node->isBlankish()) {
                if (!empty($current)) {
                    $segments[] = $current;
                    $current    = [];
                }
                // Keep the blank text as its own pass-through segment
                $segments[] = [$node];
                continue;
            }
            $current[] = $node;
        }

        if (!empty($current)) {
            $segments[] = $current;
        }

        return $segments;
    }

    /**
     * @param Node[] $segment
     * @return Node[]
     */
    private function extractSegment(array $segment, int $line): array
    {
        // If there is a single blank node, pass it through
        if (count($segment) === 1 && $segment[0] instanceof TextNode && $segment[0]->isBlankish()) {
            return $segment;
        }

        // Build combined text representation and placeholder map
        $icuMessage   = '';
        $placeholders = [];   // name => PHP expression
        $hasAlpha     = false;

        foreach ($segment as $node) {
            if ($node instanceof TextNode) {
                $icuMessage .= $node->content;
                if (preg_match('/[a-zA-Z]/', $node->content)) {
                    $hasAlpha = true;
                }
            } elseif ($node instanceof EchoNode) {
                $phName = $this->expressionToPlaceholderName($node->expression, $placeholders);
                $icuMessage .= '{' . $phName . '}';
            }
        }

        $trimmed = trim($icuMessage);

        // Must meet minimum word length and contain alphabetic characters
        if (!$hasAlpha || mb_strlen($trimmed, 'UTF-8') < self::MIN_WORD_LEN) {
            return $segment; // pass through unchanged
        }

        // Generate key
        $key = $this->keyGen->generate($this->namespace, $trimmed);

        // Build params expression
        $paramsExpr = $this->buildParamsExpr($placeholders);

        // Record descriptor
        $this->descriptors[] = new MessageDescriptor(
            key:          $key,
            message:      $trimmed,
            placeholders: array_keys($placeholders),
            sourceFile:   $this->templateFile,
            sourceLine:   $line,
            flags:        empty($placeholders) ? ['constant'] : ['variable'],
            context:      $this->context,
        );

        return [new TransNode($key, $paramsExpr, $line, $this->templateFile)];
    }

    // -----------------------------------------------------------------------
    // Placeholder name deduction
    // -----------------------------------------------------------------------

    /**
     * Derive a unique ICU placeholder name from a PHP expression.
     * E.g. "$user->name" => "userName", "$items[0]" => "items0", "$count" => "count".
     *
     * @param array<string,string> &$placeholders  name => phpExpr map (mutated)
     */
    private function expressionToPlaceholderName(string $expr, array &$placeholders): string
    {
        // Strip leading $
        $clean = ltrim(trim($expr), '$');

        // Convert arrows/brackets to camelCase segments
        $clean = preg_replace('/->([a-zA-Z_]\w*)/', '_$1', $clean) ?? $clean;
        $clean = preg_replace('/\[\'?\"?([a-zA-Z0-9_]+)\'?\"?\]/', '_$1', $clean) ?? $clean;

        // camelCase the result
        $segments = array_filter(explode('_', $clean));
        $name     = lcfirst(implode('', array_map(ucfirst(...), $segments)));
        $name     = preg_replace('/[^a-zA-Z0-9]/', '', $name) ?? $name;
        $name     = $name ?: 'val';

        // Ensure uniqueness
        $base  = $name;
        $count = 2;
        while (isset($placeholders[$name]) && $placeholders[$name] !== $expr) {
            $name = $base . $count++;
        }

        $placeholders[$name] = $expr;

        return $name;
    }

    /**
     * @param array<string,string> $placeholders  name => PHP expr
     */
    private function buildParamsExpr(array $placeholders): string
    {
        if (empty($placeholders)) {
            return '[]';
        }

        $pairs = [];
        foreach ($placeholders as $name => $phpExpr) {
            $pairs[] = var_export($name, return: true) . ' => ' . $phpExpr;
        }

        return '[' . implode(', ', $pairs) . ']';
    }

    // -----------------------------------------------------------------------
    // Recursive visitor
    // -----------------------------------------------------------------------

    private function recurse(Node $node): Node
    {
        if ($node instanceof I18nSkipNode) {
            // Do not extract from @skip blocks
            return $node;
        }

        if ($node instanceof SectionNode) {
            $node->body = $this->processNodes($node->body);
            return $node;
        }

        if ($node instanceof IfNode) {
            $branches = [];
            foreach ($node->branches as $branch) {
                $branch['body'] = $this->processNodes($branch['body']);
                $branches[]     = $branch;
            }
            return new IfNode($branches, $node->line, $node->file);
        }

        if ($node instanceof ForeachNode) {
            return new ForeachNode(
                $node->expression,
                $this->processNodes($node->body),
                $node->injectLoopMeta,
                $node->line,
                $node->file,
            );
        }

        if ($node instanceof ForNode) {
            return new ForNode(
                $node->init,
                $node->condition,
                $node->increment,
                $this->processNodes($node->body),
                $node->line,
                $node->file,
            );
        }

        if ($node instanceof WhileNode) {
            return new WhileNode(
                $node->condition,
                $this->processNodes($node->body),
                $node->line,
                $node->file,
            );
        }

        if ($node instanceof CacheNode) {
            return new CacheNode(
                $node->keyExpr,
                $node->ttlExpr,
                $node->tagsExpr,
                $this->processNodes($node->body),
                $node->line,
                $node->file,
            );
        }

        if ($node instanceof TryNode) {
            return new TryNode(
                $this->processNodes($node->tryBody),
                $node->catchVar,
                $this->processNodes($node->catchBody),
                $node->line,
                $node->file,
            );
        }

        if ($node instanceof ComponentNode) {
            $slots = array_map(fn(SlotNode $s) => new SlotNode(
                $s->name,
                $this->processNodes($s->body),
                $s->line,
                $s->file,
            ), $node->slots);

            return new ComponentNode(
                $node->name,
                $node->propsExpr,
                $slots,
                $this->processNodes($node->defaultSlot),
                $node->line,
                $node->file,
            );
        }

        return $node;
    }
}
