<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Responses;

use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\DecisionAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\RefusalAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\Exceptions\DecisionResponseException;

final class DecisionResponse
{
    /**
     * @param  array<string, DecisionAnswer>  $answers
     * @param  list<array<string, mixed>>  $annotations
     */
    public function __construct(
        public readonly ?string $id,
        public readonly string $model,
        public readonly ?string $provider,
        public readonly array $answers,
        public readonly DecisionUsage $usage,
        public readonly array $annotations = [],
        public readonly bool $fromCache = false,
        public readonly float $latencyMs = 0.0,
    ) {}

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->answers);
    }

    public function isRefused(string $name): bool
    {
        return ($this->answers[$name] ?? null) instanceof RefusalAnswer;
    }

    public function answer(string $name): DecisionAnswer
    {
        if (! array_key_exists($name, $this->answers)) {
            throw new DecisionResponseException("Answer for question [{$name}] was not present in the response.");
        }

        return $this->answers[$name];
    }

    public function choice(string $name): ChoiceAnswer
    {
        $answer = $this->answer($name);

        if (! $answer instanceof ChoiceAnswer) {
            throw new DecisionResponseException(
                "Expected choice answer for [{$name}], got [{$answer->type()}]."
            );
        }

        return $answer;
    }

    public function noul(string $name): NoulAnswer
    {
        $answer = $this->answer($name);

        if (! $answer instanceof NoulAnswer) {
            throw new DecisionResponseException(
                "Expected noul answer for [{$name}], got [{$answer->type()}]."
            );
        }

        return $answer;
    }

    public function score(string $name): ScoreAnswer
    {
        $answer = $this->answer($name);

        if (! $answer instanceof ScoreAnswer) {
            throw new DecisionResponseException(
                "Expected score answer for [{$name}], got [{$answer->type()}]."
            );
        }

        return $answer;
    }

    public function box(string $name): BoxAnswer
    {
        $answer = $this->answer($name);

        if (! $answer instanceof BoxAnswer) {
            throw new DecisionResponseException(
                "Expected box answer for [{$name}], got [{$answer->type()}]."
            );
        }

        return $answer;
    }

    public function cost(): ?float
    {
        return $this->usage->cost;
    }

    public function withCacheMetadata(bool $fromCache, float $latencyMs = 0.0): self
    {
        return new self(
            id: $this->id,
            model: $this->model,
            provider: $this->provider,
            answers: $this->answers,
            usage: $this->usage,
            annotations: $this->annotations,
            fromCache: $fromCache,
            latencyMs: $latencyMs,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'model' => $this->model,
            'provider' => $this->provider,
            'answers' => array_map(
                static fn (DecisionAnswer $answer): array => $answer->toArray(),
                $this->answers,
            ),
            'usage' => $this->usage->toArray(),
        ];

        if ($this->annotations !== []) {
            $data['annotations'] = $this->annotations;
        }

        return $data;
    }
}
