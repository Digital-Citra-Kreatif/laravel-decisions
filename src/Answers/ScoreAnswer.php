<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class ScoreAnswer implements DecisionAnswer
{
    /**
     * @param  array<int|string, float>  $probabilities
     * @param  array<int|string, mixed>  $legend
     */
    public function __construct(
        public readonly float $position,
        public readonly array $probabilities,
        public readonly float $confidence,
        public readonly array $legend = [],
    ) {}

    public function type(): string
    {
        return 'score';
    }

    /**
     * @return array<int|string, float>
     */
    public function levelProbabilities(): array
    {
        return $this->probabilities;
    }

    public function probabilityFor(int|string $level): float
    {
        return $this->probabilities[(string) $level] ?? $this->probabilities[$level] ?? 0.0;
    }

    /**
     * Normalize position onto [0, 1] by dividing by the top level index (count - 1).
     */
    public function normalized(?int $levelCount = null): float
    {
        $count = $levelCount ?? count($this->probabilities);

        if ($count <= 1) {
            return 0.0;
        }

        return $this->position / ($count - 1);
    }

    public function nearestLevel(): int
    {
        return (int) round($this->position);
    }

    /**
     * @return array{type: string, score: float, probabilities: array<int|string, float>, confidence: float, legend?: array<int|string, mixed>}
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type(),
            'score' => $this->position,
            'probabilities' => $this->probabilities,
            'confidence' => $this->confidence,
        ];

        if ($this->legend !== []) {
            $data['legend'] = $this->legend;
        }

        return $data;
    }
}
