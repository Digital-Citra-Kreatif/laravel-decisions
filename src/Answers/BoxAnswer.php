<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class BoxAnswer implements DecisionAnswer
{
    public function __construct(
        public readonly BoxEdges $edges,
        public readonly float $confidence,
    ) {}

    public function type(): string
    {
        return 'box';
    }

    /**
     * @return array{type: string, box: array{top: float, bottom: float, left: float, right: float}, confidence: float}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'box' => $this->edges->toArray(),
            'confidence' => $this->confidence,
        ];
    }
}
