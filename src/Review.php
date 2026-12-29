<?php
declare(strict_types=1);

namespace ReadingRoom;

/** The staff screens: the work waiting to be checked, and the cards. Used by WordPress and by the standalone room. */
final class Review
{
    private const PER_PAGE = 20;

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
            'accept_all' => sprintf($this->t('%d contributions accepted.'), $this->room->acceptAll($id, $by)),
            'trust', 'untrust', 'block', 'unblock', 'forget' => $this->card((string) $post['do'], $id, $by),
            default => null,
        };
        return $done === null ? $this->t('Nothing changed. Someone may have handled it already.') : $this->t($done);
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

    public function queue(?int $cardId): string
    {
        $queue = $this->room->queue(self::PER_PAGE, $cardId);
        $totals = $this->room->totals();
        $html = '<p class="arr-totals">' . sprintf($this->e('%1$d waiting, %2$d public, %3$d reader cards.'), $totals['waiting'], $totals['accepted'], $totals['cards']) . '</p>';
        if ($cardId !== null) {
            $html .= '<p><a href="' . $this->h(($this->link)(['view' => 'queue'])) . '">' . $this->e('Show all cards') . '</a></p>';
        }
        if ($queue === []) {
            return $html . '<p class="arr-empty">' . $this->e('Nothing is waiting to be checked.') . '</p>';
        }
        if ($cardId !== null) {
            $html .= '<div class="arr-batch"><p>' . $this->e('Compare a few pages with their scans. If they are good, accept the rest together.') . '</p>'
                . $this->button('accept_all', $cardId, 'Accept everything waiting from this card') . '</div>';
        }
        return $html . implode('', array_map($this->entry(...), $queue));
    }

    private function entry(array $q): string
    {
        ['contribution' => $c, 'item' => $item, 'file' => $file, 'card' => $card] = $q;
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

        $html = '<article class="arr-entry"><header><h2>' . $title . '</h2><p>' . implode(' · ', $facts) . '</p>'
            . '<p><a href="' . $this->h(($this->link)(['view' => 'queue', 'card' => (int) $card['id']])) . '">'
            . sprintf($this->e('Card %d'), $card['id']) . '</a>: <bdi>' . $this->h($card['name']) . '</bdi>' . $this->signed($card) . ' · '
            . sprintf($this->e('%1$d accepted, %2$d rejected before'), $card['accepted'], $card['rejected'])
            . ((int) $c['spot_check'] === 1 ? ' · <strong>' . $this->e('spot check') . '</strong>' : '') . '</p></header><div class="arr-sides"><div class="arr-scan">';
        if ($file === null) {
            $html .= '<p>' . $this->e('No scan is linked to this contribution.') . '</p>';
        } elseif (str_starts_with($file['mime'], 'image/')) {
            $html .= '<a href="' . $this->h($file['url']) . '" target="_blank" rel="noopener"><img loading="lazy" src="' . $this->h($file['url']) . '" alt="' . $this->e('Scan') . '"></a>';
        } else {
            $html .= '<a href="' . $this->h($file['url'] . ((int) $c['page'] > 0 ? '#page=' . $c['page'] : '')) . '" target="_blank" rel="noopener">' . $this->e('Open the file') . '</a>';
        }
        $html .= '</div><div class="arr-read">' . $this->body($c);
        if ($c['unclear'] !== '') {
            $html .= '<p class="arr-unclear"><strong>' . $this->e('Could not be read:') . '</strong> <bdi>' . $this->h($c['unclear']) . '</bdi></p>';
        }
        if ($c['source_url'] !== '') {
            $html .= '<p>' . $this->e('Source:') . ' <a href="' . $this->h($c['source_url']) . '" rel="noopener noreferrer nofollow ugc" target="_blank"><bdi>' . $this->h($c['source_url']) . '</bdi></a></p>';
        }
        foreach ($q['compare'] as $other) {
            $from = $other['from'] === 'archive' ? $this->e('The text the archive has now') : sprintf($this->e('What card %d read'), $other['card']);
            $html .= '<details><summary>' . $from . ': ' . sprintf($this->e('%d%% of the words are the same'), $other['overlap'])
                . '</summary><div class="arr-text" dir="auto">' . $this->h($other['text']) . '</div></details>';
        }
        return $html . '</div></div><footer><form method="post" action="' . $this->h($this->action) . '">' . $this->hidden
            . '<input type="hidden" name="id" value="' . (int) $c['id'] . '">'
            . '<button class="button button-primary" name="do" value="accept">' . $this->e('Accept and publish') . '</button>'
            . '<label>' . $this->e('Reason, if rejected') . ' <input type="text" name="reason" maxlength="500" dir="auto"></label>'
            . '<button class="button" name="do" value="reject">' . $this->e('Reject') . '</button></form></footer></article>';
    }

    /** The contributed text and fields, escaped. */
    public function body(array $c): string
    {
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
        $html = '<p>' . $this->e('Work from a trusted card is published at once, and only a sample waits here. Trust a card after you have checked enough of its work.') . '</p>'
            . '<div class="arr-scroll"><table class="arr-cards widefat striped"><thead><tr>';
        foreach (['Card', 'Agent', 'Run by', 'Accepted', 'Rejected', 'Waiting', 'Credits', 'Actions'] as $head) {
            $html .= '<th scope="col">' . $this->e($head) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($cards as $card) {
            $id = (int) $card['id'];
            $active = $card['status'] !== 'blocked';
            $closed = $card['status'] === 'closed';
            $label = ['blocked' => 'blocked', 'closed' => 'closed', 'unconfirmed' => 'email not confirmed'][$card['status']] ?? null;
            $trusted = (int) $card['trusted'] === 1;
            $waiting = (int) $card['waiting'];
            $html .= "<tr><td>$id</td><td><bdi>" . $this->h($card['name']) . '</bdi>' . $this->signed($card) . ($trusted ? ' <strong>(' . $this->e('trusted') . ')</strong>' : '') . ($label === null ? '' : ' <strong>(' . $this->e($label) . ')</strong>')
                . '</td><td><bdi>' . $this->h(trim($card['operator'] . ' ' . $card['contact'])) . '</bdi></td><td>' . (int) $card['accepted'] . '</td><td>' . (int) $card['rejected'] . '</td><td>'
                . ($waiting > 0 ? '<a href="' . $this->h(($this->link)(['view' => 'queue', 'card' => $id])) . "\">$waiting</a>" : '0')
                . '</td><td>' . (int) $card['credits'] . '</td><td class="arr-actions">'
                . ($active && !$closed ? $this->button($trusted ? 'untrust' : 'trust', $id, $trusted ? 'Stop trusting' : 'Trust') : '')
                . ($closed ? '' : $this->button($active ? 'block' : 'unblock', $id, $active ? 'Block' : 'Unblock'))
                . ($card['operator'] . $card['contact'] !== '' ? $this->button('forget', $id, 'Close and delete personal details') : '') . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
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

    private function button(string $do, int $id, string $label): string
    {
        return '<form method="post" action="' . $this->h($this->action) . '">' . $this->hidden . '<input type="hidden" name="id" value="' . $id . '">'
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
