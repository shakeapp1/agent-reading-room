<?php
declare(strict_types=1);

namespace ReadingRoom;

/** Reads an archive's catalogue through OAI-PMH 2.0, or IIIF Presentation 2 and 3. */
final class Harvest
{
    /**
     * @param int $pause seconds between requests, to spare the archive's server
     * @param string $layouts folder for the ALTO and PAGE files that IIIF manifests link to. Without it they are left out.
     */
    public function __construct(private readonly int $pause = 1, private readonly string $layouts = '')
    {
    }

    /**
     * @param string $manifests address of each item's IIIF manifest, where {id} is the last part of its OAI identifier.
     *                          OAI-PMH describes items, and the manifest adds their scans.
     * @return \Generator<array>
     */
    public function oai(string $address, string $prefix, string $set, string $manifests = ''): \Generator
    {
        $query = ['verb' => 'ListRecords', 'metadataPrefix' => $prefix] + ($set !== '' ? ['set' => $set] : []);
        $join = str_contains($address, '?') ? '&' : '?';
        do {
            $xml = simplexml_load_string($this->get($address . $join . http_build_query($query)), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($xml === false) {
                throw new \RuntimeException('The answer is not XML. Is this the OAI-PMH address?');
            }
            $xml->registerXPathNamespace('o', 'http://www.openarchives.org/OAI/2.0/');
            $error = $xml->xpath('/o:OAI-PMH/o:error')[0] ?? null;
            if ($error !== null) {
                throw new \RuntimeException("The archive answered: {$error['code']} $error");
            }
            foreach ($xml->xpath('//o:record') as $record) {
                $item = $this->oaiItem($record);
                if ($item === null) {
                    continue;
                }
                if ($manifests !== '') {
                    $id = preg_replace('/^.*:/', '', $item['id']);
                    try {
                        $data = json_decode($this->get(str_replace('{id}', rawurlencode($id), $manifests)), true);
                        $item['files'] = is_array($data) ? $this->manifest($data, '')['files'] : $item['files'];
                    } catch (\RuntimeException $e) {
                        fwrite(STDERR, "No scans for {$item['id']}: {$e->getMessage()}\n");
                    }
                }
                yield $item;
            }
            $token = trim((string) ($xml->xpath('//o:resumptionToken')[0] ?? ''));
            $query = ['verb' => 'ListRecords', 'resumptionToken' => $token];
        } while ($token !== '');
    }

    private function oaiItem(\SimpleXMLElement $record): ?array
    {
        $header = $record->children('http://www.openarchives.org/OAI/2.0/')->header;
        if ((string) $header->attributes()['status'] === 'deleted') {
            return null;
        }
        $record->registerXPathNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $dc = static fn (string $name): array => array_values(array_filter(array_map(static fn ($v): string => trim((string) $v), $record->xpath(".//dc:$name"))));
        $links = array_values(array_filter(array_merge($dc('identifier'), $dc('relation')), Text::isWebUrl(...)));
        $scans = array_values(array_filter($links, static fn (string $l): bool => preg_match('/\.(jpe?g|png|gif|webp|tiff?|jp2|pdf)$/i', (string) parse_url($l, PHP_URL_PATH)) === 1));
        $pages = array_values(array_diff($links, $scans));
        $id = trim((string) $header->identifier);
        return [
            'id' => $id,
            'title' => $dc('title')[0] ?? $id,
            'url' => $pages[0] ?? $links[0] ?? '',
            'description' => implode("\n", $dc('description')),
            'date' => $dc('date')[0] ?? '',
            'updated' => trim((string) $header->datestamp),
            'files' => array_map(static fn (string $l): array => ['file' => $l], $scans),
        ];
    }

    /** @return \Generator<array> */
    public function iiif(string $address): \Generator
    {
        $seen = [];
        $todo = [$address];
        while ($todo !== []) {
            $url = array_shift($todo);
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $data = json_decode($this->get($url), true);
            if (!is_array($data)) {
                throw new \RuntimeException("$url is not a IIIF document.");
            }
            if (in_array($data['type'] ?? $data['@type'] ?? '', ['Manifest', 'sc:Manifest'], true)) {
                yield $this->manifest($data, $url);
                continue;
            }
            foreach (['items', 'members', 'manifests', 'collections'] as $list) {
                foreach ($data[$list] ?? [] as $entry) {
                    $todo[] = $entry['id'] ?? $entry['@id'] ?? '';
                }
            }
            // Large collections are given in pages.
            foreach (['first', 'next'] as $page) {
                $todo[] = is_array($data[$page] ?? null) ? ($data[$page]['id'] ?? $data[$page]['@id'] ?? '') : ($data[$page] ?? '');
            }
            $todo = array_values(array_filter($todo, Text::isWebUrl(...)));
        }
    }

    private function manifest(array $m, string $url): array
    {
        $files = [];
        $canvases = isset($m['sequences']) ? ($m['sequences'][0]['canvases'] ?? []) : ($m['items'] ?? []);
        foreach ($canvases as $i => $canvas) {
            $image = isset($m['sequences']) ? ($canvas['images'][0]['resource'] ?? []) : ($canvas['items'][0]['items'][0]['body'] ?? []);
            $image = $image['items'][0] ?? $image['default'] ?? $image; // A choice of several images: the first.
            $link = $image['id'] ?? $image['@id'] ?? '';
            if (Text::isWebUrl($link)) {
                $files[] = ['file' => $link, 'file_title' => $this->words($canvas['label'] ?? '') ?: (string) ($i + 1), 'mime' => $image['format'] ?? 'image/jpeg'] + $this->lines($canvas);
            }
        }
        $page = $m['homepage'] ?? $m['related'] ?? null;
        $page = is_array($page) ? ($page['id'] ?? $page['@id'] ?? $page[0]['id'] ?? $page[0]['@id'] ?? $page[0] ?? null) : $page;
        return [
            'id' => $m['id'] ?? $m['@id'] ?? $url,
            'title' => $this->words($m['label'] ?? '') ?: $url,
            'url' => is_string($page) ? $page : $url,
            'description' => $this->words($m['summary'] ?? $m['description'] ?? ''),
            'date' => (string) ($m['navDate'] ?? ''),
            'updated' => '',
            'files' => $files,
        ];
    }

    /** The text of a page and the file that says where its lines are, when the manifest links to one. */
    private function lines(array $canvas): array
    {
        if ($this->layouts === '') {
            return [];
        }
        foreach (['rendering', 'seeAlso'] as $name) {
            $links = $canvas[$name] ?? [];
            foreach (is_array($links) && array_is_list($links) ? $links : [$links] as $link) {
                $url = is_array($link) ? ($link['id'] ?? $link['@id'] ?? '') : '';
                $about = is_array($link) ? strtolower(json_encode([$link['profile'] ?? '', $link['format'] ?? '', $link['label'] ?? '', $url], JSON_UNESCAPED_SLASHES)) : '';
                if (!Text::isWebUrl($url) || preg_match('~\balto\b|primaresearch|pagecontent|page[ -]?xml~', $about) !== 1) {
                    continue;
                }
                $name = substr(hash('sha256', $url), 0, 20) . '.xml';
                $path = "{$this->layouts}/$name";
                try {
                    // A file that was already fetched is not asked for again.
                    $xml = is_file($path) ? (string) file_get_contents($path) : $this->get($url);
                } catch (\RuntimeException $e) {
                    fwrite(STDERR, "No lines for a page: {$e->getMessage()}\n");
                    continue;
                }
                $layout = Layout::read($xml);
                if ($layout !== null) {
                    is_file($path) || file_put_contents($path, $xml);
                    return ['text' => $layout->plain(), 'layout' => basename($this->layouts) . "/$name"];
                }
            }
        }
        return [];
    }

    /** IIIF texts are a string, a list, or lists by language. */
    private function words(mixed $label): string
    {
        while (is_array($label)) {
            $label = $label['@value'] ?? reset($label);
        }
        return trim(strip_tags((string) $label));
    }

    private function get(string $url): string
    {
        static $asked = false;
        for ($try = 1;; $try++) {
            if ($asked) {
                sleep($this->pause);
            }
            $asked = true;
            $body = @file_get_contents($url, false, stream_context_create(['http' => [
                'timeout' => 60, 'ignore_errors' => true,
                'header' => "User-Agent: agent-reading-room/" . Room::VERSION . "\r\nAccept: */*\r\n",
            ]]));
            $headers = $http_response_header ?? [];
            $status = 0;
            $wait = 0;
            foreach ($headers as $line) {
                if (preg_match('~^HTTP/\S+ (\d+)~', $line, $m) === 1) {
                    $status = (int) $m[1];
                } elseif (preg_match('/^Retry-After: (\d+)/i', $line, $m) === 1) {
                    $wait = (int) $m[1];
                }
            }
            if ($body !== false && $status === 200) {
                return $body;
            }
            if (!in_array($status, [429, 503], true) || $try === 5 || $wait > 600) {
                throw new \RuntimeException($status === 0 ? "Cannot reach $url" : "$url answered $status");
            }
            sleep(max($wait, 5));
        }
    }
}
