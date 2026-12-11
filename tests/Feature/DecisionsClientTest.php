<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TasteLab\Decisions\Exceptions\DecisionFailoverException;
use TasteLab\Decisions\Facades\Decisions;

it('executes a mixed choice, noul, and score request against OpenRouter endpoint', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('triage_mixed.json'), 200),
    ]);

    config()->set('decisions.headers', [
        'http_referer' => 'https://taste-lab.test',
        'x_title' => 'Taste Lab',
    ]);

    $response = Decisions::state([
        'customer_tier' => 'enterprise',
        'ticket' => 'My checkout page shows a blank screen after I click Pay.',
    ])
        ->noul('is_bug', 'Is the customer reporting a software defect?', true: 'Broken behavior', false: 'Question')
        ->choice('team', 'Which team should own this ticket?', [
            'payments' => 'Checkout or billing issues.',
            'frontend' => 'Layout or browser issues.',
            'account' => 'Login or profile issues.',
        ])
        ->score('urgency', 'How urgent is this ticket?', [
            'Can wait for the next release',
            'Should be fixed this week',
            'Blocking revenue right now',
        ])
        ->send();

    expect($response->noul('is_bug')->probability)->toBe(0.96)
        ->and($response->choice('team')->choice)->toBe('payments')
        ->and($response->score('urgency')->position)->toBe(1.99)
        ->and($response->cost())->toBe(0.000019992);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://openrouter.ai/api/alpha/decisions'
            && $request->hasHeader('Authorization', 'Bearer test-openrouter-key')
            && $request->hasHeader('HTTP-Referer', 'https://taste-lab.test')
            && $request->hasHeader('X-Title', 'Taste Lab')
            && $request['model'] === 'typesafe/jev-1.14';
    });
});

it('sends multimodal image state from local path and remote URL in documented format', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('multimodal_image.json'), 200),
    ]);

    $response = Decisions::state('Listing title: Red square sticker')
        ->imageFromPath($this->fixturePath('sample.png'))
        ->image('https://example.com/reference.jpg')
        ->noul('matches_title', 'The photo shows the item in the title.')
        ->choice('color', 'What color is the item?', ['red', 'green', 'blue'])
        ->send();

    expect($response->noul('matches_title')->isYes())->toBeTrue()
        ->and($response->choice('color')->choice)->toBe('red')
        ->and($response->choice('color')->confidence)->toBe(0.9536);

    Http::assertSent(function (Request $request): bool {
        $state = $request['state'];

        return is_array($state)
            && $state[0] === 'Listing title: Red square sticker'
            && $state[1]['type'] === 'image_url'
            && str_starts_with($state[1]['image_url']['url'], 'data:image/png;base64,')
            && $state[2] === [
                'type' => 'image_url',
                'image_url' => ['url' => 'https://example.com/reference.jpg'],
            ];
    });
});

it('executes box requests with jev-1.14 and skips non-box fallbacks on failure', function (): void {
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response($this->fixture('box_product.json'), 200),
    ]);

    $response = Decisions::make()
        ->imageFromPath($this->fixturePath('sample.png'), label: 'Product photo:')
        ->noul('product_visible', 'Is there a product in the listing photo?')
        ->box('product', 'the product in the listing photo')
        ->send();

    expect($response->box('product')->edges->toArray())->toBe([
        'top' => 0.49,
        'bottom' => 0.89,
        'left' => 0.58,
        'right' => 0.96,
    ])
        ->and($response->box('product')->confidence)->toBe(0.93);

    // Now verify non-Box fallback (openai/gpt-6-luna-decisions) is NOT attempted when primary fails
    Http::fake([
        'https://openrouter.ai/api/alpha/decisions' => Http::response(['error' => ['message' => 'Upstream down']], 503),
    ]);

    config()->set('decisions.retries', 0);

    try {
        Decisions::make()
            ->image('https://example.com/site.png')
            ->box('hero', 'the hero section')
            ->send();
        $this->fail('Expected DecisionFailoverException');
    } catch (DecisionFailoverException $e) {
        expect($e->attempts)->toHaveCount(1)
            ->and($e->attempts[0]['model'])->toBe('typesafe/jev-1.14');
    }
});

it('uses configured default timeout of 20 seconds', function (): void {
    expect(config('decisions.timeout'))->toBe(20)
        ->and(config('decisions.model'))->toBe('typesafe/jev-1.14')
        ->and(config('decisions.fallbacks'))->toBe(['openai/gpt-6-luna-decisions']);
});
