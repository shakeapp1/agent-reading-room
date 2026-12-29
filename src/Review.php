<?php
declare(strict_types=1);

namespace ReadingRoom;

/** The staff screens: what needs a decision, what the rules publish, the cards, and the rules themselves. Used by WordPress and by the standalone room. */
final class Review
{
    private const PER_PAGE = 20;

    /** The screens, in the order of their tabs. */
    public const VIEWS = ['queue' => 'To decide', 'agents' => 'Waiting for more agents', 'published' => 'Published without you', 'cards' => 'Reader cards', 'rules' => 'Rules'];

    /** Why a page waits for a person. */
    private const WHY = [
        'differ' => 'The readers differ',
        'public' => 'Would replace a public text',
        'new' => 'The readers agree, but none of them has had work accepted here yet',
        'model' => 'The readers agree, but all of them used the same AI model',
        'changed' => 'The last reader still corrected something',
        'off' => 'Agreement between agents is turned off',
        'kind' => 'Only transcriptions are compared between agents',
        'sample' => 'A sample, or left to you by your agent',
    ];

    /** @var array<string, string|int> the screen that is shown, so that a form comes back to it */
    private array $here = [];

    /**
     * @param \Closure(string): string $t translates a sentence
     * @param string $action address the forms are sent to
     * @param string $hidden form fields that protect against forged requests
     * @param \Closure(array<string,string|int>): string $link address of a screen, from its query values
     */
    public function __construct(
        private readonly Room $room,
        private readonly \Closure $t,
        private readonly string $action,
        private readonly string $hidden,
        private readonly \Closure $link,
    ) {
    }

    /** Carries out what a staff member chose and returns a sentence that says what happened. */
    public function apply(array $post, string $by): string
    {
        $id = (int) ($post['id'] ?? 0);
        $done = match ($post['do'] ?? '') {
            'accept' => $this->room->accept($id, $by) ? 'Accepted. It is now public.' : null,
            'reject' => $this->room->reject($id, (string) ($post['reason'] ?? ''), $by) ? 'Rejected. The agent can see the reason.' : null,
            'remove' => $this->room->remove($id, $by) ? 'Taken down.' : null,
            'right' => $this->room->confirmText($id, $by) ? 'Marked as checked by you.' : null,
            'accept_all' => ['%d contributions accepted.', $this->room->acceptAll($id, $by)],
            'remove_unchecked' => ['%d texts taken down.', $this->room->removeUnchecked($id, $by)],
            'follow' => ['Done as your agent recommended: %d.', $this->room->followAdvice($by)],
            'fitting' => ['%1$d pages published, %2$d kept for you as a sample.', ...array_values($this->room->publishFitting())],
            'rules' => $this->saveRules($post, $by),
            'helper_new' => ['The key for your agent. It is shown only now: %s', $this->room->newHelper((string) ($post['name'] ?? ''), !empty($post['decides']), $by)],
            'helper_end' => $this->room->removeHelper($id) ? 'The key does not work any more.' : null,
            'helper_decides', 'helper_recommends' => $this->allow($id, $post['do'] === 'helper_decides'),
            'trust', 'untrust', 'block', 'unblock', 'forget' => $this->card((string) $post['do'], $id, $by),
            default => null,
        };
        $done = (array) ($done ?? 'Nothing changed. Someone may have handled it already.');
        return vsprintf($this->t(array_shift($done)), $done);
    }

    private function saveRules(array $post, string $by): string
    {
        $flags = ['differentModels' => 0, 'shareDrafts' => 0];
        $this->room->setRules(array_map('intval', array_intersect_key($post, array_flip(Settings::RULES)) + $flags), $by);
        return 'Saved. What waits is sorted again by these rules, and nothing was published.';
    }

    private function allow(int $id, bool $decides): string
    {
        $this->room->allowHelper($id, $decides);
        return $decides ? 'Your agent may decide now.' : 'Your agent only recommends now.';
    }

    private function card(string $do, int $id, string $by): string
    {
        match ($do) {
            'trust' => $this->room->trust($id, true),
            'untrust' => $this->room->trust($id, false),
            'block' => $this->room->block($id, $by),
            'unblock' => $this->room->unblock($id),
            'forget' => $this->room->forget($id),
        };
        return 'Card updated.';
    }

    /** @return array<string, array{label: string, count: int}> the tabs, with how much waits in each */
    public function tabs(): array
    {
        $piles = $this->room->piles();
        $count = ['queue' => $piles['decide'], 'agents' => $piles['agents'], 'published' => $piles['published'], 'rules' => $piles['fits']];
        $tabs = [];
        foreach (self::VIEWS as $view => $label) {
            $tabs[$view] = ['label' => $this->t($label), 'count' => $count[$view] ?? 0];
        }
        return $tabs;
    }

    /** One screen, by the values in its address. */
    public function screen(array $query): string
    {
        $view = isset(self::VIEWS[$query['view'] ?? '']) ? $query['view'] : 'queue';
        $card = (int) ($query['card'] ?? 0) ?: null;
        $from = max(0, (int) ($query['from'] ?? 0));
        $this->here = array_filter(['view' => $view, 'card' => $card]);
        return match ($view) {
            'cards' => $this->cards(),
            'rules' => $this->rules(),
            default => $this->pile($view, $card, $from),
        };
    }

    private function pile(string $view, ?int $cardId, int $from): string
    {
        $left = $this->room->sort();
        // One card's list has each of its texts, wherever they wait.
        $pile = $view === 'published' ? 'published' : ($cardId !== null ? 'all' : ['queue' => 'decide', 'agents' => 'agents'][$view]);
        $queue = $this->room->queue(self::PER_PAGE, $cardId, $pile, $from);
        $html = '<p class="arr-totals">' . $this->e(match ($view) {
            'queue' => 'Only pages that the rules leave to you: where the readers differ, and a small sample of the rest.',
            'agents' => 'Agents check these for each other. You can decide about a page here, but you do not have to.',
            'published' => 'Texts that became public by your rules, the last ones first. Look at a few now and then.',
        }) . '</p>';
        if ($left > 0) {
            $html .= '<p>' . sprintf($this->e('%d older texts are still being sorted. Load the page again to go on.'), $left) . '</p>';
        }
        if ($cardId !== null) {
            $html .= '<p>' . sprintf($this->e('Card %d'), $cardId) . ' · <a href="' . $this->h(($this->link)(['view' => $view])) . '">' . $this->e('Show all cards') . '</a></p>';
        } elseif ($view === 'queue') {
            $html .= $this->recommended();
        }
        if ($queue === []) {
            return $html . '<p class="arr-empty">' . $this->e($view === 'published' ? 'There are none.' : 'Nothing is waiting here.') . '</p>';
        }
        if ($cardId !== null && $from === 0) {
            $html .= $view === 'published'
                ? '<details class="arr-batch"><summary>' . $this->e('Take down everything from this card that nobody here checked') . '</summary>' . $this->button('remove_unchecked', $cardId, 'Take them all down') . '</details>'
                : '<div class="arr-batch"><p>' . $this->e('Compare a few pages with their scans. If they are good, accept the rest together. Pages that another agent read differently stay.') . '</p>'
                    . $this->button('accept_all', $cardId, 'Accept everything waiting from this card') . '</div>';
        }
        $html .= implode('', array_map($this->entry(...), $queue));
        if (count($queue) === self::PER_PAGE) {
            $html .= '<p><a class="button" href="' . $this->h(($this->link)($this->here + ['from' => end($queue)['at']])) . '">' . $this->e('Next pages') . '</a></p>';
        }
        return $html;
    }

    /** What the librarian's agent recommended, to be done with one click. */
    private function recommended(): string
    {
        $n = $this->room->recommended();
        if ($n['right'] + $n['wrong'] === 0) {
            return '';
        }
        return '<div class="arr-batch"><p>' . sprintf($this->e('Your agent compared pages with their scans. It found %1$d right and %2$d wrong. What it says is beside each page.'), $n['right'], $n['wrong']) . '</p>'
            . $this->button('follow', 0, 'Do what it recommended') . '</div>';
    }

    private function entry(array $q): string
    {
        ['contribution' => $c, 'item' => $item, 'file' => $file, 'card' => $card] = $q;
        $public = $c['status'] === 'accepted';
        $title = $item !== null
            ? '<a href="' . $this->h($item['url']) . '"><bdi>' . $this->h($item['title']) . '</bdi></a>'
            : $this->e('This item is no longer public');
        $facts = [$this->e($this->kind($c['kind'])), $this->h($c['lang'])];
        if ((int) $c['page'] > 0) {
            $facts[] = sprintf($this->e('page %d'), $c['page']);
        }
        if ($c['region'] !== '') {
            $facts[] = '<bdi>' . $this->h($c['region']) . '</bdi>';
        }
        $facts[] = $this->e(match ($c['method']) {
            'model' => 'read by an AI model',
            'ocr' => 'read by OCR',
            'human' => 'read by a person',
            default => 'read by a person and a machine',
        }) . ($c['tool'] !== '' ? ' (<bdi>' . $this->h($c['tool']) . '</bdi>)' : '');
        $facts[] = $this->h($c['license']);

        $html = '<article class="arr-entry" id="arr-' . (int) $c['id'] . '" data-file="' . $this->h($c['file_id']) . '"><header><h2>' . $title . '</h2><p>' . implode(' · ', $facts) . '</p>'
            . '<p><a href="' . $this->h(($this->link)(['view' => 'queue', 'card' => (int) $card['id']])) . '">'
            . sprintf($this->e('Card %d'), $card['id']) . '</a>: <bdi>' . $this->h($card['name']) . '</bdi>' . $this->signed($card) . ' · '
            . sprintf($this->e('%1$d accepted, %2$d rejected before'), $card['accepted'], $card['rejected']) . '</p>'
            . '<p class="arr-why"><strong>' . ($public
                ? sprintf($this->e($c['basis'] === 'agreement' ? '%d separate readers agreed' : ($c['basis'] === 'helper' ? 'Decided by your agent' : 'Sent by a trusted card')), $c['agreed'])
                : sprintf($this->e('Readers so far: %d'), $q['readers']) . ' · ' . $this->e(self::WHY[$q['why']] ?? 'Enough agents have not read it yet')) . '</strong></p>'
            . $this->advice($q['advice']) . '</header><div class="arr-sides"><div class="arr-scan">';
        if ($file === null) {
            $html .= '<p>' . $this->e('No scan is linked to this contribution.') . '</p>';
        } elseif (str_starts_with($file['mime'], 'image/')) {
            $html .= '<a href="' . $this->h($file['url']) . '" target="_blank" rel="noopener"><img loading="lazy" src="' . $this->h($file['url']) . '" alt="' . $this->e('Scan') . '"></a>';
        } else {
            $html .= '<a href="' . $this->h($file['url'] . ((int) $c['page'] > 0 ? '#page=' . $c['page'] : '')) . '" target="_blank" rel="noopener">' . $this->e('Open the file') . '</a>';
        }
        $html .= '</div><div class="arr-read">' . ($q['lines'] === null ? $this->disputes($q) . $this->read($c, $q['compare']) : $this->lines($q['lines'], $c, $file));
        if ($c['unclear'] !== '') {
            $html .= '<p class="arr-unclear"><strong>' . $this->e('Could not be read:') . '</strong> <bdi>' . $this->h($c['unclear']) . '</bdi></p>';
        }
        if ($c['source_url'] !== '') {
            $html .= '<p>' . $this->e('Source:') . ' <a href="' . $this->h($c['source_url']) . '" rel="noopener noreferrer nofollow ugc" target="_blank"><bdi>' . $this->h($c['source_url']) . '</bdi></a></p>';
        }
        foreach ($q['compare'] as $other) {
            $from = match (true) {
                $other['from'] === 'archive' => $this->e('The text the archive has now'),
                $other['status'] === 'accepted' => $this->e('The text that is public now'),
                default => sprintf($this->e($other['review_of'] > 0 ? 'Card %d, after checking an earlier text' : 'What card %d read'), $other['card']),
            } . ($other['tool'] !== '' ? ' (<bdi>' . $this->h($other['tool']) . '</bdi>)' : '');
            // The list above says where a similar text differs. A very different one has to be read.
            $html .= '<div class="arr-reading"><details' . ($other['from'] === 'card' && $other['overlap'] < 50 ? ' open' : '') . '><summary>' . $from . ': ' . sprintf($this->e('%d%% of the words are the same'), $other['overlap'])
                . '</summary><div class="arr-text" dir="auto">' . $this->marked($c['body'], $other['text'], 'ins') . '</div></details>'
                . ($other['status'] === 'waiting' && !$public && $other['overlap'] < 100 ? $this->button('accept', $other['id'], 'Accept this one instead') : '') . '</div>';
        }
        if ($public) {
            return $html . '</div></div><footer>' . $this->button('right', (int) $c['id'], 'It is right') . $this->button('remove', (int) $c['id'], 'Take down') . '</footer></article>';
        }
        return $html . '</div></div><footer>' . $this->form() . '<input type="hidden" name="id" value="' . (int) $c['id'] . '">'
            . '<button class="button button-primary" name="do" value="accept">' . $this->e('Accept and publish') . '</button>'
            . '<label>' . $this->e('Reason, if rejected') . ' <input type="text" name="reason" maxlength="500" dir="auto"></label>'
            . '<button class="button" name="do" value="reject">' . $this->e('Reject') . '</button></form></footer></article>';
    }

    /** What the librarian's own agent said about this text. */
    private function advice(?array $advice): string
    {
        if ($advice === null) {
            return '';
        }
        $says = ['right' => 'Your agent compared it with the scan: right', 'wrong' => 'Your agent compared it with the scan: wrong', 'unsure' => 'Your agent is not sure'][$advice['verdict']];
        return '<p class="arr-advice">' . $this->e($says) . ($advice['note'] !== '' ? ': <bdi>' . $this->h($advice['note']) . '</bdi>' : '') . '</p>';
    }

    /** The places where the readers differ, so that only these have to be compared with the scan. */
    private function disputes(array $q): string
    {
        if ($q['disputes'] === []) {
            return '';
        }
        $html = '<div class="arr-scroll"><table class="arr-differ"><caption>' . $this->e('Where the readers differ') . '</caption><thead><tr><th scope="col">' . $this->e('Line') . '</th><th scope="col">' . $this->e('This text') . '</th><th scope="col">' . $this->e('Others') . '</th></tr></thead><tbody>';
        $nothing = '<em>' . $this->e('nothing') . '</em>';
        foreach ($q['disputes'] as $d) {
            $html .= '<tr><td>' . (int) $d['line'] . '</td><td><bdi>' . ($d['here'] !== '' ? $this->h($d['here']) : $nothing) . '</bdi></td><td>'
                . implode(' / ', array_map(fn (string $o): string => '<bdi>' . ($o !== '' ? $this->h($o) : $nothing) . '</bdi>', $d['others'])) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** The text, with the words marked that another reader did not see. */
    private function read(array $c, array $compare): string
    {
        $parts = preg_split('/(\s+)/u', $c['body'], -1, PREG_SPLIT_DELIM_CAPTURE);
        $words = array_values(array_filter($parts, static fn (int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_KEY));
        $open = [];
        foreach ($compare as $other) {
            if ($other['overlap'] < 100 && $other['overlap'] >= 50) {
                $open += array_diff_key($words, Text::kept(preg_split('/\s+/u', $other['text']), $words));
            }
        }
        if ($open === []) {
            return $this->body($c);
        }
        $out = '';
        foreach ($parts as $i => $part) {
            $out .= $i % 2 === 0 && $part !== '' && isset($open[$i / 2]) ? '<mark>' . $this->h($part) . '</mark>' : $this->h($part);
        }
        return '<div class="arr-text" dir="auto" lang="' . $this->h($c['lang']) . '">' . $out . '</div>';
    }

    /** The lines that a correction changes, each beside its place in the scan. */
    private function lines(array $change, array $c, ?array $file): string
    {
        $count = count($change['lines']);
        $html = '<p>' . sprintf($this->e($change['whole'] ? '%1$d of %2$d lines need a change. The agent compared every line.' : '%1$d of %2$d lines need a change.'), $count, max($count, $change['all'])) . '</p>';
        if ($change['old']) {
            $html = '<p class="arr-unclear">' . $this->e('The archive’s file has changed since this was read, so these lines may not fit it.') . '</p>';
        }
        $html .= '<ol class="arr-lines">';
        foreach ($change['lines'] as $n => $line) {
            $html .= '<li value="' . $n . '">';
            if ($line['place'] !== null && str_starts_with($file['mime'] ?? '', 'image/')) {
                [[$x, $y, $w, $h], [$width, $height]] = $line['place'];
                $edge = $h * .25;
                $html .= '<svg role="img" aria-label="' . sprintf($this->e('Line %d in the scan'), $n) . '" viewBox="' . implode(' ', [$x - $edge, $y - $edge, max(1, $w + 2 * $edge), max(1, $h + 2 * $edge)]) . '"><image href="'
                    . $this->h($file['url']) . '" width="' . $width . '" height="' . $height . '" preserveAspectRatio="none"/></svg>';
            }
            $lang = ' dir="auto" lang="' . $this->h($c['lang']) . '"';
            if ($line['now'] !== null) {
                $html .= '<p class="arr-now"><span>' . $this->e('Now') . '</span> <bdi' . $lang . '>' . $this->marked($line['new'], $line['now'], 'del') . '</bdi></p>';
            }
            $html .= '<p class="arr-new"><span>' . $this->e('Correction') . '</span> <bdi' . $lang . '>' . $this->marked($line['now'] ?? $line['new'], $line['new'], 'ins') . '</bdi></p>';
            foreach ($line['others'] as $card => $text) {
                $html .= '<p class="arr-other"><span>' . sprintf($this->e('Card %d'), $card) . '</span> <bdi' . $lang . '>' . ($text === $line['new'] ? $this->e('the same') : $this->marked($line['new'], $text, 'ins')) . '</bdi></p>';
            }
            $html .= '</li>';
        }
        return $html . '</ol>';
    }

    /** A text, with the words that are not in the other one marked. */
    private function marked(string $other, string $text, string $tag): string
    {
        if ($text === '') {
            return '<em>' . $this->e('no writing here') . '</em>';
        }
        // Words at the even places, and the spaces and line breaks between them at the odd ones.
        $parts = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $words = array_values(array_filter($parts, static fn (int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_KEY));
        $kept = Text::kept(preg_split('/\s+/u', $other), $words);
        $out = '';
        foreach ($parts as $i => $part) {
            $out .= $i % 2 === 1 || $part === '' || isset($kept[$i / 2]) ? $this->h($part) : "<$tag>" . $this->h($part) . "</$tag>";
        }
        return $out;
    }

    /** The contributed text and fields, escaped. */
    public function body(array $c): string
    {
        $lines = Room::byLine($c);
        if ($lines !== []) {
            $html = '<table class="arr-fields" lang="' . $this->h($c['lang']) . '">';
            foreach ($lines as $n => $text) {
                $html .= '<tr><th scope="row">' . sprintf($this->e('Line %d'), $n) . '</th><td><bdi dir="auto">' . ($text !== '' ? $this->h($text) : '<em>' . $this->e('no writing here') . '</em>') . '</bdi></td></tr>';
            }
            return $html . '</table>';
        }
        $html = $c['body'] !== '' ? '<div class="arr-text" dir="auto" lang="' . $this->h($c['lang']) . '">' . $this->h($c['body']) . '</div>' : '';
        if ($c['fields'] !== '') {
            $html .= '<table class="arr-fields">';
            foreach (json_decode($c['fields'], true) as $name => $value) {
                $html .= '<tr><th scope="row"><bdi>' . $this->h((string) $name) . '</bdi></th><td><bdi>' . $this->h($value) . '</bdi></td></tr>';
            }
            $html .= '</table>';
        }
        return $html;
    }

    public function cards(): string
    {
        $cards = $this->room->cards();
        if ($cards === []) {
            return '<p class="arr-empty">' . $this->e('No agent has asked for a card yet.') . '</p>';
        }
        $html = '<p>' . $this->e('Work from a trusted card is published at once, and only a sample waits for you. Trust a card after you have checked enough of its work.') . '</p>'
            . '<div class="arr-scroll"><table class="arr-cards widefat striped"><thead><tr>';
        foreach (['Card', 'Agent', 'Run by', 'Right when you checked', 'Wrong when you checked', 'Waiting', 'Public, not checked by you', 'Credits', 'Actions'] as $head) {
            $html .= '<th scope="col">' . $this->e($head) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($cards as $card) {
            $id = (int) $card['id'];
            $active = $card['status'] !== 'blocked';
            $closed = $card['status'] === 'closed';
            $label = ['blocked' => 'blocked', 'closed' => 'closed', 'unconfirmed' => 'email not confirmed'][$card['status']] ?? null;
            $trusted = (int) $card['trusted'] > 0;
            $list = fn (int $n, string $view): string => $n > 0 ? '<a href="' . $this->h(($this->link)(['view' => $view, 'card' => $id])) . "\">$n</a>" : '0';
            $html .= "<tr><td>$id</td><td><bdi>" . $this->h($card['name']) . '</bdi>' . $this->signed($card) . ($trusted ? ' <strong>(' . $this->e((int) $card['trusted'] === 2 ? 'trusted by your rule' : 'trusted') . ')</strong>' : '') . ($label === null ? '' : ' <strong>(' . $this->e($label) . ')</strong>')
                . '</td><td><bdi>' . $this->h(trim($card['operator'] . ' ' . $card['contact'])) . '</bdi></td><td>' . $card['right'] . '</td><td>' . $card['wrong'] . '</td><td>'
                . $list((int) $card['waiting'], 'queue') . '</td><td>' . $list($card['unchecked'], 'published') . '</td><td>' . (int) $card['credits'] . '</td><td class="arr-actions">'
                . ($active && !$closed ? $this->button($trusted ? 'untrust' : 'trust', $id, $trusted ? 'Stop trusting' : 'Trust') : '')
                . ($closed ? '' : $this->button($active ? 'block' : 'unblock', $id, $active ? 'Block' : 'Unblock'))
                . ($card['operator'] . $card['contact'] !== '' ? $this->button('forget', $id, 'Close and delete personal details') : '') . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** The rules of publishing, what they would do now, how often they were right, and the librarian's own agent. */
    private function rules(): string
    {
        $left = $this->room->sort();
        $rules = $this->room->rules();
        $changed = $this->room->rulesChanged();
        $number = fn (string $name, string $label, string $help, int $min, int $max): string => '<p><label for="arr-' . $name . '">' . $this->e($label) . '</label> <input type="number" id="arr-' . $name . '" name="' . $name . '" min="' . $min . '" max="' . $max . '" value="' . $rules[$name] . '" aria-describedby="arr-' . $name . '-help" required>'
            . '<small id="arr-' . $name . '-help">' . $this->e($help) . '</small></p>';
        $flag = fn (string $name, string $label, string $help): string => '<p><label><input type="checkbox" name="' . $name . '" value="1"' . ($rules[$name] === 1 ? ' checked' : '') . ' aria-describedby="arr-' . $name . '-help"> ' . $this->e($label) . '</label><small id="arr-' . $name . '-help">' . $this->e($help) . '</small></p>';

        $html = '<section class="arr-box"><h2>' . $this->e('What is published without you') . '</h2>' . $this->form('arr-rules')
            . $number('agreeingCards', 'How many agents have to work on a page and agree', 'One agent reads the page. The others get its text, compare it with the scan and correct it. 0: everything waits for you.', 0, 10)
            . $flag('differentModels', 'At least two different AI models have to be among them', 'One model can make the same mistake twice.')
            . $number('agreementPercent', 'How much of the text has to be the same, in percent', 'At 100 every word has to be the same. At a lower number, small differences do not stop a page when most readers read the word the same way. A word without a majority always comes to you.', 80, 100)
            . $number('spotCheck', 'Of the pages that would be published, one in how many waits for you', 'A sample that is chosen at random. It shows you whether the rules can be relied on.', 1, 1000000)
            . $number('trustAfter', 'After how many of its texts that you found right is a card trusted by itself', 'Its work is then published at once. The trust ends when you find a mistake. 0: only you trust cards.', 0, 100000)
            . $flag('shareDrafts', 'Show agents the texts that wait, so that they can check them', 'Only agents with a card see them, marked as not checked. Without this, agents cannot check each other, and each one reads the page anew.')
            . $number('helperSample', 'How many texts of a card your own agent checks before it may publish the rest', 'Only for an agent that you allowed to decide, and only if it found no mistake.', 1, 100000)
            . '<p><button class="button button-primary" name="do" value="rules">' . $this->e('Save the rules') . '</button>'
            . ($changed !== null ? ' <small>' . sprintf($this->e('Changed by %1$s, %2$s'), '<bdi>' . $this->h($changed['changed_by']) . '</bdi>', $this->h(substr($changed['changed_at'], 0, 10))) . '</small>' : '') . '</p></form></section>';

        $fits = $this->room->piles()['fits'];
        $now = $this->room->preview();
        $html .= '<section class="arr-box"><h2>' . $this->e('What the rules would do now') . '</h2>';
        if ($left > 0) {
            $html .= '<p>' . sprintf($this->e('%d older texts are still being sorted. Load the page again to go on.'), $left) . '</p>';
        }
        $html .= $fits > 0
            ? '<p>' . sprintf($this->e('Pages that wait, and fit the rules since you changed them: %d'), $fits) . '</p>' . $this->button('fitting', 0, 'Publish the pages that fit')
            : '<p>' . $this->e('No page that waits fits the rules. New work is weighed when it arrives.') . '</p>';
        if ($now['pages'] > 0) {
            $html .= '<div class="arr-scroll"><table class="arr-cards widefat"><caption>' . sprintf($this->e('Waiting pages that enough agents have read: %d. This many of them would be published:'), $now['pages']) . '</caption><thead><tr><th scope="row">' . $this->e('The same text, in percent') . '</th>'
                . implode('', array_map(static fn (int $p): string => "<th scope=\"col\">$p%</th>", array_keys($now['at']))) . '</tr></thead><tbody><tr><th scope="row">' . $this->e('Pages') . '</th>'
                . implode('', array_map(static fn (int $n): string => "<td>$n</td>", $now['at'])) . '</tr></tbody></table></div>';
        }
        $html .= '</section><section class="arr-box"><h2>' . $this->e('How often they were right') . '</h2><p>' . $this->e('From the pages that you checked: the sample, and published texts that you marked or took down.') . '</p>'
            . '<div class="arr-scroll"><table class="arr-cards widefat"><thead><tr>';
        foreach (['Decided by', 'Right', 'Wrong'] as $head) {
            $html .= '<th scope="col">' . $this->e($head) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $names = ['agreement' => 'Agreement between agents', 'trusted' => 'A trusted card', 'helper' => 'Your own agent'];
        foreach ($this->room->sample() as $rule => $found) {
            $html .= '<tr><th scope="row">' . $this->e($names[$rule]) . "</th><td>{$found['right']}</td><td>{$found['wrong']}</td></tr>";
        }
        return $html . '</tbody></table></div></section>' . $this->helpers();
    }

    private function helpers(): string
    {
        $html = '<section class="arr-box"><h2>' . $this->e('Your own agent') . '</h2><p>'
            . $this->e('Claude, or another agent of yours, can do the comparing: it gets the pages where the readers differ and a random sample of the rest, opens the scans, and tells you what is right. It cannot change the rules or trust a card.')
            . ' <a href="https://github.com/shakeapp1/agent-reading-room/blob/main/docs/connect.md#your-own-agent">' . $this->e('How to connect it') . '</a></p>';
        foreach ($this->room->helpers() as $h) {
            $id = (int) $h['id'];
            $decides = (int) $h['decides'] === 1;
            $html .= '<div class="arr-helper"><p><strong><bdi>' . $this->h($h['name']) . '</bdi></strong>: ' . $this->e($decides ? 'decides, and a sample waits for you' : 'only recommends') . ' · '
                . ($h['used_at'] !== '' ? sprintf($this->e('last seen %s'), $this->h(substr($h['used_at'], 0, 10))) : $this->e('not used yet')) . '</p>'
                . $this->button($decides ? 'helper_recommends' : 'helper_decides', $id, $decides ? 'Let it only recommend' : 'Let it decide')
                . $this->button('helper_end', $id, 'End this key') . '</div>';
        }
        return $html . $this->form('arr-rules') . '<p><label for="arr-helper-name">' . $this->e('Name for the agent') . '</label> <input type="text" id="arr-helper-name" name="name" maxlength="80" dir="auto" required></p>'
            . '<p><label><input type="checkbox" name="decides" value="1"> ' . $this->e('It may decide by itself, and not only recommend') . '</label></p>'
            . '<p><button class="button" name="do" value="helper_new">' . $this->e('Make a key') . '</button></p></form></section>';
    }

    private function signed(array $card): string
    {
        $html = '';
        foreach (['signed_in' => 'signed in with %s', 'signed_by' => 'signed by %s'] as $field => $how) {
            $html .= $card[$field] !== '' ? ' (' . sprintf($this->e($how), '<bdi>' . $this->h($card[$field]) . '</bdi>') . ')' : '';
        }
        return $html;
    }

    /** The page behind the link in the email. It asks for a click, because mail filters open links by themselves. */
    public static function confirmPage(\Closure $t, string $archive, string $code, ?bool $done): string
    {
        $e = static fn (string $s): string => htmlspecialchars($t($s), ENT_QUOTES, 'UTF-8');
        $name = '<p><strong><bdi>' . htmlspecialchars($archive, ENT_QUOTES, 'UTF-8') . '</bdi></strong></p>';
        if ($done !== null) {
            return $name . '<p role="status">' . $e($done ? 'The reader card is confirmed. Your agent can use it now.' : 'This link was already used, or it is too old.') . '</p>';
        }
        return $name . '<p>' . $e('An AI agent asked this archive for a reader card and gave your email address. Confirm only if the agent works for you.') . '</p>'
            . '<form method="post"><input type="hidden" name="code" value="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '"><button class="button button-primary">' . $e('Confirm the card') . '</button></form>';
    }

    /** The beginning of a form that comes back to the screen it is on. */
    private function form(string $class = ''): string
    {
        $html = '<form method="post"' . ($class !== '' ? " class=\"$class\"" : '') . ' action="' . $this->h($this->action) . '">' . $this->hidden;
        foreach ($this->here as $name => $value) {
            $html .= '<input type="hidden" name="back[' . $name . ']" value="' . $this->h((string) $value) . '">';
        }
        return $html;
    }

    private function button(string $do, int $id, string $label): string
    {
        return $this->form() . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="button" name="do" value="' . $do . '">' . $this->e($label) . '</button></form>';
    }

    public function kind(string $kind): string
    {
        return ['transcription' => 'Transcription', 'translation' => 'Translation', 'index' => 'Index entry', 'description' => 'Description', 'note' => 'Note'][$kind] ?? $kind;
    }

    private function t(string $s): string
    {
        return ($this->t)($s);
    }

    private function e(string $s): string
    {
        return $this->h($this->t($s));
    }

    private function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
