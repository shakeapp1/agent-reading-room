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
}
