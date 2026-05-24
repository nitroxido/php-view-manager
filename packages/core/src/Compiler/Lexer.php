<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

use PhpViewManager\Compiler\Ast\Token;
use PhpViewManager\Compiler\Ast\TokenType;

/**
 * Tokenizes a .view.php template source string.
 *
 * Recognised surface syntax:
 *   {{-- comment --}}           discarded (not emitted)
 *   {!! expr !!}               => RAW_ECHO
 *   {{ expr | filter1|filter2}} => ECHO  (pipe filters stripped into args)
 *   @directiveName             => DIRECTIVE (no args)
 *   @directiveName(...)        => DIRECTIVE (args = everything inside balanced parens)
 *   <anything else>            => TEXT
 */
final class Lexer
{
    private string $source;
    private int    $pos;
    private int    $len;
    private int    $line;
    private int    $col;
    private string $file;

    /** @var Token[] */
    private array $tokens;

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * @return Token[]
     * @throws LexerException
     */
    public function tokenize(string $source, string $file = '<string>'): array
    {
        $this->source = $source;
        $this->pos    = 0;
        $this->len    = strlen($source);
        $this->line   = 1;
        $this->col    = 1;
        $this->file   = $file;
        $this->tokens = [];

        while ($this->pos < $this->len) {
            $this->scanNext();
        }

        $this->tokens[] = new Token(TokenType::EOF, '', $this->line, $this->col, $this->file);

        return $this->tokens;
    }

    // -----------------------------------------------------------------------
    // Scanning helpers
    // -----------------------------------------------------------------------

    private function scanNext(): void
    {
        $remaining = substr($this->source, $this->pos);

        // {{-- comment --}}
        if (str_starts_with($remaining, '{{--')) {
            $this->scanComment();
            return;
        }

        // {!! raw echo !!}
        if (str_starts_with($remaining, '{!!')) {
            $this->scanRawEcho();
            return;
        }

        // {{ echo }}
        if (str_starts_with($remaining, '{{')) {
            $this->scanEcho();
            return;
        }

        // @directive
        if ($this->source[$this->pos] === '@'
            && isset($this->source[$this->pos + 1])
            && ctype_alpha($this->source[$this->pos + 1])) {
            $this->scanDirective();
            return;
        }

        $this->scanText();
    }

    // -----------------------------------------------------------------------
    // Comment  {{-- ... --}}
    // -----------------------------------------------------------------------

    private function scanComment(): void
    {
        $startLine = $this->line;
        $startCol  = $this->col;

        $end = strpos($this->source, '--}}', $this->pos + 4);
        if ($end === false) {
            throw new LexerException(
                'Unclosed template comment',
                $this->file,
                $startLine,
            );
        }

        $full = substr($this->source, $this->pos, ($end + 4) - $this->pos);
        $this->advance(strlen($full));
        // Comments are silently discarded.
    }

    // -----------------------------------------------------------------------
    // Raw echo  {!! expr !!}
    // -----------------------------------------------------------------------

    private function scanRawEcho(): void
    {
        $startLine = $this->line;
        $startCol  = $this->col;

        $end = strpos($this->source, '!!}', $this->pos + 3);
        if ($end === false) {
            throw new LexerException(
                'Unclosed raw-echo expression {!! ... !!}',
                $this->file,
                $startLine,
            );
        }

        $inner = substr($this->source, $this->pos + 3, $end - ($this->pos + 3));
        $this->tokens[] = new Token(TokenType::RAW_ECHO, trim($inner), $startLine, $startCol, $this->file);
        $this->advance(($end + 3) - $this->pos);
    }

    // -----------------------------------------------------------------------
    // Escaped echo  {{ expr | filter }}
    // -----------------------------------------------------------------------

    private function scanEcho(): void
    {
        $startLine = $this->line;
        $startCol  = $this->col;

        // Find closing }}, skip over any nested strings
        $end = $this->findClosingDoubleBrace($this->pos + 2);
        if ($end === -1) {
            throw new LexerException(
                'Unclosed echo expression {{ ... }}',
                $this->file,
                $startLine,
            );
        }

        $inner = trim(substr($this->source, $this->pos + 2, $end - ($this->pos + 2)));

        // Extract pipe filters  {{ $expr | filter1 | filter2 }}
        // Split on unquoted pipes.
        $parts   = $this->splitOnPipes($inner);
        $expr    = trim(array_shift($parts));
        $filters = array_map('trim', $parts);

        // Encode filters into args field as JSON-safe string
        $argsStr = empty($filters) ? null : implode('|', $filters);

        $this->tokens[] = new Token(TokenType::ECHO, $expr, $startLine, $startCol, $this->file, $argsStr);
        $this->advance(($end + 2) - $this->pos);
    }

    /**
     * Find the position of the closing '}}' ignoring strings.
     * Returns -1 if not found.
     */
    private function findClosingDoubleBrace(int $from): int
    {
        $i      = $from;
        $inStr  = false;
        $strChr = '';

        while ($i < $this->len - 1) {
            $c = $this->source[$i];

            if ($inStr) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $strChr) {
                    $inStr = false;
                }
            } else {
                if ($c === '"' || $c === "'") {
                    $inStr  = true;
                    $strChr = $c;
                } elseif ($c === '}' && $this->source[$i + 1] === '}') {
                    return $i;
                }
            }
            $i++;
        }

        return -1;
    }

    /**
     * Split a string on unquoted pipe characters.
     *
     * @return string[]
     */
    private function splitOnPipes(string $expr): array
    {
        $parts  = [];
        $buf    = '';
        $inStr  = false;
        $strChr = '';
        $depth  = 0;

        for ($i = 0, $len = strlen($expr); $i < $len; $i++) {
            $c = $expr[$i];

            if ($inStr) {
                $buf .= $c;
                if ($c === '\\') {
                    $buf .= $expr[++$i] ?? '';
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
            } elseif ($c === '|' && $depth === 0) {
                $parts[] = $buf;
                $buf     = '';
            } else {
                $buf .= $c;
            }
        }

        $parts[] = $buf;

        return $parts;
    }

    // -----------------------------------------------------------------------
    // Directive  @name  or  @name(...)
    // -----------------------------------------------------------------------

    private function scanDirective(): void
    {
        $startLine = $this->line;
        $startCol  = $this->col;

        // Consume '@'
        $this->advanceChar();

        // Consume identifier
        $name = '';
        while ($this->pos < $this->len
            && (ctype_alnum($this->source[$this->pos]) || $this->source[$this->pos] === '_')) {
            $name .= $this->source[$this->pos];
            $this->advanceChar();
        }

        $args = null;

        // Optional: consume whitespace between name and '('
        $wsStart = $this->pos;
        while ($this->pos < $this->len && $this->source[$this->pos] === ' ') {
            $this->advanceChar();
        }

        if ($this->pos < $this->len && $this->source[$this->pos] === '(') {
            $args = $this->scanBalancedParens();
        } else {
            // No opening paren – rewind past any spaces we consumed
            // (so the whitespace stays as TEXT for the next scan)
            $this->pos  = $wsStart;
            $this->col -= ($this->pos - $wsStart); // rough reset, col tracking is best-effort
        }

        $this->tokens[] = new Token(TokenType::DIRECTIVE, $name, $startLine, $startCol, $this->file, $args);
    }

    /**
     * Consume a balanced parenthesised argument list starting at the current '('.
     * Returns the content between the outer parens (not including them).
     */
    private function scanBalancedParens(): string
    {
        $startLine = $this->line;

        // Skip opening '('
        $this->advanceChar();

        $depth  = 1;
        $buf    = '';
        $inStr  = false;
        $strChr = '';

        while ($this->pos < $this->len) {
            $c = $this->source[$this->pos];

            if ($inStr) {
                $buf .= $c;
                $this->advanceChar();
                if ($c === '\\') {
                    if ($this->pos < $this->len) {
                        $buf .= $this->source[$this->pos];
                        $this->advanceChar();
                    }
                } elseif ($c === $strChr) {
                    $inStr = false;
                }
            } else {
                if ($c === '"' || $c === "'") {
                    $inStr  = true;
                    $strChr = $c;
                    $buf   .= $c;
                    $this->advanceChar();
                } elseif ($c === '(') {
                    $depth++;
                    $buf .= $c;
                    $this->advanceChar();
                } elseif ($c === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $this->advanceChar(); // consume closing ')'
                        return $buf;
                    }
                    $buf .= $c;
                    $this->advanceChar();
                } else {
                    $buf .= $c;
                    $this->advanceChar();
                }
            }
        }

        throw new LexerException(
            'Unclosed parenthesis in directive argument list',
            $this->file,
            $startLine,
        );
    }

    // -----------------------------------------------------------------------
    // Plain text
    // -----------------------------------------------------------------------

    private function scanText(): void
    {
        $startLine = $this->line;
        $startCol  = $this->col;
        $buf       = '';

        while ($this->pos < $this->len) {
            $remaining = substr($this->source, $this->pos);

            if (str_starts_with($remaining, '{{')
                || str_starts_with($remaining, '{!!')
                || ($this->source[$this->pos] === '@'
                    && isset($this->source[$this->pos + 1])
                    && ctype_alpha($this->source[$this->pos + 1]))) {
                break;
            }

            $buf .= $this->source[$this->pos];
            $this->advanceChar();
        }

        if ($buf !== '') {
            $this->tokens[] = new Token(TokenType::TEXT, $buf, $startLine, $startCol, $this->file);
        }
    }

    // -----------------------------------------------------------------------
    // Character-level advance helpers
    // -----------------------------------------------------------------------

    private function advance(int $chars): void
    {
        for ($i = 0; $i < $chars; $i++) {
            $this->advanceChar();
        }
    }

    private function advanceChar(): void
    {
        if ($this->pos < $this->len) {
            if ($this->source[$this->pos] === "\n") {
                $this->line++;
                $this->col = 1;
            } else {
                $this->col++;
            }
            $this->pos++;
        }
    }
}
