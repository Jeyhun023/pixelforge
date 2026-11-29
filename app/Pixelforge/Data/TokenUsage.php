<?php

namespace App\Pixelforge\Data;

/**
 * Token counts for one generation. Keys match Pixelforge's `usage` and `rates` objects.
 */
final readonly class TokenUsage
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
    ) {}

    /**
     * @param  array<string, int>  $usage
     */
    public static function fromArray(array $usage): self
    {
        return new self(
            inputTextTokens: (int) $usage['input_text_tokens'],
            inputImageTokens: (int) $usage['input_image_tokens'],
            outputTokens: (int) $usage['output_tokens'],
            reasoningTokens: (int) $usage['reasoning_tokens'],
        );
    }

    /**
     * @return array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }

    public function total(): int
    {
        return array_sum($this->toArray());
    }
}
