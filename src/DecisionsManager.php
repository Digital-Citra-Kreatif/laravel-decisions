<?php

declare(strict_types=1);

namespace TasteLab\Decisions;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;
use LogicException;
use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\BoxEdges;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\DecisionAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\RefusalAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\Events\DecisionAttempted;
use TasteLab\Decisions\Events\DecisionCacheHit;
use TasteLab\Decisions\Exceptions\DecisionException;
use TasteLab\Decisions\Exceptions\DecisionFailoverException;
use TasteLab\Decisions\Exceptions\DecisionHttpException;
use TasteLab\Decisions\Exceptions\DecisionResponseException;
use TasteLab\Decisions\Questions\Question;
use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Requests\DecisionRequestBuilder;
use TasteLab\Decisions\Responses\DecisionResponse;
use TasteLab\Decisions\Responses\DecisionUsage;
use TasteLab\Decisions\State\ImageInput;
use TasteLab\Decisions\Testing\DecisionFake;
use TasteLab\Decisions\Testing\DecisionFakeFailure;
use TasteLab\Decisions\Testing\DecisionFakeSequence;
use TasteLab\Decisions\Wire\OpenRouterWireFormat;
use Throwable;

final class DecisionsManager
{
    private ?DecisionFake $fake = null;

    /**
     * @var list<Closure(DecisionAttempted): void>
     */
    private array $afterAttemptHooks = [];

    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly HttpFactory $http,
        private readonly CacheFactory $cache,
        private readonly Dispatcher $events,
        private readonly OpenRouterWireFormat $wireFormat = new OpenRouterWireFormat,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        /** @var array<string, mixed> $config */
        $config = $this->configRepository->get('decisions', []);

        return $config;
    }

    public function make(): DecisionRequestBuilder
    {
        return new DecisionRequestBuilder($this);
    }

    /**
     * @param  string|array<mixed>|\JsonSerializable|Arrayable<array-key, mixed>  $state
     */
    public function state(string|array|\JsonSerializable|Arrayable $state): DecisionRequestBuilder
    {
        return $this->make()->state($state);
    }

    public function image(string|ImageInput $image, ?string $label = null, ?string $detail = null): DecisionRequestBuilder
    {
        return $this->make()->image($image, $label, $detail);
    }

    public function model(string $model): DecisionRequestBuilder
    {
        return $this->make()->model($model);
    }

    /**
     * @param  list<string>  $models
     */
    public function models(array $models): DecisionRequestBuilder
    {
        return $this->make()->models($models);
    }

    public function question(string $name, Question $question): DecisionRequestBuilder
    {
        return $this->make()->question($name, $question);
    }

    /**
     * @param  array<string, Question>  $questions
     */
    public function questions(array $questions): DecisionRequestBuilder
    {
        return $this->make()->questions($questions);
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>|null>  $options
     * @param  array<string, string|array<mixed>|null>  $criteria
     */
    public function choice(
        string $name,
        string|array $instructions,
        array $options,
        array $criteria = [],
    ): DecisionRequestBuilder {
        return $this->make()->choice($name, $instructions, $options, $criteria);
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  string|array<mixed>|null  $true
     * @param  string|array<mixed>|null  $false
     */
    public function noul(
        string $name,
        string|array $instructions,
        string|array|null $true = null,
        string|array|null $false = null,
    ): DecisionRequestBuilder {
        return $this->make()->noul($name, $instructions, $true, $false);
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>>  $levels
     */
    public function score(string $name, string|array $instructions, array $levels): DecisionRequestBuilder
    {
        return $this->make()->score($name, $instructions, $levels);
    }

    /**
     * @param  string|array<mixed>  $instructions
     */
    public function box(string $name, string|array $instructions): DecisionRequestBuilder
    {
        return $this->make()->box($name, $instructions);
    }

    /**
     * Register a callback invoked after every API attempt (success or failure).
     *
     * @param  Closure(DecisionAttempted): void  $callback
     */
    public function afterAttempt(Closure $callback): self
    {
        $this->afterAttemptHooks[] = $callback;

        return $this;
    }

    public function clearHooks(): self
    {
        $this->afterAttemptHooks = [];

        return $this;
    }

    public function cacheKey(DecisionRequest $request): string
    {
        $config = $this->config();
        $cacheConfig = is_array($config['cache'] ?? null) ? $config['cache'] : [];
        $prefix = (string) ($cacheConfig['prefix'] ?? 'decisions:');

        $hashInput = $this->wireFormat->cacheHashInput($request);
        $hash = hash('sha256', json_encode($hashInput, JSON_THROW_ON_ERROR));

        return $prefix.$hash;
    }

    public function send(DecisionRequest $request): DecisionResponse
    {
        $request->validate();

        if ($this->fake !== null) {
            return $this->fake->handle(
                $request,
                function (
                    string $model,
                    int $attempt,
                    bool $success,
                    ?Throwable $error,
                    ?int $statusCode,
                    ?DecisionResponse $response,
                    float $latencyMs,
                    DecisionRequest $req,
                ): void {
                    $this->dispatchAttempt(
                        model: $model,
                        attempt: $attempt,
                        success: $success,
                        error: $error,
                        statusCode: $statusCode,
                        response: $response,
                        latencyMs: $latencyMs,
                        request: $req,
                    );
                },
            );
        }

        $cacheKey = null;

        if ($request->cacheEnabled) {
            $cacheKey = $this->cacheKey($request);
            $cached = $this->cacheStore($request)->get($cacheKey);

            if (is_array($cached)) {
                try {
                    $response = $this->wireFormat->decodeResponse($cached, $request, latencyMs: 0.0, fromCache: true);
                    $this->events->dispatch(new DecisionCacheHit($cacheKey, $request, $response));

                    return $response;
                } catch (DecisionResponseException) {
                    // A previously cached payload that no longer validates
                    // against the request must never be served: evict it and
                    // fall through to a live call (which may fail over).
                    $this->cacheStore($request)->forget($cacheKey);
                }
            }
        }

        $config = $this->config();
        $apiKey = (string) ($config['api_key'] ?? '');

        if (trim($apiKey) === '') {
            throw new DecisionException(
                'OpenRouter API key is not configured. Set OPENROUTER_API_KEY or decisions.api_key.'
            );
        }

        $endpoint = (string) ($config['endpoint'] ?? 'https://openrouter.ai/api/alpha/decisions');
        $configuredHeaders = is_array($config['headers'] ?? null) ? $config['headers'] : [];
        $headers = $this->wireFormat->encodeHeaders($request, $configuredHeaders);

        $models = $request->eligibleModels();
        $globalAttempt = 0;
        /** @var list<array{model: string, attempt: int, error: Throwable}> $failures */
        $failures = [];

        foreach ($models as $model) {
            $maxModelAttempts = 1 + $request->retries;

            for ($modelAttempt = 1; $modelAttempt <= $maxModelAttempts; $modelAttempt++) {
                $globalAttempt++;
                $startedAt = hrtime(true);

                try {
                    $payload = $this->wireFormat->encodePayload($request, $model);

                    /** @var Response $httpResponse */
                    $httpResponse = $this->http
                        ->withToken($apiKey)
                        ->withHeaders($headers)
                        ->timeout($request->timeout)
                        ->connectTimeout($request->connectTimeout)
                        ->acceptJson()
                        ->asJson()
                        ->post($endpoint, $payload);

                    $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;
                    $status = $httpResponse->status();

                    if ($httpResponse->failed()) {
                        $error = new DecisionHttpException(
                            message: $this->extractErrorMessage($httpResponse, $model),
                            statusCode: $status,
                            model: $model,
                            responseBody: $httpResponse->body(),
                        );

                        $this->dispatchAttempt($model, $globalAttempt, false, $error, $status, null, $latencyMs, $request);

                        if (! $this->shouldFailOverStatus($status)) {
                            throw $error;
                        }

                        $failures[] = [
                            'model' => $model,
                            'attempt' => $globalAttempt,
                            'error' => $error,
                        ];

                        if ($status === 402) {
                            break;
                        }

                        if ($modelAttempt < $maxModelAttempts) {
                            $this->sleepForRetry($request->retryDelayMs, $modelAttempt);

                            continue;
                        }

                        break;
                    }

                    $json = $httpResponse->json();

                    if (! is_array($json)) {
                        throw new DecisionResponseException(
                            "Decisions API returned invalid or empty JSON for model [{$model}]."
                        );
                    }

                    $decisionResponse = $this->wireFormat->decodeResponse($json, $request, $latencyMs);

                    $this->dispatchAttempt($model, $globalAttempt, true, null, $status, $decisionResponse, $latencyMs, $request);

                    // Invalid output never reaches here (decodeResponse throws,
                    // triggering failover above), so it is never cached. Refusals
                    // are valid but model-specific: do not cache them either, so
                    // a later request may still be answered by another model.
                    if ($request->cacheEnabled && $cacheKey !== null && ! $this->containsRefusal($decisionResponse)) {
                        $this->storeInCache($request, $cacheKey, $json);
                    }

                    return $decisionResponse;
                } catch (ConnectionException|DecisionResponseException $e) {
                    $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;
                    $statusCode = $e instanceof DecisionResponseException ? 200 : null;

                    $this->dispatchAttempt($model, $globalAttempt, false, $e, $statusCode, null, $latencyMs, $request);

                    $failures[] = [
                        'model' => $model,
                        'attempt' => $globalAttempt,
                        'error' => $e,
                    ];

                    if ($modelAttempt < $maxModelAttempts) {
                        $this->sleepForRetry($request->retryDelayMs, $modelAttempt);

                        continue;
                    }

                    break;
                }
            }
        }

        $lastError = $failures !== [] ? $failures[array_key_last($failures)]['error'] : null;
        $lastMessage = $lastError !== null ? $lastError->getMessage() : 'Unknown error';

        throw new DecisionFailoverException(
            "All decision models failed after {$globalAttempt} attempt(s): {$lastMessage}",
            $failures,
            $lastError,
        );
    }

    /**
     * Activate fake mode for testing.
     *
     * @param  Closure|array<mixed>|DecisionFakeSequence|null  $responses
     */
    public function fake(Closure|array|DecisionFakeSequence|null $responses = null): DecisionFake
    {
        $this->fake = new DecisionFake($responses, $this->wireFormat);

        return $this->fake;
    }

    public function clearFake(): self
    {
        $this->fake = null;

        return $this;
    }

    public function isFaked(): bool
    {
        return $this->fake !== null;
    }

    /**
     * @param  list<DecisionResponse|array<mixed>|Throwable|Closure>  $responses
     */
    public function sequence(array $responses = []): DecisionFakeSequence
    {
        return new DecisionFakeSequence($responses);
    }

    /**
     * Build a typed DecisionResponse for use in tests and fakes.
     *
     * @param  array<string, DecisionAnswer|array<mixed>>  $answers
     * @param  array{input_tokens?: int, output_tokens?: int, cost?: float|null, cached_tokens?: int|null}  $usage
     */
    public function response(
        array $answers = [],
        array $usage = [],
        string $model = 'typesafe/jev-1.14',
        ?string $id = 'gen-dec-fake',
        ?string $provider = 'TypeSafe',
    ): DecisionResponse {
        $resolvedAnswers = [];

        foreach ($answers as $name => $answer) {
            $resolvedAnswers[$name] = $answer instanceof DecisionAnswer
                ? $answer
                : $this->hydrateFakeAnswer($name, $answer);
        }

        return new DecisionResponse(
            id: $id,
            model: $model,
            provider: $provider,
            answers: $resolvedAnswers,
            usage: new DecisionUsage(
                inputTokens: (int) ($usage['input_tokens'] ?? 100),
                outputTokens: (int) ($usage['output_tokens'] ?? 20),
                cost: array_key_exists('cost', $usage) ? ($usage['cost'] !== null ? (float) $usage['cost'] : null) : 0.00001,
                cachedTokens: isset($usage['cached_tokens']) ? (int) $usage['cached_tokens'] : null,
            ),
        );
    }

    public function failedResponse(int $status = 500, string $message = 'Simulated HTTP error'): DecisionFakeFailure
    {
        return new DecisionFakeFailure($status, $message);
    }

    /**
     * @param  array<string, float>  $probabilities
     */
    public function choiceAnswer(string $choice, array $probabilities = [], ?float $confidence = null): ChoiceAnswer
    {
        if ($probabilities === []) {
            $probabilities = [$choice => 1.0];
        }

        if ($confidence === null) {
            $n = count($probabilities);
            $top = max($probabilities);
            $confidence = $n > 1 ? max(0.0, ($top - (1.0 / $n)) / (1.0 - (1.0 / $n))) : 1.0;
        }

        return new ChoiceAnswer($choice, $probabilities, $confidence);
    }

    public function noulAnswer(float $probability): NoulAnswer
    {
        return new NoulAnswer($probability);
    }

    /**
     * @param  array<int|string, float>  $probabilities
     * @param  array<int|string, mixed>  $legend
     */
    public function scoreAnswer(
        float $position,
        array $probabilities = [],
        ?float $confidence = null,
        array $legend = [],
        float|int|null $scaleValue = null,
    ): ScoreAnswer {
        return new ScoreAnswer($position, $probabilities, $confidence ?? 1.0, $legend, $scaleValue);
    }

    private function containsRefusal(DecisionResponse $response): bool
    {
        foreach ($response->answers as $answer) {
            if ($answer instanceof RefusalAnswer) {
                return true;
            }
        }

        return false;
    }

    public function boxAnswer(
        float $top,
        float $bottom,
        float $left,
        float $right,
        float $confidence = 1.0,
    ): BoxAnswer {
        return new BoxAnswer(new BoxEdges($top, $bottom, $left, $right), $confidence);
    }

    public function assertSent(Closure $callback): void
    {
        $this->requireFake()->assertSent($callback);
    }

    public function assertNotSent(Closure $callback): void
    {
        $this->requireFake()->assertNotSent($callback);
    }

    public function assertNothingSent(): void
    {
        $this->requireFake()->assertNothingSent();
    }

    public function assertSentCount(int $count): void
    {
        $this->requireFake()->assertSentCount($count);
    }

    public function assertSentWithModel(string $model): void
    {
        $this->requireFake()->assertSentWithModel($model);
    }

    public function assertSentWithQuestion(string $name, ?string $type = null): void
    {
        $this->requireFake()->assertSentWithQuestion($name, $type);
    }

    /**
     * @return Collection<int, array{request: DecisionRequest, response: ?DecisionResponse, error: ?Throwable}>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        return $this->requireFake()->recorded($callback);
    }

    private function requireFake(): DecisionFake
    {
        if ($this->fake === null) {
            throw new LogicException('Decisions::fake() has not been called.');
        }

        return $this->fake;
    }

    private function cacheStore(DecisionRequest $request): CacheRepository
    {
        return $this->cache->store($request->cacheStore);
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function storeInCache(DecisionRequest $request, string $cacheKey, array $payload): void
    {
        $store = $this->cacheStore($request);

        if ($request->cacheTtl === null) {
            $store->forever($cacheKey, $payload);

            return;
        }

        $store->put($cacheKey, $payload, $request->cacheTtl);
    }

    private function shouldFailOverStatus(int $status): bool
    {
        if ($status === 402 || $status === 408 || $status === 429) {
            return true;
        }

        return $status >= 500;
    }

    private function sleepForRetry(int $baseDelayMs, int $attempt): void
    {
        if ($baseDelayMs <= 0) {
            return;
        }

        Sleep::usleep($baseDelayMs * $attempt * 1000);
    }

    private function extractErrorMessage(Response $response, string $model): string
    {
        $status = $response->status();
        $json = $response->json();

        if (is_array($json) && isset($json['error']['message']) && is_string($json['error']['message'])) {
            return "Decisions API error ({$status}) for [{$model}]: {$json['error']['message']}";
        }

        return "Decisions API error ({$status}) for [{$model}].";
    }

    private function dispatchAttempt(
        string $model,
        int $attempt,
        bool $success,
        ?Throwable $error,
        ?int $statusCode,
        ?DecisionResponse $response,
        float $latencyMs,
        DecisionRequest $request,
    ): void {
        $event = new DecisionAttempted(
            model: $model,
            attempt: $attempt,
            success: $success,
            errorClass: $error !== null ? $error::class : null,
            errorMessage: $error?->getMessage(),
            statusCode: $statusCode,
            inputTokens: $response?->usage->inputTokens,
            outputTokens: $response?->usage->outputTokens,
            cachedTokens: $response?->usage->cachedTokens,
            cost: $response?->usage->cost,
            latencyMs: $latencyMs,
            responseId: $response?->id,
            request: $request,
            response: $response,
        );

        $this->events->dispatch($event);

        foreach ($this->afterAttemptHooks as $hook) {
            $hook($event);
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private function hydrateFakeAnswer(string $name, array $data): DecisionAnswer
    {
        $type = $data['type'] ?? null;

        return match ($type) {
            'choice' => new ChoiceAnswer(
                choice: (string) ($data['choice'] ?? ''),
                probabilities: array_map('floatval', is_array($data['probabilities'] ?? null) ? $data['probabilities'] : []),
                confidence: (float) ($data['confidence'] ?? 1.0),
            ),
            'noul' => new NoulAnswer(
                probability: (float) ($data['noul'] ?? 0.5),
                rawConfidence: isset($data['confidence']) ? (float) $data['confidence'] : null,
            ),
            'score' => new ScoreAnswer(
                position: (float) ($data['score'] ?? 0.0),
                probabilities: array_map('floatval', is_array($data['probabilities'] ?? null) ? $data['probabilities'] : []),
                confidence: (float) ($data['confidence'] ?? 1.0),
                legend: is_array($data['legend'] ?? null) ? $data['legend'] : [],
            ),
            'box' => new BoxAnswer(
                edges: new BoxEdges(
                    top: (float) ($data['box']['top'] ?? 0.0),
                    bottom: (float) ($data['box']['bottom'] ?? 1.0),
                    left: (float) ($data['box']['left'] ?? 0.0),
                    right: (float) ($data['box']['right'] ?? 1.0),
                ),
                confidence: (float) ($data['confidence'] ?? 1.0),
            ),
            default => throw new DecisionResponseException("Invalid fake answer definition for [{$name}]."),
        };
    }
}
