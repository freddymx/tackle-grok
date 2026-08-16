<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Mode
    |--------------------------------------------------------------------------
    |
    | How the grok provider authenticates with xAI.
    |
    |   auto          (default) use "subscription" when a usable Grok CLI
    |                 sign-in is found, otherwise fall back to "api-key"
    |   subscription  the session token from the Grok CLI's sign-in — requests
    |                 run through the grok.com CLI backend on your grok.com
    |                 plan, not metered API billing
    |   api-key       a regular xAI API key against the public API
    |
    */

    'auth' => env('GROK_AUTH', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Grok CLI Credentials
    |--------------------------------------------------------------------------
    |
    | Path to the auth file written by `grok login`. When null, the provider
    | looks in $GROK_HOME/auth.json, then ~/.grok/auth.json. The token is
    | read-only here: the Grok CLI refreshes its own session in the
    | background, and when the token lapses the fix is `grok login`.
    |
    */

    'auth_file' => env('GROK_AUTH_FILE'),

    /*
    |--------------------------------------------------------------------------
    | API Key Mode
    |--------------------------------------------------------------------------
    */

    'api_key' => env('GROK_API_KEY', env('XAI_API_KEY')),

    'api_base_url' => env('GROK_API_BASE_URL', 'https://api.x.ai/v1'),

    /*
    |--------------------------------------------------------------------------
    | Subscription Backend
    |--------------------------------------------------------------------------
    |
    | The CLI backend subscription requests target. This mirrors the Grok
    | CLI and may change as xAI evolves it — config, not code, so a change
    | is an .env edit rather than a package release.
    |
    */

    'base_url' => env('GROK_BASE_URL', 'https://cli-chat-proxy.grok.com/v1'),

    // The CLI backend rejects requests without a client-version header
    // (HTTP 426). These mirror the Grok CLI's identifying headers; bump
    // "version" when the backend requires a newer one.
    'client' => [
        'version' => env('GROK_CLIENT_VERSION', '1.0.3'),
        'identifier' => env('GROK_CLIENT_IDENTIFIER', 'grok-shell'),
        'mode' => env('GROK_CLIENT_MODE', 'interactive'),
        'user_agent' => env('GROK_CLIENT_USER_AGENT', 'grok-shell/1.0.3'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The models the CLI backend serves (from the Grok CLI's model list).
    | "known" feeds Tackle's model catalog (zero-cost in subscription mode —
    | your plan covers usage). In api-key mode the stock xAI model defaults
    | apply.
    |
    */

    'models' => [
        'default' => env('GROK_MODEL', 'grok-4.6'),
        'cheapest' => env('GROK_MODEL_CHEAPEST', 'grok-4.5'),
        'smartest' => env('GROK_MODEL_SMARTEST', 'grok-4.6'),

        'known' => [
            'grok-4.6',
            'grok-4.5',
        ],
    ],

];
