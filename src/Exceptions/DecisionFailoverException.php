<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Exceptions;

use Throwable;

class DecisionFailoverException extends DecisionException
{
    /**
     * @param  list<array{model: string, attempt: int, error: Throwable}>  $attempts
     */
    public function __construct(
        string $message,
        public readonly array $attempts,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
