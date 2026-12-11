<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Testing;

use TasteLab\Decisions\Exceptions\DecisionHttpException;

final class DecisionFakeFailure
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $message = 'Simulated error',
    ) {}

    public function toException(string $model): DecisionHttpException
    {
        return new DecisionHttpException(
            message: $this->message,
            statusCode: $this->statusCode,
            model: $model,
        );
    }
}
