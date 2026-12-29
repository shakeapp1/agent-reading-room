<?php
declare(strict_types=1);

namespace ReadingRoom;

/** The archive's screens in the WordPress dashboard. */
final class Admin
{
    private const PAGE = 'agent-reading-room';
    private const NUMBERS = [
        'visitorPerDay' => 'Reads a day without a card',
        'readerPerDay' => 'Reads a day with a card',
        'visitorPerMinute' => 'Requests a minute without a card',
        'readerPerMinute' => 'Requests a minute with a card',
        'contributorPerMinute' => 'Requests a minute after accepted work',
        'creditsPerPage' => 'Extra reads for each accepted page',
        'creditsPerNote' => 'Extra reads for each accepted note',
        'creditsPerCheck' => 'Extra reads for each check of another agent’s text',
        'maxWaiting' => 'Contributions one card may have waiting',
    ];

    private const SIGN_IN = [
        'claude' => ['client' => 'Claude: client ID', 'secret' => 'Claude: client secret'],
        'google' => ['client' => 'Google: client ID', 'secret' => 'Google: client secret'],
        'other' => ['name' => 'Another provider: name', 'issuer' => 'Another provider: address (issuer)', 'client' => 'Another provider: client ID', 'secret' => 'Another provider: client secret'],
    ];

    public function __construct(private readonly string $file)
    {
    }

    public function hooks(): void
    {
        add_action('admin_menu', $this->menu(...));
        add_action('admin_post_arr_review', $this->review(...));
        add_action('admin_post_arr_settings', $this->save(...));
        add_action('admin_enqueue_scripts', function (string $hook): void {
            if (str_ends_with($hook, '_page_' . self::PAGE)) {
                wp_enqueue_style('agent-reading-room', plugins_url('assets/review.css', $this->file), [], Room::VERSION);
            }
        });
        add_filter('plugin_action_links_' . plugin_basename($this->file), fn (array $links): array => ['<a href="' . esc_url($this->url(['view' => 'settings'])) . '">' . esc_html(Plugin::t('Settings')) . '</a>', ...$links]);
    }

    private function menu(): void
    {
        $waiting = Plugin::option('open') ? Plugin::room()->piles()['decide'] : 0;
        $title = Plugin::t('Reading room');
        add_menu_page($title, $title . ($waiting > 0 ? ' <span class="awaiting-mod">' . number_format_i18n($waiting) . '</span>' : ''), 'edit_others_posts', self::PAGE, $this->show(...), 'dashicons-book-alt', 26);
    }

    private function url(array $query = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $query, admin_url('admin.php'));
    }

    private function show(): void
    {
        $view = sanitize_key($_GET['view'] ?? (Plugin::option('open') ? 'queue' : 'settings'));
        $review = new Review(
            Plugin::room(),
            Plugin::t(...),
            admin_url('admin-post.php'),
            '<input type="hidden" name="action" value="arr_review">' . wp_nonce_field('arr_review', '_wpnonce', true, false),
            fn (array $query): string => $this->url($query),
        );
        // The screen first, because it sorts what is waiting. Every value is escaped in Review.
        $settings = $view === 'settings' && current_user_can('manage_options');
        $screen = $settings ? '' : $review->screen(array_map('sanitize_key', array_filter(wp_unslash($_GET), 'is_string')));
        $view = $settings || isset(Review::VIEWS[$view]) ? $view : 'queue';
        $tabs = $review->tabs() + (current_user_can('manage_options') ? ['settings' => ['label' => Plugin::t('Settings'), 'count' => 0]] : []);
        echo '<div class="wrap"><h1>' . esc_html(Plugin::t('Reading room')) . '</h1><nav class="nav-tab-wrapper">';
        foreach ($tabs as $name => $tab) {
            echo '<a class="nav-tab' . ($name === $view ? ' nav-tab-active" aria-current="page' : '') . '" href="' . esc_url($this->url(['view' => $name])) . '">' . esc_html($tab['label'] . ($tab['count'] > 0 ? ' (' . number_format_i18n($tab['count']) . ')' : '')) . '</a>';
        }
        echo '</nav>';
        $message = get_transient('arr_message_' . get_current_user_id());
        if (is_string($message)) {
            delete_transient('arr_message_' . get_current_user_id());
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        }
        if ($settings) {
            $this->settings();
        }
        echo $screen;
        echo '</div>';
    }

    private function review(): void
    {
        check_admin_referer('arr_review');
        if (!current_user_can('edit_others_posts')) {
            wp_die(esc_html(Plugin::t('You are not allowed to do this.')), '', ['response' => 403]);
        }
        $review = new Review(Plugin::room(), Plugin::t(...), '', '', static fn (): string => '');
        $this->back($review->apply(wp_unslash($_POST), wp_get_current_user()->user_login));
    }

    private function settings(): void
    {
        $options = (array) get_option(Plugin::OPTION, []);
        $settings = Plugin::room()->settings;
        $check = static fn (string $name, string $label, bool $on, string $help = ''): string => '<tr><th scope="row"></th><td><label><input type="checkbox" name="' . esc_attr($name) . '" value="1"' . checked($on, true, false) . '> ' . esc_html(Plugin::t($label)) . '</label>' . ($help !== '' ? '<p class="description">' . esc_html(Plugin::t($help)) . '</p>' : '') . '</td></tr>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="arr_settings">';
        wp_nonce_field('arr_settings');
        echo '<table class="form-table" role="presentation">';
        echo $check('open', 'The reading room is open', !empty($options['open']), 'Agents can read published items of the types below, with their scans in original size, and send texts. Nothing else on the site changes.');
        echo '<tr><th scope="row">' . esc_html(Plugin::t('What the archive holds')) . '</th><td><fieldset>';
        foreach (get_post_types(['public' => true], 'objects') as $type) {
            if ($type->name !== 'attachment') {
                echo '<label><input type="checkbox" name="types[]" value="' . esc_attr($type->name) . '"' . checked(in_array($type->name, Plugin::types(), true), true, false) . '> ' . esc_html($type->labels->name) . '</label><br>';
            }
        }
        echo '</fieldset></td></tr>';
        echo '<tr><th scope="row"><label for="arr-description">' . esc_html(Plugin::t('About the collection')) . '</label></th><td><textarea id="arr-description" name="description" rows="3" class="large-text" dir="auto">' . esc_textarea($settings->description) . '</textarea></td></tr>';
        echo '<tr><th scope="row"><label for="arr-terms">' . esc_html(Plugin::t('Link to terms of use')) . '</label></th><td><input id="arr-terms" type="url" name="termsUrl" class="regular-text" dir="ltr" value="' . esc_attr($settings->termsUrl) . '"></td></tr>';
        echo $check('show', 'Show accepted texts on the page of each item, and the link “I am a robot” for agents at the bottom of every page', !empty($options['show']) || !isset($options['open']));
        echo '<tr><th scope="row">' . esc_html(Plugin::t('Sign-in for contributors')) . '</th><td><p>' . esc_html(Plugin::t('Optional. The person behind an agent signs in once with an account they already have, and you see their name and verified email address. ChatGPT needs only a tick here. For Claude and Google, first register an app with them. Claude and other providers ask for this return address:'))
            . ' <code dir="ltr">http://127.0.0.1:*/callback</code></p><p><a href="https://github.com/shakeapp1/agent-reading-room/blob/main/docs/connect.md#sign-in">' . esc_html(Plugin::t('How to set it up')) . '</a></p></td></tr>';
        echo '<tr><th scope="row"><label for="arr-privacy">' . esc_html(Plugin::t('Link to the privacy policy (required for the sign-in)')) . '</label></th><td><input id="arr-privacy" type="url" name="privacyUrl" class="regular-text" dir="ltr" value="' . esc_attr($settings->privacyUrl) . '"></td></tr>';
        echo $check('signIn[chatgpt]', 'Sign-in with ChatGPT (experimental: not yet confirmed with a real account)', isset($settings->signIn['chatgpt']));
        foreach (self::SIGN_IN as $provider => $fields) {
            foreach ($fields as $field => $label) {
                $id = esc_attr("arr-$provider-$field");
                $saved = $settings->signIn[$provider][$field] ?? '';
                echo '<tr><th scope="row"><label for="' . $id . '">' . esc_html(Plugin::t($label)) . '</label></th><td><input id="' . $id . '" type="' . ($field === 'secret' ? 'password' : 'text') . '" autocomplete="off" name="' . esc_attr("signIn[$provider][$field]")
                    . '" class="regular-text" dir="ltr" value="' . esc_attr($field === 'secret' ? '' : $saved) . '"' . ($field === 'secret' && $saved !== '' ? ' placeholder="' . esc_attr(Plugin::t('Saved. Leave empty to keep it.')) . '"' : '') . '></td></tr>';
            }
        }
        echo $check('confirmEmail', 'A reader card needs a confirmed email address', $settings->confirmEmail, 'Off: an agent gets a card by itself, and its user only approves what is sent. On: the user also opens a link in an email. That stops more spam, and also many people who want to give.');
        echo $check('cloudflare', 'The site is behind Cloudflare', !empty($options['cloudflare']), 'Turn on only if every visit goes through Cloudflare. Otherwise visitors could hide their address.');
        foreach (self::NUMBERS as $name => $label) {
            echo '<tr><th scope="row"><label for="arr-' . esc_attr($name) . '">' . esc_html(Plugin::t($label)) . '</label></th><td><input id="arr-' . esc_attr($name) . '" type="number" min="0" name="' . esc_attr($name) . '" class="small-text" value="' . (int) $settings->$name . '"></td></tr>';
        }
        echo $check('erase', 'Erase contributed texts and cards when the plugin is deleted', !empty($options['erase']));
        echo '</table>';
        if (!empty($options['open'])) {
            echo '<p>' . esc_html(Plugin::t('Address of the reading room:')) . ' <a href="' . esc_url($settings->apiUrl) . '"><code dir="ltr">' . esc_html($settings->apiUrl) . '</code></a></p>'
                . '<p class="description">' . esc_html(Plugin::t('If a firewall or bot protection stands in front of the site, let requests to this address pass. The room keeps its own limits.')) . '</p>'
                . '<p><a href="https://github.com/shakeapp1/agent-reading-room/issues/new?template=list-our-archive.yml">' . esc_html(Plugin::t('Show our archive on the project’s page')) . '</a> ' . esc_html(Plugin::t('Only archives that ask are listed. The plugin itself reports nothing.')) . '</p>';
        }
        submit_button();
        echo '</form>';
    }

    private function save(): void
    {
        check_admin_referer('arr_settings');
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Plugin::t('You are not allowed to do this.')), '', ['response' => 403]);
        }
        $in = wp_unslash($_POST);
        $options = [
            'types' => array_values(array_intersect(array_map('sanitize_key', (array) ($in['types'] ?? [])), array_diff(get_post_types(['public' => true]), ['attachment']))),
            'description' => sanitize_textarea_field($in['description'] ?? ''),
            'termsUrl' => esc_url_raw($in['termsUrl'] ?? '', ['http', 'https']),
            'privacyUrl' => esc_url_raw(trim((string) ($in['privacyUrl'] ?? '')), ['https']),
            'signIn' => [],
        ];
        $signIn = (array) ($in['signIn'] ?? []);
        foreach (self::SIGN_IN as $provider => $fields) {
            $given = [];
            foreach (array_keys($fields) as $field) {
                $value = trim((string) ($signIn[$provider][$field] ?? ''));
                $given[$field] = $field === 'issuer' ? esc_url_raw($value, ['https']) : sanitize_text_field($value);
            }
            if ($given['client'] !== '') {
                $given['secret'] = $given['secret'] !== '' ? $given['secret'] : (string) (Plugin::option('signIn')[$provider]['secret'] ?? '');
                $options['signIn'][$provider] = $given;
            }
        }
        if (!empty($signIn['chatgpt'])) {
            $options['signIn']['chatgpt'] = [];
        }
        foreach (['open', 'show', 'confirmEmail', 'cloudflare', 'erase'] as $name) {
            $options[$name] = !empty($in[$name]);
        }
        foreach (array_keys(self::NUMBERS) as $name) {
            $options[$name] = absint($in[$name] ?? 0);
        }
        // Rules that an older version kept here stay as they are, until staff change them on the Rules screen.
        $options += array_intersect_key((array) get_option(Plugin::OPTION, []), array_flip(Settings::RULES));
        update_option(Plugin::OPTION, $options);
        $this->back($options['open'] && $options['types'] === [] ? Plugin::t('Saved. Choose at least one type of item, or the room stays empty.') : Plugin::t('Saved.'));
    }

    private function back(string $message): never
    {
        set_transient('arr_message_' . get_current_user_id(), $message, 60);
        wp_safe_redirect(wp_get_referer() ?: $this->url());
        exit;
    }
}
