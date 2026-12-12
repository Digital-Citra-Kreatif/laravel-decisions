<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Answers\RefusalAnswer;
use TasteLab\Decisions\Exceptions\DecisionFailoverException;
use TasteLab\Decisions\Exceptions\DecisionResponseException;
use TasteLab\Decisions\Facades\Decisions;
use TasteLab\Decisions\Wire\OpenRouterWireFormat;

function answerPayload(array $answers): array
{
    return [
        'id' => 'gen-test',
        'model' => 'typesafe/jev-1.14',
        'provider' => 'TypeSafe',
        'answers' => $answers,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cost' => 0.00001],
    ];
}

it('rejects undeclared choices and undeclared probability keys', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('x')
        ->choice('team', 'Which team?', ['payments', 'frontend'])
        ->toRequest();

    expect(fn () => $wire->decodeResponse(answerPayload([
        'team' => ['type' => 'choice', 'choice' => 'legal', 'probabilities' => ['legal' => 1.0], 'confidence' => 0.9],
    ]), $request))->toThrow(DecisionResponseException::class, 'undeclared choice');

    expect(fn () => $wire->decodeResponse(answerPayload([
        'team' => ['type' => 'choice', 'choice' => 'payments', 'probabilities' => ['payments' => 0.5, 'legal' => 0.5], 'confidence' => 0.9],
    ]), $request))->toThrow(DecisionResponseException::class, 'undeclared key');
});

it('rejects probability sums far from 1 but accepts rounding tolerance', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('x')
        ->choice('team', 'Which team?', ['payments', 'frontend', 'account'])
        ->toRequest();

    expect(fn () => $wire->decodeResponse(answerPayload([
        'team' => ['type' => 'choice', 'choice' => 'payments', 'probabilities' => ['payments' => 0.3, 'frontend' => 0.2, 'account' => 0.1], 'confidence' => 0.9],
    ]), $request))->toThrow(DecisionResponseException::class, 'probabilities sum');

    $rounded = $wire->decodeResponse(answerPayload([
        'team' => ['type' => 'choice', 'choice' => 'payments', 'probabilities' => ['payments' => 0.33, 'frontend' => 0.33, 'account' => 0.33], 'confidence' => 0.9],
    ]), $request);

    expect($rounded->choice('team')->choice)->toBe('payments');
});

it('rejects non-finite and out-of-range probabilities', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('x')->noul('is_bug', 'Bug?')->toRequest();

    foreach ([INF, NAN, 1.5, -0.5, 'not-a-number'] as $bad) {
        expect(fn () => $wire->decodeResponse(answerPayload([
            'is_bug' => ['type' => 'noul', 'noul' => $bad],
        ]), $request))->toThrow(DecisionResponseException::class);
    }

    $clamped = $wire->decodeResponse(answerPayload([
        'is_bug' => ['type' => 'noul', 'noul' => 1.0000001],
    ]), $request);

    expect($clamped->noul('is_bug')->probability)->toBe(1.0);
});

it('distinguishes refusal from invalid output', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('x')->noul('safe', 'Safe?')->toRequest();

    $refused = $wire->decodeResponse($this->fixture('refusal.json'), Decisions::state('x')
        ->noul('safe', 'Safe?')
        ->noul('restricted', 'Restricted?')
        ->toRequest());

    expect($refused->isRefused('restricted'))->toBeTrue()
        ->and($refused->answer('restricted'))->toBeInstanceOf(RefusalAnswer::class);

    expect(fn () => $wire->decodeResponse(answerPayload([
        'safe' => ['type' => 'noul', 'noul' => 42.0],
    ]), $request))->toThrow(DecisionResponseException::class);
});

it('exposes the declared scale value for score answers alongside the 0-based position', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('x')
        ->score('similarity', 'Similar?', [
            1 => 'Completely different',
            2 => 'Some shared traits',
            3 => 'Moderate resemblance',
            4 => 'Strong resemblance',
            5 => 'Near-identical',
        ])
        ->toRequest();

    $response = $wire->decodeResponse(answerPayload([
        'similarity' => [
            'type' => 'score',
            'score' => 3.0,
            'confidence' => 0.8,
            'probabilities' => ['0' => 0.0, '1' => 0.0, '2' => 0.1, '3' => 0.8, '4' => 0.1],
        ],
    ]), $request);

    $score = $response->score('similarity');

    expect($score->position)->toBe(3.0)
        ->and($score->nearestLevel())->toBe(3)
        ->and($score->scaleValue)->toBe(4.0)
        ->and($score->effectiveScaleValue())->toBe(4.0)
        ->and($score->toArray()['scale'])->toBe(4.0);

    $listRequest = Decisions::state('x')
        ->score('urgency', 'Urgent?', ['Low', 'Medium', 'High'])
        ->toRequest();

    $listScore = $wire->decodeResponse(answerPayload([
        'urgency' => ['type' => 'score', 'score' => 1.5, 'confidence' => 0.5, 'probabilities' => ['0' => 0.2, '1' => 0.3, '2' => 0.5]],
    ]), $listRequest)->score('urgency');

    expect($listScore->scaleValue)->toBe(1.5)
        ->and($listScore->effectiveScaleValue())->toBe(1.5);
});

it('rejects score positions outside the declared levels and inverted boxes', function (): void {
    $wire = new OpenRouterWireFormat;

    $scoreRequest = Decisions::state('x')->score('s', 'Score?', ['a', 'b', 'c'])->toRequest();

    expect(fn () => $wire->decodeResponse(answerPayload([
        's' => ['type' => 'score', 'score' => 7.0, 'confidence' => 0.5, 'probabilities' => ['0' => 1.0]],
    ]), $scoreRequest))->toThrow(DecisionResponseException::class, 'outside the declared level range');

    $boxRequest = Decisions::make()->image('https://example.com/p.png')->box('b', 'Where?')->toRequest();

    expect(fn () => $wire->decodeResponse(answerPayload([
        'b' => ['type' => 'box', 'box' => ['top' => 0.9, 'bottom' => 0.1, 'left' => 0.0, 'right' => 0.5], 'confidence' => 0.5],
    ]), $boxRequest))->toThrow(DecisionResponseException::class, 'inverted');
});

it('fails over on invalid output and never caches it', function (): void {
    $attemptModels = [];

    Http::fake(function (Request $request) use (&$attemptModels) {
        $attemptModels[] = $request['model'];

        if ($request['model'] === 'typesafe/jev-1.14') {
            return Http::response(answerPayload([
                'team' => ['type' => 'choice', 'choice' => 'undeclared-team', 'probabilities' => ['undeclared-team' => 1.0], 'confidence' => 0.9],
            ]), 200);
        }

        return Http::response(answerPayload([
            'team' => ['type' => 'choice', 'choice' => 'payments', 'probabilities' => ['payments' => 0.8, 'frontend' => 0.2], 'confidence' => 0.9],
        ]), 200);
    });

    $build = fn () => Decisions::state(['ticket' => 'Blank screen'])
        ->cacheForever()
        ->retries(0)
        ->choice('team', 'Which team?', ['payments', 'frontend']);

    $first = $build()->send();

    expect($first->choice('team')->choice)->toBe('payments')
        ->and($attemptModels)->toBe(['typesafe/jev-1.14', 'openai/gpt-6-luna-decisions']);

    // The valid fallback answer is cached; the invalid primary was not.
    $second = $build()->send();

    expect($second->fromCache)->toBeTrue()
        ->and($second->choice('team')->choice)->toBe('payments');
    Http::assertSentCount(2);
});

it('does not cache when every model returns invalid output, so a later valid call succeeds', function (): void {
    $valid = false;

    Http::fake(function () use (&$valid) {
        if (! $valid) {
            return Http::response(answerPayload([
                'team' => ['type' => 'choice', 'choice' => 'nope', 'probabilities' => ['nope' => 1.0], 'confidence' => 0.9],
            ]), 200);
        }

        return Http::response(answerPayload([
            'team' => ['type' => 'choice', 'choice' => 'payments', 'probabilities' => ['payments' => 1.0], 'confidence' => 0.9],
        ]), 200);
    });

    $build = fn () => Decisions::state(['ticket' => 'Blank screen'])
        ->cacheForever()
        ->retries(0)
        ->withoutFallbacks()
        ->choice('team', 'Which team?', ['payments', 'frontend']);

    expect(fn () => $build()->send())->toThrow(DecisionFailoverException::class);

    $valid = true;

    $response = $build()->send();

    expect($response->choice('team')->choice)->toBe('payments');
});

it('does not cache refusals', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('refusal.json'), 200),
    ]);

    $build = fn () => Decisions::state('Test')
        ->cacheForever()
        ->retries(0)
        ->withoutFallbacks()
        ->noul('safe', 'Is it safe?')
        ->noul('restricted', 'Restricted question');

    $first = $build()->send();
    $second = $build()->send();

    expect($first->isRefused('restricted'))->toBeTrue()
        ->and($second->fromCache)->toBeFalse();
    Http::assertSentCount(2);
});
