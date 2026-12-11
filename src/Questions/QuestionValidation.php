<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Questions;

use TasteLab\Decisions\Exceptions\DecisionValidationException;

final class QuestionValidation
{
    /**
     * @param  string|array<mixed>  $value
     */
    public static function assertNonEmptyContent(string|array $value, string $field): void
    {
        if (is_string($value)) {
            if (trim($value) === '') {
                throw new DecisionValidationException("Question {$field} must not be empty.");
            }

            return;
        }

        if ($value === []) {
            throw new DecisionValidationException("Question {$field} must not be empty.");
        }
    }
}
