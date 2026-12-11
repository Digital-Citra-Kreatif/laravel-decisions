<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Events;

use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Responses\DecisionResponse;

final class DecisionCacheHit
{
    public function __construct(
        public readonly string $cacheKey,
        public readonly DecisionRequest $request,
        public readonly DecisionResponse $response,
    ) {}
}
