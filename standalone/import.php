<?php
declare(strict_types=1);

/**
 * Makes the catalogue CSV from an archive's own system, through the two standards most of them speak.
 *
 *   php standalone/import.php oai  https://archive.example/oai [--set=NAME] [--limit=N] [--manifest=https://archive.example/iiif/{id}/manifest] > catalog.csv
 *   php standalone/import.php iiif https://archive.example/iiif/collection.json [--limit=N] > catalog.csv
 *
 * With --layouts=SCANS/lines, the ALTO and PAGE files that the IIIF manifests link to are saved in that folder, inside
 * the scans folder.
 *
 * It also fills the `text` column of a list that you made yourself, from the ALTO and PAGE files in its `layout` column:
 *
 *   php standalone/import.php text my-list.csv --files=SCANS > catalog.csv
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
    if (preg_match('/^--(set|limit|prefix|manifest|layouts|files)=(.+)$/', $arg, $m) === 1) {
        $options[$m[1]] = $m[2];
    } else {
        $words[] = $arg;
    }
}
[$standard, $address] = $words + ['', ''];
if ($standard === 'text' && is_file($address) && isset($options['files'])) {
    exit(fillTexts($address, $options['files']));
}
$layouts = rtrim($options['layouts'] ?? '', '/');
if (!in_array($standard, ['oai', 'iiif'], true) || !Text::isWebUrl($address) || ($layouts !== '' && !is_dir($layouts))) {
    fwrite(STDERR, "Usage: php standalone/import.php oai|iiif ADDRESS [--set=NAME] [--limit=N] [--layouts=FOLDER] > catalog.csv\n       php standalone/import.php text LIST.csv --files=FOLDER > catalog.csv\n");
    exit(2);
}
$limit = (int) ($options['limit'] ?? PHP_INT_MAX);
$columns = ['id', 'title', 'url', 'description', 'date', 'updated', 'file', 'file_title', 'mime', ...($layouts !== '' ? ['text', 'layout'] : [])];
$out = fopen('php://output', 'w');
fputcsv($out, $columns, ',', '"', '');
$count = 0;

try {
    $harvest = new Harvest(layouts: $layouts);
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

function fillTexts(string $list, string $folder): int
{
    $in = fopen($list, 'r');
    $out = fopen('php://output', 'w');
    $head = array_map(static fn ($h): string => strtolower(trim((string) $h, " \t\u{FEFF}")), fgetcsv($in, null, ',', '"', '') ?: []);
    $layout = array_search('layout', $head, true);
    if ($layout === false) {
        fwrite(STDERR, "The list has no column named layout.\n");
        return 2;
    }
    if (!in_array('text', $head, true)) {
        $head[] = 'text';
    }
    $text = array_search('text', $head, true);
    fputcsv($out, $head, ',', '"', '');
    $filled = $bad = 0;
    while (($row = fgetcsv($in, null, ',', '"', '')) !== false) {
        $row = array_pad($row, count($head), '');
        if (trim((string) $row[$text]) === '' && trim((string) $row[$layout]) !== '') {
            $lines = Layout::read((string) @file_get_contents("$folder/{$row[$layout]}"));
            if ($lines === null) {
                fwrite(STDERR, "Not an ALTO or PAGE file with lines: {$row[$layout]}\n");
                $bad++;
            } else {
                $row[$text] = $lines->plain();
                $filled++;
            }
        }
        fputcsv($out, $row, ',', '"', '');
    }
    fwrite(STDERR, "$filled texts filled, $bad files not read.\n");
    return $bad > 0 ? 1 : 0;
}
