<?php

use TackleGrok\Auth\GrokAuthException;
use TackleGrok\Auth\GrokTokenStore;

function grokStoreFor(string $path): GrokTokenStore
{
    return new GrokTokenStore(['auth_file' => $path]);
}

it('reports no token when the auth file is missing', function () {
    expect(grokStoreFor('/nonexistent/auth.json')->hasSubscriptionToken())->toBeFalse();
});

it('finds the token in a nested credentials block', function () {
    $store = grokStoreFor($this->fakeAuthFile());

    expect($store->hasSubscriptionToken())->toBeTrue()
        ->and($store->accessToken())->toBe('grok-session-token-1234567890')
        ->and($store->expiresAt())->toBeGreaterThan(time());
});

it('tolerates alternative key names and top-level tokens', function () {
    $flat = grokStoreFor($this->fakeAuthFile([
        'sessionToken' => 'top-level-token-abcdefghij',
    ]));

    expect($flat->accessToken())->toBe('top-level-token-abcdefghij');

    $camel = grokStoreFor($this->fakeAuthFile([
        'grok' => ['accessToken' => 'camel-token-abcdefghij', 'expiresAt' => (time() + 60) * 1000],
    ]));

    expect($camel->accessToken())->toBe('camel-token-abcdefghij')
        ->and($camel->expiresAt())->toBeBetween(time() + 50, time() + 70);
});

it('prefers access_token over generic token keys', function () {
    $store = grokStoreFor($this->fakeAuthFile([
        'token' => 'generic-token-abcdefghij',
        'access_token' => 'preferred-token-abcdefghij',
    ]));

    expect($store->accessToken())->toBe('preferred-token-abcdefghij');
});

it('reads expiry from a jwt exp claim when no expiry field exists', function () {
    $exp = time() + 1800;
    $store = grokStoreFor($this->fakeAuthFile([
        'access_token' => $this->fakeJwt(['exp' => $exp]),
    ]));

    expect($store->expiresAt())->toBe($exp);
});

it('refuses a known-expired token with grok login guidance', function () {
    grokStoreFor($this->fakeAuthFile([
        'access_token' => 'expired-token-abcdefghij',
        'expires_at' => time() - 10,
    ]))->accessToken();
})->throws(GrokAuthException::class, 'grok login');

it('reads the real Grok CLI 1.x auth shape', function () {
    // Mirrors the observed schema: an "<issuer>::<client_id>" block holding
    // the bearer under "key" with an ISO-8601 expires_at.
    $store = grokStoreFor($this->fakeAuthFile([
        'https://auth.x.ai::b1a00492-0000-0000-0000-000000000000' => [
            'key' => str_repeat('k', 818),
            'auth_mode' => 'oidc',
            'email' => 'someone@example.com',
            'refresh_token' => str_repeat('r', 86),
            'expires_at' => gmdate('Y-m-d\TH:i:s.u\Z', time() + 86400),
            'oidc_issuer' => 'https://auth.x.ai',
        ],
    ]));

    expect($store->accessToken())->toBe(str_repeat('k', 818))
        ->and($store->expiresAt())->toBeBetween(time() + 86000, time() + 87000);
});

it('refuses the real shape when expires_at is in the past', function () {
    grokStoreFor($this->fakeAuthFile([
        'https://auth.x.ai::b1a00492-0000-0000-0000-000000000000' => [
            'key' => str_repeat('k', 818),
            'refresh_token' => str_repeat('r', 86),
            'expires_at' => gmdate('Y-m-d\TH:i:s.u\Z', time() - 3600),
        ],
    ]))->accessToken();
})->throws(GrokAuthException::class, 'grok login');

it('throws a clear error for a malformed auth file', function () {
    $path = tempnam(sys_get_temp_dir(), 'grok-auth-').'.json';
    file_put_contents($path, 'not json');

    grokStoreFor($path)->accessToken();
})->throws(GrokAuthException::class, 'could not be parsed');

it('rejects short strings that cannot be tokens', function () {
    grokStoreFor($this->fakeAuthFile(['access_token' => 'short']))->accessToken();
})->throws(GrokAuthException::class, 'no session token was found');
