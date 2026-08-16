<?php

use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiManager;
use Laravel\Ai\Providers\Provider;
use TackleGrok\Gateway\GrokGateway;

function probeGrokGateway(): GrokGateway
{
    return new class(app('events')) extends GrokGateway
    {
        public function probe(Provider $provider): void
        {
            $this->client($provider)->post('responses', ['model' => 'probe']);
        }
    };
}

it('sends the CLI client-version headers to the backend in subscription mode', function () {
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile([
        'access_token' => 'grok-session-token-1234567890',
        'expires_at' => time() + 3600,
        'user_id' => 'user-abc-123',
    ]));

    Http::fake(['cli-chat-proxy.grok.com/*' => Http::response(['ok' => true])]);

    probeGrokGateway()->probe(app(AiManager::class)->textProvider('grok'));

    Http::assertSent(fn ($request) => $request->url() === 'https://cli-chat-proxy.grok.com/v1/responses'
        && ($request->header('Authorization')[0] ?? '') === 'Bearer grok-session-token-1234567890'
        && ($request->header('x-grok-client-version')[0] ?? '') === '1.0.3'
        && ($request->header('x-grok-client-identifier')[0] ?? '') === 'grok-shell'
        && ($request->header('x-userid')[0] ?? '') === 'user-abc-123');
});

it('honours a configured client version override', function () {
    config()->set('tackle-grok.auth', 'subscription');
    config()->set('tackle-grok.auth_file', $this->fakeAuthFile());
    config()->set('tackle-grok.client.version', '1.2.0');

    Http::fake(['cli-chat-proxy.grok.com/*' => Http::response(['ok' => true])]);

    probeGrokGateway()->probe(app(AiManager::class)->textProvider('grok'));

    Http::assertSent(fn ($request) => ($request->header('x-grok-client-version')[0] ?? '') === '1.2.0');
});

it('sends no CLI headers in api-key mode', function () {
    config()->set('tackle-grok.auth', 'api-key');
    config()->set('tackle-grok.api_key', 'xai-test');

    Http::fake(['api.x.ai/*' => Http::response(['ok' => true])]);

    probeGrokGateway()->probe(app(AiManager::class)->textProvider('grok'));

    Http::assertSent(fn ($request) => $request->url() === 'https://api.x.ai/v1/responses'
        && ! $request->hasHeader('x-grok-client-version'));
});
