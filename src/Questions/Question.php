<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

interface Question
{
    public function type(): string;

    /**
     * @return string|array<mixed>
     */
    public function instructions(): string|array;

    public function validate(): void;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
