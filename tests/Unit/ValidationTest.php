<?php

declare(strict_types=1);

use TasteLab\Decisions\Exceptions\DecisionException;
use TasteLab\Decisions\Exceptions\DecisionValidationException;
use TasteLab\Decisions\Facades\Decisions;
use TasteLab\Decisions\Questions\Choice;
use TasteLab\Decisions\Questions\Noul;
use TasteLab\Decisions\Questions\Score;
use TasteLab\Decisions\State\ImageAsset;
use TasteLab\Decisions\State\ImageInput;

it('rejects requests with empty state and no images', function (): void {
    Decisions::make()
        ->noul('is_bug', 'Is this a bug?')
        ->toRequest();
})->throws(DecisionValidationException::class, 'state must not be empty');

it('rejects requests with whitespace-only string state', function (): void {
    Decisions::state('   ')
        ->noul('is_bug', 'Is this a bug?')
        ->toRequest();
})->throws(DecisionValidationException::class, 'state must not be empty');

it('accepts image-only requests without text state', function (): void {
    $request = Decisions::make()
        ->image('https://example.com/screen.png')
        ->noul('is_finished', 'Is this a finished site?')
        ->toRequest();

    expect($request->hasImages())->toBeTrue();
});

it('rejects requests with no questions', function (): void {
    Decisions::state('Some context')
        ->toRequest();
})->throws(DecisionValidationException::class, 'at least one question');

it('validates choice questions have between 2 and 255 options and non-empty instructions', function (): void {
    expect(fn () => Choice::make('', ['a', 'b'])->validate())
        ->toThrow(DecisionValidationException::class, 'instructions must not be empty');

    expect(fn () => Choice::make('Pick one', ['only_one'])->validate())
        ->toThrow(DecisionValidationException::class, 'at least 2 options');

    $tooMany = array_map(fn (int $i): string => "opt_{$i}", range(1, 256));
    expect(fn () => Choice::make('Pick one', $tooMany)->validate())
        ->toThrow(DecisionValidationException::class, 'cannot exceed 255 options');

    expect(fn () => Choice::make('Pick one', ['a' => '', 'b' => 'valid'])->validate())
        ->toThrow(DecisionValidationException::class, 'criteria[a]');
});

it('validates noul questions', function (): void {
    expect(fn () => Noul::make('')->validate())
        ->toThrow(DecisionValidationException::class, 'instructions must not be empty');

    expect(fn () => Noul::make('Is it valid?', true: '   ')->validate())
        ->toThrow(DecisionValidationException::class, 'criteria.true');

    expect(fn () => Noul::make('Is it valid?', false: [])->validate())
        ->toThrow(DecisionValidationException::class, 'criteria.false');
});

it('validates score questions have between 2 and 10 levels', function (): void {
    expect(fn () => Score::make('Rate it', ['only_one'])->validate())
        ->toThrow(DecisionValidationException::class, 'at least 2 levels');

    $eleven = array_map(fn (int $i): string => "Level {$i}", range(1, 11));
    expect(fn () => Score::make('Rate it', $eleven)->validate())
        ->toThrow(DecisionValidationException::class, 'cannot exceed 10 levels');

    expect(fn () => Score::make('Rate it', ['Low', ''])->validate())
        ->toThrow(DecisionValidationException::class, 'levels[1]');
});

it('requires an image and a jev-1.14+ model for box questions', function (): void {
    expect(fn () => Decisions::state('No image here')
        ->box('logo', 'the brand logo')
        ->toRequest()
    )->toThrow(DecisionValidationException::class, 'require at least one image');

    expect(fn () => Decisions::state('Find the logo')
        ->image('https://example.com/site.png')
        ->model('openai/gpt-6-luna-decisions')
        ->withoutFallbacks()
        ->box('logo', 'the brand logo')
        ->toRequest()
    )->toThrow(DecisionValidationException::class, 'require a Jev 1.14+ model');

    expect(fn () => Decisions::state('Find the logo')
        ->image('https://example.com/site.png')
        ->model('typesafe/jev-1.13')
        ->withoutFallbacks()
        ->box('logo', 'the brand logo')
        ->toRequest()
    )->toThrow(DecisionValidationException::class, 'require a Jev 1.14+ model');
});

it('validates image inputs and assets', function (): void {
    expect(fn () => ImageInput::fromUrl('ftp://example.com/a.png'))
        ->toThrow(DecisionValidationException::class, 'http or https');

    expect(fn () => ImageInput::fromDataUrl('data:text/plain;base64,SGVsbG8='))
        ->toThrow(DecisionValidationException::class);

    expect(fn () => ImageInput::fromUrl('https://example.com/a.png', detail: 'ultra'))
        ->toThrow(DecisionValidationException::class, 'Invalid image detail');

    expect(fn () => ImageInput::fromPath('/nonexistent/file.png'))
        ->toThrow(DecisionValidationException::class, 'does not exist');

    expect(fn () => new ImageAsset('webp', base64_encode('abc')))
        ->toThrow(DecisionValidationException::class, 'png, jpg, jpeg');
});

it('rejects unused assets before sending', function (): void {
    Decisions::state('Some text without reference')
        ->asset('unused-asset-key', $this->fixturePath('sample.png'))
        ->noul('check', 'Is this okay?')
        ->toRequest();
})->throws(DecisionValidationException::class, 'must be referenced');

it('throws when openrouter api key is missing on real send', function (): void {
    config()->set('decisions.api_key', '');

    Decisions::state('Ticket text')
        ->noul('is_bug', 'Is this a bug?')
        ->send();
})->throws(DecisionException::class, 'API key is not configured');
