<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

use TasteLab\Decisions\Exceptions\DecisionValidationException;

final class Choice implements Question
{
    /**
     * @var array<string, string|array<mixed>|null>
     */
    private array $criteria = [];

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>|null>  $options
     * @param  array<string, string|array<mixed>|null>  $criteria
     */
    public function __construct(
        private string|array $instructions,
        array $options = [],
        array $criteria = [],
    ) {
        if ($options !== []) {
            $this->options($options);
        }

        if ($criteria !== []) {
            $this->criteria($criteria);
        }
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>|null>  $options
     * @param  array<string, string|array<mixed>|null>  $criteria
     */
    public static function make(string|array $instructions, array $options = [], array $criteria = []): self
    {
        return new self($instructions, $options, $criteria);
    }

    /**
     * @param  string|array<mixed>  $instructions
     */
    public function instructionsText(string|array $instructions): self
    {
        $this->instructions = $instructions;

        return $this;
    }

    /**
     * Set options as either a list of option keys or an associative map of option => description.
     *
     * @param  array<int|string, string|array<mixed>|null>  $options
     */
    public function options(array $options): self
    {
        if (array_is_list($options)) {
            foreach ($options as $option) {
                if (! is_string($option) || trim($option) === '') {
                    throw new DecisionValidationException('Choice option names must be non-empty strings.');
                }

                $this->criteria[$option] = $this->criteria[$option] ?? null;
            }

            return $this;
        }

        foreach ($options as $option => $description) {
            $key = (string) $option;

            if (trim($key) === '') {
                throw new DecisionValidationException('Choice option names must be non-empty strings.');
            }

            $this->criteria[$key] = $description;
        }

        return $this;
    }

    /**
     * Set or merge criteria descriptions keyed by option name.
     *
     * @param  array<string, string|array<mixed>|null>  $criteria
     */
    public function criteria(array $criteria): self
    {
        foreach ($criteria as $option => $description) {
            if (trim((string) $option) === '') {
                throw new DecisionValidationException('Choice option names must be non-empty strings.');
            }

            $this->criteria[(string) $option] = $description;
        }

        return $this;
    }

    public function type(): string
    {
        return 'choice';
    }

    /**
     * @return string|array<mixed>
     */
    public function instructions(): string|array
    {
        return $this->instructions;
    }

    /**
     * @return list<string>
     */
    public function optionKeys(): array
    {
        return array_keys($this->criteria);
    }

    /**
     * @return array<string, string|array<mixed>|null>
     */
    public function criteriaMap(): array
    {
        return $this->criteria;
    }

    public function validate(): void
    {
        QuestionValidation::assertNonEmptyContent($this->instructions, 'instructions');

        $count = count($this->criteria);

        if ($count < 2) {
            throw new DecisionValidationException('Choice question must define at least 2 options.');
        }

        if ($count > 255) {
            throw new DecisionValidationException('Choice question cannot exceed 255 options.');
        }

        foreach ($this->criteria as $option => $description) {
            if (trim($option) === '') {
                throw new DecisionValidationException('Choice option names must be non-empty strings.');
            }

            if ($description !== null) {
                QuestionValidation::assertNonEmptyContent($description, "criteria[{$option}]");
            }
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
            'criteria' => $this->criteria,
        ];
    }
}
