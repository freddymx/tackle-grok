<?php

namespace TackleGrok\Auth;

use Throwable;

/**
 * Read-only access to the Grok CLI's session credential.
 *
 * Unlike the Codex integration, this store never mints or refreshes tokens:
 * the Grok CLI refreshes its own session in the background, and its auth
 * file format is not a documented contract. So the store locates the session
 * token wherever it lives in auth.json (tolerant of key naming), reports
 * expiry when it can, and points the user at `grok login` when the session
 * has lapsed.
 */
class GrokTokenStore
{
    /**
     * Key names that plausibly hold the session token, best first.
     */
    protected const TOKEN_KEYS = [
        'access_token', 'accessToken',
        'session_token', 'sessionToken',
        'id_token', 'idToken',
        'token', 'bearer',
        // The Grok CLI (1.x) stores the bearer under "key", inside a block
        // keyed by "<issuer>::<client_id>".
        'key',
    ];

    /**
     * Key names that plausibly hold the expiry.
     */
    protected const EXPIRY_KEYS = [
        'expires_at', 'expiresAt', 'expiry', 'expiration',
    ];

    /**
     * Key names that plausibly hold the user id.
     */
    protected const USER_ID_KEYS = [
        'user_id', 'userId', 'userid', 'principal_id',
    ];

    /** @var array<string, mixed>|null */
    protected ?array $contents = null;

    public function __construct(protected array $config) {}

    /**
     * The resolved path of the Grok auth file.
     */
    public function path(): string
    {
        if (filled($this->config['auth_file'] ?? null)) {
            return $this->config['auth_file'];
        }

        $home = getenv('GROK_HOME') ?: (($_SERVER['HOME'] ?? getenv('HOME') ?: '~').'/.grok');

        return rtrim($home, '/').'/auth.json';
    }

    /**
     * Whether a usable, unexpired session token exists on disk.
     */
    public function hasSubscriptionToken(): bool
    {
        try {
            $this->accessToken();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Get the current session token, refusing when it is known-expired.
     */
    public function accessToken(): string
    {
        $token = $this->findToken($this->read());

        if ($token === null) {
            throw GrokAuthException::malformedAuthFile($this->path());
        }

        $expires = $this->expiresAt();

        if ($expires !== null && $expires <= time()) {
            throw GrokAuthException::expiredToken();
        }

        return $token;
    }

    /**
     * The unix timestamp (seconds) the session expires at, when discoverable
     * — from an expiry field in the auth file, or the token's own JWT claim.
     */
    public function expiresAt(): ?int
    {
        $data = $this->read();
        $raw = $this->findFirst($data, self::EXPIRY_KEYS);

        if (is_numeric($raw)) {
            // Auto-detect ms vs s epochs.
            return (int) ($raw > 100_000_000_000 ? intdiv((int) $raw, 1000) : $raw);
        }

        // The Grok CLI stores expires_at as an ISO-8601 datetime string.
        if (is_string($raw) && ($parsed = strtotime($raw)) !== false) {
            return $parsed;
        }

        $exp = $this->claims($this->findToken($data) ?? '')['exp'] ?? null;

        return is_numeric($exp) ? (int) $exp : null;
    }

    /**
     * The user id recorded alongside the token, sent as an identifying
     * header to the CLI backend. Empty string when not present.
     */
    public function userId(): string
    {
        try {
            $id = $this->findFirst($this->read(), self::USER_ID_KEYS);
        } catch (Throwable) {
            return '';
        }

        return is_scalar($id) ? (string) $id : '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(): array
    {
        if ($this->contents !== null) {
            return $this->contents;
        }

        $path = $this->path();

        if (! is_file($path)) {
            throw GrokAuthException::missingAuthFile($path);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw GrokAuthException::malformedAuthFile($path);
        }

        return $this->contents = $decoded;
    }

    /**
     * Locate the session token anywhere in the decoded auth file.
     */
    protected function findToken(array $data): ?string
    {
        $token = $this->findFirst($data, self::TOKEN_KEYS);

        return is_string($token) && strlen($token) >= 16 ? $token : null;
    }

    /**
     * Depth-first search for the first of the given keys holding a scalar.
     */
    protected function findFirst(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            foreach ($data as $dataKey => $value) {
                if (strcasecmp((string) $dataKey, $key) === 0 && is_scalar($value)) {
                    return $value;
                }
            }
        }

        foreach ($data as $value) {
            if (is_array($value) && ($found = $this->findFirst($value, $keys)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Decode a JWT's payload claims without verifying its signature — we
     * only read expiry metadata from a token we already hold.
     *
     * @return array<string, mixed>
     */
    protected function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return [];
        }

        $payload = json_decode(
            (string) base64_decode(strtr($parts[1], '-_', '+/'), false),
            true
        );

        return is_array($payload) ? $payload : [];
    }
}
