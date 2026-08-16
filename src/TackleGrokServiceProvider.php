<?php

namespace TackleGrok;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Laravel\Ai\AiManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use TackleGrok\Auth\GrokTokenStore;
use TackleGrok\Commands\GrokStatusCommand;

class TackleGrokServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('tackle-grok')
            ->hasConfigFile()
            ->hasCommand(GrokStatusCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(GrokTokenStore::class, function (Application $app): GrokTokenStore {
            return new GrokTokenStore($app['config']->get('tackle-grok', []));
        });
    }

    public function packageBooted(): void
    {
        $this->app->afterResolving(AiManager::class, fn (AiManager $ai) => $this->extendAi($ai));

        // afterResolving will not fire for a manager resolved before boot.
        if ($this->app->resolved(AiManager::class)) {
            $this->extendAi($this->app->make(AiManager::class));
        }

        $this->registerTacklePricing();
        $this->guardTackleModelDefault();
    }

    /**
     * Register the "grok" driver with the laravel/ai manager.
     */
    protected function extendAi(AiManager $ai): void
    {
        $ai->extend('grok', function (Application $app, array $config): GrokProvider {
            return new GrokProvider(
                $app->make(GrokTokenStore::class),
                array_merge($config, ['grok' => $app['config']->get('tackle-grok', [])]),
                $app->make(Dispatcher::class),
            );
        });
    }

    /**
     * Teach Tackle's model catalog zero rates for the CLI-backend models
     * when the plan covers usage, so budget enforcement stays truthful.
     */
    protected function registerTacklePricing(): void
    {
        $config = $this->app['config'];

        if (! $config->has('tackle.pricing')) {
            return;
        }

        if ($config->get('tackle.provider') !== 'grok') {
            return;
        }

        $mode = $config->get('tackle-grok.auth', 'auto');

        $subscription = $mode === 'subscription'
            || ($mode === 'auto' && $this->app->make(GrokTokenStore::class)->hasSubscriptionToken());

        if (! $subscription) {
            return;
        }

        // Model names contain dots, so the pricing array must be written
        // wholesale — config()->set() would treat the dots as nesting.
        $models = $config->get('tackle.pricing.models', []);

        foreach ($config->get('tackle-grok.models.known', []) as $model) {
            if (! array_key_exists($model, $models)) {
                $models[$model] = ['input' => 0.0, 'output' => 0.0];
            }
        }

        $config->set('tackle.pricing.models', $models);
    }

    /**
     * When the provider is grok, a claude-* or gpt-* model can only be a
     * leftover default from another provider setup — swap it for the Grok
     * default rather than letting the backend reject every request.
     */
    protected function guardTackleModelDefault(): void
    {
        $config = $this->app['config'];

        if ($config->get('tackle.provider') !== 'grok') {
            return;
        }

        $model = (string) $config->get('tackle.model');

        if (str_starts_with($model, 'claude') || str_starts_with($model, 'gpt')) {
            $config->set('tackle.model', $config->get('tackle-grok.models.default', 'grok-4.6'));
        }
    }
}
