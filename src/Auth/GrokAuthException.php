<?php

namespace TackleGrok\Auth;

use RuntimeException;

class GrokAuthException extends RuntimeException
{
    public static function missingAuthFile(string $path): self
    {
        return new self(
            "No Grok CLI auth file found at [{$path}]. Run `grok login` (the Grok CLI), ".
            'or set GROK_AUTH=api-key with an XAI_API_KEY / GROK_API_KEY.'
        );
    }

    public static function malformedAuthFile(string $path): self
    {
        return new self(
            "The Grok CLI auth file at [{$path}] could not be parsed or no session token was found in it. ".
            'Run `grok login` to recreate it.'
        );
    }

    public static function expiredToken(): self
    {
        return new self(
            'The Grok CLI session token has expired and this provider does not mint new ones. '.
            'Run `grok login` (or open the Grok CLI, which refreshes its session automatically).'
        );
    }

    public static function missingApiKey(): self
    {
        return new self(
            'Grok provider is in api-key mode but no key is configured. '.
            'Set XAI_API_KEY or GROK_API_KEY in your .env.'
        );
    }
}
