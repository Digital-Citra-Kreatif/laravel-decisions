<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Testing;

use Closure;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert;
use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\BoxEdges;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\Questions\Box;
use TasteLab\Decisions\Questions\Choice;
use TasteLab\Decisions\Questions\Noul;
use TasteLab\Decisions\Questions\Score;
use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Responses\DecisionResponse;
use TasteLab\Decisions\Responses\DecisionUsage;
use TasteLab\Decisions\Wire\OpenRouterWireFormat;
use Throwable;

final class DecisionFake
{
    /**
     * @var list<array{request: DecisionRequest, response: ?DecisionResponse, error: ?Throwable}>
     */
    private array $recorded = [];

    private mixed $handler;

    /**
     * @param  Closure|array<mixed>|DecisionFakeSequence|null  $responses
     */
    public function __construct(
        Closure|array|DecisionFakeSequence|null $responses,
        private readonly OpenRouterWireFormat $wireFormat,
    ) {
        if ($responses === null || $responses instanceof Closure || $responses instanceof DecisionFakeSequence) {
            $this->handler = $responses;

            return;
        }

        if (isset($responses['answers']) && is_array($responses['answers'])) {
            $this->handler = $responses;

            return;
        }

        if ($responses === [] || array_is_list($responses)) {
            $this->handler = new DecisionFakeSequence($responses);

            return;
        }

        $this->handler = $responses;
    }

    /**
     * @param  Closure(string, int, bool, ?Throwable, ?int, ?DecisionResponse, float, DecisionRequest): void  $recordAttempt
     */
    public function handle(DecisionRequest $request, Closure $recordAttempt): DecisionResponse
    {
        $model = $request->eligibleModels()[0] ?? $request->models[0];
        $startedAt = hrtime(true);

        try {
            $raw = $this->resolveRawResponse($request, $model);

            if ($raw instanceof DecisionFakeFailure) {
                throw $raw->toException($model);
            }

            if ($raw instanceof Throwable) {
                throw $raw;
            }

            $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;

            $response = match (true) {
                $raw instanceof DecisionResponse => $raw,
                is_array($raw) => $this->wireFormat->decodeResponse($raw, $request, $latencyMs),
                default => $this->defaultResponse($request, $model, $latencyMs),
            };

            $this->recorded[] = [
                'request' => $request,
                'response' => $response,
                'error' => null,
            ];

            $recordAttempt($model, 1, true, null, 200, $response, $latencyMs, $request);

            return $response;
        } catch (Throwable $e) {
            $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;

            $this->recorded[] = [
                'request' => $request,
                'response' => null,
                'error' => $e,
            ];

            $code = $e->getCode();
            $statusCode = is_int($code) && $code > 0 ? $code : null;

            $recordAttempt($model, 1, false, $e, $statusCode, null, $latencyMs, $request);

            throw $e;
        }
    }

    public function assertSent(Closure $callback): void
    {
        $matched = $this->recorded($callback);

        Assert::assertTrue(
            $matched->isNotEmpty(),
            'An expected decision request was not sent.'
        );
    }

    public function assertNotSent(Closure $callback): void
    {
        $matched = $this->recorded($callback);

        Assert::assertTrue(
            $matched->isEmpty(),
            'An unexpected decision request was sent.'
        );
    }

    public function assertNothingSent(): void
    {
        $count = count($this->recorded);

        Assert::assertSame(
            0,
            $count,
            "Expected no decision requests to be sent, but [{$count}] were recorded."
        );
    }

    public function assertSentCount(int $count): void
    {
        $actual = count($this->recorded);

        Assert::assertSame(
            $count,
            $actual,
            "Expected [{$count}] decision requests to be sent, but [{$actual}] were recorded."
        );
    }

    public function assertSentWithModel(string $model): void
    {
        $matched = $this->recorded(
            static fn (DecisionRequest $request): bool => in_array($model, $request->models, true),
        );

        Assert::assertTrue(
            $matched->isNotEmpty(),
            "No decision request was sent targeting model [{$model}]."
        );
    }

    public function assertSentWithQuestion(string $name, ?string $type = null): void
    {
        $matched = $this->recorded(function (DecisionRequest $request) use ($name, $type): bool {
            if (! array_key_exists($name, $request->questions)) {
                return false;
            }

            if ($type !== null && $request->questions[$name]->type() !== $type) {
                return false;
            }

            return true;
        });

        $typeSuffix = $type !== null ? " of type [{$type}]" : '';

        Assert::assertTrue(
            $matched->isNotEmpty(),
            "No decision request was sent containing question [{$name}]{$typeSuffix}."
        );
    }

    /**
     * @return Collection<int, array{request: DecisionRequest, response: ?DecisionResponse, error: ?Throwable}>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $collection = collect($this->recorded);

        if ($callback === null) {
            return $collection;
        }

        return $collection->filter(
            static fn (array $entry): bool => (bool) $callback($entry['request'], $entry['response'], $entry['error'])
        )->values();
    }

    private function resolveRawResponse(DecisionRequest $request, string $model): mixed
    {
        if ($this->handler === null) {
            return null;
        }

        if ($this->handler instanceof Closure) {
            return ($this->handler)($request);
        }

        if ($this->handler instanceof DecisionFakeSequence) {
            $next = $this->handler->next($request);

            return $next instanceof Closure ? $next($request) : $next;
        }

        if (is_array($this->handler)) {
            if (isset($this->handler['answers'])) {
                return $this->handler;
            }

            $target = $this->handler[$model] ?? $this->handler['*'] ?? null;

            if ($target instanceof DecisionFakeSequence) {
                $next = $target->next($request);

                return $next instanceof Closure ? $next($request) : $next;
            }

            if ($target instanceof Closure) {
                return $target($request);
            }

            return $target;
        }

        return $this->handler;
    }

    private function defaultResponse(DecisionRequest $request, string $model, float $latencyMs): DecisionResponse
    {
        $answers = [];

        foreach ($request->questions as $name => $question) {
            $answers[$name] = match (true) {
                $question instanceof Choice => $this->defaultChoice($question),
                $question instanceof Noul => new NoulAnswer(0.5),
                $question instanceof Score => $this->defaultScore($question),
                $question instanceof Box => new BoxAnswer(new BoxEdges(0.1, 0.9, 0.1, 0.9), 0.9),
                default => new NoulAnswer(0.5),
            };
        }

        return new DecisionResponse(
            id: 'gen-dec-fake',
            model: $model,
            provider: 'Fake',
            answers: $answers,
            usage: new DecisionUsage(inputTokens: 100, outputTokens: 20, cost: 0.0),
            latencyMs: $latencyMs,
        );
    }

    private function defaultChoice(Choice $question): ChoiceAnswer
    {
        $options = $question->optionKeys();
        $probabilities = [];

        foreach ($options as $index => $option) {
            $probabilities[$option] = $index === 0 ? 1.0 : 0.0;
        }

        return new ChoiceAnswer(
            choice: $options[0] ?? '',
            probabilities: $probabilities,
            confidence: 1.0,
        );
    }

    private function defaultScore(Score $question): ScoreAnswer
    {
        $levels = $question->levelList();
        $probabilities = [];
        $legend = [];

        foreach ($levels as $index => $description) {
            $key = (string) $index;
            $probabilities[$key] = $index === 0 ? 1.0 : 0.0;
            $legend[$key] = $description;
        }

        return new ScoreAnswer(
            position: 0.0,
            probabilities: $probabilities,
            confidence: 1.0,
            legend: $legend,
        );
    }
}
