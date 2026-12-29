<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * A collection listed in a CSV file with the columns: id, title, url, description, date, updated, file, file_title, mime, text, layout.
 * An item with several scans has one row for each scan, with the same id. `file` is a path inside the
 * scans folder, or a web address. `layout` is the path of its ALTO or PAGE file inside the scans folder. The list is copied into the database whenever the CSV file changes.
 */
final class CsvCatalog implements Catalog, HasLayouts
{
    private const COLUMNS = ['id', 'title', 'url', 'description', 'date', 'updated', 'file', 'file_title', 'mime', 'text', 'layout'];
    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'tif' => 'image/tiff', 'tiff' => 'image/tiff', 'jp2' => 'image/jp2', 'pdf' => 'application/pdf', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav',
    ];

    public function __construct(
        private readonly PdoDb $db,
        private readonly string $csv,
        private readonly string $folder,
        private readonly string $filesUrl = '',
    ) {
    }

    /** Reads the CSV file again if it changed. */
    public function refresh(): void
    {
        $stamp = filesize($this->csv) . '-' . filemtime($this->csv) . '-' . Room::VERSION;
        $this->db->run('CREATE TABLE IF NOT EXISTS {catalog_state} (stamp TEXT NOT NULL, sites TEXT NOT NULL)');
        if (($this->db->row('SELECT stamp FROM {catalog_state}')['stamp'] ?? '') === $stamp) {
            return;
        }
        $this->db->transaction(function () use ($stamp): void {
            foreach (['items', 'files', 'catalog_state'] as $table) {
                $this->db->run("DROP TABLE IF EXISTS {{$table}}");
            }
            $this->db->run('CREATE TABLE {catalog_state} (stamp TEXT NOT NULL, sites TEXT NOT NULL)');
            $this->db->run('CREATE TABLE {items} (n INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, reference TEXT NOT NULL UNIQUE, title TEXT, url TEXT, description TEXT, date TEXT, updated TEXT)');
            $this->db->run('CREATE TABLE {files} (n INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, item_id TEXT NOT NULL, place TEXT NOT NULL, title TEXT NOT NULL, mime TEXT NOT NULL, body TEXT NOT NULL, layout TEXT NOT NULL)');
            $this->db->run('CREATE INDEX {files}_item ON {files} (item_id)');
            $this->db->run('CREATE INDEX {items}_url ON {items} (url)');
            $this->db->run('INSERT INTO {catalog_state} (stamp, sites) VALUES (?, ?)', [$stamp, json_encode($this->load(), JSON_UNESCAPED_SLASHES)]);
        });
    }

    /** @return list<string> the public sites that the items' addresses are on */
    public function sites(): array
    {
        return json_decode($this->db->row('SELECT sites FROM {catalog_state}')['sites'] ?? '[]', true);
    }

    /** @return list<string> the sites that were found, the most common first */
    private function load(): array
    {
        $sites = [];
        $in = fopen($this->csv, 'r');
        $head = fgetcsv($in, null, ',', '"', '');
        $head = array_map(static fn ($h): string => strtolower(trim((string) $h, " \t\u{FEFF}")), $head ?: []);
        if (!in_array('id', $head, true) || !in_array('title', $head, true)) {
            throw new \RuntimeException('The catalogue CSV must start with a row of column names that includes id and title.');
        }
        $seen = [];
        for ($line = 2; ($cells = fgetcsv($in, null, ',', '"', '')) !== false; $line++) {
            if ($cells === [null]) {
                continue;
            }
            $row = array_fill_keys(self::COLUMNS, '');
            foreach ($head as $i => $name) {
                if (isset($row[$name])) {
                    $row[$name] = trim((string) ($cells[$i] ?? ''));
                }
            }
            if ($row['id'] === '') {
                throw new \RuntimeException("Row $line of the catalogue CSV has no id.");
            }
            if (!isset($seen[$row['id']])) {
                $seen[$row['id']] = true;
                $this->db->insert('items', ['id' => self::key($row['id']), 'reference' => $row['id']] + array_intersect_key($row, array_flip(['title', 'url', 'description', 'date', 'updated'])));
                if (Text::isWebUrl($row['url'])) {
                    $site = preg_replace('~^(https?://[^/?#]+).*$~is', '$1', $row['url']);
                    $sites[$site] = ($sites[$site] ?? 0) + 1;
                }
            }
            $scan = $row['id'] . "\0" . $row['file'];
            if ($row['file'] !== '' && !isset($seen[$scan])) {
                $seen[$scan] = true;
                $this->db->insert('files', [
                    'id' => substr(hash('sha256', $scan), 0, 16),
                    'item_id' => self::key($row['id']),
                    'place' => $row['file'],
                    'title' => $row['file_title'] !== '' ? $row['file_title'] : basename($row['file']),
                    'mime' => $row['mime'] !== '' ? $row['mime'] : (self::TYPES[strtolower(pathinfo(parse_url($row['file'], PHP_URL_PATH) ?: '', PATHINFO_EXTENSION))] ?? 'application/octet-stream'),
                    'body' => $row['text'],
                    'layout' => $row['layout'],
                ]);
            }
        }
        fclose($in);
        arsort($sites);
        return array_slice(array_keys($sites), 0, 20);
    }

    /** An id that is safe inside an address. Servers often refuse a slash there, and many catalogue numbers have one. */
    private static function key(string $reference): string
    {
        return preg_match('/^[A-Za-z0-9._~:-]{1,100}$/', $reference) === 1 && trim($reference, '.') !== '' ? $reference : substr(hash('sha256', $reference), 0, 20);
    }

    public function items(?string $after, int $limit, string $search, string $updatedSince): array
    {
        $where = 'n > ?';
        $args = [(int) $after];
        if ($updatedSince !== '') {
            $where .= ' AND updated >= ?';
            $args[] = $updatedSince;
        }
        foreach (Text::terms($search) as $word) {
            $where .= ' AND (title LIKE ? OR description LIKE ? OR id IN (SELECT item_id FROM {files} WHERE body LIKE ?))';
            array_push($args, "%$word%", "%$word%", "%$word%");
        }
        $rows = $this->db->rows("SELECT * FROM {items} WHERE $where ORDER BY n LIMIT " . ($limit + 1), $args);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        return ['items' => array_map($this->build(...), $rows), 'next' => $more ? (string) end($rows)['n'] : null];
    }

    public function item(string $id): ?array
    {
        $row = $this->db->row('SELECT * FROM {items} WHERE id = ? OR reference = ?', [$id, $id]);
        return $row !== null ? $this->build($row) : null;
    }

    public function findByUrl(string $url): ?array
    {
        $url = rtrim(preg_replace('/#.*$/', '', $url), '/');
        foreach ([$url, "$url/", preg_replace('/^http:/', 'https:', $url), preg_replace('/^https:/', 'http:', $url)] as $try) {
            $row = $this->db->row('SELECT * FROM {items} WHERE url = ?', [$try])
                ?? $this->db->row('SELECT i.* FROM {items} i JOIN {files} f ON f.item_id = i.id WHERE f.place = ?', [$try]);
            if ($row !== null) {
                return $this->build($row);
            }
        }
        return null;
    }

    public function locate(string $fileId): ?array
    {
        $file = $this->db->row('SELECT place, mime FROM {files} WHERE id = ?', [$fileId]);
        if ($file === null) {
            return null;
        }
        if (Text::isWebUrl($file['place'])) {
            return ['redirect' => $file['place']];
        }
        $path = $this->inside($file['place']);
        return $path === null ? null : ['path' => $path, 'mime' => $file['mime']];
    }

    public function layout(string $fileId): ?string
    {
        $place = $this->db->row('SELECT layout FROM {files} WHERE id = ?', [$fileId])['layout'] ?? '';
        $path = $place === '' ? null : $this->inside($place);
        return $path === null ? null : ((string) file_get_contents($path) ?: null);
    }

    private function inside(string $place): ?string
    {
        $folder = realpath($this->folder);
        $path = realpath($this->folder . '/' . $place);
        // The path must stay inside the scans folder, also after links are followed.
        return $folder !== false && $path !== false && str_starts_with($path, $folder . DIRECTORY_SEPARATOR) && is_file($path) ? $path : null;
    }

    private function build(array $row): array
    {
        $files = array_map(fn (array $f): array => [
            'id' => $f['id'],
            'title' => $f['title'],
            'mime' => $f['mime'],
            'url' => Text::isWebUrl($f['place']) ? $f['place'] : $this->filesUrl . rawurlencode($f['id']),
            'text' => $f['body'],
        ] + ($f['layout'] !== '' ? ['layout' => true] : []), $this->db->rows('SELECT * FROM {files} WHERE item_id = ? ORDER BY n', [$row['id']]));
        return [
            'id' => $row['id'],
            'reference' => $row['reference'],
            'title' => $row['title'],
            'url' => $row['url'],
            'description' => $row['description'],
            'date' => $row['date'],
            'updated' => $row['updated'],
            'files' => $files,
        ];
    }
}
