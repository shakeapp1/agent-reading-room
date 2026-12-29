<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * Web Bot Auth: tells which service sent a request, from the signature that the service adds by itself.
 * HTTP Message Signatures (RFC 9421) with Ed25519, as in draft-ietf-webbotauth-httpsig-protocol.
 * It names the service that runs the agent, not the person.
 */
final class Signature
{
    public const DIRECTORY = '/.well-known/http-message-signatures-directory';

    /**
     * @param array{input: string, signature: string, agent: string} $headers Signature-Input, Signature and Signature-Agent
     * @param array{method: string, scheme: string, authority: string, path: string} $request
     * @param list<string> $hosts services the archive recognises. No other address is ever contacted.
     * @param \Closure(string $host, bool $again): list<array> $keys the public keys of a service
     * @return ?string host of the service, or null when there is no valid signature
     */
    public static function verify(array $headers, array $request, array $hosts, \Closure $keys, int $now): ?string
    {
        if ($headers['input'] === '' || strlen(implode('', $headers)) > 8000 || !function_exists('sodium_crypto_sign_verify_detached')) {
            return null;
        }
        $value = '"[^"\\\\]*"|-?\d+|:[A-Za-z0-9+\/=]*:|[A-Za-z*][\w:\/.*-]*';
        $name = '[a-z*][a-z0-9_.*-]*';
        preg_match_all("/(?:^|,)\s*($name)=(\(((?:[^()\"]|\"[^\"]*\")*)\)((?:;$name(?:=(?:$value))?)*))/", $headers['input'], $inputs, PREG_SET_ORDER);
        foreach (array_slice($inputs, 0, 4) as [, $label, $raw, $list, $rest]) {
            preg_match_all("/;($name)=($value)/", $rest, $found);
            $params = array_map(static fn (string $v): string => trim($v, '"'), array_combine($found[1], $found[2]));
            $created = (int) ($params['created'] ?? 0);
            $expires = (int) ($params['expires'] ?? 0);
            if (($params['tag'] ?? '') !== 'web-bot-auth' || ($params['alg'] ?? 'ed25519') !== 'ed25519'
                || $created > $now + 60 || $expires <= $now || $expires - $created > 90000 || ($params['keyid'] ?? '') === '') {
                continue;
            }
            $service = trim(explode('"', self::member($headers['agent'], $label))[1] ?? '');
            $host = strtolower((string) parse_url($service, PHP_URL_HOST));
            $path = (string) parse_url($service, PHP_URL_PATH);
            if (!str_starts_with($service, 'https://') || !in_array($host, $hosts, true) || !in_array($path, ['', '/', self::DIRECTORY], true)) {
                continue;
            }
            $base = self::base($list, $headers['agent'], $label, $request);
            if ($base === null || preg_match('/(?:^|,)\s*' . preg_quote($label, '/') . '=:([A-Za-z0-9+\/=]+):/', $headers['signature'], $m) !== 1) {
                continue;
            }
            $signature = (string) base64_decode($m[1], true);
            foreach ([false, true] as $again) {
                foreach (array_slice($keys($host, $again), 0, 50) as $key) {
                    if (self::matches($key, $params['keyid'], $now) && strlen($signature) === 64
                        && sodium_crypto_sign_verify_detached($signature, $base . '"@signature-params": ' . $raw, SignIn::unbase64url($key['x']))) {
                        return $host;
                    }
                }
            }
        }
        return null;
    }

    /** The signed lines, or null when the signature leaves out what it must cover or covers something unknown here. */
    private static function base(string $list, string $agent, string $label, array $request): ?string
    {
        preg_match_all('/"([^"]+)"((?:;[a-z]+(?:="[^"]*")?)*)/', $list, $parts, PREG_SET_ORDER);
        $base = '';
        $names = [];
        foreach ($parts as [$id, $name, $with]) {
            $value = match (true) {
                $name === 'signature-agent' && $with === '' => trim($agent),
                $name === 'signature-agent' && $with === ";key=\"$label\"" => self::member($agent, $label),
                $with !== '' => null,
                $name === '@authority' => $request['authority'],
                $name === '@method' => $request['method'],
                $name === '@scheme' => $request['scheme'],
                $name === '@query' => '?' . (explode('?', $request['path'], 2)[1] ?? ''),
                $name === '@path' => explode('?', $request['path'])[0],
                $name === '@target-uri' => "{$request['scheme']}://{$request['authority']}{$request['path']}",
                default => null,
            };
            if ($value === null || in_array($id, $names, true)) {
                return null;
            }
            $names[] = $id;
            $base .= "$id: $value\n";
        }
        $names = implode(' ', $names);
        return (str_contains($names, '"@authority"') || str_contains($names, '"@target-uri"')) && str_contains($names, '"signature-agent"') ? $base : null;
    }

    /** One quoted address from Signature-Agent, with its parameters, which are signed too. It is a dictionary, or in older versions one string. */
    private static function member(string $agent, string $label): string
    {
        $agent = trim($agent);
        $value = '("[^"]*"(?:\s*;\s*[a-z*][\w.*-]*(?:=(?:"[^"]*"|[^\s;,"]+))?)*)';
        $pattern = str_starts_with($agent, '"') ? "/^$value$/" : '/(?:^|,)\s*' . preg_quote($label, '/') . "=$value\\s*(?:,|$)/";
        return preg_match($pattern, $agent, $m) === 1 ? (string) preg_replace('/\s*;\s*/', ';', $m[1]) : '';
    }

    private static function matches(mixed $key, string $id, int $now): bool
    {
        if (!is_array($key) || ($key['kty'] ?? '') !== 'OKP' || ($key['crv'] ?? '') !== 'Ed25519' || !is_string($key['x'] ?? null) || strlen(SignIn::unbase64url($key['x'])) !== 32) {
            return false;
        }
        if ((int) ($key['nbf'] ?? 0) > $now + 60 || (int) ($key['exp'] ?? $now + 1) <= $now) {
            return false;
        }
        $thumbprint = SignIn::base64url(hash('sha256', '{"crv":"Ed25519","kty":"OKP","x":"' . $key['x'] . '"}', true));
        return hash_equals($thumbprint, $id) || (is_string($key['kid'] ?? null) && hash_equals($key['kid'], $id));
    }
}
