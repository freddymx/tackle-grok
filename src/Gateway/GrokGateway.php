<?php

namespace TackleGrok\Gateway;

use Illuminate\Http\Client\PendingRequest;
use Laravel\Ai\Gateway\Xai\XaiGateway;
use Laravel\Ai\Providers\Provider;
use TackleGrok\GrokProvider;

/**
 * xAI Responses gateway pointed at the Grok CLI backend.
 *
 * The CLI backend gates on a client-version header — a request without it is
 * rejected with HTTP 426 ("your Grok CLI version is outdated"). This gateway
 * attaches the same identifying headers the Grok CLI sends, in subscription
 * mode only; api-key requests to api.x.ai go through untouched.
 */
class GrokGateway extends XaiGateway
{
    /**
     * {@inheritdoc}
     */
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        $client = parent::client($provider, $timeout);

        if ($provider instanceof GrokProvider && $provider->usesSubscription()) {
            $client = $client->withHeaders($provider->clientHeaders());
        }

        return $client;
    }
}
