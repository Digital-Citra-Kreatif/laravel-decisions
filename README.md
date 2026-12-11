# Laravel Decisions

A typed Laravel 12 & 13 client for OpenRouter's Decisions API (`POST https://openrouter.ai/api/alpha/decisions`) supporting TypeSafe Jev (`typesafe/jev-1.14`, `~typesafe/jev-latest`), `openai/gpt-6-luna-decisions`, and other Decisions models.

## Features

- Fluent request builder with pre-flight validation (`state`, images as URLs/data URLs/files, and named questions)
- All four primitives: **Choice**, **Noul**, **Score**, and **Box** (Jev 1.14+), plus **Refusal** handling
- Typed response DTOs (`ChoiceAnswer`, `NoulAnswer`, `ScoreAnswer`, `BoxAnswer`) with `usage` and `cost`
- Configurable model fallback chain and retries (fails over on connection errors, timeouts, 429, 5xx, 402, and invalid payloads; never fails over on 400/422)
- Wire format isolated in a single class (`TasteLab\Decisions\Wire\OpenRouterWireFormat`)
- Optional SHA-256 response caching by `(model, questions, state, assets)` with configurable store and TTL (default forever)
- `DecisionAttempted` event and `Decisions::afterAttempt()` hook after every attempt for logging tokens, cost, and latency
- `Decisions::fake()` and assertions for tests

## Installation

Install via Composer (using a path or VCS repository during development):

```bash
composer require taste-lab/laravel-decisions
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag=decisions-config
```

Add your OpenRouter API key to `.env`:

```dotenv
OPENROUTER_API_KEY=sk-or-...
```

## Configuration

`config/decisions.php`:

```php
return [
    'api_key' => env('OPENROUTER_API_KEY'),
    'endpoint' => env('DECISIONS_ENDPOINT', 'https://openrouter.ai/api/alpha/decisions'),
    'model' => env('DECISIONS_MODEL', 'typesafe/jev-1.14'),
    'fallbacks' => [
        'openai/gpt-6-luna-decisions',
    ],
    'box_models' => [
        'typesafe/jev-1.14*',
        '~typesafe/jev-latest',
    ],
    'timeout' => (int) env('DECISIONS_TIMEOUT', 20),
    'connect_timeout' => (int) env('DECISIONS_CONNECT_TIMEOUT', 5),
    'retries' => (int) env('DECISIONS_RETRIES', 1),
    'retry_delay_ms' => (int) env('DECISIONS_RETRY_DELAY_MS', 250),
    'headers' => [
        'http_referer' => env('DECISIONS_HTTP_REFERER'),
        'x_title' => env('DECISIONS_X_TITLE'),
    ],
    'provider' => null,
    'cache' => [
        'enabled' => (bool) env('DECISIONS_CACHE_ENABLED', false),
        'store' => env('DECISIONS_CACHE_STORE'), // null = default cache store
        'ttl' => null,                           // null = cache forever, or integer seconds
        'prefix' => env('DECISIONS_CACHE_PREFIX', 'decisions:'),
    ],
];
```

## Usage

### Choice

```php
use TasteLab\Decisions\Facades\Decisions;

$response = Decisions::state([
    'ticket' => 'My checkout page shows a blank screen after clicking Pay.',
])
    ->choice('team', 'Which team should own this ticket?', [
        'payments' => 'Checkout, billing, or payment processing issues.',
        'frontend' => 'Rendering, layout, or browser compatibility issues.',
        'account' => 'Login, permissions, or profile issues.',
    ])
    ->send();

$team = $response->choice('team');
// $team->choice        => 'payments'
// $team->probabilities => ['payments' => 0.78, 'frontend' => 0.22, 'account' => 0.0]
// $team->confidence    => 0.67
// $team->topProbability() => 0.78
```

### Noul

```php
use TasteLab\Decisions\Facades\Decisions;

$response = Decisions::state('My checkout page shows a blank screen after clicking Pay.')
    ->noul(
        name: 'is_bug',
        instructions: 'Is the customer reporting a software defect?',
        true: 'The customer describes broken or unexpected product behavior.',
        false: 'The customer is asking a question or requesting a feature.',
    )
    ->send();

$isBug = $response->noul('is_bug');
// $isBug->probability => 0.96
// $isBug->isYes(0.7)  => true
// $isBug->isNo(0.3)   => false
```

### Score

```php
use TasteLab\Decisions\Facades\Decisions;

$response = Decisions::state('The export button crashes the settings page in Safari.')
    ->score('bug_severity', 'How severe is the reported issue?', [
        'Cosmetic; no impact to functionality',
        'Broken or degraded feature, but workaround exists',
        'Blocking issue; no workaround exists',
    ])
    ->send();

$severity = $response->score('bug_severity');
// $severity->position             => 1.48
// $severity->levelProbabilities() => ['0' => 0.0, '1' => 0.52, '2' => 0.48]
// $severity->confidence           => 0.28
// $severity->normalized()         => 0.74
```

### Box (Jev 1.14+ with Images)

Box requires `typesafe/jev-1.14` (or `~typesafe/jev-latest`) and at least one image in `state`. Pair it with a Noul question to verify the target is present in the image.

```php
use TasteLab\Decisions\Facades\Decisions;

$response = Decisions::state('Listing photo:')
    ->imageFromPath(storage_path('app/product.png'))
    ->noul('product_visible', 'Is there a product in the listing photo?')
    ->box('product', 'the product in the listing photo')
    ->send();

if ($response->noul('product_visible')->isYes()) {
    $box = $response->box('product');
    // $box->edges->top, $box->edges->bottom, $box->edges->left, $box->edges->right
    // $box->edges->toPixels(1440, 900)
    // $box->confidence
}
```

Images can also be passed as data URLs or HTTPS URLs:

```php
Decisions::state('Compare these two screenshots')
    ->image('data:image/png;base64,...')
    ->image('https://example.com/reference.png', label: 'Reference:')
    ->noul('is_near_copy', 'Does the first screenshot copy the layout of the second?')
    ->send();
```

### Usage, Cost, and Multiple Questions

Send all independent questions against the same `state` in one request:

```php
$response = Decisions::state($ticket)
    ->noul('is_bug', 'Is this a defect?')
    ->choice('team', 'Which team?', ['payments', 'frontend', 'account'])
    ->score('urgency', 'How urgent?', ['Later', 'This week', 'Blocking now'])
    ->send();

$inputTokens = $response->usage->inputTokens;
$outputTokens = $response->usage->outputTokens;
$costUsd = $response->cost();
```

### Failover and Retries

Override the model chain, timeout, or retries per request:

```php
$response = Decisions::state($state)
    ->models(['typesafe/jev-1.14', 'openai/gpt-6-luna-decisions'])
    ->timeout(15)
    ->retries(2, retryDelayMs: 250)
    ->noul('check', 'Does this match?')
    ->send();
```

### Caching

Enable caching globally via `DECISIONS_CACHE_ENABLED=true` or per request:

```php
// Cache forever using the configured store
$response = Decisions::state($state)
    ->cacheForever()
    ->noul('check', 'Does this match?')
    ->send();

// Cache for 1 hour on a specific store
$response = Decisions::state($state)
    ->cache(3600, store: 'redis')
    ->noul('check', 'Does this match?')
    ->send();

// Bypass cache for a single call
$response = Decisions::state($state)
    ->withoutCache()
    ->noul('check', 'Does this match?')
    ->send();
```

## Logging Calls (Events & Hooks)

Every HTTP attempt dispatches `TasteLab\Decisions\Events\DecisionAttempted` (and cache hits dispatch `DecisionCacheHit`). Register a listener in your application (for example, in `AppServiceProvider::boot()`):

```php
use Illuminate\Support\Facades\Event;
use TasteLab\Decisions\Events\DecisionAttempted;

Event::listen(DecisionAttempted::class, function (DecisionAttempted $event): void {
    AiCall::create([
        'model' => $event->model,
        'attempt' => $event->attempt,
        'success' => $event->success,
        'error_class' => $event->errorClass,
        'input_tokens' => $event->inputTokens,
        'output_tokens' => $event->outputTokens,
        'cost_usd' => $event->cost,
        'latency_ms' => $event->latencyMs,
        'metadata' => $event->request->metadata,
    ]);
});
```

Or use the inline hook helper:

```php
use TasteLab\Decisions\Events\DecisionAttempted;
use TasteLab\Decisions\Facades\Decisions;

Decisions::afterAttempt(function (DecisionAttempted $event): void {
    // Log attempt telemetry
});
```

You can attach arbitrary context for your listener using `->metadata([...])` on the request builder; it is never sent on the wire.

## Testing with `Decisions::fake()`

```php
use TasteLab\Decisions\Facades\Decisions;
use TasteLab\Decisions\Requests\DecisionRequest;

// Auto-generate valid answers matching your questions
Decisions::fake();

// Or return explicit responses in sequence
Decisions::fake([
    Decisions::response([
        'is_bug' => Decisions::noulAnswer(0.96),
        'team' => Decisions::choiceAnswer('payments', ['payments' => 0.85, 'frontend' => 0.15]),
        'urgency' => Decisions::scoreAnswer(1.9, ['0' => 0.0, '1' => 0.1, '2' => 0.9]),
    ]),
]);

// Run your application code...
$response = Decisions::state('Checkout error')
    ->noul('is_bug', 'Is this a bug?')
    ->choice('team', 'Which team?', ['payments', 'frontend'])
    ->score('urgency', 'Urgency?', ['Low', 'Medium', 'High'])
    ->send();

// Assertions
Decisions::assertSentCount(1);
Decisions::assertSentWithModel('typesafe/jev-1.14');
Decisions::assertSentWithQuestion('team', 'choice');
Decisions::assertSent(fn (DecisionRequest $request): bool => $request->state === 'Checkout error');
```

## Running Tests & Quality Checks

```bash
composer test
composer lint
composer analyse
```
