<?php

namespace TackleGrok\Commands;

use Illuminate\Console\Command;
use Laravel\Ai\AiManager;
use TackleGrok\Auth\GrokAuthException;
use TackleGrok\Auth\GrokTokenStore;
use TackleGrok\GrokProvider;
use Throwable;

class GrokStatusCommand extends Command
{
    protected $signature = 'grok:status';

    protected $description = 'Show how the grok provider will authenticate and which model it will use';

    public function handle(GrokTokenStore $tokens, AiManager $ai): int
    {
        try {
            $provider = $ai->textProvider('grok');
        } catch (Throwable $e) {
            $this->components->error('The grok provider could not be resolved: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $provider instanceof GrokProvider) {
            $this->components->error('The "grok" provider name resolves to ['.$provider::class.'] — check config/ai.php.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Mode', $provider->usesSubscription() ? 'subscription (plan-covered)' : 'api-key (metered)');
        $this->components->twoColumnDetail('Default model', $provider->defaultTextModel());

        if ($provider->usesSubscription()) {
            $this->components->twoColumnDetail('Auth file', $tokens->path());

            try {
                $tokens->accessToken();

                $expires = $tokens->expiresAt();
                $this->components->twoColumnDetail(
                    'Session token',
                    $expires === null
                        ? 'present (expiry unknown)'
                        : 'valid, expires '.gmdate('Y-m-d H:i \U\T\C', $expires),
                );

                $this->components->info('Agents will run on your grok.com plan. Usage records as $0 in Tackle\'s budget.');
                $this->line('  The Grok CLI refreshes this session in the background; if it lapses, run <fg=cyan>grok login</>.');
            } catch (GrokAuthException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }
        } else {
            try {
                $provider->providerCredentials();
                $this->components->twoColumnDetail('API key', 'configured');
                $this->components->info('Agents will run against the xAI API with metered billing.');
            } catch (GrokAuthException $e) {
                $this->components->error($e->getMessage());
                $this->components->bulletList([
                    'Run `grok login` (the Grok CLI) to use your grok.com plan, or',
                    'set XAI_API_KEY / GROK_API_KEY for api-key mode.',
                ]);

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
