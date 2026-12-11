<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Exceptions\DecisionHttpException;
use TasteLab\Decisions\Exceptions\DecisionValidationException;
use TasteLab\Decisions\Facades\Decisions;
use TasteLab\Decisions\Requests\DecisionRequest;

it('auto-generates valid typed answers when Decisions::fake() is called with no arguments', function (): void {
    Http::preventStrayRequests();
    Decisions::fake();

    $response = Decisions::state('Minimal editorial website')
        ->image('https://example.com/fold.png')
        ->choice('visual_style', 'Style?', ['minimal', 'editorial', 'brutalist'])
        ->noul('is_finished', 'Is this a finished site?')
        ->score('density', 'How dense?', ['Airy', 'Balanced', 'Dense'])
        ->box('hero', 'the hero section')
        ->send();

    expect($response->choice('visual_style')->choice)->toBe('minimal')
        ->and($response->noul('is_finished')->probability)->toBe(0.5)
        ->and($response->score('density')->position)->toBe(0.0)
        ->and($response->box('hero')->edges->top)->toBe(0.1);

    Decisions::assertSentCount(1);
    Decisions::assertSentWithModel('typesafe/jev-1.14');
    Decisions::assertSentWithQuestion('visual_style', 'choice');
    Decisions::assertSentWithQuestion('hero', 'box');
});

it('fakes a sequence of responses and assertions', function (): void {
    Decisions::fake([
        Decisions::response([
            'is_bug' => Decisions::noulAnswer(0.95),
            'team' => Decisions::choiceAnswer('payments', ['payments' => 0.9, 'frontend' => 0.1]),
        ], ['input_tokens' => 250, 'output_tokens' => 15, 'cost' => 0.0000105]),
        $this->fixture('triage_mixed.json'),
    ]);

    $first = Decisions::state('Double charge')
        ->cacheForever() // fake bypasses cache so queued responses advance cleanly
        ->noul('is_bug', 'Is this a bug?')
        ->choice('team', 'Team?', ['payments', 'frontend'])
        ->send();

    $second = Decisions::state('Blank checkout screen')
        ->cacheForever()
        ->noul('is_bug', 'Is this a bug?')
        ->choice('team', 'Team?', ['payments', 'frontend', 'account'])
        ->score('urgency', 'Urgency?', ['Low', 'Medium', 'High'])
        ->send();

    expect($first->noul('is_bug')->probability)->toBe(0.95)
        ->and($first->choice('team')->choice)->toBe('payments')
        ->and($second->score('urgency')->position)->toBe(1.99);

    Decisions::assertSentCount(2);
    Decisions::assertSent(fn (DecisionRequest $req): bool => $req->state === 'Double charge');
    Decisions::assertNotSent(fn (DecisionRequest $req): bool => $req->state === 'Nonexistent');
    expect(Decisions::recorded())->toHaveCount(2);
});

it('supports closure, model-keyed, and failure fakes', function (): void {
    Decisions::fake(fn (DecisionRequest $request) => match ($request->state) {
        'fail' => Decisions::failedResponse(422, 'Unprocessable state'),
        default => Decisions::response([
            'ok' => Decisions::noulAnswer(0.88),
        ]),
    });

    $ok = Decisions::state('good')->noul('ok', 'Ok?')->send();
    expect($ok->noul('ok')->isYes())->toBeTrue();

    expect(fn () => Decisions::state('fail')->noul('ok', 'Ok?')->send())
        ->toThrow(DecisionHttpException::class, 'Unprocessable state');

    Decisions::assertSentCount(2);
});

it('supports Decisions::sequence() with whenEmpty fallback', function (): void {
    Decisions::fake(
        Decisions::sequence()
            ->push(Decisions::response(['ok' => ['type' => 'noul', 'noul' => 0.9]]))
            ->whenEmpty(Decisions::response(['ok' => ['type' => 'noul', 'noul' => 0.1]]))
    );

    expect(Decisions::state('1')->noul('ok', 'Ok?')->send()->noul('ok')->probability)->toBe(0.9)
        ->and(Decisions::state('2')->noul('ok', 'Ok?')->send()->noul('ok')->probability)->toBe(0.1)
        ->and(Decisions::state('3')->noul('ok', 'Ok?')->send()->noul('ok')->probability)->toBe(0.1);
});

it('validates requests even when faked and asserts nothing sent', function (): void {
    Decisions::fake();

    expect(fn () => Decisions::make()->noul('ok', 'Ok?')->send())
        ->toThrow(DecisionValidationException::class);

    Decisions::assertNothingSent();
});

it('supports model-keyed fakes and facade fluent entrypoints', function (): void {
    Decisions::fake([
        'openai/gpt-6-luna-decisions' => Decisions::response(['ok' => Decisions::noulAnswer(0.77)], model: 'openai/gpt-6-luna-decisions'),
        '*' => Decisions::response(['ok' => Decisions::noulAnswer(0.33)]),
    ]);

    $first = Decisions::noul('ok', 'Is it ok?')
        ->state('First')
        ->model('openai/gpt-6-luna-decisions')
        ->ask();

    $second = Decisions::noul('ok', 'Is it ok?')
        ->state('Second')
        ->ask();

    expect($first->noul('ok')->probability)->toBe(0.77)
        ->and($second->noul('ok')->probability)->toBe(0.33);
});
