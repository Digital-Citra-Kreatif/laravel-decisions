<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Wire;

use stdClass;
use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\BoxEdges;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\DecisionAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\RefusalAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\Exceptions\DecisionResponseException;
use TasteLab\Decisions\Questions\Box;
use TasteLab\Decisions\Questions\Choice;
use TasteLab\Decisions\Questions\Noul;
use TasteLab\Decisions\Questions\Question;
use TasteLab\Decisions\Questions\Score;
use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Responses\DecisionResponse;
use TasteLab\Decisions\Responses\DecisionUsage;
use TasteLab\Decisions\State\ImageAsset;
use TasteLab\Decisions\State\ImageInput;

/**
 * Single point of serialization and deserialization for the OpenRouter Decisions API wire format.
 *
 * Isolates request/response payload shapes (including early features such as image parts,
 * assets, and Box questions) so upstream API format changes are a one-file update.
 */
final class OpenRouterWireFormat
{
    /**
     * Build the JSON request body for POST /api/alpha/decisions.
     *
     * @return array<string, mixed>
     */
    public function encodePayload(DecisionRequest $request, string $model): array
    {
        $payload = [
            'model' => $model,
            'state' => $this->encodeState($request),
            'questions' => $this->encodeQuestions($request->questions),
        ];

        if ($request->assets !== []) {
            $payload['assets'] = $this->encodeAssets($request->assets);
        }

        if ($request->provider !== null) {
            $payload['provider'] = $request->provider;
        }

        if ($request->sessionId !== null) {
            $payload['session_id'] = $request->sessionId;
        }

        if ($request->user !== null) {
            $payload['user'] = $request->user;
        }

        if ($request->trace !== null) {
            $payload['trace'] = $request->trace;
        }

        return $payload;
    }

    /**
     * Build any wire-level headers required by the Decisions API.
     *
     * @param  array{http_referer?: string|null, x_title?: string|null}  $configuredHeaders
     * @return array<string, string>
     */
    public function encodeHeaders(DecisionRequest $request, array $configuredHeaders = []): array
    {
        $headers = [];

        if (! empty($configuredHeaders['http_referer'])) {
            $headers['HTTP-Referer'] = (string) $configuredHeaders['http_referer'];
        }

        if (! empty($configuredHeaders['x_title'])) {
            $headers['X-Title'] = (string) $configuredHeaders['x_title'];
        }

        return $headers;
    }

    /**
     * Build the deterministic input array used to compute the cache key hash(model, questions, state).
     *
     * @return array<string, mixed>
     */
    public function cacheHashInput(DecisionRequest $request): array
    {
        return $this->canonicalize([
            'models' => $request->eligibleModels(),
            'questions' => $this->encodeQuestions($request->questions),
            'state' => $this->encodeState($request),
            'assets' => $request->assets !== [] ? $this->encodeAssets($request->assets) : null,
        ]);
    }

    /**
     * Decode a raw JSON array from POST /api/alpha/decisions into a typed DecisionResponse.
     *
     * @param  array<mixed>  $payload
     */
    public function decodeResponse(
        array $payload,
        DecisionRequest $request,
        float $latencyMs = 0.0,
        bool $fromCache = false,
    ): DecisionResponse {
        if (! isset($payload['answers']) || ! is_array($payload['answers'])) {
            throw new DecisionResponseException('Decisions API response is missing the [answers] object.');
        }

        $answers = [];

        foreach ($request->questions as $name => $question) {
            if (! array_key_exists($name, $payload['answers']) || ! is_array($payload['answers'][$name])) {
                throw new DecisionResponseException("Decisions API response is missing answer for [{$name}].");
            }

            $answers[$name] = $this->decodeAnswer($name, $payload['answers'][$name], $question);
        }

        $usageData = is_array($payload['usage'] ?? null) ? $payload['usage'] : [];
        $cachedTokens = null;

        if (isset($usageData['input_tokens_details']) && is_array($usageData['input_tokens_details'])) {
            $cachedTokens = isset($usageData['input_tokens_details']['cached_tokens'])
                ? (int) $usageData['input_tokens_details']['cached_tokens']
                : null;
        }

        $usage = new DecisionUsage(
            inputTokens: (int) ($usageData['input_tokens'] ?? 0),
            outputTokens: (int) ($usageData['output_tokens'] ?? 0),
            cost: isset($usageData['cost']) ? (float) $usageData['cost'] : null,
            cachedTokens: $cachedTokens,
            isByok: isset($usageData['is_byok']) ? (bool) $usageData['is_byok'] : null,
            costDetails: is_array($usageData['cost_details'] ?? null) ? $usageData['cost_details'] : null,
        );

        $annotations = is_array($payload['annotations'] ?? null)
            ? array_values(array_filter($payload['annotations'], 'is_array'))
            : [];

        return new DecisionResponse(
            id: isset($payload['id']) && is_string($payload['id']) ? $payload['id'] : null,
            model: isset($payload['model']) && is_string($payload['model']) ? $payload['model'] : ($request->models[0] ?? ''),
            provider: isset($payload['provider']) && is_string($payload['provider']) ? $payload['provider'] : null,
            answers: $answers,
            usage: $usage,
            annotations: $annotations,
            fromCache: $fromCache,
            latencyMs: $latencyMs,
        );
    }

    /**
     * @return string|array<mixed>
     */
    private function encodeState(DecisionRequest $request): string|array
    {
        $encodedState = $this->encodeValue($request->state);

        if ($request->images === []) {
            if ($encodedState === null) {
                return [];
            }

            return is_string($encodedState) || is_array($encodedState)
                ? $encodedState
                : [$encodedState];
        }

        $parts = [];

        if (is_array($encodedState) && array_is_list($encodedState)) {
            $parts = $encodedState;
        } elseif ($encodedState !== null && $encodedState !== '') {
            $parts[] = $encodedState;
        }

        foreach ($request->images as $entry) {
            if ($entry['label'] !== null && trim($entry['label']) !== '') {
                $parts[] = $entry['label'];
            }

            $parts[] = $this->encodeImagePart($entry['image']);
        }

        return $parts;
    }

    /**
     * @param  array<string, Question>  $questions
     * @return array<string, array<string, mixed>>
     */
    private function encodeQuestions(array $questions): array
    {
        $encoded = [];

        foreach ($questions as $name => $question) {
            $encoded[$name] = match (true) {
                $question instanceof Choice => $this->encodeChoice($question),
                $question instanceof Noul => $this->encodeNoul($question),
                $question instanceof Score => $this->encodeScore($question),
                $question instanceof Box => $this->encodeBox($question),
                default => $this->encodeValue($question->toArray()),
            };
        }

        return $encoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeChoice(Choice $question): array
    {
        $criteria = [];

        foreach ($question->criteriaMap() as $option => $description) {
            $criteria[$option] = $description === null ? null : $this->encodeValue($description);
        }

        return [
            'type' => 'choice',
            'instructions' => $this->encodeValue($question->instructions()),
            'criteria' => $criteria === [] ? new stdClass : $criteria,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeNoul(Noul $question): array
    {
        $encoded = [
            'type' => 'noul',
            'instructions' => $this->encodeValue($question->instructions()),
        ];

        $criteria = [];

        if ($question->trueCriteria() !== null) {
            $criteria['true'] = $this->encodeValue($question->trueCriteria());
        }

        if ($question->falseCriteria() !== null) {
            $criteria['false'] = $this->encodeValue($question->falseCriteria());
        }

        if ($criteria !== []) {
            $encoded['criteria'] = $criteria;
        }

        return $encoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeScore(Score $question): array
    {
        return [
            'type' => 'score',
            'instructions' => $this->encodeValue($question->instructions()),
            'criteria' => array_map(
                fn (string|array $level): mixed => $this->encodeValue($level),
                $question->levelList(),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeBox(Box $question): array
    {
        return [
            'type' => 'box',
            'instructions' => $this->encodeValue($question->instructions()),
        ];
    }

    /**
     * @param  array<string, ImageAsset>  $assets
     * @return array<string, array{type: string, format: string, data_base64: string}>
     */
    private function encodeAssets(array $assets): array
    {
        $encoded = [];

        foreach ($assets as $key => $asset) {
            $encoded[$key] = [
                'type' => 'image',
                'format' => $asset->format,
                'data_base64' => $asset->dataBase64,
            ];
        }

        return $encoded;
    }

    private function encodeValue(mixed $value): mixed
    {
        if ($value instanceof ImageInput) {
            return $this->encodeImagePart($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $result = [];

        foreach ($value as $k => $v) {
            $result[$k] = $this->encodeValue($v);
        }

        return $result;
    }

    /**
     * @return array{type: string, image_url: array{url: string, detail?: string}}
     */
    private function encodeImagePart(ImageInput $image): array
    {
        $imageUrl = ['url' => $image->url];

        if ($image->detail !== null) {
            $imageUrl['detail'] = $image->detail;
        }

        return [
            'type' => 'image_url',
            'image_url' => $imageUrl,
        ];
    }

    /**
     * @param  array<mixed>  $data
     */
    private function decodeAnswer(string $name, array $data, Question $question): DecisionAnswer
    {
        $type = $data['type'] ?? null;

        if (! is_string($type)) {
            throw new DecisionResponseException("Answer for [{$name}] is missing a valid [type] field.");
        }

        if ($type === 'refusal') {
            return new RefusalAnswer;
        }

        if ($type !== $question->type()) {
            throw new DecisionResponseException(
                "Answer type mismatch for [{$name}]: expected [{$question->type()}], got [{$type}]."
            );
        }

        return match ($type) {
            'choice' => $this->decodeChoiceAnswer($name, $data),
            'noul' => $this->decodeNoulAnswer($name, $data),
            'score' => $this->decodeScoreAnswer($name, $data),
            'box' => $this->decodeBoxAnswer($name, $data),
            default => throw new DecisionResponseException("Unsupported answer type [{$type}] for [{$name}]."),
        };
    }

    /**
     * @param  array<mixed>  $data
     */
    private function decodeChoiceAnswer(string $name, array $data): ChoiceAnswer
    {
        if (! isset($data['choice']) || ! is_string($data['choice'])) {
            throw new DecisionResponseException("Choice answer for [{$name}] is missing [choice].");
        }

        $probabilities = [];

        if (isset($data['probabilities']) && is_array($data['probabilities'])) {
            foreach ($data['probabilities'] as $option => $probability) {
                $probabilities[(string) $option] = (float) $probability;
            }
        }

        return new ChoiceAnswer(
            choice: $data['choice'],
            probabilities: $probabilities,
            confidence: (float) ($data['confidence'] ?? 0.0),
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function decodeNoulAnswer(string $name, array $data): NoulAnswer
    {
        if (! isset($data['noul']) || ! is_numeric($data['noul'])) {
            throw new DecisionResponseException("Noul answer for [{$name}] is missing numeric [noul].");
        }

        return new NoulAnswer(
            probability: (float) $data['noul'],
            rawConfidence: isset($data['confidence']) && is_numeric($data['confidence'])
                ? (float) $data['confidence']
                : null,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function decodeScoreAnswer(string $name, array $data): ScoreAnswer
    {
        if (! isset($data['score']) || ! is_numeric($data['score'])) {
            throw new DecisionResponseException("Score answer for [{$name}] is missing numeric [score].");
        }

        $probabilities = [];

        if (isset($data['probabilities']) && is_array($data['probabilities'])) {
            foreach ($data['probabilities'] as $level => $probability) {
                $probabilities[$level] = (float) $probability;
            }
        }

        $legend = is_array($data['legend'] ?? null) ? $data['legend'] : [];

        return new ScoreAnswer(
            position: (float) $data['score'],
            probabilities: $probabilities,
            confidence: (float) ($data['confidence'] ?? 0.0),
            legend: $legend,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function decodeBoxAnswer(string $name, array $data): BoxAnswer
    {
        if (! isset($data['box']) || ! is_array($data['box'])) {
            throw new DecisionResponseException("Box answer for [{$name}] is missing [box] coordinates.");
        }

        $box = $data['box'];

        foreach (['top', 'bottom', 'left', 'right'] as $edge) {
            if (! isset($box[$edge]) || ! is_numeric($box[$edge])) {
                throw new DecisionResponseException("Box answer for [{$name}] is missing numeric [{$edge}] edge.");
            }
        }

        return new BoxAnswer(
            edges: new BoxEdges(
                top: (float) $box['top'],
                bottom: (float) $box['bottom'],
                left: (float) $box['left'],
                right: (float) $box['right'],
            ),
            confidence: (float) ($data['confidence'] ?? 0.0),
        );
    }

    /**
     * Recursively sort associative array keys while preserving list ordering.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function canonicalize(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? $this->canonicalize($item) : ($item instanceof stdClass ? [] : $item),
                $data,
            );
        }

        ksort($data);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->canonicalize($value);
            } elseif ($value instanceof stdClass) {
                $data[$key] = [];
            }
        }

        return $data;
    }
}
