<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Events\DecisionAttempted;
use TasteLab\Decisions\Exceptions\DecisionHttpException;
use TasteLab\Decisions\Facades\Decisions;

it('dispatches DecisionAttempted events and invokes afterAttempt hooks on every attempt', function (): void {
    $eventAttempts = [];
    $hookAttempts = [];

    Event::listen(DecisionAttempted::class, function (DecisionAttempted $event) use (&$eventAttempts): void {
        $eventAttempts[] = $event;
    });

    Decisions::afterAttempt(function (DecisionAttempted $event) use (&$hookAttempts): void {
        $hookAttempts[] = $event;
    });

    $call = 0;

    Http::fake(function (Request $request) use (&$call) {
        $call++;

        if ($call === 1) {
            return Http::response(['error' => ['message' => 'Overloaded']], 503);
        }

        if ($call === 2) {
            return Http::response(['error' => ['message' => 'Rate limited']], 429);
        }

        return Http::response($this->fixture('triage_mixed.json'), 200);
    });

    $response = Decisions::state('Checkout blank screen')
        ->retries(1, 0)
        ->metadata(['task' => 'triage', 'ticket_id' => 99])
        ->noul('is_bug', 'Is this a bug?')
        ->choice('team', 'Which team?', ['payments', 'frontend', 'account'])
        ->score('urgency', 'Urgency?', ['Low', 'Med', 'High'])
        ->send();

    expect($response->noul('is_bug')->probability)->toBe(0.96)
        ->and($eventAttempts)->toHaveCount(3)
        ->and($hookAttempts)->toHaveCount(3);

    expect($eventAttempts[0]->model)->toBe('typesafe/jev-1.14')
        ->and($eventAttempts[0]->attempt)->toBe(1)
        ->and($eventAttempts[0]->success)->toBeFalse()
        ->and($eventAttempts[0]->statusCode)->toBe(503)
        ->and($eventAttempts[0]->errorClass)->toBe(DecisionHttpException::class)
        ->and($eventAttempts[0]->cost)->toBeNull()
        ->and($eventAttempts[0]->request->metadata)->toBe(['task' => 'triage', 'ticket_id' => 99]);

    expect($eventAttempts[1]->model)->toBe('typesafe/jev-1.14')
        ->and($eventAttempts[1]->attempt)->toBe(2)
        ->and($eventAttempts[1]->success)->toBeFalse()
        ->and($eventAttempts[1]->statusCode)->toBe(429);

    expect($eventAttempts[2]->model)->toBe('openai/gpt-6-luna-decisions')
        ->and($eventAttempts[2]->attempt)->toBe(3)
        ->and($eventAttempts[2]->success)->toBeTrue()
        ->and($eventAttempts[2]->statusCode)->toBe(200)
        ->and($eventAttempts[2]->errorClass)->toBeNull()
        ->and($eventAttempts[2]->inputTokens)->toBe(476)
        ->and($eventAttempts[2]->outputTokens)->toBe(70)
        ->and($eventAttempts[2]->cachedTokens)->toBe(120)
        ->and($eventAttempts[2]->cost)->toBe(0.000019992)
        ->and($eventAttempts[2]->responseId)->toBe('gen-dec-1790015143-AIaTutprXsJ5EwohRSjb')
        ->and($eventAttempts[2]->latencyMs)->toBeGreaterThanOrEqual(0.0);
});

it('dispatches DecisionAttempted on non-failover 400 error', function (): void {
    $captured = [];
    Decisions::afterAttempt(function (DecisionAttempted $event) use (&$captured): void {
        $captured[] = $event;
    });

    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response(['error' => ['message' => 'Invalid input']], 400),
    ]);

    try {
        Decisions::state('Some state')
            ->noul('check', 'Check?')
            ->send();
        $this->fail('Expected DecisionHttpException');
    } catch (DecisionHttpException) {
        expect($captured)->toHaveCount(1)
            ->and($captured[0]->success)->toBeFalse()
            ->and($captured[0]->statusCode)->toBe(400)
            ->and($captured[0]->errorClass)->toBe(DecisionHttpException::class);
    }
});
