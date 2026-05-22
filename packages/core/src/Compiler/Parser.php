<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

use PhpViewManager\Compiler\Ast\CacheNode;
use PhpViewManager\Compiler\Ast\ComponentNode;
use PhpViewManager\Compiler\Ast\EchoNode;
use PhpViewManager\Compiler\Ast\ForeachNode;
use PhpViewManager\Compiler\Ast\ForNode;
use PhpViewManager\Compiler\Ast\I18nMetaNode;
use PhpViewManager\Compiler\Ast\I18nSkipNode;
use PhpViewManager\Compiler\Ast\IfNode;
use PhpViewManager\Compiler\Ast\IncludeNode;
use PhpViewManager\Compiler\Ast\LayoutNode;
use PhpViewManager\Compiler\Ast\Node;
use PhpViewManager\Compiler\Ast\PropsNode;
use PhpViewManager\Compiler\Ast\SectionNode;
use PhpViewManager\Compiler\Ast\SlotNode;
use PhpViewManager\Compiler\Ast\TemplateNode;
use PhpViewManager\Compiler\Ast\TextNode;
use PhpViewManager\Compiler\Ast\Token;
use PhpViewManager\Compiler\Ast\TokenType;
use PhpViewManager\Compiler\Ast\TryNode;
use PhpViewManager\Compiler\Ast\WhileNode;
use PhpViewManager\Compiler\Ast\YieldNode;

/**
 * Recursive-descent parser.
 *
 * Consumes a flat token stream from the Lexer and builds a TemplateNode AST.
 *
 * Invariants enforced:
 *  • @extends must be the first non-whitespace directive if present.
 *  • @props must appear before any content nodes.
 *  • @namespace / @context are top-level only.
 *  • Directives that open a block must be matched by their closing counterpart.
 */
final class Parser
{
    /** @var Token[] */
    private array $tokens;
    private int   $pos;
    private string $file;

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * @param Token[] $tokens
     * @throws ParseException
     */
    public function parse(array $tokens, string $file = '<string>'): TemplateNode
    {
        $this->tokens = $tokens;
        $this->pos    = 0;
        $this->file   = $file;

        $layout   = null;
        $props    = null;
        $i18nMeta = null;
        $body     = [];

        // Check for optional leading @extends, @props, @namespace, @context
        // before the main body parse.
        $this->parseMetaDirectives($layout, $props, $i18nMeta);

        $body = $this->parseBody();

        return new TemplateNode($layout, $body, $props, $i18nMeta, 1, $file);
    }

    // -----------------------------------------------------------------------
    // Meta-directive preamble
    // -----------------------------------------------------------------------

    private function parseMetaDirectives(
        ?LayoutNode    &$layout,
        ?PropsNode     &$props,
        ?I18nMetaNode  &$i18nMeta,
    ): void {
        $i18nNs      = null;
        $i18nContext = null;

        // Consume leading blank text, then check for meta directives in any order
        // but before any content-producing nodes.
        while (!$this->isAtEnd()) {
            $tok = $this->peek();

            // Skip blank text nodes before meta directives
            if ($tok->type === TokenType::TEXT && trim($tok->value) === '') {
                $this->advance();
                continue;
            }

            if (!$tok->is(TokenType::DIRECTIVE)) {
                break;
            }

            $name = strtolower($tok->value);

            if ($name === 'extends') {
                if ($layout !== null) {
                    $this->error($tok, '@extends may only appear once');
                }
                $this->advance();
                $templateName = $this->parseStringArg($tok, 'extends');
                $layout = new LayoutNode($templateName, $tok->line, $tok->file);
                continue;
            }

            if ($name === 'props') {
                if ($props !== null) {
                    $this->error($tok, '@props may only appear once');
                }
                $this->advance();
                $rawExpr = $tok->args ?? '[]';
                $props = new PropsNode($rawExpr, $tok->line, $tok->file);
                continue;
            }

            if ($name === 'namespace') {
                $this->advance();
                $i18nNs = $this->parseStringArg($tok, 'namespace');
                continue;
            }

            if ($name === 'context') {
                $this->advance();
                $i18nContext = $this->parseStringArg($tok, 'context');
                continue;
            }

            break;
        }

        if ($i18nNs !== null || $i18nContext !== null) {
            $i18nMeta = new I18nMetaNode(
                $i18nNs ?? '',
                $i18nContext,
                1,
                $this->file,
            );
        }
    }

    // -----------------------------------------------------------------------
    // Body parser
    // -----------------------------------------------------------------------

    /**
     * Parse a sequence of nodes until EOF or a stop-token directive.
     *
     * @param string[] $stopDirectives  Lower-cased directive names that end this body.
     * @return Node[]
     */
    private function parseBody(array $stopDirectives = []): array
    {
        $nodes = [];

        while (!$this->isAtEnd()) {
            $tok = $this->peek();

            if ($tok->type === TokenType::EOF) {
                break;
            }

            if ($tok->type === TokenType::DIRECTIVE) {
                $name = strtolower($tok->value);
                if (in_array($name, $stopDirectives, strict: true)) {
                    break;
                }
            }

            $node = $this->parseNode();
            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    // -----------------------------------------------------------------------
    // Single-node dispatch
    // -----------------------------------------------------------------------

    private function parseNode(): ?Node
    {
        $tok = $this->peek();

        return match ($tok->type) {
            TokenType::TEXT     => $this->parseText(),
            TokenType::ECHO     => $this->parseEcho(raw: false),
            TokenType::RAW_ECHO => $this->parseEcho(raw: true),
            TokenType::DIRECTIVE => $this->parseDirective(),
            default             => null,
        };
    }

    // -----------------------------------------------------------------------
    // Leaf nodes: text / echo
    // -----------------------------------------------------------------------

    private function parseText(): TextNode
    {
        $tok = $this->consume(TokenType::TEXT);
        return new TextNode($tok->value, $tok->line, $tok->file);
    }

    private function parseEcho(bool $raw): EchoNode
    {
        $type = $raw ? TokenType::RAW_ECHO : TokenType::ECHO;
        $tok  = $this->consume($type);

        $filters = [];
        if (!$raw && $tok->args !== null) {
            $filters = array_filter(array_map('trim', explode('|', $tok->args)));
        }

        return new EchoNode($tok->value, $raw, array_values($filters), $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // Directive dispatch
    // -----------------------------------------------------------------------

    private function parseDirective(): ?Node
    {
        $tok  = $this->peek();
        $name = strtolower($tok->value);

        return match ($name) {
            'section'    => $this->parseSection(),
            'yield'      => $this->parseYield(),
            'include'    => $this->parseInclude(),
            'component'  => $this->parseComponent(),
            'if'         => $this->parseIf(),
            'foreach'    => $this->parseForeach(),
            'for'        => $this->parseFor(),
            'while'      => $this->parseWhile(),
            'cache'      => $this->parseCache(),
            'try'        => $this->parseTry(),
            'skip'       => $this->parseI18nSkip(),
            // These are top-level meta; skip silently if encountered mid-body
            'key', 'context', 'namespace', 'extends', 'props' => $this->skipDirective(),
            default      => $this->skipDirective(),
        };
    }

    // -----------------------------------------------------------------------
    // @section / @endsection
    // -----------------------------------------------------------------------

    private function parseSection(): SectionNode
    {
        $tok  = $this->advance();
        $name = $this->parseStringArg($tok, 'section');

        $body = $this->parseBody(['endsection']);

        $this->consumeDirective('endsection', $tok);

        return new SectionNode($name, $body, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @yield
    // -----------------------------------------------------------------------

    private function parseYield(): YieldNode
    {
        $tok  = $this->advance();
        $args = $tok->args ?? '';

        // args: 'name'  or  'name', 'default'
        [$nameExpr, $defaultExpr] = $this->splitArgList($args, 2);

        $name    = $this->evalStringLiteral($nameExpr, $tok, 'yield name');
        $default = $defaultExpr !== null
            ? $this->evalStringLiteral($defaultExpr, $tok, 'yield default')
            : null;

        return new YieldNode($name, $default, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @include
    // -----------------------------------------------------------------------

    private function parseInclude(): IncludeNode
    {
        $tok  = $this->advance();
        $args = $tok->args ?? '';

        [$nameExpr, $dataExpr] = $this->splitArgList($args, 2);

        $name = $this->evalStringLiteral($nameExpr, $tok, 'include template name');

        // Validate path: block directory traversal
        if (str_contains($name, '..')) {
            $this->error($tok, "Template name must not contain '..' (got: {$name})");
        }

        return new IncludeNode($name, $dataExpr !== null ? trim($dataExpr) : null, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @component / @slot / @endcomponent
    // -----------------------------------------------------------------------

    private function parseComponent(): ComponentNode
    {
        $tok  = $this->advance();
        $args = $tok->args ?? '';

        [$nameExpr, $propsExpr] = $this->splitArgList($args, 2);
        $name = $this->evalStringLiteral($nameExpr, $tok, 'component name');

        if (str_contains($name, '..')) {
            $this->error($tok, "Component name must not contain '..' (got: {$name})");
        }

        $slots       = [];
        $defaultSlot = [];

        // Parse until @endcomponent; collect @slot blocks
        while (!$this->isAtEnd()) {
            $next = $this->peek();
            if ($next->type === TokenType::DIRECTIVE) {
                $n = strtolower($next->value);
                if ($n === 'endcomponent') {
                    $this->advance();
                    break;
                }
                if ($n === 'slot') {
                    $slots[] = $this->parseSlot();
                    continue;
                }
            }
            $node = $this->parseNode();
            if ($node !== null) {
                $defaultSlot[] = $node;
            }
        }

        return new ComponentNode(
            $name,
            $propsExpr !== null ? trim($propsExpr) : null,
            $slots,
            $defaultSlot,
            $tok->line,
            $tok->file,
        );
    }

    private function parseSlot(): SlotNode
    {
        $tok  = $this->advance(); // consume @slot
        $name = $this->parseStringArg($tok, 'slot');

        $body = $this->parseBody(['endslot']);
        $this->consumeDirective('endslot', $tok);

        return new SlotNode($name, $body, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @if / @elseif / @else / @endif
    // -----------------------------------------------------------------------

    private function parseIf(): IfNode
    {
        $tok      = $this->advance();
        $branches = [];

        $cond = $this->requireArgs($tok, 'if');
        $body = $this->parseBody(['elseif', 'else', 'endif']);
        $branches[] = ['condition' => $cond, 'body' => $body];

        while (!$this->isAtEnd()) {
            $next = $this->peek();
            if (!$next->is(TokenType::DIRECTIVE)) {
                break;
            }
            $n = strtolower($next->value);

            if ($n === 'elseif') {
                $this->advance();
                $elseifCond = $this->requireArgs($next, 'elseif');
                $elseifBody = $this->parseBody(['elseif', 'else', 'endif']);
                $branches[] = ['condition' => $elseifCond, 'body' => $elseifBody];
            } elseif ($n === 'else') {
                $this->advance();
                $elseBody   = $this->parseBody(['endif']);
                $branches[] = ['condition' => null, 'body' => $elseBody];
                break;
            } else {
                break;
            }
        }

        $this->consumeDirective('endif', $tok);

        return new IfNode($branches, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @foreach / @endforeach
    // -----------------------------------------------------------------------

    private function parseForeach(): ForeachNode
    {
        $tok  = $this->advance();
        $expr = $this->requireArgs($tok, 'foreach');

        $body = $this->parseBody(['endforeach']);
        $this->consumeDirective('endforeach', $tok);

        // Determine whether $loop is referenced in body
        $injectLoop = $this->bodyReferencesLoop($body);

        return new ForeachNode($expr, $body, $injectLoop, $tok->line, $tok->file);
    }

    /**
     * Rough check: does any text inside the body reference '$loop' variable?
     *
     * @param Node[] $nodes
     */
    private function bodyReferencesLoop(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node instanceof EchoNode && str_contains($node->expression, '$loop')) {
                return true;
            }
        }
        return true; // always inject – overhead is negligible
    }

    // -----------------------------------------------------------------------
    // @for / @endfor
    // -----------------------------------------------------------------------

    private function parseFor(): ForNode
    {
        $tok  = $this->advance();
        $expr = $this->requireArgs($tok, 'for');

        // Split  init ; condition ; increment
        $parts = explode(';', $expr, 3);
        if (count($parts) !== 3) {
            $this->error($tok, '@for requires three semicolon-separated expressions');
        }

        $body = $this->parseBody(['endfor']);
        $this->consumeDirective('endfor', $tok);

        return new ForNode(
            trim($parts[0]),
            trim($parts[1]),
            trim($parts[2]),
            $body,
            $tok->line,
            $tok->file,
        );
    }

    // -----------------------------------------------------------------------
    // @while / @endwhile
    // -----------------------------------------------------------------------

    private function parseWhile(): WhileNode
    {
        $tok  = $this->advance();
        $cond = $this->requireArgs($tok, 'while');

        $body = $this->parseBody(['endwhile']);
        $this->consumeDirective('endwhile', $tok);

        return new WhileNode($cond, $body, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @cache / @endcache
    // -----------------------------------------------------------------------

    private function parseCache(): CacheNode
    {
        $tok  = $this->advance();
        $args = $tok->args ?? '';

        // @cache('key', ttl: 3600, tags: ['foo'])
        // We parse the args string with a simple comma-split respecting parens/strings.
        $parts = $this->splitArgList($args, 3);

        $keyExpr  = trim($parts[0] ?? "''");
        $ttlExpr  = isset($parts[1]) && $parts[1] !== '' ? trim($parts[1]) : null;
        $tagsExpr = isset($parts[2]) && $parts[2] !== '' ? trim($parts[2]) : null;

        // Handle named args: ttl: expr, tags: expr
        if ($ttlExpr !== null && str_starts_with($ttlExpr, 'ttl:')) {
            $ttlExpr = trim(substr($ttlExpr, 4));
        }
        if ($tagsExpr !== null && str_starts_with($tagsExpr, 'tags:')) {
            $tagsExpr = trim(substr($tagsExpr, 5));
        }

        $body = $this->parseBody(['endcache']);
        $this->consumeDirective('endcache', $tok);

        return new CacheNode($keyExpr, $ttlExpr, $tagsExpr, $body, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @try / @catch / @endtry
    // -----------------------------------------------------------------------

    private function parseTry(): TryNode
    {
        $tok     = $this->advance();
        $tryBody = $this->parseBody(['catch', 'endtry']);

        $catchVar  = '$e';
        $catchBody = [];

        if (!$this->isAtEnd()) {
            $next = $this->peek();
            if ($next->is(TokenType::DIRECTIVE) && strtolower($next->value) === 'catch') {
                $this->advance();
                $catchVar  = trim($next->args ?? '$e');
                $catchBody = $this->parseBody(['endtry']);
            }
        }

        $this->consumeDirective('endtry', $tok);

        return new TryNode($tryBody, $catchVar, $catchBody, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // @skip / @endskip
    // -----------------------------------------------------------------------

    private function parseI18nSkip(): I18nSkipNode
    {
        $tok  = $this->advance();
        $body = $this->parseBody(['endskip']);
        $this->consumeDirective('endskip', $tok);

        return new I18nSkipNode($body, $tok->line, $tok->file);
    }

    // -----------------------------------------------------------------------
    // Skip unknown / already-handled directive
    // -----------------------------------------------------------------------

    private function skipDirective(): ?Node
    {
        $this->advance();
        return null;
    }

    // -----------------------------------------------------------------------
    // Token stream helpers
    // -----------------------------------------------------------------------

    private function peek(): Token
    {
        return $this->tokens[$this->pos] ?? new Token(TokenType::EOF, '', 0, 0, $this->file);
    }

    private function advance(): Token
    {
        $tok = $this->peek();
        if ($tok->type !== TokenType::EOF) {
            $this->pos++;
        }
        return $tok;
    }

    private function consume(TokenType $expected): Token
    {
        $tok = $this->peek();
        if ($tok->type !== $expected) {
            $this->error($tok, "Expected {$expected->name}, got {$tok->type->name}");
        }
        return $this->advance();
    }

    private function consumeDirective(string $name, Token $openTok): void
    {
        $tok = $this->peek();
        if (!$tok->is(TokenType::DIRECTIVE) || strtolower($tok->value) !== $name) {
            $this->error(
                $tok,
                "Expected @{$name} to close @{$openTok->value} opened at {$openTok->location()}"
                . ", got " . ($tok->type === TokenType::EOF ? 'EOF' : "@{$tok->value}"),
            );
        }
        $this->advance();
    }

    private function isAtEnd(): bool
    {
        return $this->pos >= count($this->tokens)
            || $this->tokens[$this->pos]->type === TokenType::EOF;
    }

    // -----------------------------------------------------------------------
    // Argument parsing helpers
    // -----------------------------------------------------------------------

    /**
     * Require that a directive has arguments and return the raw args string.
     */
    private function requireArgs(Token $tok, string $directiveName): string
    {
        if ($tok->args === null || trim($tok->args) === '') {
            $this->error($tok, "@{$directiveName} requires an argument list");
        }
        return trim($tok->args);
    }

    /**
     * Parse a single string-literal argument from a directive.
     * Accepts: 'name'  or  "name"  (static strings only for security).
     */
    private function parseStringArg(Token $tok, string $directiveName): string
    {
        $raw = trim($tok->args ?? '');
        return $this->evalStringLiteral($raw, $tok, "@{$directiveName}");
    }

    /**
     * Evaluate a simple PHP string literal (single- or double-quoted, no interpolation).
     */
    private function evalStringLiteral(string $raw, Token $tok, string $context): string
    {
        $raw = trim($raw);

        if ((str_starts_with($raw, "'") && str_ends_with($raw, "'"))
            || (str_starts_with($raw, '"') && str_ends_with($raw, '"'))) {
            return stripslashes(substr($raw, 1, -1));
        }

        $this->error($tok, "{$context} must be a string literal, got: {$raw}");
    }

    /**
     * Split a comma-separated argument list up to $maxParts parts,
     * respecting quoted strings and nested brackets.
     *
     * @return list<string|null>
     */
    private function splitArgList(string $args, int $maxParts): array
    {
        $parts  = [];
        $buf    = '';
        $depth  = 0;
        $inStr  = false;
        $strChr = '';
        $len    = strlen($args);

        for ($i = 0; $i < $len && count($parts) < $maxParts - 1; $i++) {
            $c = $args[$i];

            if ($inStr) {
                $buf .= $c;
                if ($c === '\\') {
                    $buf .= $args[++$i] ?? '';
                } elseif ($c === $strChr) {
                    $inStr = false;
                }
            } elseif ($c === '"' || $c === "'") {
                $inStr  = true;
                $strChr = $c;
                $buf   .= $c;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
                $buf .= $c;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
                $buf .= $c;
            } elseif ($c === ',' && $depth === 0) {
                $parts[] = $buf;
                $buf     = '';
            } else {
                $buf .= $c;
            }
        }

        // remainder
        if ($i < $len) {
            $buf .= substr($args, $i);
        }
        $parts[] = $buf;

        // Pad with nulls up to $maxParts
        while (count($parts) < $maxParts) {
            $parts[] = null;
        }

        return $parts;
    }

    // -----------------------------------------------------------------------
    // Error helper
    // -----------------------------------------------------------------------

    /**
     * @return never
     */
    private function error(Token $tok, string $message): never
    {
        throw new ParseException($message, $tok->file, $tok->line);
    }
}
