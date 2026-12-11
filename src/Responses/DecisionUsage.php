<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Responses;

final class DecisionUsage
{
    /**
     * @param  array<string, mixed>|null  $costDetails
     */
    public function __construct(
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly ?float $cost = null,
        public readonly ?int $cachedTokens = null,
        public readonly ?bool $isByok = null,
        public readonly ?array $costDetails = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
        ];

        if ($this->cost !== null) {
            $data['cost'] = $this->cost;
        }

        if ($this->cachedTokens !== null) {
            $data['input_tokens_details'] = ['cached_tokens' => $this->cachedTokens];
        }

        if ($this->isByok !== null) {
            $data['is_byok'] = $this->isByok;
        }

        if ($this->costDetails !== null) {
            $data['cost_details'] = $this->costDetails;
        }

        return $data;
    }
}
