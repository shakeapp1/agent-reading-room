<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * Lets the person behind an agent show who they are, with an account they already have: Claude, ChatGPT, Google, or any
 * other OpenID Connect provider. The archive registers its own app with the provider, except for ChatGPT, where each
 * person's own agent is registered while they sign in.
 *
 * The browser returns to the agent on the person's own computer (RFC 8252), and the agent hands the one-time code to the
 * archive, which exchanges it here. The person's password never reaches the agent or the archive.
 */
final class SignIn
{
    public const PROVIDERS = [
        'claude' => ['name' => 'Claude', 'issuer' => 'https://identity.anthropic.com/users'],
        'chatgpt' => ['name' => 'ChatGPT', 'issuer' => 'https://auth.openai.com', 'client' => self::REGISTERS_ITSELF],
        'google' => ['name' => 'Google', 'issuer' => 'https://accounts.google.com'],
    ];

    /** OpenAI's name for an agent on a person's own computer that has no client ID yet. */
    private const REGISTERS_ITSELF = 'dynamic_agent_client';

    /** @param \Closure(string $url, bool $newer): array $kept a public JSON file, which is kept for a day */
    public function __construct(
        private readonly Settings $settings,
        private readonly \Closure $kept,
        private readonly \Closure $fetch,
    ) {
    }

    /** What an agent needs to open each sign-in that the archive has set up. */
    public function offers(): array
    {
        $offers = [];
        foreach (array_keys($this->settings->signIn) as $id) {
            $with = $this->provider((string) $id);
            if ($with !== null) {
                $offers[] = [
                    'provider' => (string) $id,
                    'with' => $with['name'],
                    'optional' => !$this->settings->confirmEmail,
                    'archive_gets' => 'name and email address',
                    'privacy' => $this->settings->privacyUrl,
                    'issuer' => $with['issuer'],
                    'authorization_endpoint' => $with['about']['authorization_endpoint'],
                    'client_id' => $with['client'],
                    'scope' => 'openid email profile',
                    'answer_has_iss' => (bool) ($with['about']['authorization_response_iss_parameter_supported'] ?? false),
                ];
            }
        }
        return $offers;
    }

    /**
     * Exchanges the code for the provider's signed statement of who signed in.
     *
     * @param array<mixed> $in provider, code, code_verifier, redirect_uri and nonce_seed, from the agent
     * @return array{id: string, name: string, email: string, with: string}
     */
    public function person(array $in, int $now): array
    {
        $with = $this->provider(is_string($in['provider'] ?? null) ? $in['provider'] : '')
            ?? throw new Problem(422, 'No sign-in here', 'This archive has not set up this sign-in. The ones it has are in `cards.sign_in` of its description.');
        foreach (['code', 'code_verifier', 'redirect_uri', 'nonce_seed'] as $field) {
            if (!is_string($in[$field] ?? null) || $in[$field] === '' || strlen($in[$field]) > 4096) {
                throw new Problem(422, 'Sign-in failed', "`sign_in.$field` is missing.");
            }
        }
        if (preg_match('~^http://(127\.0\.0\.1|localhost|\[::1\]):\d{1,5}/callback$~D', $in['redirect_uri']) !== 1) {
            throw new Problem(422, 'Sign-in failed', '`sign_in.redirect_uri` must be on the computer that opened the sign-in.');
        }
        if ($with['client'] === self::REGISTERS_ITSELF) {
            // The provider gave this person's agent an ID of its own. The code works only with that ID.
            if (!is_string($in['client_id'] ?? null) || preg_match('/^oaiapp_[\w-]{1,200}$/D', $in['client_id']) !== 1) {
                throw new Problem(422, 'Sign-in failed', '`sign_in.client_id` must be the ID that the provider gave this agent.');
            }
            $with['client'] = $in['client_id'];
            $more = ['resource' => 'https://api.openai.com/v1'];
        }
        $answer = json_decode((string) ($this->fetch)($with['about']['token_endpoint'], [
            'grant_type' => 'authorization_code',
            'code' => $in['code'],
            'code_verifier' => $in['code_verifier'],
            'redirect_uri' => $in['redirect_uri'],
            'client_id' => $with['client'],
        ] + ($more ?? []) + ($with['secret'] !== '' ? ['client_secret' => $with['secret']] : [])), true);
        $claims = is_array($answer) && is_string($answer['id_token'] ?? null) ? $this->claims($answer['id_token'], $with, $now) : null;
        // The nonce ties the sign-in to this archive, so that another archive cannot pass it on here as its own.
        if ($claims === null || !hash_equals(self::nonce($in['nonce_seed'], $this->settings->apiUrl), (string) ($claims['nonce'] ?? ''))) {
            throw new Problem(422, 'Sign-in failed', 'The sign-in could not be checked. Start it again, or ask for a card without it.');
        }
        return [
            'id' => "{$with['issuer']} {$claims['sub']}",
            'with' => $with['name'],
            'name' => is_string($claims['name'] ?? null) ? mb_strcut($claims['name'], 0, 200) : '',
            'email' => ($claims['email_verified'] ?? false) === true && is_string($claims['email'] ?? null) && strlen($claims['email']) <= 200 ? $claims['email'] : '',
        ];
    }

    public static function nonce(string $seed, string $apiUrl): string
    {
        return self::base64url(hash('sha256', "$seed\n$apiUrl", true));
    }

    /** A provider's name, issuer, client, secret and own description, or null when it is not set up or cannot be used. */
    private function provider(string $id): ?array
    {
        $with = array_filter($this->settings->signIn[$id] ?? [], static fn (mixed $v): bool => is_string($v) && $v !== '')
            + (self::PROVIDERS[$id] ?? []) + ['name' => '', 'issuer' => '', 'client' => '', 'secret' => ''];
        // A sign-in hands over personal details, so the archive must say how it treats them.
        if (!isset($this->settings->signIn[$id]) || $with['client'] === '' || $with['name'] === '' || $with['issuer'] === ''
            || !Text::isWebUrl($this->settings->privacyUrl) || !function_exists('openssl_verify')) {
            return null;
        }
        $about = ($this->kept)(rtrim($with['issuer'], '/') . '/.well-known/openid-configuration', false);
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $field) {
            if (!is_string($about[$field] ?? null) || !Text::isSafeUrl($about[$field])) {
                return null;
            }
        }
        // Some providers write their address with a slash at the end, and people leave it out.
        $same = is_string($about['issuer'] ?? null) && rtrim($about['issuer'], '/') === rtrim($with['issuer'], '/');
        return $same ? ['issuer' => $about['issuer'], 'about' => $about] + $with : null;
    }

    /** The claims of an ID token, or null when any check fails. */
    private function claims(string $token, array $with, int $now): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $head = json_decode(self::unbase64url($parts[0]), true);
        $claims = json_decode(self::unbase64url($parts[1]), true);
        if (!is_array($head) || !is_array($claims) || !in_array($head['alg'] ?? '', ['ES256', 'RS256'], true)) {
            return null;
        }
        $signature = self::unbase64url($parts[2]);
        if ($head['alg'] === 'ES256') {
            $signature = strlen($signature) === 64 ? self::der(0x30, self::integer(substr($signature, 0, 32)) . self::integer(substr($signature, 32))) : '';
        }
        $signed = false;
        foreach ([false, true] as $newer) {
            foreach ((array) (($this->kept)($with['about']['jwks_uri'], $newer)['keys'] ?? []) as $key) {
                $pem = is_array($key) && ($key['kid'] ?? null) === ($head['kid'] ?? '') && ($key['alg'] ?? $head['alg']) === $head['alg'] ? self::pem($key, $head['alg']) : null;
                $signed = $signed || ($pem !== null && openssl_verify("$parts[0].$parts[1]", $signature, $pem, OPENSSL_ALGO_SHA256) === 1);
            }
            if ($signed) {
                break;
            }
        }
        $for = (array) ($claims['aud'] ?? []);
        $good = $signed
            // Google may leave out https:// here.
            && in_array($claims['iss'] ?? '', [$with['issuer'], ...($with['issuer'] === self::PROVIDERS['google']['issuer'] ? ['accounts.google.com'] : [])], true)
            && $for === [$with['client']]
            && (int) ($claims['exp'] ?? 0) > $now
            && (int) ($claims['nbf'] ?? 0) <= $now + 60
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '';
        return $good ? $claims : null;
    }

    /** A key from the provider's list, in the form that OpenSSL reads. */
    private static function pem(array $key, string $alg): ?string
    {
        $part = static fn (string $name): string => is_string($key[$name] ?? null) ? self::unbase64url($key[$name]) : '';
        if ($alg === 'ES256') {
            if (($key['kty'] ?? '') !== 'EC' || ($key['crv'] ?? '') !== 'P-256' || strlen($part('x')) !== 32 || strlen($part('y')) !== 32) {
                return null;
            }
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $part('x') . $part('y');
        } else {
            if (($key['kty'] ?? '') !== 'RSA' || strlen($part('n')) < 256 || $part('e') === '') {
                return null;
            }
            $numbers = self::der(0x30, self::integer($part('n')) . self::integer($part('e')));
            $der = self::der(0x30, hex2bin('300d06092a864886f70d0101010500') . self::der(0x03, "\0" . $numbers));
        }
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");
        return self::der(0x02, $bytes === '' || ord($bytes[0]) > 127 ? "\0$bytes" : $bytes);
    }

    private static function der(int $tag, string $content): string
    {
        $length = strlen($content);
        $size = $length < 128 ? chr($length) : ($length < 256 ? "\x81" . chr($length) : "\x82" . pack('n', $length));
        return chr($tag) . $size . $content;
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unbase64url(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
