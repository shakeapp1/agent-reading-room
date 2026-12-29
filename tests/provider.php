<?php
declare(strict_types=1);

// A sign-in service for tests, which behaves as an OpenID Connect provider does. It approves every request at once.
// PROVIDER_DIR=/tmp/x php -S 127.0.0.1:8080 tests/provider.php

require dirname(__DIR__) . '/src/autoload.php';

use ReadingRoom\SignIn;

$home = getenv('PROVIDER_DIR');
$self = 'http://' . $_SERVER['HTTP_HOST'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!is_file("$home/key.pem")) {
    openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $pem);
    file_put_contents("$home/key.pem", $pem);
}
$key = openssl_pkey_get_private(file_get_contents("$home/key.pem"));
$json = static function (array $body, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    exit(json_encode($body));
};

if ($path === '/.well-known/openid-configuration') {
    $json(['issuer' => $self, 'authorization_endpoint' => "$self/authorize", 'token_endpoint' => "$self/token", 'jwks_uri' => "$self/keys", 'authorization_response_iss_parameter_supported' => true]);
}
if ($path === '/keys') {
    $ec = openssl_pkey_get_details($key)['ec'];
    $json(['keys' => [['kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256', 'kid' => 'k1', 'x' => SignIn::base64url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), 'y' => SignIn::base64url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))]]]);
}
if ($path === '/authorize') {
    $answer = ['error' => 'access_denied'];
    $asked = $_GET;
    $new = $asked['client_id'] === 'dynamic_agent_client';
    // As OpenAI does for an agent on a person's own computer: the first visit gives it an ID, and later ones use that ID.
    if ($new) {
        $asked['client_id'] = 'oaiapp_' . bin2hex(random_bytes(8));
    }
    $right = !str_starts_with($asked['client_id'], 'oaiapp_') || (str_starts_with($asked['ext_agent_host_id'] ?? '', 'urn:uuid:') && isset($asked['agent_name_hint']) === $new && isset($asked['resource']));
    if ($right && !is_file("$home/decline")) {
        $answer = ['code' => bin2hex(random_bytes(8))] + ($new ? ['client_id' => $asked['client_id']] : []);
        file_put_contents("$home/{$answer['code']}", json_encode($asked));
        file_put_contents("$home/log", ($new ? 'new' : 'known') . "\n", FILE_APPEND);
    }
    header("Location: {$_GET['redirect_uri']}?" . http_build_query($answer + ['iss' => $self, 'state' => $_GET['state']]), true, 303);
    exit;
}
if ($path === '/token' && ctype_xdigit($_POST['code'] ?? '') && is_file("$home/{$_POST['code']}")) {
    $asked = json_decode(file_get_contents("$home/{$_POST['code']}"), true);
    unlink("$home/{$_POST['code']}");
    if (($_POST['client_secret'] ?? '') !== (str_starts_with($asked['client_id'], 'oaiapp_') ? '' : 'test-secret') || $_POST['client_id'] !== $asked['client_id'] || ($_POST['resource'] ?? '') !== ($asked['resource'] ?? '') || $_POST['redirect_uri'] !== $asked['redirect_uri'] || SignIn::base64url(hash('sha256', $_POST['code_verifier'], true)) !== $asked['code_challenge']) {
        $json(['error' => 'invalid_grant'], 400);
    }
    $signed = SignIn::base64url(json_encode(['alg' => 'ES256', 'kid' => 'k1'])) . '.' . SignIn::base64url(json_encode([
        'iss' => $self, 'sub' => 'person-1', 'aud' => $asked['client_id'], 'exp' => time() + 600, 'nonce' => $asked['nonce'], 'name' => 'Dana Example', 'email' => 'dana@example.org', 'email_verified' => true,
    ]));
    openssl_sign($signed, $der, $key, OPENSSL_ALGO_SHA256);
    // From the DER form that OpenSSL writes to the 64 bytes that a token holds.
    $r = substr($der, 4, ord($der[3]));
    $s = substr($der, 6 + ord($der[3]));
    $raw = implode('', array_map(static fn (string $n): string => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT), [$r, $s]));
    $json(['id_token' => "$signed." . SignIn::base64url($raw), 'token_type' => 'Bearer', 'access_token' => 'x']);
}
$json(['error' => 'invalid_request'], 400);
