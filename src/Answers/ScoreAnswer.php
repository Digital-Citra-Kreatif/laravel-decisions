<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class ScoreAnswer implements DecisionAnswer
{
    /**
     * @param  array<int|string, float>  $probabilities
     * @param  array<int|string, mixed>  $legend
     * @param  float|null  $scaleValue  Scale value equivalent to $position when the
     *                                  question declared numeric scale keys (e.g. a 1..5 scale:
     *                                  position 3.0 is scale value 4.0). Null for legacy
     *                                  answers built without question context; use
     *                                  {@see effectiveScaleValue()} which falls back to $position.
     */
    public function __construct(
        public readonly float $position,
        public readonly array $probabilities,
        public readonly float $confidence,
        public readonly array $legend = [],
        public readonly float|int|null $scaleValue = null,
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

    /**
     * The scale value equivalent to {@see $position} on the scale the
     * question declared (e.g. 4.0 on a 1..5 scale for position 3.0).
     *
     * Falls back to the raw 0-based position for legacy answers that were
     * built without question context (no declared scale keys).
     */
    public function effectiveScaleValue(): float
    {
        return $this->scaleValue !== null ? (float) $this->scaleValue : $this->position;
    }

    /**
     * Nearest 0-based level index. This is an index into the level list,
     * NOT a value on a declared 1-based (or otherwise offset) scale; use
     * {@see effectiveScaleValue()} for the declared scale value.
     */
    public function nearestLevel(): int
    {
        return (int) round($this->position);
    }

    /**
     * @return array{type: string, score: float, probabilities: array<int|string, float>, confidence: float, legend?: array<int|string, mixed>, scale?: float}
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type(),
            'score' => $this->position,
            'probabilities' => $this->probabilities,
            'confidence' => $this->confidence,
        ];

        if ($this->scaleValue !== null) {
            $data['scale'] = (float) $this->scaleValue;
        }

        if ($this->legend !== []) {
            $data['legend'] = $this->legend;
        }

        return $data;
    }
}
