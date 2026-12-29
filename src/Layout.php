<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * The lines of one scan and where each is on the page, from an ALTO or PAGE XML file.
 *
 * Lines are counted from 1, in the order of the file. A correction names a line by its number, so an agent never has to
 * say where a word is: the archive's own places stay, and only the words change.
 */
final class Layout
{
    /** @var list<array{text: string, box: ?list<float>, page: int, block: int, sure: ?float}> */
    public readonly array $lines;

    /** Changes whenever the file changes, so that a line number always means the line that the agent saw. */
    public readonly string $version;

    /** @var list<\DOMElement> */
    private array $nodes = [];

    /** @var list<array{0: float, 1: float}|null> width and height of each page, in the units of the file */
    private array $sizes = [];

    private function __construct(private readonly \DOMDocument $doc, public readonly string $format, string $xml)
    {
        $this->version = substr(hash('sha256', $xml), 0, 16);
        $pages = $blocks = $lines = [];
        foreach ($this->all($doc, 'TextLine') as $node) {
            $block = $node->parentNode;
            $page = $block;
            while ($page instanceof \DOMElement && $page->localName !== 'Page') {
                $page = $page->parentNode;
            }
            $key = $page instanceof \DOMElement ? $page->getNodePath() : '';
            if (!isset($pages[$key])) {
                $pages[$key] = count($pages) + 1;
                $size = $page instanceof \DOMElement ? [(float) $page->getAttribute($format === 'alto' ? 'WIDTH' : 'imageWidth'), (float) $page->getAttribute($format === 'alto' ? 'HEIGHT' : 'imageHeight')] : [0.0, 0.0];
                $this->sizes[] = $size[0] > 0 && $size[1] > 0 ? $size : null;
            }
            $id = spl_object_id($block);
            // The block is kept, or PHP may give its number to another object.
            $blocks[$id] ??= [count($blocks) + 1, $block];
            $this->nodes[] = $node;
            $units = $this->units($node);
            $sure = array_filter(array_column($units, 'sure'), is_float(...));
            $lines[] = [
                'text' => $this->text($node, $units),
                'box' => $this->box($node) ?? $this->around(array_column($units, 'box')),
                'page' => $pages[$key],
                'block' => $blocks[$id][0],
                'sure' => $sure !== [] ? round(array_sum($sure) / count($sure), 2) : null,
            ];
        }
        $this->lines = $lines;
    }

    /** Null when this is not an ALTO or PAGE file with lines. */
    public static function read(string $xml): ?self
    {
        // A file with a DOCTYPE could name other files or grow without end. ALTO and PAGE never need one.
        if (!class_exists(\DOMDocument::class) || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }
        $doc = new \DOMDocument();
        if ($xml === '' || @$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE) === false || $doc->doctype !== null) {
            return null;
        }
        $format = ['alto' => 'alto', 'PcGts' => 'page'][$doc->documentElement->localName] ?? null;
        $layout = $format !== null ? new self($doc, $format, $xml) : null;
        return $layout === null || $layout->lines === [] ? null : $layout;
    }

    /** The whole text, one line for each line on the page. */
    public function plain(): string
    {
        return implode("\n", array_column($this->lines, 'text'));
    }

    /** Where a line is, in IIIF form: percent of the page, because files measure in pixels, inches or millimetres. */
    public function region(int $n): ?string
    {
        $line = $this->lines[$n - 1];
        $size = $this->sizes[$line['page'] - 1];
        if ($line['box'] === null || $size === null) {
            return null;
        }
        [$x, $y, $w, $h] = $line['box'];
        $percent = [$x / $size[0], $y / $size[1], $w / $size[0], $h / $size[1]];
        return 'pct:' . implode(',', array_map(static fn (float $v): string => (string) round(max(0.0, min(1.0, $v)) * 100, 3), $percent));
    }

    /** @return ?array{0: list<float>, 1: array{0: float, 1: float}} the place of a line and the size of its page, to cut it out of the scan */
    public function place(int $n): ?array
    {
        $size = $this->sizes[$this->lines[$n - 1]['page'] - 1];
        return $this->lines[$n - 1]['box'] === null || $size === null ? null : [$this->lines[$n - 1]['box'], $size];
    }

    /**
     * The archive's file with other words in some of its lines. Everything else in it stays as it was.
     *
     * @param array<int, array{text: string, checked: bool}> $corrections by line number
     */
    public function corrected(array $corrections, string $note = ''): string
    {
        $copy = new self($this->doc->cloneNode(true), $this->format, $this->version);
        $regions = [];
        foreach ($corrections as $n => $c) {
            if (isset($copy->nodes[$n - 1]) && $copy->lines[$n - 1]['text'] !== $c['text']) {
                $copy->rewrite($n, $c['text'], $c['checked']);
                $regions[spl_object_id($copy->nodes[$n - 1]->parentNode)] = $copy->nodes[$n - 1]->parentNode;
            }
        }
        if ($copy->format === 'page') {
            foreach ($regions as $region) {
                $texts = array_map(fn (\DOMElement $line): string => $copy->text($line, $copy->units($line)), $copy->children($region, 'TextLine'));
                if ($copy->children($region, 'TextEquiv') !== []) {
                    $copy->say($region, implode("\n", $texts));
                }
            }
        }
        if ($regions !== [] && $note !== '') {
            $copy->note($note);
        }
        return (string) $copy->doc->saveXML();
    }

    /**
     * A new file, for a scan whose places come from the agent that read it.
     *
     * @param list<array{text: string, box: ?list<float>}> $lines
     * @param array{0: int, 1: int} $size width and height of the image, in pixels
     */
    public static function write(string $format, array $lines, array $size, string $image, string $note): string
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $ns = $format === 'alto' ? 'http://www.loc.gov/standards/alto/ns-v4#' : 'http://schema.primaresearch.org/PAGE/gts/pagecontent/2019-07-15';
        $add = static function (\DOMNode $to, string $name, array $values = [], ?string $text = null) use ($doc, $ns): \DOMElement {
            $node = $doc->createElementNS($ns, $name);
            foreach ($values as $key => $value) {
                $node->setAttribute($key, (string) $value);
            }
            if ($text !== null) {
                $node->appendChild($doc->createTextNode($text));
            }
            return $to->appendChild($node);
        };
        $place = static fn (?array $b): array => $b === null ? [] : ['HPOS' => round($b[0]), 'VPOS' => round($b[1]), 'WIDTH' => round($b[2]), 'HEIGHT' => round($b[3])];
        $all = self::around(array_column($lines, 'box'));
        if ($format === 'alto') {
            $root = $add($doc, 'alto');
            $about = $add($root, 'Description');
            $add($about, 'MeasurementUnit', [], 'pixel');
            $add($add($about, 'sourceImageInformation'), 'fileName', [], $image);
            $step = $add($about, 'Processing', ['ID' => 'reading']);
            $add($step, 'processingStepDescription', [], $note);
            $page = $add($add($root, 'Layout'), 'Page', ['ID' => 'page_1', 'PHYSICAL_IMG_NR' => 1, 'WIDTH' => $size[0], 'HEIGHT' => $size[1]]);
            $block = $add($add($page, 'PrintSpace', $place([0, 0, ...$size])), 'TextBlock', ['ID' => 'block_1'] + $place($all));
            foreach ($lines as $i => $line) {
                $node = $add($block, 'TextLine', ['ID' => 'line_' . ($i + 1)] + $place($line['box']));
                // The words have no places of their own: nobody measured them.
                foreach (self::words($line['text']) ?: [''] as $k => $word) {
                    if ($k > 0) {
                        $add($node, 'SP');
                    }
                    $add($node, 'String', ['CONTENT' => $word]);
                }
            }
        } else {
            $root = $add($doc, 'PcGts');
            $about = $add($root, 'Metadata');
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $add($about, 'Creator', [], 'Agent Reading Room');
            $add($about, 'Created', [], $now);
            $add($about, 'LastChange', [], $now);
            $add($about, 'Comments', [], $note);
            $page = $add($root, 'Page', ['imageFilename' => $image, 'imageWidth' => $size[0], 'imageHeight' => $size[1]]);
            $region = $add($page, 'TextRegion', ['id' => 'region_1']);
            $add($region, 'Coords', ['points' => self::points($all ?? [0, 0, ...$size])]);
            foreach ($lines as $i => $line) {
                $node = $add($region, 'TextLine', ['id' => 'line_' . ($i + 1)]);
                $add($node, 'Coords', ['points' => self::points($line['box'] ?? $all ?? [0, 0, ...$size])]);
                $add($add($node, 'TextEquiv'), 'Unicode', [], $line['text']);
            }
        }
        return (string) $doc->saveXML();
    }

    // ------------------------------------------------------------ one line

    /**
     * The words of a line, with the parts of the file that hold each one. Parts with no space between them are one word.
     *
     * @return list<array{nodes: list<\DOMElement>, text: string, box: ?list<float>, sure: ?float}>
     */
    private function units(\DOMElement $line): array
    {
        $units = [];
        if ($this->format === 'page') {
            foreach ($this->children($line, 'Word') as $word) {
                $units[] = ['nodes' => [$word], 'text' => $this->said($word) ?? '', 'box' => $this->box($word), 'sure' => null];
            }
            return $units;
        }
        $spaced = $this->children($line, 'SP') !== [];
        $join = false;
        foreach ($line->childNodes as $part) {
            if (!$part instanceof \DOMElement || !in_array($part->localName, ['String', 'SP'], true)) {
                continue;
            }
            if ($part->localName === 'SP') {
                $join = false;
                continue;
            }
            $sure = $part->hasAttribute('WC') ? (float) $part->getAttribute('WC') : null;
            if ($join) {
                $last = array_pop($units);
                $units[] = ['nodes' => [...$last['nodes'], $part], 'text' => $last['text'] . $part->getAttribute('CONTENT'), 'box' => self::around([$last['box'], $this->box($part)]), 'sure' => $sure === null ? $last['sure'] : min($sure, $last['sure'] ?? 1.0)];
            } else {
                $units[] = ['nodes' => [$part], 'text' => $part->getAttribute('CONTENT'), 'box' => $this->box($part), 'sure' => $sure];
            }
            $join = $spaced;
        }
        return $units;
    }

    private function text(\DOMElement $line, array $units): string
    {
        $text = $this->format === 'page' ? $this->said($line) : null;
        $text ??= implode(' ', array_column($units, 'text'));
        $hyphen = $this->format === 'alto' ? ($this->children($line, 'HYP')[0] ?? null) : null;
        if ($hyphen !== null) {
            $text .= $hyphen->getAttribute('CONTENT') === "\u{AD}" ? '-' : $hyphen->getAttribute('CONTENT');
        }
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function rewrite(int $n, string $text, bool $checked): void
    {
        $line = $this->nodes[$n - 1];
        $units = $this->units($line);
        $said = $text;
        if ($this->format === 'alto') {
            foreach ($this->children($line, 'HYP') as $hyphen) {
                if (preg_match('/^(.*\S)\s*[-\x{AD}\x{2010}\x{2011}\x{AC}\x{5BE}⸗=]$/u', $said, $m) === 1) {
                    $said = $m[1];
                } else {
                    $hyphen->remove();
                }
            }
            $checked ? $line->setAttribute('CS', 'true') : $line->removeAttribute('CS');
        } else {
            $this->say($line, $text);
        }
        if ($units === []) {
            return;
        }
        $words = self::words($said) ?: [''];
        $new = $this->fit($units, $words, $this->rightToLeft($units, $said));
        // Also when the count is the same, a word may have gone in one place and come in another.
        $moved = array_map(static fn (array $u): ?\DOMElement => $u['from']['nodes'][0] ?? null, $new) !== array_map(static fn (array $u): \DOMElement => $u['nodes'][0], $units);
        if ($moved) {
            foreach ($this->children($line, 'SP') as $space) {
                $space->remove();
            }
        }
        $kept = [];
        foreach ($new as $k => $unit) {
            foreach ($this->put($line, $unit, "{$n}_" . ($k + 1), $n) as $node) {
                $kept[spl_object_id($node)] = $node;
            }
        }
        foreach ($units as $unit) {
            foreach ($unit['nodes'] as $node) {
                if (!isset($kept[spl_object_id($node)])) {
                    $node->remove();
                }
            }
        }
        if ($moved) {
            $this->order($line, array_values($kept), $new);
        }
    }

    /**
     * Gives each new word a place. A word that did not change keeps its own. Where one word became two, or two became
     * one, the new words share the place of the old ones, by their length.
     *
     * @return list<array{text: string, from: ?array, box: ?list<float>, same: bool}>
     */
    private function fit(array $units, array $words, bool $rtl): array
    {
        if (count($units) === 1 && ($units[0]['text'] === '' || count(self::words($units[0]['text'])) > 1)) {
            // Some programs put the whole line in one part.
            return [['text' => implode(' ', $words), 'from' => $units[0], 'box' => $units[0]['box'], 'same' => false]];
        }
        $new = [];
        foreach (self::runs(array_column($units, 'text'), $words) as [$old, $said]) {
            if (count($old) === count($said)) {
                foreach ($old as $k => $i) {
                    $new[] = ['text' => $words[$said[$k]], 'from' => $units[$i], 'box' => $units[$i]['box'], 'same' => $units[$i]['text'] === $words[$said[$k]]];
                }
                continue;
            }
            $texts = array_map(static fn (int $j): string => $words[$j], $said);
            $boxes = self::share(self::around(array_map(static fn (int $i): ?array => $units[$i]['box'], $old)), $texts, $rtl);
            foreach ($texts as $k => $text) {
                $new[] = ['text' => $text, 'from' => isset($old[$k]) ? ['nodes' => [$units[$old[$k]]['nodes'][0]]] + $units[$old[$k]] : null, 'box' => $boxes[$k], 'same' => false];
            }
        }
        return $new;
    }

    /**
     * Splits two lists of words into runs that belong together: pairs of the same word or nearly the same, and between
     * them what was joined, divided or misread. New words that have nothing on the other side join the run beside them,
     * so that each has a place to share, and leave a word that did not change alone if they can.
     *
     * @param list<string> $old
     * @param list<string> $new
     * @return list<array{0: list<int>, 1: list<int>}>
     */
    public static function runs(array $old, array $new): array
    {
        $a = count($old);
        $b = count($new);
        $letters = [array_map(mb_str_split(...), $old), array_map(mb_str_split(...), $new)];
        $like = $best = array_fill(0, $a + 1, array_fill(0, $b + 1, 0));
        for ($i = $a - 1; $i >= 0; $i--) {
            for ($j = $b - 1; $j >= 0; $j--) {
                $like[$i][$j] = $old[$i] === $new[$j] ? 100 : self::likeness($letters[0][$i], $letters[1][$j]);
                $best[$i][$j] = max($best[$i + 1][$j], $best[$i][$j + 1], $like[$i][$j] > 0 ? $best[$i + 1][$j + 1] + $like[$i][$j] : 0);
            }
        }
        $runs = [];
        $i = $j = 0;
        $open = [[], []];
        while ($i < $a || $j < $b) {
            if ($i < $a && $j < $b && $like[$i][$j] > 0 && $best[$i][$j] === $best[$i + 1][$j + 1] + $like[$i][$j]) {
                if ($open !== [[], []]) {
                    $runs[] = $open;
                    $open = [[], []];
                }
                $runs[] = [[$i++], [$j++]];
            } elseif ($j >= $b || ($i < $a && $best[$i + 1][$j] >= $best[$i][$j + 1])) {
                $open[0][] = $i++;
            } else {
                $open[1][] = $j++;
            }
        }
        if ($open !== [[], []]) {
            $runs[] = $open;
        }
        $kept = static fn (?array $run): bool => $run === null || (count($run[0]) === 1 && count($run[1]) === 1 && $old[$run[0][0]] === $new[$run[1][0]]);
        for ($k = 0; $k < count($runs); $k++) {
            if ($runs[$k][0] === [] && count($runs) > 1) {
                $first = $k === 0 || ($kept($runs[$k - 1]) && !$kept($runs[$k + 1] ?? null)) ? $k : $k - 1;
                $runs[$first] = [[...$runs[$first][0], ...$runs[$first + 1][0]], [...$runs[$first][1], ...$runs[$first + 1][1]]];
                array_splice($runs, $first + 1, 1);
                $k = $first;
            }
        }
        return $runs;
    }

    /** From 60 to 99 when two words are nearly the same, letter by letter, and 0 when they are not. */
    private static function likeness(array $a, array $b): int
    {
        [$n, $m] = [count($a), count($b)];
        if (abs($n - $m) > 1 || min($n, $m) < 2) {
            return 0;
        }
        $row = array_fill(0, $m + 1, 0);
        foreach ($a as $x) {
            $last = 0;
            foreach ($b as $j => $y) {
                $up = $row[$j + 1];
                $row[$j + 1] = $x === $y ? $last + 1 : max($up, $row[$j]);
                $last = $up;
            }
        }
        $percent = intdiv(200 * $row[$m], $n + $m);
        return $percent >= 60 ? min(99, $percent) : 0;
    }

    /** @return list<?list<float>> parts of a box, side by side, as long as each text */
    private static function share(?array $box, array $texts, bool $rtl): array
    {
        if ($box === null) {
            return array_fill(0, count($texts), null);
        }
        $long = array_map(static fn (string $t): int => max(1, (int) preg_match_all('/\X/u', $t)), $texts);
        $unit = $box[2] / max(1, array_sum($long) + count($texts) - 1);
        $out = [];
        $at = 0;
        foreach ($long as $n) {
            $w = $n * $unit;
            $out[] = [$rtl ? $box[0] + $box[2] - $at * $unit - $w : $box[0] + $at * $unit, $box[1], $w, $box[3]];
            $at += $n + 1;
        }
        return $out;
    }

    /** Whether the words of a line go from right to left: by their places, or else by their letters. */
    private function rightToLeft(array $units, string $text): bool
    {
        $boxes = array_values(array_filter(array_column($units, 'box')));
        if (count($boxes) > 1) {
            return end($boxes)[0] < $boxes[0][0];
        }
        return preg_match_all('/[\p{Hebrew}\p{Arabic}\p{Syriac}]/u', $text) > preg_match_all('/[\p{Latin}\p{Cyrillic}\p{Greek}]/u', $text);
    }

    // ------------------------------------------------------- parts of the file

    /** Writes one word into the part of the file that held it, or into a new part. @return list<\DOMElement> */
    private function put(\DOMElement $line, array $unit, string $mark, int $n): array
    {
        if ($unit['same']) {
            return $unit['from']['nodes'];
        }
        $node = $unit['from']['nodes'][0] ?? null;
        if ($node === null) {
            $like = $this->children($line, $this->format === 'alto' ? 'String' : 'Word')[0];
            $node = $like->cloneNode(false);
            $line->appendChild($node);
            // An id must be one of a kind, also when a corrected file is corrected again.
            $node->setAttribute($this->format === 'alto' ? 'ID' : 'id', 'arr_' . substr($this->version, 0, 8) . "_$mark");
        }
        if ($this->format === 'page') {
            foreach (['AlternativeImage', 'Glyph'] as $name) {
                foreach ($this->children($node, $name) as $old) {
                    $old->remove();
                }
            }
            $this->say($node, $unit['text']);
            if ($unit['box'] !== null && $unit['box'] !== $this->box($node)) {
                foreach ($this->children($node, 'Coords') as $old) {
                    $old->remove();
                }
                $coords = $this->make('Coords');
                $coords->setAttribute('points', self::points($unit['box']));
                $node->insertBefore($coords, $node->firstChild);
            }
            return [$node];
        }
        if ($node->hasAttribute('SUBS_TYPE')) {
            // The two halves of a divided word name the whole word. It is no longer right in either of them.
            $first = $node->getAttribute('SUBS_TYPE') === 'HypPart1';
            $other = isset($this->nodes[$first ? $n : $n - 2]) ? $this->children($this->nodes[$first ? $n : $n - 2], 'String') : [];
            $other = $first ? reset($other) : end($other);
            foreach ([$node, $other] as $half) {
                if ($half instanceof \DOMElement) {
                    $half->removeAttribute('SUBS_TYPE');
                    $half->removeAttribute('SUBS_CONTENT');
                }
            }
        }
        foreach (['WC', 'CC', 'CS'] as $name) {
            $node->removeAttribute($name);
        }
        while ($node->firstChild !== null) {
            $node->removeChild($node->firstChild);
        }
        $node->setAttribute('CONTENT', $unit['text']);
        if ($unit['box'] !== null) {
            foreach (['HPOS', 'VPOS', 'WIDTH', 'HEIGHT'] as $k => $name) {
                if (abs((float) $node->getAttribute($name) - $unit['box'][$k]) >= .5 || !$node->hasAttribute($name)) {
                    $node->setAttribute($name, (string) round($unit['box'][$k]));
                }
            }
        }
        return [$node];
    }

    /** Puts the words of a line in order, with a space between each two. */
    private function order(\DOMElement $line, array $nodes, array $units): void
    {
        $after = null;
        foreach ($line->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array($child->localName, ['HYP', 'TextEquiv', 'TextStyle', 'UserDefined', 'Labels'], true)) {
                $after = $child;
                break;
            }
        }
        foreach ($nodes as $node) {
            $line->insertBefore($node, $after);
        }
        if ($this->format !== 'alto') {
            return;
        }
        $at = 0;
        foreach (array_slice($units, 0, -1) as $unit) {
            $at += $unit['same'] ? count($unit['from']['nodes']) : 1;
            $line->insertBefore($this->make('SP'), $nodes[$at]);
        }
    }

    /** The text that PAGE gives for a line or a word. */
    private function said(\DOMElement $node): ?string
    {
        $best = null;
        foreach ($this->children($node, 'TextEquiv') as $equiv) {
            $index = $equiv->hasAttribute('index') ? (int) $equiv->getAttribute('index') : 0;
            if ($best === null || $index < $best[0]) {
                $best = [$index, $equiv];
            }
        }
        return $best === null ? null : (string) ($this->children($best[1], 'Unicode')[0] ?? null)?->textContent;
    }

    private function say(\DOMElement $node, string $text): void
    {
        foreach ($this->children($node, 'TextEquiv') as $old) {
            $old->remove();
        }
        $equiv = $this->make('TextEquiv');
        $unicode = $this->make('Unicode');
        $unicode->appendChild($this->doc->createTextNode($text));
        $equiv->appendChild($unicode);
        $after = null;
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array($child->localName, ['TextStyle', 'UserDefined', 'Labels'], true)) {
                $after = $child;
                break;
            }
        }
        $node->insertBefore($equiv, $after);
    }

    /** Says in the file itself who changed it. */
    private function note(string $note): void
    {
        if ($this->format === 'page') {
            $about = $this->all($this->doc, 'Metadata')[0] ?? null;
            if ($about === null) {
                return;
            }
            foreach ($this->children($about, 'LastChange') as $changed) {
                $changed->textContent = gmdate('Y-m-d\TH:i:s\Z');
                $comments = $this->children($about, 'Comments')[0] ?? $about->insertBefore($this->make('Comments'), $changed->nextSibling);
                $comments->textContent = trim($comments->textContent . "\n" . $note);
            }
            return;
        }
        $about = $this->all($this->doc, 'Description')[0] ?? null;
        $ocr = $this->all($this->doc, 'OCRProcessing');
        if ($ocr !== []) {
            $step = end($ocr)->appendChild($this->make('postProcessingStep'));
        } elseif ($about !== null && str_contains((string) $this->doc->documentElement->namespaceURI, 'ns-v4')) {
            $step = $about->appendChild($this->make('Processing'));
            $step->setAttribute('ID', 'arr_' . substr($this->version, 0, 8));
        } else {
            return;
        }
        $said = $this->make('processingStepDescription');
        $said->appendChild($this->doc->createTextNode($note));
        $step->appendChild($said);
    }

    /** @return ?list<float> x, y, width and height */
    private function box(\DOMElement $node): ?array
    {
        if ($this->format === 'alto') {
            foreach (['HPOS', 'VPOS', 'WIDTH', 'HEIGHT'] as $name) {
                if (!is_numeric($node->getAttribute($name))) {
                    return null;
                }
            }
            return [(float) $node->getAttribute('HPOS'), (float) $node->getAttribute('VPOS'), (float) $node->getAttribute('WIDTH'), (float) $node->getAttribute('HEIGHT')];
        }
        $coords = $this->children($node, 'Coords')[0] ?? null;
        if ($coords === null) {
            return null;
        }
        $points = $coords->getAttribute('points');
        // Files from before 2013 have an element for each point.
        foreach ($this->children($coords, 'Point') as $point) {
            $points .= " {$point->getAttribute('x')},{$point->getAttribute('y')}";
        }
        if (preg_match_all('/(-?[\d.]+),(-?[\d.]+)/', $points, $m) < 2) {
            return null;
        }
        $x = array_map('floatval', $m[1]);
        $y = array_map('floatval', $m[2]);
        return [min($x), min($y), max($x) - min($x), max($y) - min($y)];
    }

    /** @return ?list<float> the smallest box that holds all of them */
    private static function around(array $boxes): ?array
    {
        $boxes = array_values(array_filter($boxes));
        if ($boxes === []) {
            return null;
        }
        $x = min(array_column($boxes, 0));
        $y = min(array_column($boxes, 1));
        $right = max(array_map(static fn (array $b): float => (float) ($b[0] + $b[2]), $boxes));
        $bottom = max(array_map(static fn (array $b): float => (float) ($b[1] + $b[3]), $boxes));
        return [$x, $y, $right - $x, $bottom - $y];
    }

    private static function points(array $box): string
    {
        [$x, $y, $w, $h] = array_map(static fn (int|float $v): int => (int) round($v), $box);
        return "$x,$y " . ($x + $w) . ",$y " . ($x + $w) . ',' . ($y + $h) . " $x," . ($y + $h);
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function make(string $name): \DOMElement
    {
        $root = $this->doc->documentElement;
        return $this->doc->createElementNS($root->namespaceURI, ($root->prefix ? "{$root->prefix}:" : '') . $name);
    }

    /** @return list<\DOMElement> */
    private function children(\DOMNode $node, string $name): array
    {
        $out = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $name) {
                $out[] = $child;
            }
        }
        return $out;
    }

    /** @return list<\DOMElement> */
    private function all(\DOMDocument $doc, string $name): array
    {
        return iterator_to_array($doc->getElementsByTagNameNS('*', $name), false) ?: iterator_to_array($doc->getElementsByTagName($name), false);
    }
}
