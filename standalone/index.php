<?php
declare(strict_types=1);

/**
 * The reading room without WordPress: one page beside any site. See docs/connect.md.
 */

namespace ReadingRoom;

require dirname(__DIR__) . '/src/autoload.php';

ini_set('display_errors', '0');

$stop = static function (string $why): never {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("The reading room is not ready.\n$why\n");
};

$configFile = getenv('READING_ROOM_CONFIG') ?: dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) {
    $stop('Copy standalone/config.example.php to config.php and fill it in.');
}
$config = require $configFile;
$database = (string) ($config['database'] ?? '');
$webRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$databaseFolder = realpath(dirname($database));
if ($database === '' || $databaseFolder === false || !is_writable($databaseFolder)) {
    $stop('`database` must be a file path in a folder that the web server can write to.');
}
if ($webRoot !== false && $webRoot !== '' && str_starts_with($databaseFolder . '/', rtrim($webRoot, '/') . '/')) {
    $stop('`database` is inside the public web folder, where anyone could download it. Move it outside.');
}
if (!is_readable((string) ($config['catalog'] ?? ''))) {
    $stop('`catalog` must be a CSV file that the web server can read.');
}

try {
    $isNew = !is_file($database);
    $db = new PdoDb(new \PDO('sqlite:' . $database));
    if ($isNew) {
        chmod($database, 0600);
        $db->install();
        $db->run('PRAGMA user_version = 3');
    } elseif (($had = $db->count('PRAGMA user_version')) < 3) {
        $db->transaction(static function () use ($db, $had): void {
            $db->update($had);
            $db->run('PRAGMA user_version = 3');
        });
    }
    $keyFile = $database . '.key';
    if (!is_file($keyFile)) {
        file_put_contents($keyFile, bin2hex(random_bytes(32)), LOCK_EX);
        chmod($keyFile, 0600);
    }

    $base = rtrim((string) $config['apiUrl'], '/');
    $catalog = new CsvCatalog($db, $config['catalog'], (string) ($config['files'] ?? ''), $base . '/files/');
    $catalog->refresh();
    $settings = Settings::from(['secret' => file_get_contents($keyFile)] + $config + ['sites' => $catalog->sites()]);
    $t = StaffPage::translator($config);
    $room = new Room($db, $catalog, $settings, static fn (string $email, string $code, string $agent): bool => mail(
        $email,
        mb_encode_mimeheader(sprintf($t('Confirm a reader card at %s'), $settings->name), 'UTF-8'),
        sprintf($t("An AI agent named \"%1\$s\" asked for a reader card at %2\$s and gave this address.\n\nIf the agent works for you, confirm here:\n%3\$s\n\nIf not, ignore this message."), $agent, $settings->name, "$base/confirm?code=$code"),
        ['Content-Type' => 'text/plain; charset=utf-8'] + (($config['mailFrom'] ?? '') !== '' ? ['From' => $config['mailFrom']] : []),
    ), static function (string $url, ?array $form = null): ?string {
        $context = stream_context_create(['http' => ['timeout' => 5, 'follow_location' => 0, 'header' => 'User-Agent: agent-reading-room/' . Room::VERSION . ($form === null ? '' : "\r\nContent-Type: application/x-www-form-urlencoded")] + ($form === null ? [] : [
            'method' => 'POST', 'content' => http_build_query($form),
        ])]);
        $body = @file_get_contents($url, false, $context, 0, 65536);
        return $body === false ? null : $body;
    });

    $path = trim($_SERVER['PATH_INFO'] ?? '', '/');
    $ip = $_SERVER[($config['behindCloudflare'] ?? false) ? 'HTTP_CF_CONNECTING_IP' : 'REMOTE_ADDR'] ?? '';

    if ($path === 'staff' || $path === 'confirm') {
        $page = new StaffPage($room, $db, $config, $base . '/staff', $ip);
        $path === 'staff' ? $page->serve() : $page->confirm();
        exit;
    }
    $room->handle($_SERVER['REQUEST_METHOD'], $path, $_GET, (string) file_get_contents('php://input'), [
        'card' => trim($_SERVER['HTTP_READER_CARD'] ?? ''),
        'desk' => trim($_SERVER['HTTP_DESK_KEY'] ?? ''),
        'uri' => $_SERVER['REQUEST_URI'] ?? '',
        'signature' => ['input' => $_SERVER['HTTP_SIGNATURE_INPUT'] ?? '', 'signature' => $_SERVER['HTTP_SIGNATURE'] ?? '', 'agent' => $_SERVER['HTTP_SIGNATURE_AGENT'] ?? ''],
        'etag' => $_SERVER['HTTP_IF_NONE_MATCH'] ?? '',
        'ip' => $ip,
    ])->send();
} catch (\Throwable $e) {
    error_log('Agent Reading Room: ' . $e);
    $stop('An error was written to the server log.');
}
