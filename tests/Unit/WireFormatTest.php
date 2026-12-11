<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use TasteLab\Decisions\Answers\BoxAnswer;
use TasteLab\Decisions\Answers\ChoiceAnswer;
use TasteLab\Decisions\Answers\NoulAnswer;
use TasteLab\Decisions\Answers\RefusalAnswer;
use TasteLab\Decisions\Answers\ScoreAnswer;
use TasteLab\Decisions\Exceptions\DecisionResponseException;
use TasteLab\Decisions\Facades\Decisions;
use TasteLab\Decisions\Questions\Choice;
use TasteLab\Decisions\Questions\Score;
use TasteLab\Decisions\State\ImageInput;
use TasteLab\Decisions\Wire\OpenRouterWireFormat;

it('encodes all four primitives and state formats into OpenRouter wire payload', function (): void {
    $wire = new OpenRouterWireFormat;

    $request = Decisions::make()
        ->state(['ticket' => 'Checkout fails', 'tier' => 'enterprise'])
        ->image('data:image/png;base64,iVBORw0KGgo=', label: 'Screenshot:', detail: 'high')
        ->noul('is_bug', 'Is this a defect?', true: 'Broken behavior', false: 'Feature request')
        ->choice('team', 'Which team?', ['payments' => 'Billing', 'frontend' => null])
        ->score('urgency', 'How urgent?', ['Low', 'Medium', 'High'])
        ->box('button', 'the Pay button in the screenshot')
        ->sessionId('session-42')
        ->user('user-7')
        ->trace(['trace_name' => 'triage'])
        ->provider(['allow_fallbacks' => true])
        ->toRequest();

    $payload = $wire->encodePayload($request, 'typesafe/jev-1.14');

    expect($payload['model'])->toBe('typesafe/jev-1.14')
        ->and($payload['state'])->toBe([
            ['ticket' => 'Checkout fails', 'tier' => 'enterprise'],
            'Screenshot:',
            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,iVBORw0KGgo=', 'detail' => 'high']],
        ])
        ->and($payload['questions']['is_bug'])->toBe([
            'type' => 'noul',
            'instructions' => 'Is this a defect?',
            'criteria' => [
                'true' => 'Broken behavior',
                'false' => 'Feature request',
            ],
        ])
        ->and($payload['questions']['team'])->toBe([
            'type' => 'choice',
            'instructions' => 'Which team?',
            'criteria' => [
                'payments' => 'Billing',
                'frontend' => null,
            ],
        ])
        ->and($payload['questions']['urgency'])->toBe([
            'type' => 'score',
            'instructions' => 'How urgent?',
            'criteria' => ['Low', 'Medium', 'High'],
        ])
        ->and($payload['questions']['button'])->toBe([
            'type' => 'box',
            'instructions' => 'the Pay button in the screenshot',
        ])
        ->and($payload['session_id'])->toBe('session-42')
        ->and($payload['user'])->toBe('user-7')
        ->and($payload['trace'])->toBe(['trace_name' => 'triage'])
        ->and($payload['provider'])->toBe(['allow_fallbacks' => true]);
});

it('encodes nested image inputs and assets references', function (): void {
    $wire = new OpenRouterWireFormat;

    $request = Decisions::make()
        ->state(['photo' => 'asset-1', 'inline' => ImageInput::fromUrl('https://example.com/a.png')])
        ->asset('asset-1', $this->fixturePath('sample.png'))
        ->noul('same', 'Does `photo` match `inline`?')
        ->toRequest();

    $payload = $wire->encodePayload($request, 'typesafe/jev-1.14');

    expect($payload['state']['inline'])->toBe([
        'type' => 'image_url',
        'image_url' => ['url' => 'https://example.com/a.png'],
    ])
        ->and($payload['assets']['asset-1']['type'])->toBe('image')
        ->and($payload['assets']['asset-1']['format'])->toBe('png')
        ->and($payload['assets']['asset-1']['data_base64'])->not->toBeEmpty();
});

it('decodes choice, noul, score, box, refusal answers and usage', function (): void {
    $wire = new OpenRouterWireFormat;

    $triageRequest = Decisions::state('Blank screen on Pay')
        ->noul('is_bug', 'Is this a bug?')
        ->choice('team', 'Which team?', ['payments', 'frontend', 'account'])
        ->score('urgency', 'How urgent?', ['Later', 'This week', 'Now'])
        ->toRequest();

    $triageResponse = $wire->decodeResponse($this->fixture('triage_mixed.json'), $triageRequest, 42.5);

    expect($triageResponse->id)->toBe('gen-dec-1790015143-AIaTutprXsJ5EwohRSjb')
        ->and($triageResponse->model)->toBe('typesafe/jev-1.14-20260917')
        ->and($triageResponse->provider)->toBe('TypeSafe')
        ->and($triageResponse->latencyMs)->toBe(42.5)
        ->and($triageResponse->usage->inputTokens)->toBe(476)
        ->and($triageResponse->usage->outputTokens)->toBe(70)
        ->and($triageResponse->usage->cachedTokens)->toBe(120)
        ->and($triageResponse->cost())->toBe(0.000019992);

    $isBug = $triageResponse->noul('is_bug');
    expect($isBug)->toBeInstanceOf(NoulAnswer::class)
        ->and($isBug->probability)->toBe(0.96)
        ->and($isBug->isYes())->toBeTrue()
        ->and($isBug->isNo())->toBeFalse()
        ->and($isBug->confidence())->toEqualWithDelta(0.92, 0.0001);

    $team = $triageResponse->choice('team');
    expect($team)->toBeInstanceOf(ChoiceAnswer::class)
        ->and($team->choice)->toBe('payments')
        ->and($team->confidence)->toBe(0.67)
        ->and($team->probabilityFor('payments'))->toBe(0.78)
        ->and($team->topProbability())->toBe(0.78);

    $urgency = $triageResponse->score('urgency');
    expect($urgency)->toBeInstanceOf(ScoreAnswer::class)
        ->and($urgency->position)->toBe(1.99)
        ->and($urgency->confidence)->toBe(0.99)
        ->and($urgency->levelProbabilities())->toBe(['0' => 0.0, '1' => 0.0, '2' => 1.0])
        ->and($urgency->normalized())->toBe(0.995)
        ->and($urgency->nearestLevel())->toBe(2);

    $boxRequest = Decisions::make()
        ->image('https://example.com/product.png')
        ->noul('product_visible', 'Is there a product?')
        ->box('product', 'the product in the listing photo')
        ->toRequest();

    $boxResponse = $wire->decodeResponse($this->fixture('box_product.json'), $boxRequest);
    $box = $boxResponse->box('product');

    expect($box)->toBeInstanceOf(BoxAnswer::class)
        ->and($box->confidence)->toBe(0.93)
        ->and($box->edges->top)->toBe(0.49)
        ->and($box->edges['bottom'])->toBe(0.89)
        ->and($box->edges->left)->toBe(0.58)
        ->and($box->edges->right)->toBe(0.96)
        ->and($box->edges->toPixels(1000, 1000))->toBe([
            'left' => 580,
            'top' => 490,
            'right' => 960,
            'bottom' => 890,
        ]);

    $refusalRequest = Decisions::state('Test')
        ->noul('safe', 'Is it safe?')
        ->noul('restricted', 'Restricted question')
        ->toRequest();

    $refusalResponse = $wire->decodeResponse($this->fixture('refusal.json'), $refusalRequest);
    expect($refusalResponse->isRefused('restricted'))->toBeTrue()
        ->and($refusalResponse->answer('restricted'))->toBeInstanceOf(RefusalAnswer::class)
        ->and(fn () => $refusalResponse->noul('restricted'))
        ->toThrow(DecisionResponseException::class, 'Expected noul answer');
});

it('produces identical canonical cache hash keys regardless of associative key order', function (): void {
    $wire = new OpenRouterWireFormat;

    $reqA = Decisions::state(['b' => 2, 'a' => 1])
        ->questions([
            'q2' => Score::make('Rate', ['Low', 'High']),
            'q1' => Choice::make('Pick', ['x' => 'X', 'y' => 'Y']),
        ])
        ->toRequest();

    $reqB = Decisions::state(['a' => 1, 'b' => 2])
        ->questions([
            'q1' => Choice::make('Pick', ['y' => 'Y', 'x' => 'X']),
            'q2' => Score::make('Rate', ['Low', 'High']),
        ])
        ->toRequest();

    expect($wire->cacheHashInput($reqA))->toBe($wire->cacheHashInput($reqB));

    $reqDifferentScoreOrder = Decisions::state(['a' => 1, 'b' => 2])
        ->questions([
            'q1' => Choice::make('Pick', ['y' => 'Y', 'x' => 'X']),
            'q2' => Score::make('Rate', ['High', 'Low']),
        ])
        ->toRequest();

    expect($wire->cacheHashInput($reqA))->not->toBe($wire->cacheHashInput($reqDifferentScoreOrder));
});

it('supports Arrayable state, base64 image helper, and BoxEdges geometry helpers', function (): void {
    $wire = new OpenRouterWireFormat;

    $arrayable = new class implements Arrayable
    {
        public function toArray(): array
        {
            return ['site' => 'https://example.com', 'title' => 'Example'];
        }
    };

    $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    $request = Decisions::state($arrayable)
        ->image(ImageInput::fromBase64($pngBase64, 'image/png'))
        ->box('logo', 'the brand logo')
        ->toRequest();

    $payload = $wire->encodePayload($request, 'typesafe/jev-1.14');
    expect($payload['state'][0])->toBe(['site' => 'https://example.com', 'title' => 'Example'])
        ->and($payload['state'][1]['image_url']['url'])->toBe("data:image/png;base64,{$pngBase64}");

    $boxResponse = $wire->decodeResponse($this->fixture('box_product.json'), $request->hasBoxQuestions()
        ? Decisions::make()->image('https://example.com/a.png')->noul('product_visible', 'Visible?')->box('product', 'Product')->toRequest()
        : $request);

    $edges = $boxResponse->box('product')->edges;
    expect($edges->width())->toEqualWithDelta(0.38, 0.0001)
        ->and($edges->height())->toEqualWithDelta(0.40, 0.0001);

    $padded = $edges->pad(0.05);
    expect($padded->top)->toEqualWithDelta(0.44, 0.0001)
        ->and($padded->bottom)->toEqualWithDelta(0.94, 0.0001)
        ->and($padded->left)->toEqualWithDelta(0.53, 0.0001)
        ->and($padded->right)->toEqualWithDelta(1.0, 0.0001);
});

it('throws DecisionResponseException on malformed answer payloads', function (): void {
    $wire = new OpenRouterWireFormat;
    $request = Decisions::state('Text')->noul('ok', 'Ok?')->toRequest();

    expect(fn () => $wire->decodeResponse(['model' => 'typesafe/jev-1.14'], $request))
        ->toThrow(DecisionResponseException::class, 'missing the [answers]');

    expect(fn () => $wire->decodeResponse(['answers' => ['ok' => ['type' => 'choice', 'choice' => 'a']]], $request))
        ->toThrow(DecisionResponseException::class, 'Answer type mismatch');

    $boxRequest = Decisions::make()->image('https://example.com/a.png')->box('b', 'box')->toRequest();
    expect(fn () => $wire->decodeResponse(['answers' => ['b' => ['type' => 'box', 'box' => ['top' => 0.1]]]], $boxRequest))
        ->toThrow(DecisionResponseException::class, 'missing numeric [bottom]');
});
