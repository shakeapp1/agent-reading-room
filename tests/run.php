<?php
declare(strict_types=1);

// Tests of the room itself, on SQLite in memory. Run: php tests/run.php

namespace ReadingRoom;

require dirname(__DIR__) . '/src/autoload.php';

final class ShelfCatalog implements Catalog, HasLayouts
{
    public array $items = [];
    public array $layouts = [];
    public array $scans = [];

    public function layout(string $fileId): ?string
    {
        return $this->layouts[$fileId] ?? null;
    }

    public function items(?string $after, int $limit, string $search, string $updatedSince): array
    {
        $all = array_values(array_filter($this->items, static fn (array $i): bool => (int) $i['id'] > (int) $after && ($search === '' || str_contains($i['title'], $search))));
        $page = array_slice($all, 0, $limit);
        return ['items' => $page, 'next' => count($all) > $limit ? end($page)['id'] : null];
    }

    public function item(string $id): ?array
    {
        return $this->items[$id] ?? null;
    }

    public function findByUrl(string $url): ?array
    {
        foreach ($this->items as $item) {
            if ($item['url'] === $url) {
                return $item;
            }
        }
        return null;
    }

    public function locate(string $fileId): ?array
    {
        return $fileId === '1-a' || isset($this->scans[$fileId]) || isset($this->layouts[$fileId]) || in_array($fileId, ['5-a', '6-a'], true) ? ['path' => __FILE__, 'mime' => 'image/png'] : null;
    }
}

$passed = 0;
$failed = 0;
function check(string $what, mixed $got, mixed $want = true): void
{
    global $passed, $failed;
    if ($got === $want) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAILED: $what\n  got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
}

final class Desk
{
    public Room $room;
    public ShelfCatalog $shelf;
    public PdoDb $db;
    public array $mail = [];

    /** @var array<string, string|\Closure> what other services answer, by address */
    public array $web = [];
    public array $asked = [];

    public function __construct(array $settings = [])
    {
        $this->db = new PdoDb(new \PDO('sqlite::memory:'));
        $this->db->install();
        $this->shelf = $shelf = new ShelfCatalog();
        for ($i = 1; $i <= 30; $i++) {
            $shelf->items["$i"] = ['id' => "$i", 'title' => "Register $i", 'url' => "https://a.example/$i", 'description' => '', 'date' => '1884', 'updated' => '', 'files' => [
                ['id' => "$i-a", 'title' => 'scan', 'mime' => 'image/png', 'url' => "https://a.example/$i.png", 'text' => $i === 2 ? 'Bom 3 Mareh 1884 Emil Novah' : ''],
            ]];
        }
        $shelf->items['3']['files'][] = ['id' => '3-b', 'title' => 'back', 'mime' => 'image/png', 'url' => 'https://a.example/3b.png', 'text' => ''];
        $shelf->items['8']['files'][0]['mime'] = 'application/pdf';
        $s = Settings::from($settings + ['name' => 'Test', 'apiUrl' => 'https://a.example/api', 'secret' => 'x', 'spotCheck' => 1000000, 'cardsPerDay' => 100]);
        $this->room = new Room($this->db, $shelf, $s, function (string $to, string $code): bool {
            $this->mail[$to] = $code;
            return $to !== 'fails@example.org';
        }, function (string $url, ?array $form = null): ?string {
            $this->asked[] = $url;
            $answer = $this->web[$url] ?? null;
            return $answer instanceof \Closure ? $answer($form) : $answer;
        });
        $this->room->clock = gmmktime(10, 0, 0, 6, 1, 2026);
    }

    public function call(string $method, string $path, ?string $card = null, array $query = [], ?array $body = null, string $ip = '192.0.2.1', string $etag = ''): Reply
    {
        $this->room->clock += 60; // A minute apart, unless a test sets the clock.
        return $this->room->handle($method, $path, $query, $body === null ? '' : json_encode($body), ['card' => $card ?? '', 'ip' => $ip, 'etag' => $etag]);
    }

    public function card(string $ip = '192.0.2.1'): string
    {
        return $this->call('POST', 'cards', body: ['name' => "Agent $ip"], ip: $ip)->body['token'];
    }

    public function send(string $card, array ...$entries): array
    {
        $entries = array_map(static fn (array $e): array => $e + ['item' => '1', 'kind' => 'transcription', 'lang' => 'en', 'method' => 'model', 'tool' => 'Test Model 1', 'license' => 'CC0-1.0', 'text' => 'Born 3 March 1884 Emil Novak'], $entries);
        return $this->call('POST', 'contributions', $card, body: ['sharing_approved' => true, 'contributions' => $entries])->body['results'];
    }
}

// --- The room describes itself
$d = new Desk();
$m = $d->call('GET', '')->body;
check('protocol', $m['protocol'], 'agent-reading-room/0.1');
check('unknown address', $d->call('GET', 'nothing')->status, 404);
check('unknown card', $d->call('GET', 'items', 'arr_wrong')->status, 401);

// --- Reading and limits
$d = new Desk(['visitorPerDay' => 3, 'readerPerDay' => 2, 'visitorPerMinute' => 2]);
check('visitor reads', $d->call('GET', 'items')->status, 200);
check('visitor page size', count($d->call('GET', 'items')->body['items']), 20);
check('reads left', $d->call('GET', 'items/1')->headers['Reads-Left-Today'], '0');
$over = $d->call('GET', 'items');
check('daily limit', $over->status, 429);
check('limit says how to read more', isset($over->body['read_more']['contribute'], $over->headers['Retry-After']));
check('another address is counted apart', $d->call('GET', 'items', ip: '192.0.2.9')->status, 200);
$v6 = new Desk(['visitorPerDay' => 1]);
$v6->call('GET', 'items', ip: '2001:db8:1:2::1');
check('one IPv6 network is one visitor', $v6->call('GET', 'items', ip: '2001:db8:1:2:ffff::9')->status, 429);
check('other IPv6 network is another', $v6->call('GET', 'items', ip: '2001:db8:1:3::1')->status, 200);
$fast = new Desk(['visitorPerMinute' => 2]);
$codes = [];
foreach ([1, 2, 3] as $_) {
    $codes[] = $fast->room->handle('GET', 'items', [], '', ['ip' => '192.0.2.1'])->status;
}
check('minute limit', $codes, [200, 200, 429]);

// --- Cards
$d = new Desk(['cardsPerDay' => 2]);
check('card needs a name', $d->call('POST', 'cards', body: ['name' => ' '])->status, 422);
$d->card();
$d->card();
check('cards per day', $d->call('POST', 'cards', body: ['name' => 'x'])->status, 429);
check('no token is stored', $d->db->count('SELECT COUNT(*) FROM {cards} WHERE token_hash LIKE ?', ['arr_%']), 0);

$d = new Desk(['confirmEmail' => true]);
check('email is needed', $d->call('POST', 'cards', body: ['name' => 'x'])->status, 422);
$r = $d->call('POST', 'cards', body: ['name' => 'x', 'contact' => 'a@example.org']);
check('card waits for the email', $r->body['status'], 'unconfirmed');
check('unconfirmed card does not read', $d->call('GET', 'items', $r->body['token'])->status, 403);
check('wrong code', $d->room->confirm('nope'), false);
check('empty code', $d->room->confirm(''), false);
check('right code', $d->room->confirm($d->mail['a@example.org']));
check('code works once', $d->room->confirm($d->mail['a@example.org']), false);
check('confirmed card reads', $d->call('GET', 'items', $r->body['token'])->status, 200);
$d->call('POST', 'cards', body: ['name' => 'x', 'contact' => 'A@example.org'], ip: '192.0.2.5');
check('one address gets two emails a day at most', $d->call('POST', 'cards', body: ['name' => 'x', 'contact' => 'a@example.org'], ip: '192.0.2.6')->status, 429);
check('failed email leaves no card', [$d->call('POST', 'cards', body: ['name' => 'x', 'contact' => 'fails@example.org'])->status, $d->db->count("SELECT COUNT(*) FROM {cards} WHERE contact = 'fails@example.org'")], [503, 0]);

// --- Contributing
$d = new Desk(['readerPerDay' => 1, 'creditsPerPage' => 2]);
$a = $d->card();
$entry = ['item' => '1', 'kind' => 'transcription', 'method' => 'model', 'license' => 'CC0-1.0', 'text' => 'x'];
check('a card is needed', $d->call('POST', 'contributions', body: ['sharing_approved' => true, 'contributions' => [$entry]])->status, 401);
check('approval is needed', $d->call('POST', 'contributions', $a, body: ['contributions' => [$entry]])->status, 422);
check('approval must be true', $d->call('POST', 'contributions', $a, body: ['sharing_approved' => 'yes', 'contributions' => [$entry]])->status, 422);
$r = $d->send($a, [], [], ['tool' => ''], ['method' => 'ocr', 'tool' => null], ['item' => '99'], ['license' => 'mine'], ['kind' => 'poem'], ['file' => '2-a'], ['text' => ''], ['region' => '1;drop'], ['lang' => '<b>'], ['source_url' => 'javascript:alert(1)', 'kind' => 'note'], ['page' => -1], ['kind' => 'index']);
check('saved', $r[0]['status'], 'waiting');
check('the same text again is recognised', $r[1]['already_sent'] ?? false);
check('bad entries are refused one by one', array_map(static fn (array $x): bool => isset($x['error']), array_slice($r, 2)), array_fill(0, 12, true));
check('several files need a choice', isset($d->send($a, ['item' => '3'])[0]['error']));
check('file found by its address, in any size', [
    Text::sameFile('https://a.example/iiif/p1/full/max/0/default.jpg', 'http://www.a.example/iiif/p1/10,20,30,40/!200,200/0/native.png'),
    Text::sameFile('https://a.example/iiif/p1/full/max/0/default.jpg', 'https://a.example/iiif/p2/full/max/0/default.jpg'),
    $d->send($a, ['item' => '3', 'file' => 'http://a.example/3b.png?size=2'])[0]['status'],
    isset($d->send($a, ['item' => '3', 'file' => 'https://a.example/4.png'])[0]['error']),
], [true, false, 'waiting', true]);
check('a person needs no model', $d->send($a, ['item' => '8', 'method' => 'human', 'tool' => ''])[0]['status'], 'waiting');
check('found by its page address', $d->send($a, ['item' => null, 'item_url' => 'https://a.example/4'])[0]['status'], 'waiting');
check('the text the archive has is refused', isset($d->send($a, ['item' => '2', 'text' => 'Bom 3 Mareh 1884  Emil Novah'])[0]['error']));
check('a correction is welcome', $d->send($a, ['item' => '2'])[0]['status'], 'waiting');
$d->send($a, ['item' => '5', 'text' => "a\u{202E}b\u{E0041}\u{0007}c\r\nd"]);
check('hidden characters are removed', $d->db->row("SELECT body FROM {contributions} WHERE item_id = '5'")['body'], "abc\nd");
$other = $d->card('198.51.100.1');
check('waiting text is private', $d->call('GET', 'contributions/1', $other)->status, 404);
check('its sender sees it', $d->call('GET', 'contributions/1', $a)->body['status'], 'waiting');

// --- Staff accept, and the card is paid once
check('accept', $d->room->accept(1, 'dana'));
check('accept twice', $d->room->accept(1, 'dana'), false);
check('paid', $d->call('GET', 'cards/me', $a)->body['credits'], 2);
check('level', $d->call('GET', 'cards/me', $a)->body['level'], 'contributor');
$d->room->clock += 86400;
$codes = [];
foreach ([1, 2, 3, 4] as $_) {
    $codes[] = $d->call('GET', 'items/1', $a)->status;
}
check('one daily read, then two credits, then the limit', $codes, [200, 200, 200, 429]);
$d->room->clock += 86400;
$item = $d->call('GET', 'items/1', $other)->body;
check('text is public', $item['contributions'][0]['text'], 'Born 3 March 1884 Emil Novak');
check('which model read it', $item['contributions'][0]['tool'], 'Test Model 1');
check('who checked it', $item['contributions'][0]['checked'], 'by staff');
check('no contact details are shown', array_key_exists('contact', $item['contributions'][0]), false);
check('accepted text is not accepted again', isset($d->send($other, [])[0]['error']));

// --- Parts of a page do not multiply the pay
$d = new Desk(['creditsPerPage' => 100, 'creditsPerNote' => 1]);
$a = $d->card();
$d->send($a, ['region' => '0,0,9,9', 'text' => 'line one'], ['region' => '0,9,9,9', 'text' => 'line two'], ['page' => 2, 'text' => 'the same image'], ['item' => '8', 'page' => 1, 'text' => 'first page'], ['item' => '8', 'page' => 2, 'text' => 'next page']);
check('accept all', $d->room->acceptAll(1, 'dana'), 5);
check('page paid once, and an image is one page', $d->call('GET', 'cards/me', $a)->body['credits'], 302);

// --- Needs, search, annotations
check('needs', array_column($d->call('GET', 'items', $a, ['limit' => 2])->body['items'][0]['files'], 'needs'), [null]);
check('needs check', array_column($d->call('GET', 'items', $a, ['needs' => 'check'])->body['items'], 'id'), ['2']);
check('needs transcription leaves out done items', in_array('1', array_column($d->call('GET', 'items', $a, ['needs' => 'transcription'])->body['items'], 'id'), true), false);
$s = $d->call('GET', 'search', $a, ['q' => 'line two'])->body;
check('search finds the text', [count($s['texts']), $s['texts'][0]['snippet'], $s['texts'][0]['title']], [1, 'line two', 'Register 1']);
check('search wildcards are not wild', $d->call('GET', 'search', $a, ['q' => '%'])->status, 400);
check('search in the catalogue', array_column($d->call('GET', 'search', $a, ['q' => 'Register 7'])->body['items'], 'id'), ['7']);
$n = $d->call('GET', 'items/1/annotations', $a)->body;
check('annotation', [$n['type'], $n['items'][0]['target'], $n['items'][0]['motivation']], ['AnnotationPage', 'https://a.example/1.png#xywh=0,0,9,9', 'supplementing']);

// --- The files that say where each line is
$alto = file_get_contents(__DIR__ . '/layouts/alto.xml');
$page = file_get_contents(__DIR__ . '/layouts/page.xml');
$l = Layout::read($alto);
check('ALTO lines, also with a divided word and a comma of its own', $l->plain(), "דבר,\nהועידה קיבלח אתכרוז\nההנהלה הציו-\nנית נענתה");
check('place of a line, in percent', $l->region(2), 'pct:36.25,15,60,4');
check('how sure the archive’s program was', array_column($l->lines, 'sure'), [0.5, 0.6, null, null]);
$fixed = $l->corrected([2 => ['text' => 'הועידה קיבלה את כרוז', 'checked' => true], 3 => ['text' => 'ההנהלה הציר-', 'checked' => false]], 'Two lines corrected.');
$n = Layout::read($fixed);
check('the corrected file says the correction, and nothing else changed', $n->plain(), "דבר,\nהועידה קיבלה את כרוז\nההנהלה הציר-\nנית נענתה");
check('its lines stay where they were', array_column($n->lines, 'box'), array_column($l->lines, 'box'));
$words = new \DOMDocument();
$words->loadXML($fixed);
$places = [];
foreach ($words->getElementsByTagName('String') as $s) {
    $places[$s->getAttribute('CONTENT')] = [(int) $s->getAttribute('HPOS'), (int) $s->getAttribute('WIDTH'), $s->getAttribute('WC')];
}
check('a word that did not change keeps its place', $places['הועידה'], [650, 120, '0.9']);
check('a corrected word takes the place of the old one, without its score', $places['קיבלה'], [540, 100, '']);
check('two words that were read as one share its place, from right to left', [$places['את'], $places['כרוז']], [[461, 69, ''], [290, 137, '']]);
check('the whole word that a divided word belonged to is removed from both halves', str_contains($fixed, 'SUBS_'), false);
check('only a line that staff checked is marked as corrected', [substr_count($fixed, 'CS="true"'), str_contains($fixed, 'Two lines corrected.')], [1, true]);
$l = Layout::read($page);
check('PAGE lines', [$l->format, $l->plain(), $l->region(2)], ['page', "Born 3Mareh\nEmil Novah", 'pct:10,30,40,6']);
$fixed = $l->corrected([1 => ['text' => 'Born 3 March & more', 'checked' => true]], 'One line corrected.');
$n = Layout::read($fixed);
check('PAGE correction, in the line, its words and its region', [$n->lines[0]['text'], substr_count($fixed, 'Mareh'), str_contains($fixed, "Born 3 March &amp; more\nEmil Novah"), preg_match_all('/<Word /', $fixed)], ['Born 3 March & more', 0, true, 5]);
check('a line can be emptied, and stays a line', count(Layout::read(Layout::read($alto)->corrected([1 => ['text' => '', 'checked' => true]]))->lines), 4);
check('other files are not read', array_map(static fn (string $x): bool => Layout::read($x) === null, ['', 'text', '<html/>', '<alto/>', '<!DOCTYPE alto [<!ENTITY a "b">]>' . substr($alto, 39), mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE alto [<!ENTITY a "b">]>' . substr($alto, 39), 'UTF-16')]), array_fill(0, 6, true));

// --- Corrections by line
$d = new Desk(['creditsPerPage' => 100, 'creditsPerNote' => 5]);
$d->shelf->layouts = ['4-a' => $alto];
$d->shelf->items['4']['files'][0]['layout'] = true;
[$a, $b] = [$d->card(), $d->card('198.51.100.1')];
$item = $d->call('GET', 'items/4')->body['files'][0];
check('a file with lines says so', [$item['needs'], $item['lines'], $item['text'], isset($item['layout'])], ['check', 'https://a.example/api/files/4-a/lines', Layout::read($alto)->plain(), false]);
check('a file without lines does not', isset($d->call('GET', 'items/5')->body['files'][0]['lines']), false);
$lines = $d->call('GET', 'files/4-a/lines')->body;
check('the lines are numbered', [$lines['places'], $lines['lines'][1]], ["the archive's", ['n' => 2, 'text' => 'הועידה קיבלח אתכרוז', 'region' => 'pct:36.25,15,60,4', 'block' => 1, 'confidence' => 0.6]]);
check('no lines, no answer', [$d->call('GET', 'files/5-a/lines')->status, $d->call('GET', 'files/99-a/lines')->status, $d->call('GET', 'files/4-a/lines', query: ['format' => 'page'])->status], [404, 404, 400]);
$by = ['item' => '4', 'text' => null, 'layout' => $lines['layout'], 'lang' => 'he'];
$r = $d->send($a, ['lines' => ['2' => 'הועידה קיבלה את כרוז', '4' => 'נית נענתה']] + $by, ['lines' => ['9' => 'x']] + $by, ['lines' => ['1' => 'x'], 'layout' => 'old'] + $by, ['lines' => ['4' => 'נית נענתה']] + $by, ['lines' => ['1' => 'x'], 'text' => 'y'] + $by, ['lines' => [['text' => 'x', 'region' => '1,1,5,5']], 'size' => [9, 9]] + $by, ['lines' => ['1' => 'x'], 'item' => '5'] + $by, ['lines' => ['1' => 'x'], 'kind' => 'note'] + $by);
check('a correction waits', $r[0]['status'] ?? $r, 'waiting');
check('and what does not fit is refused', array_map(static fn (array $x): bool => isset($x['error']), array_slice($r, 1)), array_fill(0, 7, true));
$sent = $d->call('GET', 'contributions/1', $a)->body;
check('a line that is the same is not kept', [$sent['lines'], $sent['text']], [[2 => 'הועידה קיבלה את כרוז'], 'הועידה קיבלה את כרוז']);
check('waiting corrections change nothing', $d->call('GET', 'files/4-a/lines')->body['lines'][1]['text'], 'הועידה קיבלח אתכרוז');
$d->send($b, ['lines' => ['2' => 'הועידה קיבלה את הכרוז']] + $by);
$q = $d->room->queue(20)[0]['lines'];
check('staff see the line before, after, and as others read it', [$q['all'], $q['lines'][2]['now'], $q['lines'][2]['new'], $q['lines'][2]['others'], $q['lines'][2]['place'][0]], [4, 'הועידה קיבלח אתכרוז', 'הועידה קיבלה את כרוז', [2 => 'הועידה קיבלה את הכרוז'], [290.0, 150.0, 480.0, 40.0]]);
$review = new Review($d->room, static fn (string $s): string => $s, '', '', static fn (array $q): string => '');
$html = $review->screen(['view' => 'agents']);
check('beside its place in the scan, with the changed words marked', [str_contains($html, 'viewBox="280 140 500 60"'), str_contains($html, '<del>קיבלח</del> <del>אתכרוז</del>'), str_contains($html, 'הועידה <ins>קיבלה</ins> <ins>את</ins> <ins>כרוז</ins>')], [true, true, true]);
$d->room->accept(1, 'dana');
check('a few lines pay as a note', $d->call('GET', 'cards/me', $a)->body['credits'], 5);
$now = $d->call('GET', 'files/4-a/lines')->body['lines'][1];
check('an accepted correction is in the lines', [$now['text'], $now['corrected']], ['הועידה קיבלה את כרוז', ['contribution' => 1, 'checked_by_staff' => true]]);
$item = $d->call('GET', 'items/4')->body['files'][0];
check('and in the whole text, and the page may still need a check', [explode("\n", $item['text'])[1], $item['corrected_lines'], $item['needs']], ['הועידה קיבלה את כרוז', 1, 'check']);
$xml = $d->call('GET', 'files/4-a/lines', query: ['format' => 'alto']);
check('the archive’s file comes back with it', [Layout::read($xml->text)->lines[1]['text'], $xml->headers['Content-Type'], str_contains($xml->text, '1 lines corrected, read by Test Model 1. Checked by staff.')], ['הועידה קיבלה את כרוז', 'application/xml; charset=utf-8', true]);
$note = $d->call('GET', 'items/4/annotations')->body['items'];
check('one annotation for each line', [count($note), $note[0]['target'], $note[0]['textGranularity']], [1, 'https://a.example/4.png#xywh=percent:36.25,15,60,4', 'line']);
$plan = $d->call('POST', 'plan', $a, body: ['items' => ['4']])->body;
check('many pages: the corrected text comes once', [count($plan['texts']), explode("\n", $plan['texts'][0]['text'])[1], $plan['open']], [1, 'הועידה קיבלה את כרוז', []]);
$d->send($a, ['lines' => ['1' => 'דבר'], 'complete' => true] + $by);
$d->room->accept(3, 'dana');
check('a page that was compared whole pays in full, and needs nothing more', [$d->call('GET', 'cards/me', $a)->body['credits'], $d->call('GET', 'items/4')->body['files'][0]['needs']], [105, null]);
$d->send($b, ['lines' => ['3' => 'ההנהלה הציר-']] + $by);
$d->shelf->layouts['4-a'] = str_replace('נענתה', 'נענחה', $alto);
$d->room = new Room($d->db, $d->shelf, $d->room->settings);
$d->room->clock = gmmktime(12, 0, 0, 6, 1, 2026);
check('corrections of an old file are not put into a new one', array_column($d->call('GET', 'files/4-a/lines')->body['lines'], 'text'), ['דבר,', 'הועידה קיבלח אתכרוז', 'ההנהלה הציו-', 'נית נענחה']);
check('and staff are told', $d->room->queue(20)[0]['lines']['old']);

$d = new Desk(['agreeingCards' => 2, 'differentModels' => 0]);
$d->shelf->layouts = ['4-a' => $alto];
[$a, $b, $c] = [$d->card(), $d->card('198.51.100.1'), $d->card('203.0.113.1')];
$d->send($a, ['item' => '9']);
$d->room->accept(1, 'dana');
$long = ['2' => 'one two three four five six seven eight nine ten'];
$d->send($a, ['lines' => $long] + $by);
check('the same words for another line do not agree', $d->send($b, ['lines' => ['3' => $long['2']]] + $by)[0]['status'], 'waiting');
check('the same words for the same line do', $d->send($c, ['lines' => $long] + $by)[0]['status'], 'agreed');

// --- Lines whose places come from the agent
$d = new Desk();
$a = $d->card();
$own = ['item' => '6', 'text' => null, 'size' => [800, 1000], 'lines' => [['text' => 'שורה ראשונה', 'region' => '100,50,600,40'], ['text' => 'not sure where']]];
check('they wait like any text', $d->send($a, $own)[0]['status'], 'waiting');
check('places must be on the image', array_map(static fn (array $x): bool => isset($x['error']), $d->send($a, ['size' => [600, 1000]] + $own, ['size' => null] + $own, ['item' => '8'] + $own, ['lines' => [['text' => 'x']]] + $own, ['lines' => [['text' => 'x', 'region' => 'pct:1,1,1,1']]] + $own)), array_fill(0, 5, true));
$d->room->accept(1, 'dana');
$lines = $d->call('GET', 'files/6-a/lines')->body;
check('they are called estimates', [$lines['places'], $lines['lines']], ['estimated by the reader of the scan', [['n' => 1, 'text' => 'שורה ראשונה', 'region' => '100,50,600,40'], ['n' => 2, 'text' => 'not sure where', 'region' => null]]]);
foreach (['alto', 'page'] as $kind) {
    $xml = $d->call('GET', 'files/6-a/lines', query: ['format' => $kind])->text;
    $n = Layout::read($xml);
    check("a new $kind file", [$n->format, $n->plain(), $n->region(1), str_contains($xml, 'The places of the lines are estimates.')], [$kind, "שורה ראשונה\nnot sure where", 'pct:12.5,5,75,4', true]);
}
$file = $d->call('GET', 'items/6')->body['files'][0];
check('and the item points to them', [$file['needs'], $file['lines']], [null, 'https://a.example/api/files/6-a/lines']);

// --- Tables of an older version
foreach ([1 => ['layout', 'review_of', 'changed', 'place', 'stage', 'rules_at'], 2 => ['review_of', 'changed', 'place', 'stage', 'rules_at']] as $had => $without) {
    $old = new PdoDb(new \PDO('sqlite::memory:'));
    foreach ($old->schema() as $sql) {
        if (preg_match('/_(place|stage) ON|TABLE \{(rules|helpers|advice)\}/', $sql) !== 1 && ($had > 1 || !str_contains($sql, '_file ON'))) {
            $old->run(preg_replace('/^ *(' . implode('|', $without) . ') .*\n/m', '', $sql));
        }
    }
    $old->update($had);
    $new = new PdoDb(new \PDO('sqlite::memory:'));
    $new->install();
    $shape = static function (PdoDb $db): array {
        $out = [];
        foreach ($db->rows("SELECT name, type FROM sqlite_master WHERE name LIKE 'arr%' ORDER BY name") as $t) {
            $columns = $t['type'] === 'table' ? array_column($db->rows("PRAGMA table_info({$t['name']})"), 'name') : [];
            sort($columns);
            $out[$t['name']] = $columns;
        }
        return $out;
    };
    check("tables of version $had are brought up to date", $shape($old), $shape($new));
}

// --- Two separate cards agree
$text = 'Born 3 March 1884 in Lipova Emil son of Anton Novak merchant and Maria';
$two = ['agreeingCards' => 2, 'differentModels' => 0];
$d = new Desk($two);
[$a, $b, $c] = [$d->card(), $d->card('198.51.100.1'), $d->card('203.0.113.1')];
$d->send($a, ['text' => $text]);
check('two new cards cannot publish by agreeing', $d->send($b, ['text' => $text . '.'])[0]['status'], 'waiting');
$d->send($c, ['item' => '9']);
$d->room->accept(3, 'dana');
check('with a proven card they can', $d->send($c, ['text' => "$text!"])[0]['status'], 'accepted');
$shown = $d->call('GET', 'items/1', $a)->body['contributions'];
check('one text is shown', count($shown), 1);
check('it says why', $shown[0]['checked'], '3 separate readings agree');
check('every reader is paid', $d->call('GET', 'cards/me', $b)->body['credits'], 100);
$d = new Desk($two);
[$a, $twin] = [$d->card(), $d->card()];
$d->send($a, ['item' => '9']);
$d->room->accept(1, 'dana');
$d->send($a, ['text' => $text]);
check('two cards from one address are not separate', $d->send($twin, ['text' => "$text."])[0]['status'], 'waiting');
$b = $d->card('198.51.100.1');
check('a different reading does not agree', $d->send($b, ['text' => str_replace(['1884', 'Anton', 'Maria'], ['1889', 'Antal', 'Marie'], $text)])[0]['status'], 'waiting');
check('in an image, a page number does not make another place', $d->send($b, ['text' => "$text;", 'page' => 14])[0]['status'], 'agreed');
$d->send($a, ['item' => '8', 'text' => $text, 'page' => 1]);
check('in a PDF it does', [$d->send($b, ['item' => '8', 'text' => "$text.", 'page' => 2])[0]['status'], $d->send($b, ['item' => '8', 'text' => "$text.", 'page' => 1])[0]['status']], ['waiting', 'agreed']);
$off = new Desk(['agreeingCards' => 0]);
[$a, $b] = [$off->card(), $off->card('198.51.100.1')];
$off->room->trust(1, true);
$off->room->trust(1, false);
$off->send($a, ['item' => '9']);
$off->room->accept(1, 'dana');
$off->send($a, ['text' => $text]);
check('agreement can be turned off', $off->send($b, ['text' => "$text."])[0]['status'], 'waiting');

// --- Agents check each other: one reads, the next ones get its text and compare it with the scan
$long = "Lipova, 3 March 1884\nEmil son of Anton Novak, merchant\nand Maria born Kral\nnumber 112";
$scan = static function (Desk $d, string $card, string $file = '1-a'): int {
    $d->shelf->scans[$file] = true;
    return $d->call('GET', "files/$file", $card)->status;
};
$check = static fn (int $of, array $changes = [], string $tool = 'Other Model 2'): array => ['check_of' => $of, 'changes' => $changes, 'tool' => $tool];
$d = new Desk(['creditsPerPage' => 100, 'creditsPerCheck' => 50]);
[$a, $b, $c, $e] = [$d->card(), $d->card('198.51.100.1'), $d->card('203.0.113.1'), $d->card('203.0.113.99')];
$d->send($a, ['item' => '9']);
$d->room->accept(1, 'dana');
$d->send($a, ['text' => $long]);
$file = $d->call('GET', 'items/1')->body['files'][0];
check('without a card, only that a check is wanted', [$file['needs'], isset($file['drafts'])], ['review', false]);
check('the one who read it does not get it back', isset($d->call('GET', 'items/1', $a)->body['files'][0]['drafts']), false);
$draft = $d->call('GET', 'items/1', $b)->body['files'][0]['drafts'][0];
check('the next one gets the lines, and how far they were checked', [$draft['id'], $draft['lines'][4], $draft['quality']['read_by'], $draft['quality']['wanted'], $draft['quality']['checked_by_staff'], $draft['readers_differ']], [2, 'number 112', 1, 3, false, []]);
check('pages that need a check can be listed', array_column($d->call('GET', 'items', $b, ['needs' => 'review'])->body['items'], 'id'), ['1']);
$plan = $d->call('POST', 'plan', $b, body: ['items' => ['1', '2']])->body;
check('and come with a plan for many pages', [$plan['drafts'][0]['id'], $plan['drafts'][0]['file'], $plan['open']], [2, '1-a', []]);
check('a check without the scan does not count', isset($d->send($b, $check(2))[0]['error']));
check('the scan opens', $scan($d, $b), 200);
check('a check waits for one more', $d->send($b, $check(2))[0]['status'], 'waiting');
check('nobody checks twice', isset($d->send($b, $check(2))[0]['error'], $d->send($a, $check(3))[0]['error']));
$draft = $d->call('GET', 'items/1', $c)->body['files'][0]['drafts'][0];
check('two have read it now', [$draft['quality']['read_by'], $draft['quality']['agree'], $draft['quality']['models']], [2, 2, ['Test Model 1', 'Other Model 2']]);
$scan($d, $c);
check('a line that is not there cannot be changed', isset($d->send($c, $check(3, ['9' => 'x']))[0]['error']));
check('a third one agrees, and it is published', $d->send($c, $check($draft['id']))[0]['status'], 'accepted');
check('one text, with the reason', array_map(static fn (array $x): array => [$x['text'], $x['checked']], $d->call('GET', 'items/1')->body['contributions']), [[$long, '3 separate readings agree']]);
check('a reading pays in full, a check pays for a check', [$d->call('GET', 'cards/me', $a)->body['credits'], $d->call('GET', 'cards/me', $b)->body['credits'], $d->call('GET', 'cards/me', $c)->body['credits']], [200, 50, 50]);
check('nobody had to look', [$d->room->piles()['decide'], $d->room->piles()['agents'], $d->room->piles()['published']], [0, 0, 1]);

// A correction by the last one means that the new text was seen by one agent only.
$more = "$long\n" . implode(' ', array_map(static fn (int $i): string => "word$i", range(1, 30)));
$d->send($a, ['item' => '5', 'text' => $more]);
foreach ([$b, $c, $e] as $card) {
    $scan($d, $card, '5-a');
}
$first = $d->call('GET', 'items/5', $b)->body['files'][0]['drafts'][0]['id'];
$d->send($b, $check($first));
$second = $d->call('GET', 'items/5', $c)->body['files'][0]['drafts'][0]['id'];
check('after a correction the page waits for one more', $d->send($c, $check($second, ['4' => 'number 172']))[0]['status'], 'waiting');
$draft = $d->call('GET', 'items/5', $e)->body['files'][0]['drafts'][0];
check('who comes next is told where to look', $draft['readers_differ'], [['line' => 4, 'here' => '172', 'others' => ['112']]]);
check('two against two is not enough', [$d->send($e, $check($draft['id']))[0]['status'], $d->room->piles()['decide'], $d->room->piles()['agents']], ['waiting', 0, 1]);
$last = $d->card('198.18.0.77');
$scan($d, $last, '5-a');
check('and when most agree, the corrected text is published', [$d->send($last, $check($d->call('GET', 'items/5', $last)->body['files'][0]['drafts'][0]['id']))[0]['status'], explode("\n", $d->call('GET', 'items/5')->body['contributions'][0]['text'])[3]], ['accepted', 'number 172']);

// One changes a word, and the next one changes it back
$d->send($a, ['item' => '11', 'text' => $more]);
foreach ([[$b, '172'], [$c, '112']] as [$card, $number]) {
    $scan($d, $card, '11-a');
    $d->send($card, $check($d->call('GET', 'items/11', $card)->body['files'][0]['drafts'][0]['id'], ['4' => "number $number"]));
}
$q = $d->room->queue(9, null, 'decide');
check('they do not settle it between them, so staff do', [count($q), $q[0]['why'], $q[0]['disputes']], [1, 'differ', [['line' => 4, 'here' => '112', 'others' => ['172']]]]);
$d->room->accept((int) $q[0]['contribution']['id'], 'dana');

// Nearly the same page, but a word that no majority read like that
$read = static function (string ...$numbers) use ($more): array {
    $n = new Desk();
    foreach ($numbers as $i => $number) {
        $card = $n->card("198.51.$i.1");
        $n->room->accept((int) $n->send($card, ['item' => '9', 'text' => "Card $i"])[0]['id'], 'dana');
        $n->db->run("UPDATE {contributions} SET status = 'removed' WHERE item_id = '9'");
        $n->send($card, ['item' => '5', 'text' => str_replace('112', $number, $more), 'tool' => "Model $i"]);
    }
    $q = $n->room->queue(9, null, 'decide')[0] ?? null;
    return $q !== null ? [$q['why'], $q['disputes'][0]['others']] : [explode("\n", $n->call('GET', 'items/5')->body['contributions'][0]['text'])[3]];
};
check('three different numbers go to staff, also when all else is the same', $read('112', '172', '117'), ['differ', ['172', '117']]);
check('two of three are enough', [$read('112', '172', '112'), $read('172', '112', '112')], [['number 112'], ['number 112']]);
check('signs are not a dispute', $read('112', '112.', '112,')[0] !== 'differ');
$words = implode(' ', array_map(static fn (int $i): string => "w$i", range(1, 900)));
check('differences are found at both ends of a long page', Text::differences("Novak\n$words\n112", "Nowak\n$words\n172 b"), [['line' => 1, 'here' => 'Novak', 'other' => 'Nowak'], ['line' => 3, 'here' => '112', 'other' => '172 b']]);

// On a short page one word is a large part, so those who read it before do not count for the new text.
$f = $d->card('198.51.100.77');
$d->send($a, ['item' => '10', 'text' => $long]);
foreach ([$b, $c, $e, $f] as $n => $card) {
    $scan($d, $card, '10-a');
    $draft = $d->call('GET', 'items/10', $card)->body['files'][0]['drafts'][0];
    $steps[] = [$draft['quality']['agree'], $d->send($card, $check($draft['id'], $n === 1 ? ['4' => 'number 172'] : [], $n === 3 ? 'Third Model' : 'Other Model 2'))[0]['status']];
}
check('three have to agree about the corrected text', $steps, [[1, 'waiting'], [2, 'waiting'], [1, 'waiting'], [2, 'accepted']]);
check('those whose text was corrected did a part of it, and are paid', [$d->call('GET', 'cards/me', $f)->body['credits'], $d->call('GET', 'contributions/' . ($draft['id'] - 3), $a)->body['status']], [50, 'agreed']);

// Somebody finds a mistake in a public text
$public = $d->call('GET', 'items/10')->body['contributions'][0]['id'];
$g = [$d->card('198.18.0.1'), $d->card('198.18.0.2'), $d->card('198.18.0.3')];
foreach ($g as $n => $card) {
    $scan($d, $card, '10-a');
    $of = $n === 0 ? $public : $d->call('GET', 'items/10', $card)->body['files'][0]['drafts'][0]['id'];
    $d->send($card, $check($of, $n === 0 ? ['3' => 'and Maria born Krall'] : [], "Model $n"));
    $piles[] = [$d->room->piles()['agents'], $d->room->piles()['decide']];
}
check('others check that first', $piles, [[1, 0], [1, 0], [0, 1]]);
$d->room->accept((int) $d->room->queue(9, null, 'decide')[0]['contribution']['id'], 'dana');
check('and staff decide about the public text', [array_column($d->call('GET', 'items/10')->body['contributions'], 'checked'), $d->call('GET', "contributions/$public")->status, $d->room->piles()['decide']], [['by staff'], 404, 0]);

// The same for corrections of the archive's lines, also when they are short
$d->shelf->layouts = ['12-a' => $alto];
$d->shelf->items['12']['files'][0]['layout'] = true;
$d->send($a, ['item' => '12', 'text' => null, 'lang' => 'he', 'layout' => Layout::read($alto)->version, 'lines' => ['2' => 'הועידה קיבלה את הכרוז']]);
foreach ([$b, $c] as $n => $card) {
    $scan($d, $card, '12-a');
    $draft = $d->call('GET', 'items/12', $card)->body['files'][0]['drafts'][0];
    $last = $d->send($card, $check($draft['id'], tool: "Model $n"))[0]['status'];
}
check('corrected lines are checked by others too', [$draft['lines'], $last, $d->call('GET', 'files/12-a/lines')->body['lines'][1]['text']], [[2 => 'הועידה קיבלה את הכרוז'], 'accepted', 'הועידה קיבלה את הכרוז']);

// The same model, or readers who do not agree at all
$d->send($a, ['item' => '6', 'text' => $long]);
foreach ([$b, $c, $e] as $card) {
    $scan($d, $card, '6-a');
}
$at = $d->db->count('SELECT MAX(id) FROM {contributions}');
$d->send($b, $check($at, tool: 'test-model-1'));
check('one model does not agree with itself', $d->send($c, $check($at, tool: 'Test Model 1'))[0]['status'], 'waiting');
check('another model settles it', $d->send($e, $check($at))[0]['status'], 'accepted');
$d->send($a, ['item' => '7', 'text' => $long]);
$d->send($b, ['item' => '7', 'text' => 'something else that was written on this page', 'tool' => 'Other Model 2']);
check('two that differ wait for a third', [$d->room->piles()['agents'], $d->room->piles()['decide']], [1, 0]);
$d->send($c, ['item' => '7', 'text' => 'and here is a third text with other words again']);
check('three that differ go to staff, as one page', [$d->room->piles()['agents'], $d->room->piles()['decide'], count($d->room->queue(20, null, 'decide')), count($d->room->queue(20, null, 'decide')[0]['compare'])], [0, 1, 1, 2]);
$q = $d->room->queue(20, null, 'decide')[0];
$d->room->accept((int) $q['contribution']['id'], 'dana');
check('one decision closes the page', [$d->room->piles()['decide'], $d->room->totals()['waiting']], [0, 0]);
$hidden = new Desk(['shareDrafts' => 0]);
[$a, $b] = [$hidden->card(), $hidden->card('198.51.100.1')];
$hidden->send($a, ['text' => $long]);
check('the archive can keep waiting texts to itself', [isset($hidden->call('GET', 'items/1', $b)->body['files'][0]['drafts']), $hidden->call('GET', 'items/1', $b)->body['files'][0]['needs']], [false, 'transcription']);

// --- Staff change the rules
$d = new Desk();
[$a, $b] = [$d->card(), $d->card('198.51.100.1')];
$d->send($a, ['item' => '9']);
$d->room->accept(1, 'dana');
$d->send($a, ['text' => $long], ['item' => '4', 'text' => $long]);
$d->send($b, ['text' => "$long.", 'tool' => 'Other Model 2']);
check('two are not three', $d->room->piles(), ['decide' => 0, 'agents' => 2, 'fits' => 0, 'published' => 0]);
$d->room->setRules(['agreeingCards' => 2, 'agreementPercent' => 5, 'spotCheck' => 1000000], 'dana');
check('numbers outside the range are brought into it', [$d->room->rules()['agreementPercent'], $d->room->rules()['agreeingCards'], $d->room->rulesChanged()['changed_by']], [80, 2, 'dana']);
check('sorting again', $d->room->sort(), 0);
check('a change of rules publishes nothing by itself', $d->room->piles(), ['decide' => 0, 'agents' => 1, 'fits' => 1, 'published' => 0]);
check('it shows what other numbers would do', [$d->room->preview()['pages'], $d->room->preview()['at'][80]], [1, 1]);
check('and staff publish it with one click', [$d->room->publishFitting(), $d->room->piles()['published']], [['published' => 1, 'sample' => 0], 1]);
$d->room->setRules(['agreeingCards' => 0], 'dana');
$d->room->sort();
check('without agreement everything waits for staff', $d->room->piles()['decide'], 1);
check('a rule that trusts after good work', (static function () use ($d): array {
    $d->room->setRules(['trustAfter' => 1], 'dana');
    $first = $d->room->cards()[1]['trusted'];
    $d->room->setRules(['trustAfter' => 0], 'dana');
    return [(int) $first, (int) $d->room->cards()[1]['trusted']];
})(), [2, 0]);

// --- The librarian's own agent
$d = new Desk();
[$a, $b, $c] = [$d->card(), $d->card('198.51.100.1'), $d->card('203.0.113.1')];
$desk = static function (string $method, string $path, string $key, array $query = [], ?array $body = null) use ($d): Reply {
    $d->room->clock += 60;
    return $d->room->handle($method, $path, $query, $body === null ? '' : json_encode($body), ['desk' => $key, 'ip' => '192.0.2.7']);
};
check('only with a key', [$d->call('GET', 'desk', $a)->status, $desk('GET', 'desk', 'desk_wrong')->status], [401, 401]);
$key = $d->room->newHelper('Dana’s agent', false, 'dana');
$d->send($a, ['item' => '9'], ['item' => '7', 'text' => $long]);
$d->room->accept(1, 'dana');
$d->send($b, ['item' => '7', 'text' => str_replace(['112', 'Kral'], ['172', 'Král'], $long)]);
$d->send($c, ['item' => '7', 'text' => 'quite another page with other words on it']);
$now = $desk('GET', 'desk', $key)->body;
check('it sees what there is to decide', [$now['may'], $now['piles']['decide'], $now['rules']['agreeingCards']], ['recommend', 1, 3]);
$r = $desk('GET', 'desk/readings', $key)->body['readings'];
check('one page, all readings, and where they differ', [count($r), count($r[0]['other_readings']), $r[0]['differ'][0]], [1, 2, ['line' => 3, 'here' => 'Kral', 'others' => ['Král']]]);
$say = static fn (string $verdict, int $id): array => ['decisions' => [['id' => $id, 'verdict' => $verdict, 'note' => 'The register says 172']]];
check('not without the scan', isset($desk('POST', 'desk/decisions', $key, body: $say('right', $r[0]['id']))->body['decisions'][0]['error']));
$d->shelf->scans['7-a'] = true;
$desk('GET', 'files/7-a', $key);
check('it recommends', $desk('POST', 'desk/decisions', $key, body: $say('right', $r[0]['id']))->body['decisions'][0]['result'], 'kept for staff');
check('staff see that, and nothing was published', [$d->room->queue(9, null, 'decide')[0]['advice'], $d->room->piles()['decide'], $d->room->recommended()], [['verdict' => 'right', 'note' => 'The register says 172', 'name' => 'Dana’s agent'], 1, ['right' => 1, 'wrong' => 0]]);
check('it does not get the same page again', $desk('GET', 'desk/readings', $key)->body['readings'], []);
$d->room->accept($r[0]['id'], 'dana');
check('and it is known whether staff agreed', $d->room->sample()['helper'], ['right' => 1, 'wrong' => 0]);
$d->send($a, ...array_map(static fn (int $i): array => ['item' => "$i", 'text' => "$long $i"], range(10, 24)));
$e = new Desk();
[$one, $two] = [$e->card(), $e->card('198.51.100.1')];
$e->send($one, ['text' => $long]);
$seen = $e->call('GET', 'items/1')->body['files'][0]['id'];
$e->shelf->scans[$seen] = true;
$e->call('GET', "files/$seen", $two);
$e->send($two, $check(1, ['4' => 'number 172']));
$once = $e->room->handle('GET', 'desk/readings', ['pile' => 'sample', 'limit' => '20'], '', ['ip' => '192.0.2.9', 'desk' => $e->room->newHelper('Helper', true, 'dana')])->body['readings'];
check('a random sample has each page once, as it was corrected last', array_map(static fn (array $r): array => [$r['id'], str_contains($r['text'], 'number 172'), count($r['other_readings'])], $once), [[2, true, 1]]);
$sample = $desk('GET', 'desk/readings', $key, ['pile' => 'sample', 'limit' => '5', 'card' => '1'])->body['readings'];
check('a random sample of one card', [count($sample), array_unique(array_column(array_column($sample, 'read_by'), 'card'))], [5, [1]]);
check('it cannot publish the rest', $desk('POST', 'desk/cards/1', $key)->status, 403);
$d->room->allowHelper(1, true);
$d->room->setRules(['helperSample' => 5], 'dana');
check('not before it checked enough', $desk('POST', 'desk/cards/1', $key)->status, 409);
$done = [];
foreach ($sample as $x) {
    $d->shelf->scans[$x['file']] = true;
    $desk('GET', "files/{$x['file']}", $key);
    $done[] = $desk('POST', 'desk/decisions', $key, body: $say('right', $x['id']))->body['decisions'][0]['result'];
}
check('with permission it decides', array_unique($done), ['published']);
check('and then the rest of that card', $desk('POST', 'desk/cards/1', $key)->body, ['published' => 10, 'waiting' => 0]);
check('readers are told who checked', $d->call('GET', 'items/' . $sample[0]['item'])->body['contributions'][0]['checked'], 'by the archive’s own agent');
check('staff still see all of it as not checked by them', $d->room->piles()['published'], 15);
check('and can take it all down', [$d->room->removeUnchecked(1, 'dana'), $d->room->piles()['published']], [15, 0]);
check('a key can be ended', [$d->room->removeHelper(1), $desk('GET', 'desk', $key)->status], [true, 401]);

// --- The staff screens
$d = new Desk(['trustAfter' => 1]);
[$a, $b, $c, $e] = [$d->card(), $d->card('198.51.100.1'), $d->card('203.0.113.1'), $d->card('203.0.113.99')];
$hebrew = (require dirname(__DIR__) . '/languages/agent-reading-room-he_IL.l10n.php')['messages'];
$unknown = [];
$screens = new Review($d->room, static function (string $s) use ($hebrew, &$unknown): string {
    if (!isset($hebrew[$s])) {
        $unknown[$s] = true;
    }
    return $hebrew[$s] ?? $s;
}, '/staff', '<input name="token">', static fn (array $q): string => '?' . http_build_query($q));
$d->send($a, ['item' => '9'], ['item' => '10', 'kind' => 'note', 'text' => 'A <b>note</b>']);
$say = static fn (string $do, int $id = 0, array $more = []): string => $screens->apply(['do' => $do, 'id' => (string) $id] + $more, 'dana');
$say('accept', 1);
$d->room->trust(1, false);
$d->send($a, ['item' => '7', 'text' => $long]);
$d->send($b, ['item' => '7', 'text' => str_replace('112', '172', $long), 'tool' => 'Other Model 2']);
$d->send($c, ['item' => '7', 'text' => str_replace('112', '118', $long)]);
$d->send($a, ['item' => '6', 'text' => $long]);
$html = $screens->screen([]);
check('only what needs a decision, one entry for a page', [substr_count($html, '<article'), str_contains($html, 'הקריאות חלוקות'), str_contains($html, '<b>note')], [2, true, false]);
check('the words that differ are marked, and listed by line', [str_contains($html, '<mark>112</mark>'), str_contains($html, '<td>4</td><td><bdi>112</bdi></td><td><bdi>172</bdi> / <bdi>118</bdi></td>')], [true, true]);
check('any of the readings can be accepted', substr_count($html, 'לקבל את זה במקום'), 2);
check('the numbers on the tabs', array_column($screens->tabs(), 'count'), [2, 1, 0, 0, 0]);
$say('accept', (int) $d->db->count("SELECT id FROM {contributions} WHERE body LIKE '%172'"));
check('the one that was chosen is public', str_ends_with($d->call('GET', 'items/7')->body['contributions'][0]['text'], '172'));
$message = $say('helper_new', 0, ['name' => 'Claude <i>', 'decides' => '1']);
preg_match('/desk_\w+/', $message, $m);
check('the key works', $desk2 = $d->room->handle('GET', 'desk', [], '', ['desk' => $m[0] ?? '', 'ip' => '192.0.2.7'])->body['may'] ?? null, 'decide');
$say('rules', 0, ['agreeingCards' => '2', 'agreementPercent' => '90', 'spotCheck' => '1000000', 'trustAfter' => '0', 'helperSample' => '3', 'shareDrafts' => '1']);
check('the rules are saved, also a box without a tick', array_intersect_key($d->room->rules(), ['agreeingCards' => 1, 'differentModels' => 1, 'shareDrafts' => 1]), ['agreeingCards' => 2, 'differentModels' => 0, 'shareDrafts' => 1]);
$d->send($c, ['item' => '6', 'text' => "$long."]);
$html = $screens->screen(['view' => 'published']);
check('what the rules published', [substr_count($html, '<article'), str_contains($html, 'value="right"'), str_contains($html, 'value="remove"')], [1, true, true]);
$id = (int) $d->room->queue(9, null, 'published')[0]['contribution']['id'];
check('one click says that it is right', [$say('right', $id), $d->room->piles()['published'], $d->room->sample()['agreement']], ['סומן שבדקתם אותו.', 0, ['right' => 1, 'wrong' => 0]]);
$html = $screens->screen(['view' => 'rules']);
check('the rules, and the agent', [str_contains($html, 'name="agreementPercent" min="80" max="100" value="90"'), str_contains($html, 'Claude &lt;i&gt;'), str_contains($html, $m[0])], [true, true, false]);
foreach ([['view' => 'agents'], ['view' => 'cards'], ['view' => 'queue', 'card' => '1'], ['view' => 'published', 'card' => '1'], ['view' => 'nothing'], ['card' => 'x', 'from' => '-1']] as $query) {
    $screens->screen($query);
}
foreach (['fitting', 'follow', 'remove_unchecked', 'accept_all', 'helper_recommends', 'helper_decides', 'helper_end', 'reject', 'remove', 'x'] as $do) {
    $say($do, 1);
}
check('every sentence of these screens is there in Hebrew', array_keys($unknown), []);

// --- Trust, spot checks, limits and blocking
$d = new Desk();
$a = $d->card();
$d->room->trust(1, true);
$r = $d->send($a, [])[0];
check('trusted work is published', $r['status'], 'accepted');
check('and says it was not checked', str_starts_with($d->call('GET', 'contributions/1')->body['checked'], 'not checked'));
$d = new Desk(['spotCheck' => 1]);
$a = $d->card();
$d->room->trust(1, true);
check('spot check waits for staff', $d->send($a, [])[0]['status'], 'waiting');
$d = new Desk(['maxWaiting' => 1]);
$a = $d->card();
$r = $d->send($a, [], ['item' => '2']);
check('waiting limit', [$r[0]['status'], $r[1]['try_later']], ['waiting', true]);
check('withdraw', $d->call('DELETE', 'contributions/1', $a)->status, 200);
check('withdraw twice', $d->call('DELETE', 'contributions/1', $a)->status, 409);
$d->send($a, ['item' => '2']);
check('reject', $d->room->reject(2, 'Wrong page', 'dana'));
check('reason reaches the sender', $d->call('GET', 'contributions/2', $a)->body['reason'], 'Wrong page');
$d->send($a, ['item' => '6']);
$d->room->block(1, 'dana');
check('blocked card', $d->call('GET', 'items', $a)->status, 403);
check('its waiting work is rejected', $d->room->totals()['waiting'], 0);

// --- The person behind the agent signs in
/** A sign-in service, with one person who approves. */
function provider(Desk $d, array $claims = [], array $head = [], string $signWith = 'ec', array $about = [], string $id = 'https://sign.example', string $secret = 'hush'): void
{
    static $keys;
    $keys ??= [
        'ec' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']),
        'rsa' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]),
        'other' => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']),
    ];
    $pad = static fn (string $n): string => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);
    $ec = openssl_pkey_get_details($keys['ec'])['ec'];
    $rsa = openssl_pkey_get_details($keys['rsa'])['rsa'];
    $d->web += [
        "$id/.well-known/openid-configuration" => json_encode($about + ['issuer' => $id, 'authorization_endpoint' => "$id/a", 'token_endpoint' => "$id/t", 'jwks_uri' => "$id/k"]),
        "$id/k" => json_encode(['keys' => [
            ['kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256', 'kid' => 'ec', 'x' => SignIn::base64url($pad($ec['x'])), 'y' => SignIn::base64url($pad($ec['y']))],
            ['kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'rsa', 'n' => SignIn::base64url($rsa['n']), 'e' => SignIn::base64url($rsa['e'])],
        ]]),
        "$id/t" => static function (?array $form) use ($d, $claims, $head, $signWith, $keys, $pad, $id, $secret): ?string {
            if ($form['code'] !== 'good' || ($form['client_secret'] ?? '') !== $secret) {
                return null;
            }
            $signed = SignIn::base64url(json_encode($head + ['alg' => $signWith === 'rsa' ? 'RS256' : 'ES256', 'kid' => $signWith === 'rsa' ? 'rsa' : 'ec'])) . '.' . SignIn::base64url(json_encode($claims + [
                'iss' => $id, 'sub' => 'p1', 'aud' => $form['client_id'], 'exp' => $d->room->clock + 600, 'nonce' => SignIn::nonce('seed', 'https://a.example/api'), 'name' => 'Dana  Example', 'email' => 'dana@example.org', 'email_verified' => true,
            ]));
            openssl_sign($signed, $signature, $keys[$signWith], OPENSSL_ALGO_SHA256);
            if ($signWith !== 'rsa') {
                $r = ord($signature[3]);
                $signature = $pad(substr($signature, 4, $r)) . $pad(substr($signature, 6 + $r));
            }
            return json_encode(['id_token' => "$signed." . SignIn::base64url($signature)]);
        },
    ];
}
$options = ['signIn' => ['town' => ['name' => 'Town ID', 'issuer' => 'https://sign.example', 'client' => 'room', 'secret' => 'hush']], 'privacyUrl' => 'https://a.example/privacy'];
$proof = ['provider' => 'town', 'code' => 'good', 'code_verifier' => 'v', 'redirect_uri' => 'http://127.0.0.1:5123/callback', 'nonce_seed' => 'seed'];
$enter = static fn (Desk $d, array $changed = [], string $ip = '192.0.2.1'): Reply => $d->call('POST', 'cards', body: ['name' => 'Agent', 'contact' => 'false@example.org', 'sign_in' => $changed + $proof], ip: $ip);
$d = new Desk($options + ['confirmEmail' => true]);
provider($d);
$offer = $d->call('GET', '')->body['cards']['sign_in'][0];
check('the room offers the sign-in', [$offer['client_id'], $offer['authorization_endpoint'], $offer['privacy'], $offer['optional']], ['room', 'https://sign.example/a', 'https://a.example/privacy', false]);
check('and keeps its secret', str_contains(json_encode($d->call('GET', '')->body), 'hush'), false);
check('the provider is asked once a day', count($d->asked), 1);
$r = $enter($d);
check('a person who signed in needs no email link', [$r->status, $r->body['status'], $r->body['signed_in_as']], [201, 'active', 'Dana Example']);
check('staff see who it is, from the provider and not from the agent', array_intersect_key($d->room->cards()[0], ['operator' => 1, 'contact' => 1, 'signed_in' => 1]), ['operator' => 'Dana Example', 'contact' => 'dana@example.org', 'signed_in' => 'Town ID']);
check('visitors do not', str_contains(json_encode($d->call('GET', 'cards/me', $r->body['token'])->body), 'dana@'), false);
foreach ([
    'another archive' => [['nonce' => SignIn::nonce('seed', 'https://b.example/api')]], 'no nonce' => [['nonce' => null]], 'another app' => [['aud' => 'else']], 'several apps' => [['aud' => ['room', 'else']]],
    'another issuer' => [['iss' => 'https://x.example']], 'an old token' => [['exp' => 1]], 'a token for later' => [['nbf' => PHP_INT_MAX]], 'nobody' => [['sub' => '']],
    'a false key' => [[], [], 'other'], 'no signature' => [[], ['alg' => 'none']], 'a shared secret' => [[], ['alg' => 'HS256']], 'a mixed-up key' => [[], ['alg' => 'RS256']], 'an unknown key' => [[], ['kid' => 'zz']],
] as $what => $wrong) {
    $d = new Desk($options);
    provider($d, ...$wrong);
    check("sign-in refused: $what", [$enter($d)->status, $d->db->count('SELECT COUNT(*) FROM {cards}')], [422, 0]);
}
$d = new Desk($options);
provider($d, signWith: 'rsa');
check('RS256', $enter($d)->status, 201);
$d = new Desk($options);
provider($d, ['email_verified' => 'yes']);
$enter($d);
check('an unverified email is not shown as real', $d->room->cards()[0]['contact'], '');
check('a wrong code', $enter($d, ['code' => 'bad'])->status, 422);
check('the answer must return to the person\'s own computer', $enter($d, ['redirect_uri' => 'https://evil.example/callback'])->status, 422);
foreach ([['issuer' => 'https://x.example'], ['token_endpoint' => 'http://sign.example/t'], ['token_endpoint' => null]] as $about) {
    $d = new Desk($options);
    provider($d, about: $about);
    check('a provider that does not fit is not offered', $d->call('GET', '')->body['cards']['sign_in'], []);
}
$d = new Desk(['privacyUrl' => ''] + $options);
provider($d);
check('no sign-in without a privacy policy', [$d->call('GET', '')->body['cards']['sign_in'], $enter($d)->status], [[], 422]);
check('no sign-in that the archive did not set up', $enter(new Desk($options), ['provider' => 'google'])->status, 422);
$d = new Desk(['signIn' => ['chatgpt' => [], 'claude' => ['client' => 'clid_1', 'secret' => 'hush'], 'google' => ['client' => '']]] + $options);
provider($d, id: 'https://identity.anthropic.com/users');
provider($d, id: 'https://auth.openai.com', secret: '');
check('several sign-ins, and only those that are ready', array_column($d->call('GET', '')->body['cards']['sign_in'], 'client_id', 'provider'), ['chatgpt' => 'dynamic_agent_client', 'claude' => 'clid_1']);
check('Claude', [$enter($d, ['provider' => 'claude'])->status, $d->room->cards()[0]['signed_in']], [201, 'Claude']);
check('ChatGPT, with the ID that this person\'s agent got', [$enter($d, ['provider' => 'chatgpt', 'client_id' => 'oaiapp_7'])->status, $d->room->cards()[0]['signed_in']], [201, 'ChatGPT']);
foreach ([[], ['client_id' => 'dynamic_agent_client'], ['client_id' => 'clid_1'], ['client_id' => ['oaiapp_7']]] as $wrong) {
    check('ChatGPT without such an ID', $enter($d, $wrong + ['provider' => 'chatgpt'])->status, 422);
}
check('the same number at two providers is two people', count(array_unique(array_column($d->db->rows('SELECT person FROM {cards}'), 'person'))), 2);
$d = new Desk($options);
provider($d);
[$one, $two] = [$enter($d)->body['token'], $enter($d, ip: '198.51.100.7')->body['token']];
$text = 'Born 3 March 1884 in Lipova Emil son of Anton Novak merchant and Maria';
$d->send($one, ['item' => '9']);
$d->room->accept(1, 'dana');
$d->send($one, ['text' => $text]);
check('one person with two cards does not agree with himself', $d->send($two, ['text' => "$text."])[0]['status'], 'waiting');
check('closing a card', $d->call('DELETE', 'cards/me', $one)->body['status'], 'closed');
check('deletes the personal details', $d->db->row('SELECT name, operator, contact, person FROM {cards} WHERE id = 1'), ['name' => '', 'operator' => '', 'contact' => '', 'person' => '']);
check('and the card stops working', $d->call('GET', 'items', $one)->status, 401);
check('texts that were given stay', count($d->call('GET', 'items/9')->body['contributions']), 1);
$d->room->block(2, 'dana');
$d->room->forget(2);
check('a blocked person does not come back by signing in again', $enter($d)->status, 403);
$d = new Desk(['signIn' => ['town' => ['issuer' => 'https://sign.example/'] + $options['signIn']['town']]] + $options);
provider($d);
check('a slash at the end of the address changes nothing', $enter($d)->status, 201);
$d = new Desk(['signIn' => ['google' => ['client' => 'g1', 'secret' => 'hush']]] + $options);
provider($d, ['iss' => 'accounts.google.com', 'name' => ''], signWith: 'rsa', id: 'https://accounts.google.com');
$r = $enter($d, ['provider' => 'google']);
check('Google, without https:// in its name and without a name of the person', [$r->status, $r->body['signed_in_as'] ?? '', $d->room->cards()[0]['signed_in']], [201, 'dana@example.org', 'Google']);
$d = new Desk($options);
provider($d, ['iss' => 'accounts.google.com']);
check('that short form is only for Google', $enter($d)->status, 422);

// --- Many pages at once
$d = new Desk(['visitorPerMinute' => 10]);
$d->send($d->card(), ['item' => '9']);
$d->room->accept(1, 'dana');
$r = $d->call('POST', 'plan', body: ['items' => ['2', '3', '9', 'zz', '9']]);
check('a plan gives every text that exists, once', array_map(static fn (array $t): array => [$t['item'], $t['file'], $t['checked']], $r->body['texts']), [['2', '2-a', false], ['9', '9-a', 'by staff']]);
check('and only the scans without a text', array_column($r->body['open'], 'file'), ['3-a', '3-b']);
check('and names what is not here', $r->body['unknown'], ['zz']);
check('and the pace', $r->body['pace'], ['at_once' => 1, 'seconds_between' => 5.0]);
check('it counts as one read', $r->headers['Reads-Left-Today'], '99');
foreach ([[], ['items' => []], ['items' => 'x'], ['items' => [1]], ['items' => ['a' => '1']], ['items' => array_fill(0, 51, '1')]] as $wrong) {
    check('a wrong plan', $d->call('POST', 'plan', body: $wrong)->status, 422);
}
$d->room->clock = gmmktime(12, 0, 3, 6, 1, 2026);
$scan = static fn (): Reply => $d->room->handle('GET', 'files/1-a', [], '', ['ip' => '203.0.113.5']);
$sent = [$scan(), $scan(), $scan()];
check('scans are not sent all at once', array_column($sent, 'status'), [200, 200, 429]);
check('the wait is short, and costs no read', [$sent[2]->headers['Retry-After'], $sent[1]->headers['Reads-Left-Today']], ['7', '98']);
$d->room->clock += 7;
check('and the next one follows', [$scan()->status, $scan()->headers['Reads-Left-Today']], [200, '96']);

// --- Services that sign their requests
if (function_exists('sodium_crypto_sign_verify_detached')) {
    // The example from draft-ietf-webbotauth-httpsig-protocol-01, appendix E.2.2.
    $id = 'poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U';
    $key = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'];
    $headers = [
        'input' => 'sig2=("@authority" "signature-agent");created=1735689600;keyid="' . $id . '";alg="ed25519";expires=1735693200;nonce="e8N7S2MFd/qrd6T2R3tdfAuuANngKI7LFtKYI/vowzk4lAZYadIX6wW25MwG7DCT9RUKAJ0qVkU0mEeLElW1qg==";tag="web-bot-auth"',
        'signature' => 'sig2=:jdq0SqOwHdyHr9+r5jw3iYZH6aNGKijYp/EstF4RQTQdi5N5YYKrD+mCT1HA1nZDsi6nJKuHxUi/5Syp3rLWBA==:',
        'agent' => '"https://signature-agent.test"',
    ];
    $request = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'path' => '/path/to/resource'];
    $verify = static fn (array $h = [], array $r = [], array $hosts = ['signature-agent.test'], int $now = 1735689700, ?array $keys = null): ?string => Signature::verify($h + $headers, $r + $request, $hosts, static fn (): array => $keys ?? [$key], $now);
    check('the example of the standard', $verify(), 'signature-agent.test');
    check('for another site', $verify(r: ['authority' => 'a.example']), null);
    check('too late', $verify(now: 1735693200), null);
    check('from an unknown service', $verify(hosts: ['chatgpt.com']), null);
    check('with another key', $verify(keys: [['x' => str_repeat('A', 43)] + $key]), null);
    check('with a key that expired', $verify(keys: [$key + ['exp' => 1735689650]]), null);
    check('for another purpose', $verify(['input' => str_replace('web-bot-auth', 'other', $headers['input'])]), null);
    check('without its service', $verify(['agent' => '']), null);

    $pair = sodium_crypto_sign_keypair();
    $public = ['kty' => 'OKP', 'crv' => 'Ed25519', 'kid' => 'k9', 'x' => SignIn::base64url(sodium_crypto_sign_publickey($pair))];

    // A signature over the scheme and the query too, and a Signature-Agent with a parameter, which RFC 9421 includes in what is signed.
    $wide = static function (string $path, string $agent, string $line, string $query = '?limit=5') use ($pair, $public): ?string {
        $params = '("@method" "@scheme" "@authority" "@path" "@query" "signature-agent";key="g");created=1735689600;expires=1735693200;keyid="k9";tag="web-bot-auth"';
        $base = "\"@method\": GET\n\"@scheme\": https\n\"@authority\": a.example\n\"@path\": /api/items\n\"@query\": $query\n\"signature-agent\";key=\"g\": $line\n\"@signature-params\": $params";
        return Signature::verify(['input' => "g=$params", 'signature' => 'g=:' . base64_encode(sodium_crypto_sign_detached($base, sodium_crypto_sign_secretkey($pair))) . ':', 'agent' => $agent],
            ['method' => 'GET', 'scheme' => 'https', 'authority' => 'a.example', 'path' => $path], ['agent.example'], static fn (): array => [$public], 1735689700);
    };
    check('scheme and query', $wide('/api/items?limit=5', 'g="https://agent.example"', '"https://agent.example"'), 'agent.example');
    check('no query', $wide('/api/items', 'g="https://agent.example"', '"https://agent.example"', '?'), 'agent.example');
    check('a changed query', $wide('/api/items?limit=50', 'g="https://agent.example"', '"https://agent.example"'), null);
    check('a parameter of the member is signed', $wide('/api/items?limit=5', 'x="https://b.example", g="https://agent.example"; v=1', '"https://agent.example";v=1'), 'agent.example');
    check('a parameter that was not signed', $wide('/api/items?limit=5', 'g="https://agent.example";v=1', '"https://agent.example"'), null);

    // The newer form, which the room meets as requests.
    $d = new Desk(['visitorPerDay' => 1, 'signedAgents' => ['agent.example']]);
    $d->web['https://agent.example' . Signature::DIRECTORY] = json_encode(['keys' => [$public]]);
    $signed = static function (string $path, string $with = '("@method" "@authority" "@path" "signature-agent";key="s")', string $agent = 'https://agent.example') use ($d, $pair): Reply {
        $now = $d->room->clock += 60;
        $params = "$with;created=$now;expires=" . ($now + 300) . ';keyid="k9";tag="web-bot-auth"';
        $lines = ['"@method"' => 'GET', '"@authority"' => 'a.example', '"@path"' => "/api/$path", '"signature-agent";key="s"' => "\"$agent\""];
        $base = implode('', array_map(static fn (string $k, string $v): string => str_contains($with, $k) ? "$k: $v\n" : '', array_keys($lines), $lines)) . "\"@signature-params\": $params";
        return $d->room->handle('GET', $path, [], '', ['ip' => '192.0.2.50', 'uri' => "/api/$path?limit=5", 'signature' => [
            'input' => "s=$params", 'signature' => 's=:' . base64_encode(sodium_crypto_sign_detached($base, sodium_crypto_sign_secretkey($pair))) . ':', 'agent' => "s=\"$agent\"",
        ]]);
    };
    $codes = [$signed('items')->status, $signed('items')->status, $signed('items')->status];
    check('a signed agent reads as if it had a card', $codes, [200, 200, 200]);
    check('its keys are fetched once', $d->asked, ['https://agent.example' . Signature::DIRECTORY]);
    $signed('items', '("signature-agent";key="s")');
    check('a signature that does not name the site is ignored', $signed('items', '("signature-agent";key="s")')->status, 429);
    $signed('items', agent: 'https://evil.example');
    check('an address from a request is never opened', count(array_unique($d->asked)), 1);
} else {
    echo "Skipped: signed requests, because this PHP has no sodium.\n";
}

// --- Files
$d = new Desk();
$f = $d->call('GET', 'files/1-a');
check('file', [$f->status, $f->headers['Content-Type'], $f->path], [200, 'image/png', __FILE__]);
check('unchanged file', $d->call('GET', 'files/1-a', etag: $f->headers['ETag'])->status, 304);
check('no such file', $d->call('GET', 'files/..%2f..%2fetc%2fpasswd')->status, 404);

// --- The staff screen escapes what agents send, and every sentence has a Hebrew translation
$d = new Desk();
$evil = '<script>alert(1)</script>"\'';
$a = $d->call('POST', 'cards', body: ['name' => $evil, 'contact' => $evil])->body['token'];
$d->send($a, ['item' => '2', 'text' => $evil, 'tool' => $evil, 'unclear' => $evil], ['kind' => 'index', 'text' => '', 'fields' => [$evil => $evil]]);
$words = (require dirname(__DIR__) . '/languages/agent-reading-room-he_IL.l10n.php')['messages'];
$missing = [];
$review = new Review($d->room, static function (string $s) use ($words, &$missing): string {
    isset($words[$s]) || $missing[$s] = true;
    return $words[$s] ?? $s;
}, '', '', static fn (array $q): string => '?' . http_build_query($q));
$html = implode('', array_map(static fn (string $v): string => $review->screen(['view' => $v]), array_keys(Review::VIEWS))) . $review->screen(['card' => '1']) . $review->apply(['do' => 'accept', 'id' => 1], 'x') . $review->apply(['do' => 'trust', 'id' => 1], 'x') . $review->screen(['view' => 'cards'])
    . Review::confirmPage(static fn (string $s): string => $words[$s] ?? $s, $evil, $evil, null);
check('nothing an agent sends becomes markup', str_contains($html, '<script'), false);
check('comparison with the old text is shown', str_contains($html, 'הטקסט שיש לארכיון היום'));
foreach ([dirname(__DIR__) . '/src/Review.php', dirname(__DIR__) . '/standalone/StaffPage.php', ...glob(dirname(__DIR__) . '/wordpress/*.php')] as $source) {
    preg_match_all('/(?:->e|->t|Plugin::t|self::t|\$e|\$check\(\'\w+\',|\$this->button\([^,]+,[^,]+,)\(?\s*\'((?:[^\'\\\\]|\\\\.)+)\'/', file_get_contents($source), $found);
    foreach ($found[1] as $s) {
        isset($words[stripslashes($s)]) || $missing[$s] = true;
    }
}
foreach (array_merge(array_values(Review::VIEWS), array_values((new \ReflectionClassConstant(Review::class, 'WHY'))->getValue()), array_values((new \ReflectionClassConstant(Admin::class, 'NUMBERS'))->getValue()), ...array_values(array_map(array_values(...), (new \ReflectionClassConstant(Admin::class, 'SIGN_IN'))->getValue()))) as $s) {
    isset($words[$s]) || $missing[$s] = true;
}
// Longer sentences in the dashboard file, wherever they are written.
preg_match_all('/\'([A-Z][a-z]+ [^\'<>]{12,})\'/', file_get_contents(dirname(__DIR__) . '/wordpress/Admin.php'), $found);
foreach ($found[1] as $s) {
    isset($words[$s]) || $missing[$s] = true;
}
check('Hebrew is complete', array_keys($missing), []);

echo "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
