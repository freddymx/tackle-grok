<?php

use TackleGrok\TackleGrokServiceProvider;

function bootGrokTackleIntegration(): void
{
    $provider = new TackleGrokServiceProvider(app());
    $reflect = new ReflectionClass($provider);

    foreach (['registerTacklePricing', 'guardTackleModelDefault'] as $method) {
        $m = $reflect->getMethod($method);
        $m->setAccessible(true);
        $m->invoke($provider);
    }
}

it('registers zero-cost pricing when grok is the active provider on subscription', function () {
    config()->set('tackle', ['provider' => 'grok', 'pricing' => ['models' => []]]);
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());

    bootGrokTackleIntegration();

    expect(config('tackle.pricing.models'))->toBe([
        'grok-4.6' => ['input' => 0.0, 'output' => 0.0],
        'grok-4.5' => ['input' => 0.0, 'output' => 0.0],
    ]);
});

it('does not zero rates when another provider is active', function () {
    config()->set('tackle', ['provider' => 'xai', 'pricing' => ['models' => []]]);
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());

    bootGrokTackleIntegration();

    expect(config('tackle.pricing.models'))->toBe([]);
});

it('replaces leftover claude or gpt model defaults when the provider is grok', function () {
    config()->set('tackle', ['provider' => 'grok', 'model' => 'claude-sonnet-4-6']);
    bootGrokTackleIntegration();
    expect(config('tackle.model'))->toBe('grok-4.6');

    config()->set('tackle', ['provider' => 'grok', 'model' => 'gpt-5.6-terra']);
    bootGrokTackleIntegration();
    expect(config('tackle.model'))->toBe('grok-4.6');
});

it('leaves an explicit grok model choice alone', function () {
    config()->set('tackle', ['provider' => 'grok', 'model' => 'grok-4.5']);

    bootGrokTackleIntegration();

    expect(config('tackle.model'))->toBe('grok-4.5');
});
