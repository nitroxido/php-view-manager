<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\I18n;

/** Immutable descriptor for a single extractable message. */
readonly class MessageDescriptor
{
    /**
     * @param string[] $placeholders  Ordered list of placeholder names (e.g. ['name', 'count']).
     * @param string[] $flags         E.g. ['constant'] or ['variable'].
     */
    public function __construct(
        public string  $key,
        public string  $message,
        public array   $placeholders,
        public string  $sourceFile,
        public int     $sourceLine,
        public array   $flags,
        public ?string $context,
    ) {}

    public function isConstant(): bool
    {
        return in_array('constant', $this->flags, strict: true);
    }

    public function toArray(): array
    {
        $data = [
            'message'      => $this->message,
            'source'       => "{$this->sourceFile}:{$this->sourceLine}",
            'flags'        => $this->flags,
        ];

        if (!empty($this->placeholders)) {
            $data['placeholders'] = $this->placeholders;
        }

        if ($this->context !== null) {
            $data['context'] = $this->context;
        }

        return $data;
    }
}
