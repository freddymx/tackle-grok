<?php

use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiManager;
use Laravel\Ai\Gateway\Xai\XaiGateway;
use Laravel\Ai\Providers\Provider;
use TackleGrok\Auth\GrokAuthException;
use TackleGrok\GrokProvider;

it('registers the grok driver with the ai manager', function () {
    config()->set('tackle-grok.auth', 'api-key');
    config()->set('tackle-grok.api_key', 'xai-test');

    $provider = app(AiManager::class)->textProvider('grok');

    expect($provider)->toBeInstanceOf(GrokProvider::class)
        ->and($provider->name())->toBe('grok')
        ->and($provider->driver())->toBe('grok');
});

it('targets the cli backend with the session token in subscription mode', function () {
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());

    $provider = app(AiManager::class)->textProvider('grok');

    expect($provider->usesSubscription())->toBeTrue()
        ->and($provider->providerCredentials())->toBe(['key' => 'grok-session-token-1234567890'])
        ->and($provider->additionalConfiguration()['url'])->toBe('https://cli-chat-proxy.grok.com/v1')
        ->and($provider->defaultTextModel())->toBe('grok-4.6')
        ->and($provider->cheapestTextModel())->toBe('grok-4.5');
});

it('uses the api key against the public api with stock models in api-key mode', function () {
    config()->set('tackle-grok.auth', 'api-key');
    config()->set('tackle-grok.api_key', 'xai-test');

    $provider = app(AiManager::class)->textProvider('grok');

    expect($provider->usesSubscription())->toBeFalse()
        ->and($provider->providerCredentials())->toBe(['key' => 'xai-test'])
        ->and($provider->additionalConfiguration()['url'])->toBe('https://api.x.ai/v1')
        ->and($provider->defaultTextModel())->not->toBe('grok-4.6');
});

it('fails loudly in api-key mode without a key', function () {
    config()->set('tackle-grok.auth', 'api-key');
    config()->set('tackle-grok.api_key', null);

    app(AiManager::class)->textProvider('grok')->providerCredentials();
})->throws(GrokAuthException::class, 'no key is configured');

it('auto mode picks subscription when a token exists and api-key when not', function () {
    config()->set('tackle-grok.auth', 'auto');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());

    expect(app(AiManager::class)->textProvider('grok')->usesSubscription())->toBeTrue();
});

it('auto mode falls back to api-key when no token exists', function () {
    config()->set('tackle-grok.auth', 'auto');
    config()->set('tackle-grok.auth_file', '/nonexistent/auth.json');
    config()->set('tackle-grok.api_key', 'xai-test');

    $provider = app(AiManager::class)->textProvider('grok');

    expect($provider->usesSubscription())->toBeFalse()
        ->and($provider->providerCredentials())->toBe(['key' => 'xai-test']);
});

it('sends the bearer session token to the cli backend through the stock gateway', function () {
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());

    Http::fake(['cli-chat-proxy.grok.com/*' => Http::response(['ok' => true])]);

    $provider = app(AiManager::class)->textProvider('grok');

    $gateway = new class(app('events')) extends XaiGateway
    {
        public function probe(Provider $provider): void
        {
            $this->client($provider)->post('responses', ['model' => 'probe']);
        }
    };

    $gateway->probe($provider);

    Http::assertSent(fn ($request) => $request->url() === 'https://cli-chat-proxy.grok.com/v1/responses'
        && ($request->header('Authorization')[0] ?? '') === 'Bearer grok-session-token-1234567890');
});
