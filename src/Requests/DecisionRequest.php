<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Requests;

use Illuminate\Support\Str;
use TasteLab\Decisions\Exceptions\DecisionValidationException;
use TasteLab\Decisions\Questions\Box;
use TasteLab\Decisions\Questions\Question;
use TasteLab\Decisions\State\ImageAsset;
use TasteLab\Decisions\State\ImageInput;

final class DecisionRequest
{
    /**
     * @param  string|array<mixed>|null  $state
     * @param  list<array{image: ImageInput, label: ?string}>  $images
     * @param  array<string, ImageAsset>  $assets
     * @param  array<string, Question>  $questions
     * @param  list<string>  $models
     * @param  list<string>  $boxModelPatterns
     * @param  array<string, mixed>|null  $provider
     * @param  array<string, mixed>|null  $trace
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string|array|null $state,
        public readonly array $images,
        public readonly array $assets,
        public readonly array $questions,
        public readonly array $models,
        public readonly array $boxModelPatterns,
        public readonly int $timeout,
        public readonly int $connectTimeout,
        public readonly int $retries,
        public readonly int $retryDelayMs,
        public readonly bool $cacheEnabled,
        public readonly ?string $cacheStore,
        public readonly ?int $cacheTtl,
        public readonly ?array $provider = null,
        public readonly ?string $sessionId = null,
        public readonly ?string $user = null,
        public readonly ?array $trace = null,
        public readonly array $metadata = [],
    ) {}

    public function hasBoxQuestions(): bool
    {
        foreach ($this->questions as $question) {
            if ($question instanceof Box) {
                return true;
            }
        }

        return false;
    }

    public function hasImages(): bool
    {
        if ($this->images !== [] || $this->assets !== []) {
            return true;
        }

        if (is_array($this->state) && $this->containsImageInput($this->state)) {
            return true;
        }

        foreach ($this->questions as $question) {
            $instructions = $question->instructions();
            if (is_array($instructions) && $this->containsImageInput($instructions)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Models eligible to serve this request (filters non-Box models when Box questions exist).
     *
     * @return list<string>
     */
    public function eligibleModels(): array
    {
        if (! $this->hasBoxQuestions()) {
            return $this->models;
        }

        return array_values(array_filter(
            $this->models,
            fn (string $model): bool => $this->supportsBox($model),
        ));
    }

    public function supportsBox(string $model): bool
    {
        foreach ($this->boxModelPatterns as $pattern) {
            if (Str::is($pattern, $model)) {
                return true;
            }
        }

        return false;
    }

    public function validate(): void
    {
        $hasState = match (true) {
            is_string($this->state) => trim($this->state) !== '',
            is_array($this->state) => $this->state !== [],
            default => false,
        };

        if (! $hasState && $this->images === [] && $this->assets === []) {
            throw new DecisionValidationException('Decision request state must not be empty.');
        }

        if ($this->questions === []) {
            throw new DecisionValidationException('Decision request must contain at least one question.');
        }

        foreach ($this->questions as $name => $question) {
            if (trim((string) $name) === '') {
                throw new DecisionValidationException('Question names must be non-empty strings.');
            }

            $question->validate();
        }

        if ($this->models === []) {
            throw new DecisionValidationException('Decision request must specify at least one model.');
        }

        foreach ($this->models as $model) {
            if (trim($model) === '') {
                throw new DecisionValidationException('Model identifiers must be non-empty strings.');
            }
        }

        if ($this->timeout <= 0) {
            throw new DecisionValidationException('Request timeout must be greater than 0 seconds.');
        }

        if ($this->retries < 0) {
            throw new DecisionValidationException('Request retries must be 0 or greater.');
        }

        $this->validateAssetsReferenced();

        if ($this->hasBoxQuestions()) {
            if (! $this->hasImages()) {
                throw new DecisionValidationException(
                    'Box questions require at least one image in state or assets.'
                );
            }

            if ($this->eligibleModels() === []) {
                $configured = implode(', ', $this->models);

                throw new DecisionValidationException(
                    "Box questions require a Jev 1.14+ model (e.g. typesafe/jev-1.14 or ~typesafe/jev-latest); none of [{$configured}] support Box."
                );
            }
        }
    }

    /**
     * @param  array<mixed>  $items
     */
    private function containsImageInput(array $items): bool
    {
        foreach ($items as $value) {
            if ($value instanceof ImageInput) {
                return true;
            }

            if (is_array($value) && $this->containsImageInput($value)) {
                return true;
            }
        }

        return false;
    }

    private function validateAssetsReferenced(): void
    {
        if ($this->assets === []) {
            return;
        }

        $serializedHaystack = json_encode([
            'state' => $this->state,
            'questions' => array_map(static fn (Question $q): array => $q->toArray(), $this->questions),
        ], JSON_THROW_ON_ERROR);

        foreach (array_keys($this->assets) as $key) {
            if (! str_contains($serializedHaystack, $key)) {
                throw new DecisionValidationException(
                    "Asset [{$key}] must be referenced in state, instructions, or criteria."
                );
            }
        }
    }
}
