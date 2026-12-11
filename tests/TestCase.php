<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use TasteLab\Decisions\DecisionsServiceProvider;
use TasteLab\Decisions\Facades\Decisions;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            DecisionsServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Decisions' => Decisions::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('decisions.api_key', 'test-openrouter-key');
        $app['config']->set('decisions.retry_delay_ms', 0);
        $app['config']->set('decisions.cache.enabled', false);
        $app['config']->set('cache.default', 'array');
    }

    protected function tearDown(): void
    {
        Decisions::clearFake();
        Decisions::clearHooks();

        parent::tearDown();
    }

    protected function fixture(string $name): array
    {
        $path = __DIR__."/Fixtures/{$name}";
        $contents = file_get_contents($path);

        return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    }

    protected function fixturePath(string $name): string
    {
        return __DIR__."/Fixtures/{$name}";
    }
}
