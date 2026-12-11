<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Requests;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use TasteLab\Decisions\DecisionsManager;
use TasteLab\Decisions\Questions\Box;
use TasteLab\Decisions\Questions\Choice;
use TasteLab\Decisions\Questions\Noul;
use TasteLab\Decisions\Questions\Question;
use TasteLab\Decisions\Questions\Score;
use TasteLab\Decisions\Responses\DecisionResponse;
use TasteLab\Decisions\State\ImageAsset;
use TasteLab\Decisions\State\ImageInput;

final class DecisionRequestBuilder
{
    /** @var string|array<mixed>|null */
    private string|array|null $state = null;

    /** @var list<array{image: ImageInput, label: ?string}> */
    private array $images = [];

    /** @var array<string, ImageAsset> */
    private array $assets = [];

    /** @var array<string, Question> */
    private array $questions = [];

    private ?string $primaryModel = null;

    /** @var list<string>|null */
    private ?array $fallbacks = null;

    /** @var list<string>|null */
    private ?array $explicitModels = null;

    private ?int $timeout = null;

    private ?int $connectTimeout = null;

    private ?int $retries = null;

    private ?int $retryDelayMs = null;

    private ?bool $cacheEnabled = null;

    private ?string $cacheStore = null;

    private bool $cacheTtlOverridden = false;

    private ?int $cacheTtl = null;

    /** @var array<string, mixed>|null */
    private ?array $provider = null;

    private ?string $sessionId = null;

    private ?string $user = null;

    /** @var array<string, mixed>|null */
    private ?array $trace = null;

    /** @var array<string, mixed> */
    private array $metadata = [];

    public function __construct(
        private readonly DecisionsManager $manager,
    ) {}

    /**
     * @param  string|array<mixed>|JsonSerializable|Arrayable<array-key, mixed>  $state
     */
    public function state(string|array|JsonSerializable|Arrayable $state): self
    {
        if ($state instanceof Arrayable) {
            $state = $state->toArray();
        } elseif ($state instanceof JsonSerializable) {
            $serialized = $state->jsonSerialize();
            $state = is_string($serialized) || is_array($serialized) ? $serialized : (array) $serialized;
        }

        $this->state = $state;

        return $this;
    }

    public function image(string|ImageInput $image, ?string $label = null, ?string $detail = null): self
    {
        $input = $image instanceof ImageInput
            ? $image
            : ImageInput::from($image, $detail);

        $this->images[] = [
            'image' => $input,
            'label' => $label,
        ];

        return $this;
    }

    public function imageFromPath(
        string $path,
        ?string $label = null,
        ?string $mimeType = null,
        ?string $detail = null,
    ): self {
        return $this->image(ImageInput::fromPath($path, $mimeType, $detail), $label);
    }

    /**
     * @param  array<int|string, string|ImageInput>  $images
     */
    public function images(array $images): self
    {
        foreach ($images as $key => $image) {
            $label = is_string($key) ? $key : null;
            $this->image($image, $label);
        }

        return $this;
    }

    public function asset(string $reference, string|ImageAsset $asset): self
    {
        $resolved = $asset instanceof ImageAsset
            ? $asset
            : (str_starts_with($asset, 'data:') ? ImageAsset::fromDataUrl($asset) : ImageAsset::fromPath($asset));

        $this->assets[$reference] = $resolved;

        return $this;
    }

    public function question(string $name, Question $question): self
    {
        $this->questions[$name] = $question;

        return $this;
    }

    /**
     * @param  array<string, Question>  $questions
     */
    public function questions(array $questions): self
    {
        foreach ($questions as $name => $question) {
            $this->question($name, $question);
        }

        return $this;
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
    ): self {
        return $this->question($name, Choice::make($instructions, $options, $criteria));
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
    ): self {
        return $this->question($name, Noul::make($instructions, $true, $false));
    }

    /**
     * @param  string|array<mixed>  $instructions
     * @param  array<int|string, string|array<mixed>>  $levels
     */
    public function score(string $name, string|array $instructions, array $levels): self
    {
        return $this->question($name, Score::make($instructions, $levels));
    }

    /**
     * @param  string|array<mixed>  $instructions
     */
    public function box(string $name, string|array $instructions): self
    {
        return $this->question($name, Box::make($instructions));
    }

    public function model(string $model): self
    {
        $this->primaryModel = $model;
        $this->explicitModels = null;

        return $this;
    }

    /**
     * @param  array<int|string, string>  $models
     */
    public function models(array $models): self
    {
        $this->explicitModels = array_values($models);

        return $this;
    }

    /**
     * @param  array<int|string, string>  $fallbacks
     */
    public function fallbacks(array $fallbacks): self
    {
        $this->fallbacks = array_values($fallbacks);
        $this->explicitModels = null;

        return $this;
    }

    public function withoutFallbacks(): self
    {
        $this->fallbacks = [];
        $this->explicitModels = null;

        return $this;
    }

    public function timeout(int $seconds): self
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function connectTimeout(int $seconds): self
    {
        $this->connectTimeout = $seconds;

        return $this;
    }

    public function retries(int $retries, ?int $retryDelayMs = null): self
    {
        $this->retries = $retries;

        if ($retryDelayMs !== null) {
            $this->retryDelayMs = $retryDelayMs;
        }

        return $this;
    }

    public function cache(bool|int $ttlOrEnabled = true, ?string $store = null): self
    {
        if (is_bool($ttlOrEnabled)) {
            $this->cacheEnabled = $ttlOrEnabled;
        } else {
            $this->cacheEnabled = true;
            $this->cacheTtlOverridden = true;
            $this->cacheTtl = $ttlOrEnabled;
        }

        if ($store !== null) {
            $this->cacheStore = $store;
        }

        return $this;
    }

    public function cacheForever(?string $store = null): self
    {
        $this->cacheEnabled = true;
        $this->cacheTtlOverridden = true;
        $this->cacheTtl = null;

        if ($store !== null) {
            $this->cacheStore = $store;
        }

        return $this;
    }

    public function withoutCache(): self
    {
        $this->cacheEnabled = false;

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $provider
     */
    public function provider(?array $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    public function sessionId(?string $sessionId): self
    {
        $this->sessionId = $sessionId;

        return $this;
    }

    public function user(?string $user): self
    {
        $this->user = $user;

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $trace
     */
    public function trace(?array $trace): self
    {
        $this->trace = $trace;

        return $this;
    }

    /**
     * Arbitrary application metadata attached to events (never sent on the wire).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function metadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function toRequest(): DecisionRequest
    {
        $config = $this->manager->config();

        if ($this->explicitModels !== null) {
            $models = $this->explicitModels;
        } else {
            $primary = $this->primaryModel ?? (string) ($config['model'] ?? '');
            $fallbacks = $this->fallbacks ?? array_values(array_map('strval', (array) ($config['fallbacks'] ?? [])));

            $models = array_values(array_unique(array_filter(
                [$primary, ...$fallbacks],
                static fn (string $m): bool => $m !== '',
            )));
        }

        $cacheConfig = (array) ($config['cache'] ?? []);
        $configuredTtl = $cacheConfig['ttl'] ?? null;

        $request = new DecisionRequest(
            state: $this->state,
            images: $this->images,
            assets: $this->assets,
            questions: $this->questions,
            models: $models,
            boxModelPatterns: array_values(array_map('strval', (array) ($config['box_models'] ?? []))),
            timeout: $this->timeout ?? (int) ($config['timeout'] ?? 20),
            connectTimeout: $this->connectTimeout ?? (int) ($config['connect_timeout'] ?? 5),
            retries: $this->retries ?? (int) ($config['retries'] ?? 1),
            retryDelayMs: $this->retryDelayMs ?? (int) ($config['retry_delay_ms'] ?? 250),
            cacheEnabled: $this->cacheEnabled ?? (bool) ($cacheConfig['enabled'] ?? false),
            cacheStore: $this->cacheStore ?? ($cacheConfig['store'] ?? null),
            cacheTtl: $this->cacheTtlOverridden
                ? $this->cacheTtl
                : ($configuredTtl !== null ? (int) $configuredTtl : null),
            provider: $this->provider ?? (is_array($config['provider'] ?? null) ? $config['provider'] : null),
            sessionId: $this->sessionId,
            user: $this->user,
            trace: $this->trace,
            metadata: $this->metadata,
        );

        $request->validate();

        return $request;
    }

    public function cacheKey(): string
    {
        return $this->manager->cacheKey($this->toRequest());
    }

    public function send(): DecisionResponse
    {
        return $this->manager->send($this->toRequest());
    }

    public function ask(): DecisionResponse
    {
        return $this->send();
    }
}
