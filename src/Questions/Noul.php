<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

final class Noul implements Question
{
    /**
     * @param  string|array<mixed>  $instructions
     * @param  string|array<mixed>|null  $trueCriteria
     * @param  string|array<mixed>|null  $falseCriteria
     */
    public function __construct(
        private string|array $instructions,
        private string|array|null $trueCriteria = null,
        private string|array|null $falseCriteria = null,
    ) {}

    /**
     * @param  string|array<mixed>  $instructions
     * @param  string|array<mixed>|null  $true
     * @param  string|array<mixed>|null  $false
     */
    public static function make(
        string|array $instructions,
        string|array|null $true = null,
        string|array|null $false = null,
    ): self {
        return new self($instructions, $true, $false);
    }

    /**
     * @param  string|array<mixed>  $description
     */
    public function whenTrue(string|array $description): self
    {
        $this->trueCriteria = $description;

        return $this;
    }

    /**
     * @param  string|array<mixed>  $description
     */
    public function whenFalse(string|array $description): self
    {
        $this->falseCriteria = $description;

        return $this;
    }

    /**
     * @param  string|array<mixed>|null  $true
     * @param  string|array<mixed>|null  $false
     */
    public function criteria(string|array|null $true = null, string|array|null $false = null): self
    {
        $this->trueCriteria = $true;
        $this->falseCriteria = $false;

        return $this;
    }

    public function type(): string
    {
        return 'noul';
    }

    /**
     * @return string|array<mixed>
     */
    public function instructions(): string|array
    {
        return $this->instructions;
    }

    /**
     * @return string|array<mixed>|null
     */
    public function trueCriteria(): string|array|null
    {
        return $this->trueCriteria;
    }

    /**
     * @return string|array<mixed>|null
     */
    public function falseCriteria(): string|array|null
    {
        return $this->falseCriteria;
    }

    public function validate(): void
    {
        QuestionValidation::assertNonEmptyContent($this->instructions, 'instructions');

        if ($this->trueCriteria !== null) {
            QuestionValidation::assertNonEmptyContent($this->trueCriteria, 'criteria.true');
        }

        if ($this->falseCriteria !== null) {
            QuestionValidation::assertNonEmptyContent($this->falseCriteria, 'criteria.false');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type(),
            'instructions' => $this->instructions,
        ];

        $criteria = array_filter([
            'true' => $this->trueCriteria,
            'false' => $this->falseCriteria,
        ], static fn (mixed $value): bool => $value !== null);

        if ($criteria !== []) {
            $data['criteria'] = $criteria;
        }

        return $data;
    }
}
