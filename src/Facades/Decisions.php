<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Facades;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\DecisionAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\DecisionsManager;
use TasteLab\Decisions\Questions\Question;
use TasteLab\Decisions\Requests\DecisionRequest;
use TasteLab\Decisions\Requests\DecisionRequestBuilder;
use TasteLab\Decisions\Responses\DecisionResponse;
use TasteLab\Decisions\State\ImageInput;
use TasteLab\Decisions\Testing\DecisionFake;
use TasteLab\Decisions\Testing\DecisionFakeFailure;
use TasteLab\Decisions\Testing\DecisionFakeSequence;
use Throwable;

/**
 * @method static DecisionRequestBuilder make()
 * @method static DecisionRequestBuilder state(string|array<mixed>|\JsonSerializable|\Illuminate\Contracts\Support\Arrayable<array-key, mixed> $state)
 * @method static DecisionRequestBuilder image(string|ImageInput $image, ?string $label = null, ?string $detail = null)
 * @method static DecisionRequestBuilder model(string $model)
 * @method static DecisionRequestBuilder models(list<string> $models)
 * @method static DecisionRequestBuilder question(string $name, Question $question)
 * @method static DecisionRequestBuilder questions(array<string, Question> $questions)
 * @method static DecisionRequestBuilder choice(string $name, string|array<mixed> $instructions, array<int|string, string|array<mixed>|null> $options, array<string, string|array<mixed>|null> $criteria = [])
 * @method static DecisionRequestBuilder noul(string $name, string|array<mixed> $instructions, string|array<mixed>|null $true = null, string|array<mixed>|null $false = null)
 * @method static DecisionRequestBuilder score(string $name, string|array<mixed> $instructions, array<int|string, string|array<mixed>> $levels)
 * @method static DecisionRequestBuilder box(string $name, string|array<mixed> $instructions)
 * @method static DecisionsManager afterAttempt(Closure $callback)
 * @method static DecisionsManager clearHooks()
 * @method static string cacheKey(DecisionRequest $request)
 * @method static DecisionResponse send(DecisionRequest $request)
 * @method static DecisionFake fake(Closure|array<mixed>|DecisionFakeSequence|null $responses = null)
 * @method static DecisionsManager clearFake()
 * @method static bool isFaked()
 * @method static DecisionFakeSequence sequence(array<int, DecisionResponse|array<mixed>|Throwable|Closure> $responses = [])
 * @method static DecisionResponse response(array<string, DecisionAnswer|array<mixed>> $answers = [], array{input_tokens?: int, output_tokens?: int, cost?: float|null, cached_tokens?: int|null} $usage = [], string $model = 'typesafe/jev-1.14', ?string $id = 'gen-dec-fake', ?string $provider = 'TypeSafe')
 * @method static DecisionFakeFailure failedResponse(int $status = 500, string $message = 'Simulated HTTP error')
 * @method static ChoiceAnswer choiceAnswer(string $choice, array<string, float> $probabilities = [], ?float $confidence = null)
 * @method static NoulAnswer noulAnswer(float $probability)
 * @method static ScoreAnswer scoreAnswer(float $position, array<int|string, float> $probabilities = [], ?float $confidence = null, array<int|string, mixed> $legend = [])
 * @method static BoxAnswer boxAnswer(float $top, float $bottom, float $left, float $right, float $confidence = 1.0)
 * @method static void assertSent(Closure $callback)
 * @method static void assertNotSent(Closure $callback)
 * @method static void assertNothingSent()
 * @method static void assertSentCount(int $count)
 * @method static void assertSentWithModel(string $model)
 * @method static void assertSentWithQuestion(string $name, ?string $type = null)
 * @method static Collection<int, array{request: DecisionRequest, response: ?DecisionResponse, error: ?Throwable}> recorded(?Closure $callback = null)
 *
 * @see DecisionsManager
 */
final class Decisions extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return DecisionsManager::class;
    }
}
