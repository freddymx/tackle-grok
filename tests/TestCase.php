<?php

namespace TackleGrok\Tests;

use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use TackleGrok\TackleGrokServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            TackleGrokServiceProvider::class,
        ];
    }

    /**
     * Build an unsigned JWT with the given claims, shaped like a real token.
     */
    protected function fakeJwt(array $claims): string
    {
        $encode = fn (array $data): string => rtrim(
            strtr(base64_encode(json_encode($data)), '+/', '-_'), '='
        );

        return $encode(['alg' => 'none', 'typ' => 'JWT']).'.'.$encode($claims).'.sig';
    }

    /**
     * Write a Grok-CLI-shaped auth file to a temp path and return the path.
     * The real file's schema is undocumented, so tests exercise several
     * plausible shapes; this default nests the token the way OAuth-ish CLIs
     * commonly do.
     */
    protected function fakeAuthFile(?array $contents = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'grok-auth-').'.json';

        file_put_contents($path, json_encode($contents ?? [
            'credentials' => [
                'access_token' => 'grok-session-token-1234567890',
                'expires_at' => time() + 3600,
            ],
        ]));

        return $path;
    }
}
