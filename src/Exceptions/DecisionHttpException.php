<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Exceptions;

use Throwable;

class DecisionHttpException extends DecisionException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $model,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
