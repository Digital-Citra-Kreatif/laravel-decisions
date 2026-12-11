<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Exceptions\DecisionFailoverException;
use TasteLab\Decisions\Exceptions\DecisionHttpException;
use TasteLab\Decisions\Facades\Decisions;

it('retries transient errors on the same model before failing over', function (): void {
    $attemptModels = [];

    Http::fake(function (Request $request) use (&$attemptModels) {
        $attemptModels[] = $request['model'];

        if (count($attemptModels) === 1) {
            return Http::response(['error' => ['message' => 'Rate limited']], 429);
        }

        return Http::response($this->fixture('score_levels.json'), 200);
    });

    $response = Decisions::state('Export button crashes in Safari')
        ->retries(1, 0)
        ->score('bug_severity', 'Severity?', ['Cosmetic', 'Degraded', 'Blocking'])
        ->send();

    expect($attemptModels)->toBe(['typesafe/jev-1.14', 'typesafe/jev-1.14'])
        ->and($response->score('bug_severity')->position)->toBe(1.48);
});

it('fails over to fallback model on 429, 5xx, connection error, 402, and invalid schema', function (string $scenario): void {
    $attemptModels = [];

    Http::fake(function (Request $request) use (&$attemptModels, $scenario) {
        $model = $request['model'];
        $attemptModels[] = $model;

        if ($model === 'typesafe/jev-1.14') {
            return match ($scenario) {
                'connection_error' => throw new ConnectionException('Connection timed out'),
                '429' => Http::response(['error' => ['message' => 'Rate limit']], 429),
                '500' => Http::response(['error' => ['message' => 'Server error']], 500),
                '503' => Http::response(['error' => ['message' => 'Unavailable']], 503),
                '402' => Http::response(['error' => ['message' => 'Insufficient credits']], 402),
                'invalid_json' => Http::response('not-json', 200),
                'missing_answer' => Http::response(['model' => 'typesafe/jev-1.14', 'answers' => [], 'usage' => []], 200),
                default => Http::response([], 500),
            };
        }

        return Http::response($this->fixture('score_levels.json'), 200);
    });

    $response = Decisions::state('Export button crashes in Safari')
        ->retries(1, 0)
        ->score('bug_severity', 'Severity?', ['Cosmetic', 'Degraded', 'Blocking'])
        ->send();

    if ($scenario === '402') {
        expect($attemptModels)->toBe(['typesafe/jev-1.14', 'openai/gpt-6-luna-decisions']);
    } else {
        expect($attemptModels)->toBe(['typesafe/jev-1.14', 'typesafe/jev-1.14', 'openai/gpt-6-luna-decisions']);
    }

    expect($response->model)->toBe('openai/gpt-6-luna-decisions')
        ->and($response->score('bug_severity')->position)->toBe(1.48);
})->with([
    'connection_error',
    '429',
    '500',
    '503',
    '402',
    'invalid_json',
    'missing_answer',
]);

it('never retries and never fails over on client 400 or 422 errors', function (int $status): void {
    $attemptModels = [];

    Http::fake(function (Request $request) use (&$attemptModels, $status) {
        $attemptModels[] = $request['model'];

        return Http::response(['error' => ['code' => $status, 'message' => 'Bad client payload']], $status);
    });

    try {
        Decisions::state('Some ticket')
            ->retries(2, 0)
            ->noul('is_bug', 'Is this a bug?')
            ->send();
        $this->fail('Expected DecisionHttpException');
    } catch (DecisionHttpException $e) {
        expect($e->statusCode)->toBe($status)
            ->and($e->model)->toBe('typesafe/jev-1.14')
            ->and($attemptModels)->toBe(['typesafe/jev-1.14']);
    }
})->with([400, 422]);

it('throws DecisionFailoverException when all models in the chain fail', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response(['error' => ['message' => 'Bad gateway']], 502),
    ]);

    try {
        Decisions::state('Ticket text')
            ->retries(1, 0)
            ->noul('is_bug', 'Is this a bug?')
            ->send();
        $this->fail('Expected DecisionFailoverException');
    } catch (DecisionFailoverException $e) {
        expect($e->attempts)->toHaveCount(4)
            ->and($e->attempts[0]['model'])->toBe('typesafe/jev-1.14')
            ->and($e->attempts[1]['model'])->toBe('typesafe/jev-1.14')
            ->and($e->attempts[2]['model'])->toBe('openai/gpt-6-luna-decisions')
            ->and($e->attempts[3]['model'])->toBe('openai/gpt-6-luna-decisions');
    }
});
