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
     * Declared scale keys for each level, in declaration order.
     *
     * Levels are usually declared as a plain list, in which case the keys
     * are the 0-based indexes [0, 1, 2, ...]. Callers may also declare an
     * explicit numeric scale such as [1 => '...', 2 => '...', 5 => '...'];
     * those keys are the scale values the 0-based answer position refers
     * to (see {@see levelKeys()} / {@see scaleValueForPosition()}).
     *
     * @var list<int|string>
     */
    private array $levelKeys = [];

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
        $this->levelKeys = array_keys($levels);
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

    /**
     * Declared scale keys aligned with {@see levelList()} by index.
     *
     * For a plain list declaration this is [0, 1, 2, ...] (the 0-based
     * positions returned by the API). For an explicit numeric scale such
     * as [1 => ..., 5 => ...] it is [1, ..., 5].
     *
     * @return list<int|string>
     */
    public function levelKeys(): array
    {
        if ($this->levelKeys !== [] || $this->levels === []) {
            return $this->levelKeys;
        }

        return range(0, count($this->levels) - 1);
    }

    /**
     * Map a 0-based score position onto the declared scale value.
     *
     * The Decisions API reports score answers as a 0-based position
     * (0 .. levelCount-1). When the question declares numeric scale keys
     * (e.g. 1..5), the equivalent scale value is interpolated linearly
     * between the first and last declared keys. Returns null when the
     * declared keys are not all numeric (no numeric scale to expose).
     */
    public function scaleValueForPosition(float $position): ?float
    {
        $keys = $this->levelKeys();
        $count = count($keys);

        if ($count === 0) {
            return null;
        }

        foreach ($keys as $key) {
            if (! is_numeric($key)) {
                return null;
            }
        }

        if ($count === 1) {
            return (float) $keys[0];
        }

        $clamped = max(0.0, min((float) ($count - 1), $position));
        $first = (float) $keys[0];
        $last = (float) $keys[$count - 1];

        return $first + ($clamped * (($last - $first) / ($count - 1)));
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
