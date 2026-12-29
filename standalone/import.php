<?php
declare(strict_types=1);

/**
 * Makes the catalogue CSV from an archive's own system, through the two standards most of them speak.
 *
 *   php standalone/import.php oai  https://archive.example/oai [--set=NAME] [--limit=N] [--manifest=https://archive.example/iiif/{id}/manifest] > catalog.csv
 *   php standalone/import.php iiif https://archive.example/iiif/collection.json [--limit=N] > catalog.csv
 */

namespace ReadingRoom;

require dirname(__DIR__) . '/src/autoload.php';

if (!in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
    http_response_code(404);
    exit;
}

$options = [];
$words = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(set|limit|prefix|manifest)=(.+)$/', $arg, $m) === 1) {
        $options[$m[1]] = $m[2];
    } else {
        $words[] = $arg;
    }
}
[$standard, $address] = $words + ['', ''];
if (!in_array($standard, ['oai', 'iiif'], true) || !Text::isWebUrl($address)) {
    fwrite(STDERR, "Usage: php standalone/import.php oai|iiif ADDRESS [--set=NAME] [--limit=N] > catalog.csv\n");
    exit(2);
}
$limit = (int) ($options['limit'] ?? PHP_INT_MAX);
$columns = ['id', 'title', 'url', 'description', 'date', 'updated', 'file', 'file_title', 'mime'];
$out = fopen('php://output', 'w');
fputcsv($out, $columns, ',', '"', '');
$count = 0;

try {
    $harvest = new Harvest();
    foreach ($standard === 'oai' ? $harvest->oai($address, $options['prefix'] ?? 'oai_dc', $options['set'] ?? '', $options['manifest'] ?? '') : $harvest->iiif($address) as $item) {
        foreach ($item['files'] ?: [[]] as $file) {
            $row = $file + array_diff_key($item, ['files' => 1]) + array_fill_keys($columns, '');
            fputcsv($out, array_map(static fn (string $c): string => $row[$c], $columns), ',', '"', '');
        }
        if (++$count >= $limit) {
            break;
        }
    }
} catch (\RuntimeException $e) {
    fwrite(STDERR, "Stopped after $count items: {$e->getMessage()}\n");
    exit(1);
}
fwrite(STDERR, "$count items.\n");
