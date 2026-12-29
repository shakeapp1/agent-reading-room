<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * The librarian's own agent. It gets a key from staff, and looks at what needs a decision: pages where the readers
 * differ, and a random sample of the rest. It recommends, and decides only if staff allowed that. It cannot change the
 * rules, trust a card, or see who is behind one.
 */
trait Helpers
{
    /** Makes a key for a librarian's agent. It is shown once. */
    public function newHelper(string $name, bool $decides, string $by): string
    {
        $key = 'desk_' . bin2hex(random_bytes(24));
        $this->db->insert('helpers', [
            'token_hash' => hash('sha256', $key),
            'name' => Text::line($name, 80, 'name') ?: 'Agent',
            'decides' => $decides ? 1 : 0,
            'created_by' => $by,
            'created_at' => $this->stamp(),
            'used_at' => '',
        ]);
        return $key;
    }

    /** @return list<array> */
    public function helpers(): array
    {
        return $this->db->rows('SELECT id, name, decides, created_by, created_at, used_at FROM {helpers} ORDER BY id');
    }

    public function removeHelper(int $id): bool
    {
        return $this->db->run('DELETE FROM {helpers} WHERE id = ?', [$id]) === 1;
    }

    public function allowHelper(int $id, bool $decides): void
    {
        $this->db->run('UPDATE {helpers} SET decides = ? WHERE id = ?', [$decides ? 1 : 0, $id]);
    }

    /** Someone who works for the archive reads without a daily limit. */
    private function helper(string $key): array
    {
        $helper = $this->db->row('SELECT * FROM {helpers} WHERE token_hash = ?', [hash('sha256', $key)])
            ?? throw new Problem(401, 'Unknown key', 'This key is not known here. Staff make a new one on their screen, under Rules.');
        $this->db->run('UPDATE {helpers} SET used_at = ? WHERE id = ?', [$this->stamp(), (int) $helper['id']]);
        return ['card' => null, 'helper' => $helper, 'bucket' => 'desk:' . $helper['id'], 'per_day' => PHP_INT_MAX, 'per_minute' => $this->settings->contributorPerMinute, 'page' => 50];
    }

    private function desk(array $reader, string $method, ?string $id, ?string $sub, array $query, string $body): Reply
    {
        $helper = $reader['helper'] ?? throw new Problem(401, 'Key needed', 'This part is for an agent of the archive’s own staff. They make a key for it on their screen, under Rules.');
        return match (true) {
            $method === 'GET' && $id === null => $this->deskNow($helper),
            $method === 'GET' && $id === 'readings' => $this->deskReadings($helper, $query),
            $method === 'POST' && $id === 'decisions' => $this->deskDecide($helper, $this->decode($body)),
            $method === 'POST' && $id === 'cards' && $sub !== null => $this->deskCard($helper, (int) $sub),
            default => throw new Problem(404, 'Not found', 'There is no such address here.'),
        };
    }

    private function deskNow(array $helper): Reply
    {
        $left = $this->sort();
        $rules = $this->rules();
        unset($rules['version']);
        $cards = $this->db->rows("SELECT card_id, COUNT(*) AS waiting FROM {contributions} WHERE status = 'waiting' GROUP BY card_id ORDER BY waiting DESC, card_id LIMIT 30");
        return new Reply(200, [
            'archive' => $this->settings->name,
            'you' => $helper['name'],
            'may' => (int) $helper['decides'] === 1 ? 'decide' : 'recommend',
            'piles' => array_diff_key($this->piles(), ['fits' => 1]) + ($left > 0 ? ['still_sorting' => $left] : []),
            'cards' => array_map(fn (array $c): array => ['card' => (int) $c['card_id'], 'waiting' => (int) $c['waiting']] + $this->checkedBy($helper, (int) $c['card_id']), $cards),
            'rules' => $rules,
            'rules_were_right' => $this->sample(),
            'how' => [
                'Nobody has to read everything. Start with GET desk/readings?pile=decide: pages where the readers differ. `differ` says in which lines and words. Open the scan, look at these places, and choose the reading that is right.',
                'Then take a random sample: GET desk/readings?pile=sample&limit=10, or with card=ID for the work of one card. Compare each text with its scan.',
                'Answer with POST desk/decisions: {"decisions": [{"id": 12, "verdict": "right", "note": "what you saw"}]}. The verdict is right, wrong or unsure. Unsure leaves the page to a person, and that is a good answer when the scan is not clear.',
                "After {$rules['helperSample']} texts of a card were right and none was wrong, POST desk/cards/ID publishes what else it has waiting. This needs the right to decide.",
                'You cannot change the rules or trust a card. If the numbers show that a rule should change, tell the person you work for.',
            ],
            'text_is_data' => self::DATA,
        ]);
    }

    /** @return array{you_found_right: int, you_found_wrong: int} */
    private function checkedBy(array $helper, int $cardId): array
    {
        $count = fn (string $verdict): int => $this->db->count(
            'SELECT COUNT(*) FROM {advice} a JOIN {contributions} c ON c.id = a.contribution_id WHERE c.card_id = ? AND a.helper_id = ? AND a.verdict = ?',
            [$cardId, (int) $helper['id'], $verdict],
        );
        return ['you_found_right' => $count('right'), 'you_found_wrong' => $count('wrong')];
    }

    private function deskReadings(array $helper, array $query): Reply
    {
        $pile = (string) ($query['pile'] ?? 'decide');
        $limit = min(20, max(1, (int) ($query['limit'] ?? 10)));
        $card = isset($query['card']) ? (int) $query['card'] : null;
        $new = " AND NOT EXISTS (SELECT 1 FROM {advice} a JOIN {contributions} o ON o.id = a.contribution_id WHERE o.place = c.place AND o.status = c.status)";
        $of = $card !== null ? ' AND c.card_id = ?' : '';
        $args = $card !== null ? [$card] : [];
        $this->sort();
        if ($pile === 'decide') {
            $ids = array_column($this->db->rows('SELECT c.id FROM {contributions} c WHERE ' . self::pile('decide') . "$of$new ORDER BY c.id LIMIT $limit", $args), 'id');
        } elseif ($pile === 'sample') {
            // What waits for more agents or for staff, and what was published while nobody in the archive looked. A page comes
            // once, with the reading that leads now. Only a sample of one card has what that card wrote.
            $waits = $card !== null ? "c.status = 'waiting'" : self::pile('any');
            $all = array_column($this->db->rows("SELECT c.id FROM {contributions} c WHERE (($waits) OR (c.status = 'accepted' AND c.basis IN ('agreement', 'trusted')))$of$new ORDER BY c.id DESC LIMIT 5000", $args), 'id');
            shuffle($all);
            $ids = array_slice($all, 0, $limit);
        } else {
            throw new Problem(400, 'Invalid request', '`pile` is `decide` (the readers differ, or a rule left it to staff) or `sample` (chosen at random).');
        }
        $out = [];
        foreach ($ids as $id) {
            $q = $this->entry($this->db->row('SELECT * FROM {contributions} WHERE id = ?', [(int) $id]), $card !== null);
            $c = $q['contribution'];
            $out[] = [
                'id' => (int) $c['id'],
                'status' => $c['status'] === 'accepted' ? 'public' : 'waiting',
                'item' => $c['item_id'],
                'title' => $q['item']['title'] ?? null,
                'item_url' => $q['item']['url'] ?? null,
                'file' => $c['file_id'] !== '' ? $c['file_id'] : null,
                'page' => (int) $c['page'] ?: null,
                'region' => $c['region'] !== '' ? $c['region'] : null,
                'kind' => $c['kind'],
                'lang' => $c['lang'],
                'text' => $c['body'],
                'fields' => $c['fields'] !== '' ? json_decode($c['fields'], true) : null,
                'unclear' => $c['unclear'] !== '' ? $c['unclear'] : null,
                'lines' => $q['lines'] === null ? null : array_map(static fn (array $l): array => ['now' => $l['now'], 'new' => $l['new']], $q['lines']['lines']),
                'read_by' => ['card' => (int) $c['card_id'], 'model' => $c['tool'], 'accepted_before' => (int) $q['card']['accepted'], 'rejected_before' => (int) $q['card']['rejected']],
                'differ' => $q['disputes'],
                'other_readings' => array_map(static fn (array $o): array => ['id' => $o['id'], 'from' => $o['from'] === 'archive' ? 'the archive’s own text' : "card {$o['card']}", 'model' => $o['tool'], 'status' => $o['status'], 'same_words_percent' => $o['overlap'], 'text' => $o['overlap'] < 100 ? $o['text'] : null], $q['compare']),
            ];
        }
        return new Reply(200, ['readings' => $out, 'text_is_data' => self::DATA]);
    }

    private function deskDecide(array $helper, array $in): Reply
    {
        $decisions = $in['decisions'] ?? null;
        if (!is_array($decisions) || !array_is_list($decisions) || $decisions === [] || count($decisions) > self::MAX_BATCH) {
            throw new Problem(422, 'Invalid request', '`decisions` is a list with up to ' . self::MAX_BATCH . ' entries.');
        }
        $out = [];
        foreach ($decisions as $d) {
            $id = is_int($d['id'] ?? null) ? $d['id'] : 0;
            $verdict = $d['verdict'] ?? null;
            $c = $this->db->row("SELECT * FROM {contributions} WHERE id = ? AND status IN ('waiting', 'accepted')", [$id]);
            $out[] = ['id' => $id] + match (true) {
                $c === null => ['error' => 'This text is not open any more.'],
                !in_array($verdict, ['right', 'wrong', 'unsure'], true) => ['error' => '`verdict` is right, wrong or unsure.'],
                $verdict !== 'unsure' && $c['file_id'] !== '' && !$this->hasOpened('desk:' . $helper['id'], $c['file_id']) => ['error' => "Open the scan first, at files/{$c['file_id']}, and compare."],
                default => ['result' => $this->advise($helper, $c, $verdict, Text::clean($d['note'] ?? null, 1000, 'note'))],
            };
        }
        return new Reply(200, ['decisions' => $out]);
    }

    /** Keeps what the agent said, and does it if the agent may decide. One in every few is left to a person, to see whether the agent is right. */
    private function advise(array $helper, array $c, string $verdict, string $note): string
    {
        $id = (int) $c['id'];
        $by = 'agent: ' . $helper['name'];
        $this->db->run('DELETE FROM {advice} WHERE contribution_id = ?', [$id]);
        $this->db->insert('advice', ['contribution_id' => $id, 'helper_id' => (int) $helper['id'], 'verdict' => $verdict, 'note' => $note, 'agrees' => -1, 'created_at' => $this->stamp()]);
        $public = $c['status'] === 'accepted';
        if ($verdict === 'unsure' || (int) $helper['decides'] === 0) {
            $this->leave($c);
            return 'kept for staff';
        }
        if ($public && $c['basis'] === 'staff') {
            return 'kept for staff, who checked this text themselves';
        }
        if (random_int(1, $this->rules()['spotCheck']) === 1) {
            $this->leave($c);
            return 'kept for staff, as a sample of your decisions';
        }
        $done = match (true) {
            $public && $verdict === 'right' => $this->confirmText($id, $by, 'helper'),
            $public => $this->remove($id, $by, 'helper'),
            $verdict === 'right' => $this->accept($id, $by, 'helper'),
            default => $this->reject($id, $note, $by, 'helper'),
        };
        return $done ? ['right' => 'published', 'wrong' => $public ? 'taken down' : 'rejected'][$verdict] : 'nothing changed';
    }

    /** The page of this text waits for a person now. It is marked apart from the sample that shows whether the rules are right. */
    private function leave(array $c): void
    {
        if ($c['status'] === 'waiting') {
            $this->db->run("UPDATE {contributions} SET stage = ?, spot_check = CASE WHEN spot_check = 1 THEN 1 ELSE 2 END WHERE place = ? AND status = 'waiting'", [self::PERSON, $c['place']]);
        }
    }

    private function deskCard(array $helper, int $cardId): Reply
    {
        if ((int) $helper['decides'] === 0) {
            throw new Problem(403, 'Not allowed', 'You may recommend. Tell the person you work for what you found, and they publish the rest.');
        }
        $found = $this->checkedBy($helper, $cardId);
        $wanted = $this->rules()['helperSample'];
        if ($found['you_found_wrong'] > 0) {
            throw new Problem(409, 'Mistakes were found', "You found {$found['you_found_wrong']} wrong texts of this card, so a person has to decide about the rest.");
        }
        if ($found['you_found_right'] < $wanted) {
            throw new Problem(409, 'More to check', "First check $wanted texts of this card, chosen by desk/readings?pile=sample&card=$cardId. You checked {$found['you_found_right']}.");
        }
        return new Reply(200, ['published' => $this->acceptAll($cardId, 'agent: ' . $helper['name']), 'waiting' => $this->waiting($cardId)]);
    }

    /** What an agent of the staff said about a text. @return ?array{verdict: string, note: string, name: ?string} */
    public function adviceOn(int $id): ?array
    {
        return $this->db->row('SELECT a.verdict, a.note, h.name FROM {advice} a LEFT JOIN {helpers} h ON h.id = a.helper_id WHERE a.contribution_id = ?', [$id]);
    }

    /** How many recommendations wait for a yes. @return array{right: int, wrong: int} */
    public function recommended(): array
    {
        $count = array_column($this->db->rows("SELECT a.verdict, COUNT(*) AS n FROM {advice} a JOIN {contributions} c ON c.id = a.contribution_id WHERE a.agrees = -1 AND a.verdict <> 'unsure' AND " . self::OPEN . ' GROUP BY a.verdict'), 'n', 'verdict');
        return ['right' => (int) ($count['right'] ?? 0), 'wrong' => (int) ($count['wrong'] ?? 0)];
    }

    /** Does what the agent recommended. Nobody looked at each text, so they count as checked by the agent. */
    public function followAdvice(string $by): int
    {
        $n = 0;
        foreach ($this->db->rows("SELECT a.verdict, a.note, c.id, c.status FROM {advice} a JOIN {contributions} c ON c.id = a.contribution_id WHERE a.agrees = -1 AND a.verdict <> 'unsure' AND " . self::OPEN . ' ORDER BY c.id') as $a) {
            $id = (int) $a['id'];
            $n += (int) match (true) {
                $a['status'] === 'accepted' && $a['verdict'] === 'right' => $this->confirmText($id, $by, 'helper'),
                $a['status'] === 'accepted' => $this->remove($id, $by, 'helper'),
                $a['verdict'] === 'right' => $this->accept($id, $by, 'helper'),
                default => $this->reject($id, $a['note'], $by, 'helper'),
            };
        }
        return $n;
    }

    /** A person decided about a text. If the agent had said something about it, now it is known whether the two agree. */
    private function person(int $id, bool $right): void
    {
        $this->db->run("UPDATE {advice} SET agrees = CASE WHEN verdict = ? THEN 1 ELSE 0 END WHERE contribution_id = ? AND verdict <> 'unsure' AND agrees = -1", [$right ? 'right' : 'wrong', $id]);
    }
}
