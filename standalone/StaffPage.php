<?php
declare(strict_types=1);

namespace ReadingRoom;

/** Sign-in and review screens for staff, when there is no WordPress to provide them. */
final class StaffPage
{
    private ?\Closure $translate = null;

    public function __construct(
        private readonly Room $room,
        private readonly Db $db,
        private readonly array $config,
        private readonly string $url,
        private readonly string $ip,
    ) {
    }

    /** The page behind the link in the confirmation email. */
    public function confirm(): void
    {
        $this->headers();
        $done = $_SERVER['REQUEST_METHOD'] === 'POST' ? $this->room->confirm((string) ($_POST['code'] ?? '')) : null;
        $this->page(Review::confirmPage($this->t(...), $this->room->settings->name, (string) ($_GET['code'] ?? ''), $done));
    }

    private function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src http: https:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }

    public function serve(): void
    {
        $this->headers();
        session_name('reading_room_staff');
        session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => str_starts_with($this->url, 'https:'), 'use_strict_mode' => true]);
        $_SESSION['token'] ??= bin2hex(random_bytes(16));

        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($post && !hash_equals($_SESSION['token'], (string) ($_POST['token'] ?? ''))) {
            http_response_code(403);
            $this->page('<p>' . $this->e('The page was open for too long. Load it again.') . '</p>');
            return;
        }
        if (empty($_SESSION['staff'])) {
            $this->signIn($post);
            return;
        }
        if ($post && ($_POST['do'] ?? '') === 'sign_out') {
            session_destroy();
            $this->go($this->url);
            return;
        }

        $review = new Review($this->room, $this->t(...), $this->url, $this->token(), fn (array $q): string => $this->url . '?' . http_build_query($q));
        if ($post) {
            $_SESSION['message'] = $review->apply($_POST, 'staff');
            $back = is_array($_POST['back'] ?? null) ? array_filter(array_intersect_key($_POST['back'], ['view' => 1, 'card' => 1]), 'is_string') : [];
            $this->go($this->url . '?' . http_build_query($back + ['view' => 'queue']));
            return;
        }
        $message = $_SESSION['message'] ?? '';
        unset($_SESSION['message']);
        $view = is_string($_GET['view'] ?? null) && isset(Review::VIEWS[$_GET['view']]) ? $_GET['view'] : 'queue';
        // The screen first, because it sorts what is waiting.
        $screen = $review->screen(array_filter($_GET, 'is_string'));
        $nav = '';
        foreach ($review->tabs() as $name => $tab) {
            $nav .= '<a href="?view=' . $name . '"' . ($name === $view ? ' aria-current="page"' : '') . '>' . htmlspecialchars($tab['label']) . ($tab['count'] > 0 ? " ({$tab['count']})" : '') . '</a> ';
        }
        $this->page("<nav>$nav" . '<form method="post">' . $this->token() . '<button class="button" name="do" value="sign_out">' . $this->e('Sign out') . '</button></form></nav>'
            . ($message !== '' ? '<p role="status" class="arr-message">' . htmlspecialchars($message) . '</p>' : '') . $screen);
    }

    private function signIn(bool $post): void
    {
        $error = '';
        if ($post) {
            $tries = $this->db->bump('sign-in:' . hash('sha256', $this->ip . $this->room->settings->secret), gmdate('Ymd\THi'));
            if ($tries <= 5 && password_verify((string) ($_POST['password'] ?? ''), (string) ($this->config['staffPasswordHash'] ?? ''))) {
                session_regenerate_id(true);
                $_SESSION['staff'] = true;
                $this->go($this->url);
                return;
            }
            http_response_code(403);
            $error = '<p role="alert" class="arr-message">' . $this->e($tries > 5 ? 'Too many tries. Wait a minute.' : 'The password is not right.') . '</p>';
        }
        $this->page($error . '<form method="post" class="arr-signin">' . $this->token() . '<label>' . $this->e('Staff password')
            . ' <input type="password" name="password" autocomplete="current-password" required autofocus></label> <button class="button button-primary">' . $this->e('Sign in') . '</button></form>');
    }

    private function page(string $body): void
    {
        $lang = ($this->config['language'] ?? 'en') === 'he' ? 'he' : 'en';
        echo '<!DOCTYPE html><html lang="' . $lang . '" dir="' . ($lang === 'he' ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
            . $this->e('Reading room') . '</title><style>'
            . 'body{font:1rem/1.6 system-ui,sans-serif;margin:0;padding:1.5rem;background:#f0f0f1;color:#1d2327}h1{font-size:1.5rem;margin:0 0 1rem}a{color:#135e96}'
            . 'nav{display:flex;flex-wrap:wrap;gap:.5rem 1.25rem;align-items:center;margin-block-end:1rem}nav form{margin-inline-start:auto}nav [aria-current]{font-weight:700;color:inherit;text-decoration:none}'
            . '.button,input{font:inherit;padding:.4rem .8rem;border:1px solid #787c82;background:#fff;color:inherit;border-radius:3px}.button{cursor:pointer}.button-primary{background:#135e96;border-color:#135e96;color:#fff}'
            . ':focus-visible{outline:2px solid #135e96;outline-offset:2px}.arr-message{overflow-wrap:anywhere;background:#fff;border-inline-start:4px solid #135e96;padding:.5rem 1rem}.arr-cards{border-collapse:collapse;background:#fff}.arr-cards th,.arr-cards td{padding:.5rem .75rem;border:1px solid #dcdcde}'
            . file_get_contents(dirname(__DIR__) . '/assets/review.css')
            . '</style></head><body><h1>' . $this->e('Reading room') . ': <bdi>' . htmlspecialchars($this->room->settings->name) . '</bdi></h1>' . $body . '</body></html>';
    }

    private function go(string $url): void
    {
        http_response_code(303);
        header('Location: ' . $url);
    }

    private function token(): string
    {
        return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">';
    }

    /** @return \Closure(string): string */
    public static function translator(array $config): \Closure
    {
        $words = ($config['language'] ?? 'en') === 'he' ? (require dirname(__DIR__) . '/languages/agent-reading-room-he_IL.l10n.php')['messages'] : [];
        return static fn (string $s): string => $words[$s] ?? $s;
    }

    private function t(string $s): string
    {
        return ($this->translate ??= self::translator($this->config))($s);
    }

    private function e(string $s): string
    {
        return htmlspecialchars($this->t($s), ENT_QUOTES, 'UTF-8');
    }
}
