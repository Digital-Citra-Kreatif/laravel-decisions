<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

use TasteLab\Decisions\Exceptions\DecisionValidationException;

final class Score implements Question
{
    /**
     * @var list<string|array<mixed>>
     */
    private array $levels = [];

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>>  $levels
     */
    public function __construct(
        private string|array $instructions,
        array $levels = [],
    ) {
        if ($levels !== []) {
            $this->levels($levels);
        }
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>>  $levels
     */
    public static function make(string|array $instructions, array $levels = []): self
    {
        return new self($instructions, $levels);
    }

    /**
     * @param  array<int|string, string|array<mixed>>  $levels
     */
    public function levels(array $levels): self
    {
        $this->levels = array_values($levels);

        return $this;
    }

    public function type(): string
    {
        return 'score';
    }

    /**
     * @return string|array<mixed>
     */
    public function instructions(): string|array
    {
        return $this->instructions;
    }

    /**
     * @return list<string|array<mixed>>
     */
    public function levelList(): array
    {
        return $this->levels;
    }

    public function validate(): void
    {
        QuestionValidation::assertNonEmptyContent($this->instructions, 'instructions');

        $count = count($this->levels);

        if ($count < 2) {
            throw new DecisionValidationException('Score question must define at least 2 levels.');
        }

        if ($count > 10) {
            throw new DecisionValidationException('Score question cannot exceed 10 levels.');
        }

        foreach ($this->levels as $index => $level) {
            QuestionValidation::assertNonEmptyContent($level, "levels[{$index}]");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'instructions' => $this->instructions,
            'criteria' => $this->levels,
        ];
    }
}
