<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Testing;

use Closure;
use OutOfBoundsException;
use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Responses\DecisionResponse;
use Throwable;

final class DecisionFakeSequence
{
    /**
     * @var list<DecisionResponse|DecisionFakeFailure|array<mixed>|Throwable|Closure>
     */
    private array $responses = [];

    private mixed $emptyResponse = null;

    private bool $hasEmptyResponse = false;

    /**
     * @param  list<DecisionResponse|DecisionFakeFailure|array<mixed>|Throwable|Closure>  $responses
     */
    public function __construct(array $responses = [])
    {
        foreach ($responses as $response) {
            $this->push($response);
        }
    }

    /**
     * @param  DecisionResponse|DecisionFakeFailure|array<mixed>|Throwable|Closure  $response
     */
    public function push(DecisionResponse|DecisionFakeFailure|array|Throwable|Closure $response): self
    {
        $this->responses[] = $response;

        return $this;
    }

    public function pushStatus(int $status = 500, string $message = 'Simulated HTTP error'): self
    {
        $this->responses[] = new DecisionFakeFailure($status, $message);

        return $this;
    }

    /**
     * @param  DecisionResponse|array<mixed>|Throwable|Closure  $response
     */
    public function whenEmpty(DecisionResponse|array|Throwable|Closure $response): self
    {
        $this->emptyResponse = $response;
        $this->hasEmptyResponse = true;

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->responses === [];
    }

    public function next(DecisionRequest $request): mixed
    {
        if ($this->responses !== []) {
            return array_shift($this->responses);
        }

        if ($this->hasEmptyResponse) {
            return $this->emptyResponse;
        }

        throw new OutOfBoundsException('No more responses remaining in Decisions fake sequence.');
    }
}
