<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

final class Box implements Question
{
    /**
     * @param  string|array<mixed>  $instructions
     */
    public function __construct(
        private string|array $instructions,
    ) {}

    /**
     * @param  string|array<mixed>  $instructions
     */
    public static function make(string|array $instructions): self
    {
        return new self($instructions);
    }

    public function type(): string
    {
        return 'box';
    }

    /**
     * @return string|array<mixed>
     */
    public function instructions(): string|array
    {
        return $this->instructions;
    }

    public function validate(): void
    {
        QuestionValidation::assertNonEmptyContent($this->instructions, 'instructions');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'instructions' => $this->instructions,
        ];
    }
}
