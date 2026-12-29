<?php
declare(strict_types=1);

namespace ReadingRoom;

/** Text sent by agents is untrusted: it is stored as plain text and escaped wherever it is shown. */
final class Text
{
    /** Plain text without control characters, direction overrides or invisible "tag" characters. */
    public static function clean(mixed $value, int $maxBytes, string $field): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new Problem(422, 'Invalid contribution', "`$field` must be UTF-8 text.");
        }
        if (strlen($value) > $maxBytes) {
            throw new Problem(422, 'Invalid contribution', "`$field` is longer than $maxBytes bytes.");
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{E0000}-\x{E007F}]/u', '', $value);
        return trim($value);
    }

    public static function line(mixed $value, int $maxBytes, string $field): string
    {
        return trim(preg_replace('/\s+/u', ' ', self::clean($value, $maxBytes, $field)));
    }

    /** @return array<string,int> how many times each word appears, ignoring case, marks and punctuation */
    public static function words(string $text): array
    {
        $text = preg_replace('/\p{M}+/u', '', $text) ?? '';
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        return array_count_values(preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** Share of words two texts have in common, 0 to 100. It says how alike they are, not which is right. */
    public static function overlap(string $a, string $b): int
    {
        $a = self::words($a);
        $b = self::words($b);
        $total = array_sum($a) + array_sum($b);
        if ($total === 0) {
            return 0;
        }
        $shared = 0;
        foreach ($a as $word => $n) {
            $shared += min($n, $b[$word] ?? 0);
        }
        return (int) floor(200 * $shared / $total);
    }

    /** @return list<string> up to eight search words, without the wildcards of SQL LIKE */
    public static function terms(string $q): array
    {
        return array_slice(preg_split('/[\s%_\\\\]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);
    }

    /** The part of a text around the first place a word appears. */
    public static function snippet(string $text, string $word, int $around = 120): string
    {
        $text = preg_replace('/\s+/u', ' ', $text);
        if (preg_match('/^(.*?)(.{0,' . $around . '}' . preg_quote($word, '/') . '.{0,' . $around . '})/iu', $text, $m) !== 1) {
            return preg_match('/^.{0,' . 2 * $around . '}/u', $text, $m) === 1 ? $m[0] : '';
        }
        return ($m[1] !== '' ? '… ' : '') . $m[2] . (strlen($m[0]) < strlen($text) ? ' …' : '');
    }

    public static function same(string $a, string $b): bool
    {
        return self::words($a) === self::words($b)
            && preg_replace('/\s+/u', ' ', trim($a)) === preg_replace('/\s+/u', ' ', trim($b));
    }

    /** Whether two addresses lead to the same scan. The size part of a IIIF image address does not matter. */
    public static function sameFile(string $a, string $b): bool
    {
        $core = static fn (string $url): string => preg_replace(
            ['~^https?://(www\.)?~i', '~[?#].*$~', '~/(full|square|(pct:)?[\d.,]+)/[^/]+/!?[\d.]+/(default|native|color|gray|bitonal)\.\w+$~'],
            '',
            $url,
        );
        return $core($a) === $core($b);
    }

    /** An address to send a request to: encrypted, or on this computer. */
    public static function isSafeUrl(string $url): bool
    {
        return self::isWebUrl($url) && preg_match('~^(https://|http://(127\.0\.0\.1|localhost|\[::1\])(:\d+)?/)~i', $url) === 1;
    }

    public static function isWebUrl(string $url): bool
    {
        return preg_match('~^https?://[^\s<>"\']+$~i', $url) === 1 && parse_url($url, PHP_URL_HOST) !== null;
    }

    /** @return array<int, true> the numbers of the new words that are the same in the old text */
    public static function kept(array $old, array $new): array
    {
        $kept = [];
        [$start, $a, $b] = [0, count($old), count($new)];
        while ($start < min($a, $b) && $old[$start] === $new[$start]) {
            $kept[$start++] = true;
        }
        while (min($a, $b) > $start && $old[$a - 1] === $new[$b - 1]) {
            $a--;
            $kept[--$b] = true;
        }
        $old = array_slice($old, $start, $a - $start);
        $new = array_slice($new, $start, $b - $start);
        if (count($old) * count($new) > 10000) {
            // Two long texts that differ in many places: matching them in order takes too long, so only the words count.
            $has = array_flip($old);
            foreach ($new as $i => $word) {
                if (isset($has[$word])) {
                    $kept[$start + $i] = true;
                }
            }
            return $kept;
        }
        foreach (Layout::runs($old, $new) as [$from, $to]) {
            foreach ($to as $k => $i) {
                if ($new[$i] === ($old[$from[$k] ?? -1] ?? null)) {
                    $kept[$start + $i] = true;
                }
            }
        }
        return $kept;
    }

    /**
     * Where another reading of the same page has other words: the line of this text, its words there, and the other's.
     * Two texts that differ almost everywhere have no such list.
     *
     * @return list<array{line: int, here: string, other: string}>
     */
    public static function differences(string $here, string $other): array
    {
        $a = $b = $lines = [];
        foreach (explode("\n", $here) as $n => $line) {
            foreach (preg_split('/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $a[] = $word;
                $lines[] = $n + 1;
            }
        }
        $b = preg_split('/\s+/u', $other, -1, PREG_SPLIT_NO_EMPTY);
        for ($start = 0; $start < min(count($a), count($b)) && $a[$start] === $b[$start]; $start++);
        for ($end = 0; $end < min(count($a), count($b)) - $start && $a[count($a) - 1 - $end] === $b[count($b) - 1 - $end]; $end++);
        $from = array_slice($a, $start, count($a) - $start - $end);
        $to = array_slice($b, $start, count($b) - $start - $end);
        $out = [];
        $before = false;
        foreach (count($from) * count($to) > 40000 ? self::longRuns($from, $to) : Layout::runs($from, $to) as [$x, $y]) {
            $words = [array_map(static fn (int $i): string => $from[$i], $x), array_map(static fn (int $i): string => $to[$i], $y)];
            if ($words[0] === $words[1]) {
                $before = false;
                continue;
            }
            $line = $lines[min(count($a) - 1, $start + ($x[0] ?? 0))] ?? 1;
            $here = implode(' ', $words[0]);
            $there = implode(' ', $words[1]);
            if ($before && end($out)['line'] === $line) {
                $last = array_pop($out);
                [$here, $there] = [trim("{$last['here']} $here"), trim("{$last['other']} $there")];
            }
            $out[] = ['line' => $line, 'here' => $here, 'other' => $there];
            $before = true;
        }
        return $out;
    }

    /**
     * The same as Layout::runs, for long texts that are nearly the same: after each difference it looks for the nearest place where
     * two words in a row are the same again. When there is none nearby, it stops there.
     *
     * @return list<array{list<int>, list<int>}>
     */
    private static function longRuns(array $a, array $b): array
    {
        $runs = [];
        for ($i = $j = 0; $i < count($a) || $j < count($b);) {
            if (($a[$i] ?? null) === ($b[$j] ?? null)) {
                $runs[] = [[$i++], [$j++]];
                continue;
            }
            for ($far = 1, $found = null; $far <= 120 && $found === null; $far++) {
                for ($x = 0; $x <= $far; $x++) {
                    [$p, $q] = [$i + $x, $j + $far - $x];
                    if ($p <= count($a) && $q <= count($b) && ($a[$p] ?? null) === ($b[$q] ?? null) && ($a[$p + 1] ?? null) === ($b[$q + 1] ?? null)) {
                        $found = [$x, $far - $x];
                        break;
                    }
                }
            }
            if ($found === null) {
                break;
            }
            $runs[] = [$found[0] > 0 ? range($i, $i + $found[0] - 1) : [], $found[1] > 0 ? range($j, $j + $found[1] - 1) : []];
            $i += $found[0];
            $j += $found[1];
        }
        return $runs;
    }

    /** Whether two pieces of text have the same words. Signs and capital letters do not count. */
    public static function sameWords(string $a, string $b): bool
    {
        return self::words($a) == self::words($b);
    }
}
