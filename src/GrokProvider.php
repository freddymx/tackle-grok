<?php

namespace TackleGrok;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Providers\XaiProvider;
use TackleGrok\Auth\GrokAuthException;
use TackleGrok\Auth\GrokTokenStore;
use TackleGrok\Gateway\GrokGateway;

/**
 * A laravel/ai text provider that runs on the Grok CLI's sign-in.
 *
 * In "subscription" mode requests carry the CLI's session token as the
 * bearer and target the grok.com CLI backend — usage is covered by the
 * grok.com plan. In "api-key" mode it behaves like the stock xAI provider.
 *
 * The stock xAI gateway already speaks the Responses API with bearer auth
 * and a config-driven base URL, so no custom gateway is needed — this
 * provider only swaps what the bearer and URL are.
 */
class GrokProvider extends XaiProvider
{
    protected ?bool $subscriptionMode = null;

    public function __construct(
        protected GrokTokenStore $tokenStore,
        array $config,
        Dispatcher $events,
    ) {
        parent::__construct($config, $events);
    }

    /**
     * Whether requests run on the grok.com plan rather than the metered API.
     */
    public function usesSubscription(): bool
    {
        return $this->subscriptionMode ??= match ($this->grokConfig('auth', 'auto')) {
            'subscription' => true,
            'api-key' => false,
            default => $this->tokenStore->hasSubscriptionToken(),
        };
    }

    /**
     * The token store backing subscription mode.
     */
    public function tokenStore(): GrokTokenStore
    {
        return $this->tokenStore;
    }

    /**
     * {@inheritdoc}
     *
     * Subscription mode needs the CLI-identifying headers, so it uses the
     * Grok gateway; api-key mode keeps the stock xAI gateway.
     */
    public function textGateway(): StepTextGateway
    {
        if ($this->usesSubscription()) {
            return $this->textGateway ??= new GrokGateway($this->events);
        }

        return parent::textGateway();
    }

    /**
     * The identifying headers the Grok CLI backend requires (it rejects
     * requests without a client-version header with HTTP 426). These mirror
     * the Grok CLI and are config-driven so a change is an .env edit.
     *
     * @return array<string, string>
     */
    public function clientHeaders(): array
    {
        return array_filter([
            'x-grok-client-version' => (string) $this->grokConfig('client.version', '1.0.3'),
            'x-grok-client-identifier' => (string) $this->grokConfig('client.identifier', 'grok-shell'),
            'x-grok-client-mode' => (string) $this->grokConfig('client.mode', 'interactive'),
            'x-userid' => (string) $this->tokenStore->userId(),
            'User-Agent' => (string) $this->grokConfig('client.user_agent', 'grok-shell/1.0.3'),
        ], fn ($value) => $value !== '');
    }

    /**
     * {@inheritdoc}
     */
    public function providerCredentials(): array
    {
        if ($this->usesSubscription()) {
            return ['key' => $this->tokenStore->accessToken()];
        }

        $key = $this->config['key'] ?? $this->grokConfig('api_key');

        if (blank($key)) {
            throw GrokAuthException::missingApiKey();
        }

        return ['key' => $key];
    }

    /**
     * {@inheritdoc}
     *
     * The gateway reads `url` from here — subscription mode targets the CLI
     * backend.
     */
    public function additionalConfiguration(): array
    {
        $config = parent::additionalConfiguration();

        if ($this->usesSubscription()) {
            $config['url'] = $this->grokConfig('base_url', 'https://cli-chat-proxy.grok.com/v1');

            return $config;
        }

        $config['url'] ??= $this->grokConfig('api_base_url', 'https://api.x.ai/v1');

        return $config;
    }

    /**
     * {@inheritdoc}
     *
     * Subscription mode serves the CLI backend's model list; api-key mode
     * keeps the stock xAI defaults.
     */
    public function defaultTextModel(): string
    {
        return $this->usesSubscription()
            ? ($this->config['models']['text']['default'] ?? $this->grokConfig('models.default', 'grok-4.6'))
            : parent::defaultTextModel();
    }

    /**
     * {@inheritdoc}
     */
    public function cheapestTextModel(): string
    {
        return $this->usesSubscription()
            ? ($this->config['models']['text']['cheapest'] ?? $this->grokConfig('models.cheapest', 'grok-4.5'))
            : parent::cheapestTextModel();
    }

    /**
     * {@inheritdoc}
     */
    public function smartestTextModel(): string
    {
        return $this->usesSubscription()
            ? ($this->config['models']['text']['smartest'] ?? $this->grokConfig('models.smartest', 'grok-4.6'))
            : parent::smartestTextModel();
    }

    /**
     * Read a value from the package configuration merged into this provider.
     */
    protected function grokConfig(string $key, mixed $default = null): mixed
    {
        return data_get($this->config['grok'] ?? [], $key, $default);
    }
}
