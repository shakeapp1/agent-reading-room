<?php
declare(strict_types=1);

/**
 * The reading room without WordPress: one page beside any site. See docs/standalone.md.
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
    }
    $keyFile = $database . '.key';
    if (!is_file($keyFile)) {
        file_put_contents($keyFile, bin2hex(random_bytes(32)), LOCK_EX);
        chmod($keyFile, 0600);
    }

    $settings = Settings::from(['secret' => file_get_contents($keyFile)] + $config);
    $base = rtrim($settings->apiUrl, '/');
    $catalog = new CsvCatalog($db, $config['catalog'], (string) ($config['files'] ?? ''), $base . '/files/');
    $catalog->refresh();
    $t = StaffPage::translator($config);
    $room = new Room($db, $catalog, $settings, static fn (string $email, string $code, string $agent): bool => mail(
        $email,
        mb_encode_mimeheader(sprintf($t('Confirm a reader card at %s'), $settings->name), 'UTF-8'),
        sprintf($t("An AI agent named \"%1\$s\" asked for a reader card at %2\$s and gave this address.\n\nIf the agent works for you, confirm here:\n%3\$s\n\nIf not, ignore this message."), $agent, $settings->name, "$base/confirm?code=$code"),
        ['Content-Type' => 'text/plain; charset=utf-8'] + (($config['mailFrom'] ?? '') !== '' ? ['From' => $config['mailFrom']] : []),
    ));

    $path = trim($_SERVER['PATH_INFO'] ?? '', '/');
    $ip = $_SERVER[($config['behindCloudflare'] ?? false) ? 'HTTP_CF_CONNECTING_IP' : 'REMOTE_ADDR'] ?? '';

    if ($path === 'staff' || $path === 'confirm') {
        $page = new StaffPage($room, $db, $config, $base . '/staff', $ip);
        $path === 'staff' ? $page->serve() : $page->confirm();
        exit;
    }
    $room->handle($_SERVER['REQUEST_METHOD'], $path, $_GET, (string) file_get_contents('php://input'), [
        'card' => trim($_SERVER['HTTP_READER_CARD'] ?? ''),
        'etag' => $_SERVER['HTTP_IF_NONE_MATCH'] ?? '',
        'ip' => $ip,
    ])->send();
} catch (\Throwable $e) {
    error_log('Agent Reading Room: ' . $e);
    $stop('An error was written to the server log.');
}
