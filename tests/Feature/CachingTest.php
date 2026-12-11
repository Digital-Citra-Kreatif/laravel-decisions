<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Events\DecisionAttempted;
use TasteLab\Decisions\Events\DecisionCacheHit;
use TasteLab\Decisions\Facades\Decisions;

it('caches responses by hash of model, questions, and state when enabled', function (): void {
    Event::fake([DecisionAttempted::class, DecisionCacheHit::class]);

    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('triage_mixed.json'), 200),
    ]);

    $build = fn () => Decisions::state([
        'customer_tier' => 'enterprise',
        'ticket' => 'Blank screen after clicking Pay.',
    ])
        ->cacheForever()
        ->noul('is_bug', 'Is the customer reporting a defect?')
        ->choice('team', 'Which team?', ['payments', 'frontend', 'account'])
        ->score('urgency', 'How urgent?', ['Low', 'Medium', 'High']);

    $first = $build()->send();
    $second = $build()->send();

    expect($first->fromCache)->toBeFalse()
        ->and($second->fromCache)->toBeTrue()
        ->and($second->noul('is_bug')->probability)->toBe(0.96)
        ->and($second->choice('team')->choice)->toBe('payments')
        ->and($second->cost())->toBe(0.000019992);

    Http::assertSentCount(1);
    Event::assertDispatchedTimes(DecisionAttempted::class, 1);
    Event::assertDispatchedTimes(DecisionCacheHit::class, 1);
});

it('uses different cache keys when model, questions, or state change', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('score_levels.json'), 200),
    ]);

    config()->set('decisions.cache.enabled', true);

    Decisions::state('State A')
        ->score('bug_severity', 'Severity?', ['Low', 'Med', 'High'])
        ->send();

    Decisions::state('State B')
        ->score('bug_severity', 'Severity?', ['Low', 'Med', 'High'])
        ->send();

    Decisions::state('State A')
        ->model('openai/gpt-6-luna-decisions')
        ->withoutFallbacks()
        ->score('bug_severity', 'Severity?', ['Low', 'Med', 'High'])
        ->send();

    Decisions::state('State A')
        ->score('bug_severity', 'Different question wording?', ['Low', 'Med', 'High'])
        ->send();

    Http::assertSentCount(4);
});

it('supports configurable cache store, TTL, and withoutCache override', function (): void {
    config()->set('decisions.cache.enabled', true);
    config()->set('decisions.cache.store', 'array');
    config()->set('decisions.cache.ttl', 3600);

    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('score_levels.json'), 200),
    ]);

    $builder = Decisions::state('Crash on export')
        ->score('bug_severity', 'Severity?', ['Low', 'Med', 'High']);

    $cacheKey = $builder->cacheKey();

    $first = $builder->send();
    expect($first->fromCache)->toBeFalse()
        ->and(Cache::store('array')->has($cacheKey))->toBeTrue();

    $second = $builder->send();
    expect($second->fromCache)->toBeTrue();

    $fresh = $builder->withoutCache()->send();
    expect($fresh->fromCache)->toBeFalse();

    Http::assertSentCount(2);
});
