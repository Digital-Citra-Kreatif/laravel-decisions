<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Events;

use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Responses\DecisionResponse;

final class DecisionAttempted
{
    public function __construct(
        public readonly string $model,
        public readonly int $attempt,
        public readonly bool $success,
        public readonly ?string $errorClass,
        public readonly ?string $errorMessage,
        public readonly ?int $statusCode,
        public readonly ?int $inputTokens,
        public readonly ?int $outputTokens,
        public readonly ?int $cachedTokens,
        public readonly ?float $cost,
        public readonly float $latencyMs,
        public readonly ?string $responseId,
        public readonly DecisionRequest $request,
        public readonly ?DecisionResponse $response = null,
    ) {}
}
