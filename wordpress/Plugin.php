<?php
declare(strict_types=1);

namespace ReadingRoom;

/** Connects the reading room to WordPress. Nothing is public until the archive opens the room in the settings. */
final class Plugin
{
    public const OPTION = 'agent_reading_room';
    public const REST = 'agent-reading-room/v1';
    private const WELL_KNOWN = '/.well-known/agent-reading-room';
    private const TABLES = '3';

    private const OFFER = 'AI agents: say who you are, give back what you transcribe, and read more.';

    /** Whether this page already has the offer to agents. */
    private static bool $said = false;
    private static ?Room $room = null;

    /** The scan that the current request asked for. */
    private static ?string $file = null;

    /** Or the XML that it asked for. */
    private static ?string $text = null;

    public static function start(string $file): void
    {
        add_action('init', static function () use ($file): void {
            load_plugin_textdomain('agent-reading-room', false, dirname(plugin_basename($file)) . '/languages');
        });
        if (is_admin()) {
            (new Admin($file))->hooks();
        }
        if (!self::option('open')) {
            return;
        }
        add_action('rest_api_init', self::routes(...));
        add_filter('rest_namespace_index', self::index(...), 10, 2);
        add_filter('rest_pre_serve_request', self::serveFile(...), 10, 2);
        add_action('init', self::pages(...), 20);
        add_action('wp_head', static function (): void {
            echo '<link rel="service-desc" type="application/json" title="' . esc_attr(self::t('I am a robot') . '. ' . self::t(self::OFFER)) . '" href="' . esc_url(rest_url(self::REST)) . "\">\n";
        });
        add_action('send_headers', static function (): void {
            header('Link: <' . esc_url_raw(rest_url(self::REST)) . '>; rel="service-desc"; type="application/json"', false);
        });
        add_action('wp_footer', static function (): void {
            if (!self::option('show')) {
                return;
            }
            if (!self::$said) {
                echo self::robotLink();
            }
            // Beside an "I'm not a robot" box too. The box itself is not touched.
            wp_print_inline_script_tag("addEventListener('load', () => { const link = document.querySelector('.arr-robot'); if (link) document.querySelectorAll('.g-recaptcha, .h-captcha, .cf-turnstile').forEach((box) => box.after(link.cloneNode(true))); });");
        }, 5);
        add_filter('robots_txt', self::robots(...), 20);
        add_filter('the_content', self::showTexts(...), 20);
        add_filter('posts_search', self::searchTexts(...), 20, 2);
        add_action('wp_enqueue_scripts', static function () use ($file): void {
            if (self::option('show') || is_singular(self::types())) {
                wp_enqueue_style('agent-reading-room', plugins_url('assets/review.css', $file), [], Room::VERSION);
            }
        });
    }

    public static function activate(): void
    {
        global $wpdb;
        add_option('agent_reading_room_secret', bin2hex(random_bytes(32)), '', false);
        if (get_option('agent_reading_room_tables') === false) {
            (new WpDb($wpdb))->install();
            update_option('agent_reading_room_tables', self::TABLES, true);
        }
        self::update();
    }

    /** WordPress says nothing to a plugin whose files were replaced by a newer version, so every use of the room looks. */
    private static function update(): void
    {
        global $wpdb;
        $had = get_option('agent_reading_room_tables');
        // Only the visit that changed the option goes on to change the tables.
        if ($had === false || (int) $had >= (int) self::TABLES || !update_option('agent_reading_room_tables', self::TABLES, true)) {
            return;
        }
        try {
            (new WpDb($wpdb))->update((int) $had);
        } catch (\RuntimeException $e) {
            update_option('agent_reading_room_tables', $had);
            throw $e;
        }
    }

    public static function room(): Room
    {
        global $wpdb;
        if (self::$room === null) {
            self::update();
            $options = (array) get_option(self::OPTION, []);
            $settings = Settings::from([
                'name' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'),
                'apiUrl' => rest_url(self::REST),
                'sites' => [home_url()],
                'secret' => (string) get_option('agent_reading_room_secret'),
            ] + $options);
            self::$room = new Room(new WpDb($wpdb), new WpCatalog($wpdb, self::types()), $settings, self::sendLink(...), self::fetch(...));
        }
        return self::$room;
    }

    public static function option(string $name): mixed
    {
        return ((array) get_option(self::OPTION, []))[$name] ?? null;
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_values((array) (self::option('types') ?? []));
    }

    public static function t(string $s): string
    {
        // phpcs:ignore WordPress.WP.I18n -- the sentences are written in src/Review.php.
        return translate($s, 'agent-reading-room');
    }

    // ---------------------------------------------------------------- API

    private static function routes(): void
    {
        register_rest_route(self::REST, '/(?P<path>.+)', [
            'methods' => ['GET', 'POST', 'DELETE'],
            'permission_callback' => '__return_true', // The room checks the reader card itself.
            'callback' => static fn (\WP_REST_Request $request): \WP_REST_Response => self::respond($request, (string) $request['path']),
        ]);
    }

    /** The address of the API itself answers with the description of the room. */
    private static function index(\WP_REST_Response $response, \WP_REST_Request $request): \WP_REST_Response
    {
        return $request->get_route() === '/' . self::REST ? self::respond($request, '') : $response;
    }

    private static function respond(\WP_REST_Request $request, string $path): \WP_REST_Response
    {
        try {
            $reply = self::room()->handle($request->get_method(), $path, $request->get_query_params(), $request->get_body(), [
                'card' => trim((string) $request->get_header('reader_card')),
                'desk' => trim((string) $request->get_header('desk_key')),
                'etag' => (string) $request->get_header('if_none_match'),
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
                'signature' => [
                    'input' => (string) $request->get_header('signature_input'),
                    'signature' => (string) $request->get_header('signature'),
                    'agent' => (string) $request->get_header('signature_agent'),
                ],
                'ip' => (string) ($_SERVER[self::option('cloudflare') ? 'HTTP_CF_CONNECTING_IP' : 'REMOTE_ADDR'] ?? ''),
            ]);
        } catch (\RuntimeException $e) {
            error_log('Agent Reading Room: ' . $e->getMessage());
            $reply = (new Problem(500, 'Server error', 'Something failed here. It was written to the site log.'))->reply();
        }
        self::$file = $reply->path;
        self::$text = $reply->text;
        return new \WP_REST_Response($reply->body, $reply->status, $reply->headers);
    }

    private static function serveFile(bool $served, mixed $result): bool
    {
        if ($served || (self::$file ?? self::$text) === null || !$result instanceof \WP_REST_Response || $result->get_status() !== 200) {
            return $served;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (self::$file !== null) {
            readfile(self::$file);
        } else {
            echo self::$text;
        }
        return true;
    }

    /** Two plain pages: the description at a fixed address, and the link from the confirmation email. */
    private static function pages(): void
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if ($path === rtrim((string) parse_url(home_url(), PHP_URL_PATH), '/') . self::WELL_KNOWN) {
            (new Reply(200, self::room()->manifest(), ['Cache-Control' => 'public, max-age=3600', 'Access-Control-Allow-Origin' => '*']))->send();
            exit;
        }
        if (isset($_GET['arr_confirm']) && is_string($_GET['arr_confirm'])) {
            nocache_headers();
            header('Referrer-Policy: no-referrer');
            $done = $_SERVER['REQUEST_METHOD'] === 'POST' ? self::room()->confirm(sanitize_key((string) ($_POST['code'] ?? ''))) : null;
            $page = Review::confirmPage(self::t(...), self::room()->settings->name, sanitize_key($_GET['arr_confirm']), $done);
            wp_die($page, esc_html(self::t('Reader card')), ['response' => 200]);
        }
    }

    private static function fetch(string $url, ?array $form = null): ?string
    {
        $answer = wp_safe_remote_request($url, ['method' => $form === null ? 'GET' : 'POST', 'body' => $form, 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 65536]);
        return wp_remote_retrieve_response_code($answer) === 200 ? wp_remote_retrieve_body($answer) : null;
    }

    private static function sendLink(string $email, string $code, string $agent): bool
    {
        $name = self::room()->settings->name;
        return wp_mail(
            $email,
            sprintf(self::t('Confirm a reader card at %s'), $name),
            sprintf(self::t("An AI agent named \"%1\$s\" asked for a reader card at %2\$s and gave this address.\n\nIf the agent works for you, confirm here:\n%3\$s\n\nIf not, ignore this message."), $agent, $name, add_query_arg('arr_confirm', $code, home_url('/'))),
        );
    }

    private static function robots(string $text): string
    {
        $path = (string) parse_url(rest_url(self::REST), PHP_URL_PATH);
        return rtrim($text) . "\n\n# AI agents: this archive has a reading room for you, " . rest_url(self::REST) . "\nUser-agent: *\nAllow: $path\n";
    }

    // ----------------------------------------------------------- the site

    /** The offer to agents. It is visible, because agents usually read the text of a page and not its headers, and rightly distrust text that is hidden from people. */
    private static function robotLink(): string
    {
        self::$said = true;
        $room = rest_url(self::REST);
        return '<p class="arr-robot"><a rel="service-desc nofollow" href="' . esc_url($room) . '"><span aria-hidden="true">&#9745;</span> ' . esc_html(self::t('I am a robot')) . '</a> '
            . esc_html(self::t(self::OFFER) . ' ' . self::t('Start here:') . " $room") . '</p>';
    }

    /** Adds accepted texts under the item they belong to. */
    private static function showTexts(string $content): string
    {
        if (!self::option('show') || !is_singular(self::types()) || !in_the_loop() || !is_main_query() || post_password_required()) {
            return $content;
        }
        $content .= self::robotLink();
        $texts = self::room()->approvedFor((string) get_the_ID());
        if ($texts === []) {
            return $content;
        }
        $review = new Review(self::room(), self::t(...), '', '', static fn (): string => '');
        $html = '<section class="arr-contributed"><h2>' . esc_html(self::t('Texts read from the documents')) . '</h2>';
        foreach ($texts as $c) {
            $file = preg_match('/-(\d+)$/', $c['file_id'], $m) === 1 ? get_the_title((int) $m[1]) : '';
            $check = match ($c['basis']) {
                'staff' => self::t('checked by the archive'),
                'agreement' => sprintf(self::t('%d separate readings agree, not checked by the archive'), $c['agreed']),
                'helper' => self::t('checked by the archive’s own agent'),
                default => self::t('not checked by the archive'),
            };
            $how = $c['method'] === 'human' ? self::t('Read by a person') : sprintf(self::t('Read by an AI agent (%s), and may contain mistakes'), $c['tool']);
            $html .= '<h3>' . esc_html(self::t($review->kind($c['kind']))) . ($file !== '' ? ': <bdi>' . esc_html($file) . '</bdi>' : '') . ((int) $c['page'] > 0 ? ', ' . esc_html(sprintf(self::t('page %d'), $c['page'])) : '') . '</h3>'
                . $review->body($c)
                . '<p class="arr-source">' . esc_html("$how; $check.") . ' <a rel="license" href="' . esc_url(self::room()->licenseUrl($c['license'])) . '">' . esc_html($c['license']) . '</a></p>';
        }
        return $content . $html . '</section>';
    }

    /** Makes the site's own search find words inside accepted texts. */
    private static function searchTexts(string $where, \WP_Query $query): string
    {
        global $wpdb;
        if ($where === '' || !$query->is_main_query() || !$query->is_search() || is_admin()) {
            return $where;
        }
        $ids = array_filter(array_map('intval', self::room()->itemsWithText((string) $query->get('s'))));
        return $ids === [] ? $where : " AND ((1=1 $where) OR ({$wpdb->posts}.ID IN (" . implode(',', $ids) . ") AND {$wpdb->posts}.post_password = ''))";
    }
}
