<?php

declare(strict_types=1);

namespace TasteLab\Decisions;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use TasteLab\Decisions\Wire\OpenRouterWireFormat;

final class DecisionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/decisions.php',
            'decisions',
        );

        $this->app->singleton(OpenRouterWireFormat::class);

        $this->app->singleton(DecisionsManager::class, function (Application $app): DecisionsManager {
            return new DecisionsManager(
                configRepository: $app->make(ConfigRepository::class),
                http: $app->make(HttpFactory::class),
                cache: $app->make(CacheFactory::class),
                events: $app->make(Dispatcher::class),
                wireFormat: $app->make(OpenRouterWireFormat::class),
            );
        });

        $this->app->alias(DecisionsManager::class, 'decisions');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/decisions.php' => $this->app->configPath('decisions.php'),
            ], 'decisions-config');
        }
    }
}
