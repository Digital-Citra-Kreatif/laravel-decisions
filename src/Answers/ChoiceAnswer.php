<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class ChoiceAnswer implements DecisionAnswer
{
    /**
     * @param  array<string, float>  $probabilities
     */
    public function __construct(
        public readonly string $choice,
        public readonly array $probabilities,
        public readonly float $confidence,
    ) {}

    public function type(): string
    {
        return 'choice';
    }

    public function probabilityFor(string $option): float
    {
        return $this->probabilities[$option] ?? 0.0;
    }

    public function topProbability(): float
    {
        return $this->probabilities[$this->choice] ?? 0.0;
    }

    /**
     * @return array{type: string, choice: string, probabilities: array<string, float>, confidence: float}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'choice' => $this->choice,
            'probabilities' => $this->probabilities,
            'confidence' => $this->confidence,
        ];
    }
}
