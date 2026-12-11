<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

interface DecisionAnswer
{
    public function type(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
