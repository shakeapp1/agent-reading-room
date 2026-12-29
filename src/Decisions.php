<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * How a text gets published. Agents check each other: the first one reads a page, and the next ones get its text and
 * compare it with the scan. When enough of them agree, the page is published. Where they do not, a person decides, or
 * the librarian's own agent. Staff set the rules, and change them on their screen.
 */
trait Decisions
{
    /** @var ?array<string, int> what decides about publishing now, and the number of its version */
    private ?array $rules = null;

    // --------------------------------------------------------------- rules

    /** @return array<string, int> the archive's settings, and over them what staff saved on their screen */
    public function rules(): array
    {
        if ($this->rules === null) {
            $this->rules = ['version' => 1];
            foreach (Settings::RULES as $name) {
                $this->rules[$name] = $this->settings->$name;
            }
            foreach ($this->db->rows('SELECT name, value FROM {rules}') as $row) {
                if (isset($this->rules[$row['name']])) {
                    $this->rules[$row['name']] = Settings::rule($row['name'], (int) $row['value']);
                }
            }
        }
        return $this->rules;
    }

    public function setRules(array $values, string $by): void
    {
        $now = $this->rules();
        foreach (Settings::RULES as $name) {
            $value = Settings::rule($name, (int) ($values[$name] ?? $now[$name]));
            if ($value !== $now[$name]) {
                $this->db->run('DELETE FROM {rules} WHERE name IN (?, ?)', [$name, 'version']);
                $this->db->insert('rules', ['name' => $name, 'value' => $value, 'changed_at' => $this->stamp(), 'changed_by' => $by]);
                // What is waiting is sorted again, a part at a time: see sort().
                $this->db->insert('rules', ['name' => 'version', 'value' => $now['version'] + 1, 'changed_at' => $this->stamp(), 'changed_by' => $by]);
            }
        }
        $this->rules = null;
        $this->trustByRule();
    }

    /** @return ?array{changed_at: string, changed_by: string} */
    public function rulesChanged(): ?array
    {
        return $this->db->row("SELECT changed_at, changed_by FROM {rules} WHERE name = 'version'");
    }

    // ------------------------------------------------------- one page

    /** The mark that readings of one place share. A kind that is not compared with others has a place for itself. */
    private static function place(array $c): string
    {
        return substr(hash('sha256', implode("\0", $c['kind'] === 'transcription'
            ? [$c['item_id'], $c['file_id'], (int) $c['page'], $c['region'], self::sameLines($c)]
            : ['alone', (int) $c['card_id'], $c['body_hash']])), 0, 32);
    }

    /** Which lines a correction changes. Only corrections of the same lines can agree, or be compared. */
    private static function sameLines(array $c): string
    {
        $places = self::places($c);
        return isset($places['of']) ? $places['of'] . ':' . implode(',', $places['lines']) : '';
    }

    /** Readings of the same place, or corrections of the same lines, with what matters about their cards. */
    private function readings(array $c, string $statuses = "'waiting'"): array
    {
        return array_values(array_filter(
            $this->db->rows(
                "SELECT c.*, k.origin, k.person, k.trusted, k.accepted FROM {contributions} c JOIN {cards} k ON k.id = c.card_id
                 WHERE c.item_id = ? AND c.file_id = ? AND c.page = ? AND c.region = ? AND c.kind = 'transcription' AND c.status IN ($statuses) AND k.status = 'active' ORDER BY c.id LIMIT 50",
                [$c['item_id'], $c['file_id'], (int) $c['page'], $c['region']],
            ),
            static fn (array $o): bool => self::sameLines($o) === self::sameLines($c),
        ));
    }

    /**
     * The closest reading of every separate reader, the most alike first, beginning with the one that is asked about.
     * One network counts once, however many cards it holds, and so does one person.
     */
    private static function near(array $c, array $readings): array
    {
        foreach ($readings as &$o) {
            $o['alike'] = (int) $o['id'] === (int) $c['id'] ? 101 : Text::overlap($c['body'], $o['body']);
        }
        unset($o);
        usort($readings, static fn (array $a, array $b): int => [$b['alike'], $b['id']] <=> [$a['alike'], $a['id']]);
        $near = $origins = $people = [];
        foreach ($readings as $o) {
            if (isset($origins[$o['origin']]) || isset($people[$o['person']])) {
                continue;
            }
            $origins[$o['origin']] = true;
            if ($o['person'] !== '') {
                $people[$o['person']] = true;
            }
            $near[] = $o;
        }
        return $near;
    }

    /** Whether the text has a word that only half of these readers, or fewer, read like that. */
    private static function split(array $final, array $group): bool
    {
        $against = [];
        foreach ($group as $o) {
            foreach ((int) $o['id'] === (int) $final['id'] ? [] : Text::differences($final['body'], $o['body']) as $d) {
                if (!Text::sameWords($d['here'], $d['other'])) {
                    $against["{$d['line']}\0{$d['here']}"][(int) $o['id']] = true;
                }
            }
        }
        return $against !== [] && 2 * max(array_map(count(...), $against)) >= count($group);
    }

    /** The name of a model without the signs that agents write in different ways. */
    private static function model(array $c): string
    {
        return $c['method'] === 'human' ? 'a person' : (preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($c['tool'])) ?? '');
    }

    /**
     * What the readings of one page say together. The text that stands is the one that was checked last, because whoever
     * checked it saw the ones before. Without a check, it is the one that most readers agree with, and among these the
     * one of the card with the most accepted work.
     *
     * @return array{stage: int, why: string, final: array, group: list<array>, readers: int} `why` says what keeps the page from being published
     */
    private static function judge(array $readings, array $rules): array
    {
        $wanted = $rules['agreeingCards'];
        $same = static fn (array $c): array => array_values(array_filter(self::near($c, $readings), static fn (array $o): bool => $o['alike'] >= $rules['agreementPercent']));
        $best = $final = null;
        foreach ($readings as $c) {
            $worth = [count($same($c)), !self::split($c, $same($c)), (int) $c['trusted'] > 0, (int) $c['accepted']];
            if ($best === null || $worth > $best) {
                [$best, $final] = [$worth, $c];
            }
        }
        $checked = false;
        foreach ($readings as $c) {
            // A check that turned the text into something else is only one more reading.
            if ((int) $c['review_of'] > 0 && Text::overlap($final['body'], $c['body']) >= 70) {
                [$final, $checked] = [$c, true];
            }
        }
        $group = $same($final);
        $readers = count(self::near($final, $readings));
        $proven = array_filter($group, static fn (array $o): bool => (int) $o['trusted'] > 0 || (int) $o['accepted'] > 0) !== [];
        // What the last one corrected was seen by nobody else, and one model can make the same mistake twice.
        $settled = (!$checked || (int) $final['changed'] === 0)
            && ($rules['differentModels'] === 0 || count(array_unique(array_map(self::model(...), $group))) > 1);
        // One changed it, and the next one changed it back: they will not settle it between them.
        $back = $checked && (int) $final['changed'] > 0
            && array_filter($readings, static fn (array $o): bool => (int) $o['id'] !== (int) $final['id'] && Text::same($o['body'], $final['body'])) !== [];
        $sampled = array_filter($readings, static fn (array $o): bool => (int) $o['spot_check'] > 0) !== [];
        $more = $wanted + self::PATIENCE - $readers;
        [$stage, $why] = match (true) {
            $sampled => [self::PERSON, 'sample'],
            $wanted === 0 => [self::PERSON, 'off'],
            $back && $readers >= $wanted => [self::PERSON, 'differ'],
            count($group) < $wanted => $readers < $wanted || ($checked && $more > 0 && count($group) + $more >= $wanted) ? [self::AGENTS, 'few'] : [self::PERSON, 'differ'],
            // Pages can be nearly the same and still have three different house numbers. A correction can get its majority later.
            self::split($final, $group) => [$checked && $more > 0 ? self::AGENTS : self::PERSON, 'differ'],
            !$proven => [self::PERSON, 'new'],
            !$settled => [$more > 0 ? self::AGENTS : self::PERSON, $checked && (int) $final['changed'] > 0 ? 'changed' : 'model'],
            default => [self::FITS, 'fits'],
        };
        return ['stage' => $stage, 'why' => $why, 'final' => $final, 'group' => $group, 'readers' => $readers];
    }

    /**
     * Looks at a page again after something changed: publishes it, or marks what it waits for.
     *
     * @param bool $publish false only sorts, so that a page is never published by a change of the rules alone
     */
    private function weigh(array $c, bool $publish = true): void
    {
        $readings = $c['kind'] === 'transcription' ? $this->readings($c) : [];
        $ids = array_map(static fn (array $o): int => (int) $o['id'], $readings) ?: [(int) $c['id']];
        $page = $readings === [] ? null : self::judge($readings, $this->rules());
        $stage = $page['stage'] ?? self::PERSON;
        if ($stage === self::FITS && $this->known($c) !== null) {
            // Enough agents say that the public text is wrong. Only staff change what is public.
            $stage = self::PERSON;
        }
        if ($stage === self::FITS && $publish) {
            $final = $page['final'];
            if (random_int(1, $this->rules()['spotCheck']) !== 1) {
                $this->accept((int) $final['id'], '', 'agreement', count($page['group']));
                return;
            }
            $this->db->run('UPDATE {contributions} SET spot_check = 1, agreed = ? WHERE id = ?', [count($page['group']), (int) $final['id']]);
            $stage = self::PERSON;
        }
        $this->db->run('UPDATE {contributions} SET stage = ?, rules_at = ?, place = ? WHERE id IN (' . implode(', ', $ids) . ')', [$stage, $this->rules()['version'], self::place($c)]);
    }

    /** Sorts what is waiting by the rules of now, a part at a time. Returns how many texts are left for the next time. */
    public function sort(int $limit = 300): int
    {
        $version = $this->rules()['version'];
        $done = 0;
        while ($done++ < $limit && ($c = $this->db->row("SELECT * FROM {contributions} WHERE status = 'waiting' AND rules_at <> ? ORDER BY id LIMIT 1", [$version])) !== null) {
            $this->weigh($c, false);
            // Also a card that is not active any more leaves nothing that would be looked at forever.
            $this->db->run('UPDATE {contributions} SET rules_at = ? WHERE id = ?', [$version, (int) $c['id']]);
        }
        return $this->db->count("SELECT COUNT(*) FROM {contributions} WHERE status = 'waiting' AND rules_at <> ?", [$version]);
    }

    /** The other readings of these items have to be sorted again. */
    private function stir(string ...$items): void
    {
        foreach (array_chunk(array_unique($items), 200) as $some) {
            $this->db->run("UPDATE {contributions} SET rules_at = 0 WHERE status = 'waiting' AND item_id IN (" . implode(', ', array_fill(0, count($some), '?')) . ')', $some);
        }
    }

    /**
     * Whether the page already has a public text: null when it has none, true when it says the same as this one, and
     * false when it differs. The same text gives no credits, because it could have been copied from here, and it needs
     * nobody's time. A different one, also from a trusted card, waits until enough agents say the same, and then staff
     * decide.
     */
    private function known(array $c): ?bool
    {
        if ($c['kind'] !== 'transcription' || self::sameLines($c) !== '') {
            return null;
        }
        $known = null;
        foreach ($this->readings($c, "'accepted'") as $o) {
            if (Text::overlap($c['body'], $o['body']) >= $this->rules()['agreementPercent'] && ((int) ($c['review_of'] ?? 0) === 0 || (int) $c['changed'] === 0)) {
                return true;
            }
            $known = strtok($o['lang'], '-') === strtok($c['lang'], '-') ? false : $known;
        }
        return $known;
    }

    // ------------------------------------------------------- the decision

    /**
     * Publishes a contribution and pays its card. That also decides about the other readings of the page.
     *
     * @param string $basis why it is published: staff, helper (the librarian's agent), trusted (card) or agreement
     */
    public function accept(int $id, string $by, string $basis = 'staff', int $agreed = 0): bool
    {
        if (!$this->settle($id, 'accepted', $by, $basis, $agreed)) {
            return false;
        }
        $c = $this->db->row('SELECT * FROM {contributions} WHERE id = ?', [$id]);
        $chosen = in_array($basis, ['staff', 'helper'], true);
        if ($basis === 'staff') {
            $this->person($id, true);
            $this->trustByRule((int) $c['card_id']);
        }
        foreach ($c['kind'] === 'transcription' ? $this->readings($c, "'waiting', 'accepted'") : [] as $o) {
            $other = (int) $o['id'];
            if ($other === $id || strtok($o['lang'], '-') !== strtok($c['lang'], '-')) {
                continue;
            }
            $alike = Text::overlap($c['body'], $o['body']);
            $same = $alike >= $this->rules()['agreementPercent'];
            // The text was made by checking and correcting this one, so this reader did a part of it.
            $grew = (int) $c['review_of'] > 0 && $other < $id && $alike >= 70;
            if ($o['status'] === 'accepted') {
                // One text for each page. Of corrections by line the last one counts, and the earlier ones stay.
                if (self::sameLines($c) === '') {
                    $this->db->run("UPDATE {contributions} SET status = 'removed', basis = 'other', reason = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ?", [self::OTHER, $this->stamp(), $by, $other]);
                }
            } elseif (($same || $grew) && (int) $o['card_id'] !== (int) $c['card_id']) {
                $this->settle($other, 'agreed', $by, $basis, $agreed);
                if ($basis === 'staff') {
                    $this->person($other, true);
                    $this->trustByRule((int) $o['card_id']);
                }
            } elseif ($same || $chosen || $basis === 'agreement') {
                $this->db->run("UPDATE {contributions} SET status = 'rejected', basis = 'other', reason = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'waiting'", [$chosen ? self::OTHER : self::MOST, $this->stamp(), $by, $other]);
                if ($basis === 'staff') {
                    $this->person($other, false);
                }
            } else {
                // Published because the card is trusted, and somebody read it differently: that is worth a look.
                $this->db->run('UPDATE {contributions} SET stage = ?, rules_at = ?, place = ? WHERE id = ?', [self::PERSON, $this->rules()['version'], self::place($o), $other]);
            }
        }
        return true;
    }

    /** Marks a waiting contribution as good work and pays its card, once. */
    private function settle(int $id, string $status, string $by, string $basis, int $agreed): bool
    {
        $done = $this->db->run(
            "UPDATE {contributions} SET status = ?, basis = ?, agreed = CASE WHEN agreed > ? THEN agreed ELSE ? END, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'waiting'",
            [$status, $basis, $agreed, $agreed, $this->stamp(), $by, $id],
        );
        if ($done !== 1) {
            return false;
        }
        $c = $this->db->row('SELECT * FROM {contributions} WHERE id = ?', [$id]);
        $credits = $this->settings->creditsPerNote;
        $places = self::places($c);
        if ((int) $c['review_of'] > 0) {
            $credits = $this->settings->creditsPerCheck;
        } elseif (in_array($c['kind'], Settings::FULL_PAGE_KINDS, true) && (!isset($places['of']) || isset($places['all']))) {
            // The same page pays in full once, so that splitting it into lines gains nothing. A few corrected lines pay as a note.
            $earlier = $this->db->count(
                "SELECT COUNT(*) FROM {contributions} WHERE card_id = ? AND item_id = ? AND file_id = ? AND page = ? AND kind = ? AND status IN ('accepted', 'agreed', 'removed')
                 AND (layout IS NULL OR layout NOT LIKE ? OR layout LIKE ?) AND id <> ?",
                [(int) $c['card_id'], $c['item_id'], $c['file_id'], (int) $c['page'], $c['kind'], '{"of"%', '%"all"%', $id],
            );
            $credits = $earlier === 0 ? $this->settings->creditsPerPage : $credits;
        }
        $this->db->run('UPDATE {cards} SET credits = credits + ?, accepted = accepted + 1 WHERE id = ?', [$credits, (int) $c['card_id']]);
        return true;
    }

    public function reject(int $id, string $reason, string $by, string $basis = ''): bool
    {
        $done = $this->db->run(
            "UPDATE {contributions} SET status = 'rejected', basis = ?, reason = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'waiting'",
            [$basis, Text::line($reason, 1000, 'reason'), $this->stamp(), $by, $id],
        );
        if ($done === 1) {
            $c = $this->db->row('SELECT card_id, item_id FROM {contributions} WHERE id = ?', [$id]);
            $this->db->run('UPDATE {cards} SET rejected = rejected + 1 WHERE id = ?', [(int) $c['card_id']]);
            $this->stir($c['item_id']);
            if ($basis === '') {
                $this->person($id, false);
                $this->trustByRule((int) $c['card_id']);
            }
        }
        return $done === 1;
    }

    /** Takes down something that was accepted before. */
    public function remove(int $id, string $by, string $basis = ''): bool
    {
        $done = $this->db->run(
            "UPDATE {contributions} SET status = 'removed', spot_check = CASE WHEN basis IN ('staff', 'helper') THEN spot_check ELSE 1 END, basis = CASE WHEN ? = '' THEN basis ELSE ? END, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'accepted'",
            [$basis, $basis, $this->stamp(), $by, $id],
        );
        if ($done === 1) {
            $c = $this->db->row('SELECT card_id, item_id FROM {contributions} WHERE id = ?', [$id]);
            $this->stir($c['item_id']);
            if ($basis === '') {
                $this->person($id, false);
                $this->trustByRule((int) $c['card_id']);
            }
        }
        return $done === 1;
    }

    /** Somebody looked at a text that was published by a rule, and it is right. */
    public function confirmText(int $id, string $by, string $basis = 'staff'): bool
    {
        $done = $this->db->run(
            "UPDATE {contributions} SET spot_check = CASE WHEN basis = 'helper' THEN spot_check ELSE 1 END, basis = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'accepted' AND basis NOT IN ('staff', ?)",
            [$basis, $this->stamp(), $by, $id, $basis],
        );
        if ($done === 1 && $basis === 'staff') {
            $this->person($id, true);
            $this->trustByRule($this->db->count('SELECT card_id FROM {contributions} WHERE id = ?', [$id]));
        }
        return $done === 1;
    }

    // ------------------------------------------------------- one card

    /** Takes down every text of a card that nobody in the archive has looked at. */
    public function removeUnchecked(int $cardId, string $by): int
    {
        $n = 0;
        foreach ($this->db->rows("SELECT id FROM {contributions} WHERE card_id = ? AND status = 'accepted' AND basis <> 'staff'", [$cardId]) as $row) {
            $n += $this->remove((int) $row['id'], $by, 'mass') ? 1 : 0;
        }
        return $n;
    }

    /**
     * Publishes what a card has waiting, after a sample of its work was compared. Nobody looked at each text, so they are
     * not marked as checked. A text that another reading of the page contradicts stays, to be decided by itself.
     */
    public function acceptAll(int $cardId, string $by): int
    {
        $n = 0;
        foreach ($this->db->rows("SELECT * FROM {contributions} WHERE card_id = ? AND status = 'waiting' ORDER BY id", [$cardId]) as $c) {
            foreach ($c['kind'] === 'transcription' ? $this->readings($c, self::sameLines($c) === '' ? "'waiting', 'accepted'" : "'waiting'") : [] as $o) {
                if ((int) $o['card_id'] !== $cardId && Text::overlap($c['body'], $o['body']) < $this->rules()['agreementPercent']) {
                    continue 2;
                }
            }
            $n += $this->accept((int) $c['id'], $by, 'trusted') ? 1 : 0;
        }
        return $n;
    }

    public function trust(int $cardId, bool $trusted): void
    {
        $this->db->run('UPDATE {cards} SET trusted = ? WHERE id = ?', [$trusted ? 1 : 0, $cardId]);
    }

    /** Gives or ends the trust that comes from the rule (2). What staff decided about a card themselves (1) stays. */
    private function trustByRule(?int $cardId = null): void
    {
        $after = $this->rules()['trustAfter'];
        $cards = $cardId === null
            ? $this->db->rows("SELECT id, trusted FROM {cards} WHERE status = 'active' AND trusted <> 1 AND (accepted > 0 OR trusted = 2)")
            : $this->db->rows("SELECT id, trusted FROM {cards} WHERE status = 'active' AND trusted <> 1 AND id = ?", [$cardId]);
        foreach ($after === 0 ? array_filter($cards, static fn (array $c): bool => (int) $c['trusted'] === 2) : $cards as $card) {
            $record = $this->record((int) $card['id']);
            $trusted = $after > 0 && $record['right'] >= $after && $record['wrong'] === 0 ? 2 : 0;
            if ($trusted !== (int) $card['trusted']) {
                $this->db->run('UPDATE {cards} SET trusted = ? WHERE id = ?', [$trusted, (int) $card['id']]);
            }
        }
    }

    // ------------------------------------------------------- what was found

    /** What staff found when they checked a card's texts. @return array{right: int, wrong: int, other: int} */
    public function record(int $cardId): array
    {
        return $this->found('card_id = ?', [$cardId]);
    }

    /**
     * What staff found in the sample, and in published texts that they went over: how often each rule was right, and how
     * often their agent said the same as they did.
     *
     * @return array<string, array{right: int, wrong: int}> agreement, trusted and helper
     */
    public function sample(): array
    {
        $out = [];
        foreach (['agreement' => 'agreed > 0', 'trusted' => 'agreed = 0'] as $rule => $which) {
            $found = $this->found("spot_check = 1 AND $which", []);
            $out[$rule] = ['right' => $found['right'], 'wrong' => $found['wrong'] + $found['other']];
        }
        return $out + ['helper' => [
            'right' => $this->db->count('SELECT COUNT(*) FROM {advice} WHERE agrees = 1'),
            'wrong' => $this->db->count('SELECT COUNT(*) FROM {advice} WHERE agrees = 0'),
        ]];
    }

    private function found(string $where, array $args): array
    {
        $row = $this->db->row(
            "SELECT SUM(CASE WHEN status IN ('accepted', 'agreed') AND basis = 'staff' THEN 1 ELSE 0 END) AS good,
                    SUM(CASE WHEN status IN ('rejected', 'removed') AND basis NOT IN ('other', 'helper', 'mass') AND reviewed_by <> '' THEN 1 ELSE 0 END) AS bad,
                    SUM(CASE WHEN basis = 'other' THEN 1 ELSE 0 END) AS other FROM {contributions} WHERE $where",
            $args,
        );
        return ['right' => (int) $row['good'], 'wrong' => (int) $row['bad'], 'other' => (int) $row['other']];
    }

    /**
     * What other numbers would do to the pages that enough agents have read. Read from up to 200 of them.
     *
     * @return array{pages: int, at: array<int, int>} for each percent, how many pages would be published
     */
    public function preview(): array
    {
        $at = array_fill_keys([80, 85, 90, 95, 98, 100], 0);
        if ($this->rules()['agreeingCards'] === 0) {
            return ['pages' => 0, 'at' => $at];
        }
        $pages = 0;
        foreach ($this->db->rows('SELECT c.* FROM {contributions} c WHERE ' . self::pile('any') . " AND c.kind = 'transcription' AND c.stage > 0 AND c.spot_check = 0 ORDER BY c.id LIMIT 200") as $c) {
            $readings = $this->readings($c);
            if ($readings === [] || $this->known($c) !== null || count(self::near($readings[0], $readings)) < $this->rules()['agreeingCards']) {
                continue;
            }
            $pages++;
            foreach (array_keys($at) as $percent) {
                $at[$percent] += self::judge($readings, ['agreementPercent' => $percent] + $this->rules())['stage'] === self::FITS ? 1 : 0;
            }
        }
        return ['pages' => $pages, 'at' => $at];
    }

    /** Publishes the pages that fit the rules since they were changed. @return array{published: int, sample: int} */
    public function publishFitting(int $limit = 200): array
    {
        $done = ['published' => 0, 'sample' => 0];
        foreach ($this->db->rows('SELECT c.* FROM {contributions} c WHERE ' . self::pile('fits') . " ORDER BY c.id LIMIT $limit") as $c) {
            $this->weigh($c);
            $done[$this->db->count("SELECT COUNT(*) FROM {contributions} WHERE status = 'waiting' AND place = ?", [$c['place']]) === 0 ? 'published' : 'sample']++;
        }
        return $done;
    }

    /** A pile of waiting pages, as a condition on table c. Each page is there once, with its first reading. */
    private static function pile(string $name): string
    {
        $stage = ['agents' => self::AGENTS, 'decide' => self::PERSON, 'fits' => self::FITS][$name] ?? null;
        return "c.status = 'waiting'" . ($stage !== null ? " AND c.stage = $stage" : '')
            // What an older version saved has no place until it is sorted.
            . " AND (c.place = '' OR NOT EXISTS (SELECT 1 FROM {contributions} o WHERE o.place = c.place AND o.status = 'waiting' AND o.id < c.id))";
    }

    /** @return array{decide: int, agents: int, fits: int, published: int} how much is in each pile. `published` are the texts that nobody in the archive has looked at. */
    public function piles(): array
    {
        $count = [];
        foreach (['decide', 'agents', 'fits'] as $name) {
            $count[$name] = $this->db->count('SELECT COUNT(*) FROM {contributions} c WHERE ' . self::pile($name));
        }
        return $count + ['published' => $this->db->count("SELECT COUNT(*) FROM {contributions} WHERE status = 'accepted' AND basis <> 'staff'")];
    }

    // ------------------------------------------------------- agents check

    /** Remembers that a reader opened a scan. A check counts only from someone who did. */
    private function opened(array $reader, string $fileId): void
    {
        if ($reader['card'] !== null || isset($reader['helper'])) {
            $this->db->bump(self::sight($reader['bucket'], $fileId), 's' . $this->day());
        }
    }

    private function hasOpened(string $bucket, string $fileId): bool
    {
        return $this->db->count('SELECT COUNT(*) FROM {usage} WHERE bucket = ?', [self::sight($bucket, $fileId)]) > 0;
    }

    private static function sight(string $bucket, string $fileId): string
    {
        return 'seen:' . substr(hash('sha256', "$bucket\0$fileId"), 0, 40);
    }

    /**
     * Texts that wait for a check, for a reader with a card who did not work on them. Each says how many agents have read
     * it, and where they differ, so that a check begins there.
     *
     * @return array<string, list<array>> by file id
     */
    private function drafts(string $itemId, array $reader): array
    {
        if ($reader['card'] === null || $this->rules()['shareDrafts'] === 0) {
            return [];
        }
        $places = [];
        foreach ($this->db->rows(
            "SELECT c.*, k.origin, k.person, k.trusted, k.accepted FROM {contributions} c JOIN {cards} k ON k.id = c.card_id
             WHERE c.item_id = ? AND c.kind = 'transcription' AND c.file_id <> '' AND c.status = 'waiting' AND k.status = 'active' ORDER BY c.id LIMIT 200",
            [$itemId],
        ) as $c) {
            $places[self::place($c)][] = $c;
        }
        $drafts = [];
        foreach ($places as $readings) {
            $of = self::places($readings[0])['of'] ?? null;
            if ($of !== null && $of !== $this->layout($readings[0]['file_id'])?->version) {
                // The archive replaced its file, so these line numbers may not be right any more.
                continue;
            }
            foreach ($readings as $c) {
                if ((int) $c['card_id'] === (int) $reader['card']['id'] || ($c['person'] !== '' && $c['person'] === $reader['card']['person'])) {
                    continue 2;
                }
            }
            $page = self::judge($readings, $this->rules());
            $final = $page['final'];
            $lines = self::byLine($final) ?: self::lineByLine($final['body']);
            $drafts[$final['file_id']][] = [
                'id' => (int) $final['id'],
                'page' => (int) $final['page'] ?: null,
                'region' => $final['region'] !== '' ? $final['region'] : null,
                'lang' => $final['lang'],
                'lines' => $lines,
                'unclear' => $final['unclear'] !== '' ? $final['unclear'] : null,
                'quality' => [
                    'read_by' => $page['readers'],
                    'agree' => count($page['group']),
                    'wanted' => max(1, $this->rules()['agreeingCards']),
                    'models' => array_values(array_unique(array_filter(array_column($readings, 'tool')))),
                    'checked_by_staff' => false,
                ],
                'readers_differ' => self::disputes($final, $readings),
            ];
        }
        return $drafts;
    }

    /** @return array<int, string> the lines of a text, from 1 */
    private static function lineByLine(string $text): array
    {
        $lines = explode("\n", $text);
        return array_combine(range(1, count($lines)), $lines);
    }

    /**
     * Where the readings of a page differ from the text that stands: the line, what stands there, and what others read.
     * A reading that has little in common with it is another text, and not a list of places to look at.
     *
     * @return list<array{line: int, here: string, others: list<string>}>
     */
    private static function disputes(array $final, array $readings): array
    {
        $numbers = array_keys(self::byLine($final));
        $out = [];
        foreach ($readings as $o) {
            foreach ((int) $o['id'] === (int) $final['id'] || Text::overlap($final['body'], $o['body']) < 50 ? [] : Text::differences($final['body'], $o['body']) as $d) {
                $line = $numbers[$d['line'] - 1] ?? $d['line'];
                $out["$line\0{$d['here']}"] ??= ['line' => $line, 'here' => $d['here'], 'others' => []];
                if (!in_array($d['other'], $out["$line\0{$d['here']}"]['others'], true)) {
                    $out["$line\0{$d['here']}"]['others'][] = $d['other'];
                }
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return array_slice($out, 0, 60);
    }

    /**
     * A check of a text that another agent read: what it would be after the changes, as a reading of its own.
     *
     * @return array{0: array, 1: string, 2: int} the text that was checked, the text after the check, and how many lines changed
     */
    private function check(array $card, array $in): array
    {
        $bad = static fn (string $why): Problem => new Problem(422, 'Invalid contribution', $why);
        $c = is_int($in['check_of']) ? $this->db->row("SELECT * FROM {contributions} WHERE id = ? AND kind = 'transcription' AND status IN ('waiting', 'accepted', 'agreed')", [$in['check_of']]) : null;
        if ($c === null || ($c['status'] === 'waiting' && $this->rules()['shareDrafts'] === 0)) {
            throw $bad('The text in `check_of` is not here any more. Read the item again.');
        }
        foreach ($this->readings($c, "'waiting', 'accepted', 'agreed'") as $o) {
            if ((int) $o['card_id'] === (int) $card['id'] || ($o['person'] !== '' && $o['person'] === $card['person'])) {
                throw $bad('You already read or checked this page. Another agent has to do the next check.');
            }
        }
        if (!$this->hasOpened('card:' . $card['id'], $c['file_id'])) {
            throw $bad("A check compares the text with the scan. Open the scan here first, at files/{$c['file_id']}, and then send the check.");
        }
        $lines = self::byLine($c) ?: self::lineByLine($c['body']);
        $changes = $in['changes'] ?? null;
        if (!is_array($changes)) {
            throw $bad('`changes` holds the lines that are wrong, by number: {"5": "the whole line as it is on the page"}. Send {} when every line is right.');
        }
        $changed = 0;
        foreach ($changes as $n => $text) {
            if (!isset($lines[$n]) || !is_string($text)) {
                throw $bad('`changes` holds only lines of the text that was checked, by number.');
            }
            $text = Text::clean(str_replace(["\r", "\n"], ' ', $text), 4000, 'changes');
            $changed += $text !== $lines[$n] ? 1 : 0;
            $lines[$n] = $text;
        }
        return [$c, implode("\n", $lines), $changed];
    }
}
