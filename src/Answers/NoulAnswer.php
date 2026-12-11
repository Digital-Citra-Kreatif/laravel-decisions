<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class NoulAnswer implements DecisionAnswer
{
    public function __construct(
        public readonly float $probability,
        public readonly ?float $rawConfidence = null,
    ) {}

    public function type(): string
    {
        return 'noul';
    }

    public function isYes(float $threshold = 0.7): bool
    {
        return $this->probability >= $threshold;
    }

    public function isNo(float $threshold = 0.3): bool
    {
        return $this->probability <= $threshold;
    }

    /**
     * Normalized certainty on [0, 1]: |2p - 1| (or provider value if supplied).
     */
    public function confidence(): float
    {
        return $this->rawConfidence ?? abs((2.0 * $this->probability) - 1.0);
    }

    /**
     * @return array{type: string, noul: float, confidence?: float}
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type(),
            'noul' => $this->probability,
        ];

        if ($this->rawConfidence !== null) {
            $data['confidence'] = $this->rawConfidence;
        }

        return $data;
    }
}
