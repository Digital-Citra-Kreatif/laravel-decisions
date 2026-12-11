<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

final class RefusalAnswer implements DecisionAnswer
{
    public function type(): string
    {
        return 'refusal';
    }

    /**
     * @return array{type: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
        ];
    }
}
