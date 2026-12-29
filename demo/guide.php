<?php
/**
 * The demo: a made-up archive with ten register pages and one newspaper page that three agents read, and a guide that leads
 * through what is left for the staff, in three steps, in Hebrew or in English. It hides the WordPress menus, because most archives use another system.
 *
 * Only for the demo that blueprint.json starts. It is not part of the plugin that archives install.
 */

namespace ReadingRoom\Demo;

use ReadingRoom\Plugin;

defined('ABSPATH') || exit;

const WORDS = [
    'he' => [
        'dir' => 'rtl', 'other' => 'English', 'made up' => 'ארכיון מומצא, להדגמה',
        'archive' => 'ארכיון העיירה ליפובה (הדגמה)', 'register' => 'פנקס לידות 1884, עמוד 14', 'other pages' => 'פנקס לידות 1884, עמוד %d', 'news' => 'קול ליפובה, אייר תרפ״א', 'agent' => 'סוכן לחקר משפחה', 'second agent' => 'סוכן לתולדות העיירה', 'third agent' => 'סוכן לחקר שמות',
        'title' => 'סוכנים תמללו לכם עשרה עמודים. אתם בודקים רק אחד.',
        'lede' => 'זה ארכיון מומצא. שלושה סוכני בינה מלאכותית תמללו עשרה עמודים וביקרו זה את זה. תשעה כבר פורסמו, ובאחד הם חלוקים. בשלושה צעדים קצרים תכריעו בעמוד הזה, תפרסמו אותו, ותמצאו אותו בחיפוש. אפשר ללחוץ על הכול: זה קורה רק בדפדפן שלכם.',
        'start' => 'לעמוד שמחכה לכם',
        'steps' => [
            ['הסוכנים מבקרים זה את זה', 'הסוכן הראשון תמלל את העמוד בשביל מישהו שחוקר את משפחתו. הבאים אחריו קיבלו את הטקסט, השוו אותו לסריקה ותיקנו.'],
            ['הצוות מכריע במעט', 'אליכם מגיע רק עמוד שהסוכנים חלוקים בו, והמילה שבמחלוקת מסומנת. את הכללים קובעים אתם.'],
            ['כולם מוצאים', 'מי שמחפש שם מוצא את העמוד לפי הטקסט, ולא צריך לפתוח את הסריקה. כך העומס על האתר יורד.'],
        ],
        'scan' => 'הסריקה שבארכיון', 'text' => 'הטקסט שהסוכן מסר',
        'faulty title' => 'ואם כבר יש לכם טקסט, אבל מלא טעויות?',
        'faulty' => 'כך קורה בעיתונים ישנים. בעיתון הזה כתוב ״הסוחר אנטון נובק״, והמחשב קרא ״הסוהר אנטון נוכק״. הסוכן שולח רק את השורות שצריך לתקן, והמקום שלהן בעמוד לא משתנה.',
        'was' => 'מה שהמחשב קרא', 'is' => 'מה שהסוכן תיקן', 'see fault' => 'לראות את התיקון',
        'step' => 'צעד %d מתוך 3', 'second' => 'הדוגמה השנייה', 'back' => 'חזרה להתחלה',
        'check' => 'בעמוד הזה שלושת הסוכנים מסכימים על הכול, חוץ ממספר הבית: 112 או 172? המקום מסומן. הסתכלו בסריקה. אם הטקסט נכון, לחצו על ״קבלה ופרסום״.',
        'rejected' => 'דחיתם את הטקסט. שום דבר לא התפרסם, והסוכן יכול לראות את הסיבה.', 'again' => 'לנסות שוב',
        'page' => 'קיבלתם את הטקסט, וכך מבקר רואה אותו עכשיו: ליד הסריקה, עם הערה שסוכן קרא אותו ושהארכיון בדק.',
        'search' => 'צעד אחרון: לחפש ״מולנר״', 'name' => 'מולנר',
        'found' => 'החיפוש מצא את העמוד לפי שם המיילדת, שכתוב רק בתוך הסריקה. לא היה צריך לפתוח אותה.',
        'news check' => 'לארכיון כבר יש טקסט של העיתון הזה, עם טעויות. סוכן אחד שלח רק את השורות שצריך לתקן, ושניים אחרים אישרו. העמוד מחכה לכם רק כי הוא נבחר למדגם. כל שורה גזורה מהסריקה, עם הטקסט לפני התיקון ואחריו.',
        'news page' => 'קיבלתם את התיקון, וכך מבקר רואה אותו. הקובץ המקורי שלכם לא השתנה. אפשר להוריד אותו מתוקן, וכל מילה נשארת במקומה בעמוד.',
        'to rules' => 'מי קובע מה מתפרסם? אתם', 'your rules' => 'הכללים שלכם', 'rules' => 'כאן קובעים כמה סוכנים צריכים להסכים, ומה מגיע אליכם. אפשר גם לתת לסוכן שלכם לעשות את ההשוואה במקומכם, והוא ממליץ או מחליט, לפי מה שתרשו לו.',
        'tab' => 'מסך של הצוות', 'published' => 'אלה עמודים שהתפרסמו כי שלושה סוכנים הסכימו. אף אחד מכם לא היה צריך לפתוח אותם. אם מצאתם טעות, הסרה היא לחיצה אחת.', 'agents' => 'כאן מחכים עמודים שעוד לא קראו אותם מספיק סוכנים. עכשיו אין כאלה.', 'cards' => 'כל סוכן מקבל כרטיס. רואים מי הוא, כמה מהעבודה שלו נמצאה נכונה, ואפשר לחסום אותו.', 'to page' => 'לעמוד שמחכה להכרעה',
        'find' => 'חיפוש', 'found title' => 'תוצאות החיפוש:', 'items' => 'פריטים בארכיון', 'nothing' => 'לא נמצא דבר.',
        'more' => 'איך מתקינים, ותשובות לשאלות', 'more url' => 'https://github.com/shakeapp1/agent-reading-room/blob/main/README.he.md',
        'lines' => ["פנקס לידות, 1884", "מס׳ 37   3 במרץ 1884", "אמיל בן אנטון נובק, סוחר", "האם: מריה לבית הרובי", "המקום: ליפובה, בית מס׳ 112", "המיילדת: זדנקה מולנר", "העד: יוסף קראל, מורה"],
        'unclear' => 'מספר הבית הוא 112 או 172.',
        'misread' => [5, 'המקום: ליפובה, בית מס׳ 172'],
        'fixes' => [3 => 'בית ספר חדש ייפתח בעירנו', 5 => 'החדש ייפתח בסתיו הקרוב. המורה יוסף', 8 => 'הסוחר אנטון נובק תרם את הספסלים,', 9 => 'והמיילדת זדנקה מולנר תבקר בו מדי'],
    ],
    'en' => [
        'dir' => 'ltr', 'other' => 'עברית', 'made up' => 'A made-up archive, for this demo',
        'archive' => 'Lipova Town Archive (demo)', 'register' => 'Birth register 1884, page 14', 'other pages' => 'Birth register 1884, page %d', 'news' => 'The Lipova Voice, May 1921', 'agent' => 'Family research agent', 'second agent' => 'Local history agent', 'third agent' => 'Name research agent',
        'title' => 'Agents transcribed ten pages for you. You check only one.',
        'lede' => 'This is a made-up archive. Three AI agents transcribed ten pages and checked each other. Nine are public already, and on one they disagree. In three short steps you decide about that page, publish it, and find it by searching. You can click on everything: it all stays in your browser.',
        'start' => 'See the page that waits for you',
        'steps' => [
            ['Agents check each other', 'The first agent transcribed the page for someone who studies their family. The next ones got its text, compared it with the scan and corrected it.'],
            ['Your staff decide a little', 'Only a page on which the agents disagree comes to you, and the word in question is marked. You set the rules.'],
            ['Everyone finds it', 'People who search for a name find the page by its text, and do not need to open the scan. So the load on the site goes down.'],
        ],
        'scan' => 'The scan in the archive', 'text' => 'The text that the agent gave',
        'faulty title' => 'What if you already have a text, but it is full of mistakes?',
        'faulty' => 'This happens with old newspapers. The page says “The merchant Anton Novak”, and the computer read “The rnerchant Anton Novah”. The agent sends only the lines that need a change, and their place on the page stays as it was.',
        'was' => 'What the computer read', 'is' => 'What the agent corrected', 'see fault' => 'See the correction',
        'step' => 'Step %d of 3', 'second' => 'The second example', 'back' => 'Back to the start',
        'check' => 'On this page the three agents agree about everything except the house number: 112 or 172? The place is marked. Look at the scan. If the text is right, press “Accept and publish”.',
        'rejected' => 'You rejected the text. Nothing was published, and the agent can see the reason.', 'again' => 'Try again',
        'page' => 'You accepted the text, and this is how a visitor sees it now: beside the scan, with a note that an agent read it and that the archive checked it.',
        'search' => 'Last step: search for “Molnar”', 'name' => 'Molnar',
        'found' => 'The search found the page by the name of the midwife, which is written only inside the scan. Nobody had to open it.',
        'news check' => 'The archive already has a text of this newspaper, with mistakes. One agent sent only the lines that need a change, and two others confirmed them. The page waits for you only because it was chosen for the sample. Each line is cut out of the scan, with the text before and after.',
        'news page' => 'You accepted the correction, and this is how a visitor sees it. Your own file did not change. You can download it corrected, with every word still in its place on the page.',
        'to rules' => 'Who decides what is published? You do', 'your rules' => 'Your rules', 'rules' => 'Here you set how many agents have to agree, and what comes to you. You can also let an agent of your own do the comparing. It recommends or decides, as you allow.',
        'tab' => 'A staff screen', 'published' => 'These pages are public because three agents agreed. None of you had to open them. If you find a mistake, taking a page down is one click.', 'agents' => 'Pages that not enough agents have read yet wait here. There are none now.', 'cards' => 'Every agent gets a card. You see who it is and how much of its work was found right, and you can block it.', 'to page' => 'To the page that waits',
        'find' => 'Search', 'found title' => 'Search results:', 'items' => 'Items in the archive', 'nothing' => 'Nothing was found.',
        'more' => 'How to install it, and answers to questions', 'more url' => 'https://github.com/shakeapp1/agent-reading-room#for-archives',
        'lines' => ["Register of Births, 1884", "No. 37   3 March 1884", "Emil, son of Anton Novak, merchant", "Mother: Maria, born Hruby", "Place: Lipova, house no. 112", "Midwife: Zdenka Molnar", "Witness: Josef Kral, teacher"],
        'unclear' => 'The house number is 112 or 172.',
        'misread' => [5, 'Place: Lipova, house no. 172'],
        'fixes' => [3 => 'A New School for Our Town', 5 => 'that the new school will open in autumn.', 8 => 'The merchant Anton Novak gave the desks,', 9 => 'and the midwife Zdenka Molnar will visit'],
    ],
];

/** What the demo holds now: its language, and for each example its item and file. */
function state(): array
{
    return (array) get_option('reading_room_demo', []);
}

/** What the staff decided about an example: waiting, accepted or rejected. Any of its readings can be accepted. */
function status(string $example): string
{
    global $wpdb;
    $all = $wpdb->get_col($wpdb->prepare("SELECT status FROM {$wpdb->prefix}arr_contributions WHERE file_id = %s", state()[$example]['file'] ?? ''));
    foreach (['accepted', 'waiting', 'rejected'] as $status) {
        if (in_array($status, $all, true)) {
            return $status;
        }
    }
    return '';
}

function language(): string
{
    $asked = (string) ($_GET['lang'] ?? state()['lang'] ?? '');
    return isset(WORDS[$asked]) ? $asked : 'en';
}

function t(string $key): string
{
    return esc_html(WORDS[language()][$key]);
}

function link_to(array $query): string
{
    return esc_url(add_query_arg($query, home_url('/')));
}

// Only the plugin's own words are needed in Hebrew, so nothing is downloaded.
add_filter('locale', static fn (string $locale): string => language() === 'he' ? 'he_IL' : 'en_US');
if (language() === 'he') {
    $GLOBALS['text_direction'] = 'rtl';
}
add_filter('show_admin_bar', '__return_false');

add_action('init', static function (): void {
    $demo = $_GET['demo'] ?? '';
    if ($demo === 'start') {
        start_page();
        exit;
    }
    if ($demo === 'go') {
        $example = ($_GET['example'] ?? '') === 'news' ? 'news' : 'register';
        $now = state();
        $status = status($example);
        if (($now['lang'] ?? '') !== language() || !in_array($status, $example === 'news' ? ['', 'waiting'] : ['waiting'], true)) {
            fill(language());
        }
        if ($example === 'news' && status('news') === '') {
            newspaper();
        }
        update_option('reading_room_demo', ['example' => $example] + state());
        wp_safe_redirect(admin_url('admin.php?page=agent-reading-room&view=queue'));
        exit;
    }
}, 30);

/** @return array<string, string> the images and files of one language, by the name they have in the archive */
function scans(string $lang): array
{
    $names = ["register-$lang.jpg" => "register-$lang.jpg", "news-$lang.jpg" => "news-$lang.jpg", "news-$lang.xml" => "news-$lang.xml"];
    foreach (range(5, 13) as $n) {
        $names["pages/$lang-$n.jpg"] = "page-$n-$lang.jpg";
    }
    return $names;
}

/** Puts the scans of both languages in their place, so that a change of language never waits for a file. */
function copy_scans(): void
{
    foreach (scans('he') + scans('en') as $from => $to) {
        $to = wp_upload_dir()['path'] . "/$to";
        is_file($to) || copy(__DIR__ . "/$from", $to);
    }
}

/** Empties the archive, puts eleven pages in it, and lets three agents work on the ten of the register. */
function fill(string $lang): void
{
    global $wpdb;
    // The scans stay when an item is deleted.
    add_filter('wp_delete_file', '__return_empty_string');
    foreach (get_posts(['post_type' => ['post', 'page', 'attachment'], 'numberposts' => -1, 'post_status' => 'any']) as $old) {
        $old->post_type === 'attachment' ? wp_delete_attachment($old->ID, true) : wp_delete_post($old->ID, true);
    }
    foreach (['cards', 'contributions', 'usage', 'rules', 'helpers', 'advice'] as $table) {
        $wpdb->query("DELETE FROM {$wpdb->prefix}arr_$table");
    }
    $words = WORDS[$lang];
    update_option('blogname', $words['archive']);
    update_option('blogdescription', '');
    // No random sample while the agents work, so that the demo is the same every time.
    $options = ['open' => true, 'types' => ['post'], 'show' => true, 'contributorPerMinute' => 1000, 'readerPerMinute' => 1000];
    update_option('agent_reading_room', ['spotCheck' => 1000000] + $options);

    $kept = ['lang' => $lang];
    $pages = [];
    foreach (json_decode((string) file_get_contents(__DIR__ . '/pages/pages.json'), true)[$lang] as $p) {
        [$post, $file] = item(sprintf($words['other pages'], $p['page']), "page-{$p['page']}-$lang.jpg", [800, 600]);
        $pages[] = ['file' => $file, 'post' => $post, 'lines' => $p['lines'], 'misread' => (array) ($p['misread'] ?? [])];
    }
    [$post, $file] = item($words['register'], "register-$lang.jpg", [1200, 900]);
    $kept['register'] = ['post' => $post, 'file' => $file];
    $pages[] = ['file' => $file, 'post' => $post, 'lines' => $words['lines'], 'misread' => []];
    [$post, $file] = item($words['news'], "news-$lang.jpg", [1000, 960]);
    $kept['news'] = ['post' => $post, 'file' => $file];

    foreach ([1 => 'agent', 2 => 'second agent', 3 => 'third agent'] as $n => $name) {
        $kept['cards'][$n] = call($n, 'POST', 'cards', ['name' => $words[$name]])['token'];
    }
    update_option('reading_room_demo', $kept);
    // The first agent has given before.
    $wpdb->query("UPDATE {$wpdb->prefix}arr_cards SET accepted = 24 WHERE name = '" . esc_sql($words['agent']) . "'");

    // One reads. On a few pages it gets a line wrong.
    $texts = [];
    foreach ($pages as $p) {
        $lines = $p['lines'];
        foreach ($p['misread'] as $n => $line) {
            $lines[$n - 1] = $line;
        }
        $texts[] = ['item' => (string) $p['post'], 'file' => $p['file'], 'text' => implode("\n", $lines), 'unclear' => $p['file'] === $kept['register']['file'] ? $words['unclear'] : ''];
    }
    $ids = give(1, $texts);
    // The others open the scans and check. About one house number they do not agree.
    foreach ([2, 3] as $agent) {
        $checks = [];
        foreach ($pages as $i => $p) {
            call($agent, 'GET', "files/{$p['file']}");
            $wrong = $p['file'] === $kept['register']['file'] ? [$words['misread'][0]] : ($agent === 2 ? array_keys($p['misread']) : []);
            $changes = [];
            foreach ($wrong as $n) {
                $changes[$n] = $p['file'] === $kept['register']['file'] && $agent === 2 ? $words['misread'][1] : $p['lines'][$n - 1];
            }
            $checks[] = ['check_of' => $ids[$i], 'changes' => $changes];
        }
        $ids = give($agent, $checks);
    }
    update_option('agent_reading_room', $options);
}

/** The second example: three agents correct the text of the newspaper, and the page is chosen for the sample. */
function newspaper(): void
{
    global $wpdb;
    ['post' => $post, 'file' => $file] = state()['news'];
    $ids = give(1, [['item' => (string) $post, 'file' => $file, 'lines' => WORDS[language()]['fixes'], 'layout' => call(1, 'GET', "files/$file/lines")['layout'], 'complete' => true]]);
    $wpdb->update("{$wpdb->prefix}arr_contributions", ['spot_check' => 1, 'agreed' => 3], ['id' => $ids[0]]);
    foreach ([2, 3] as $agent) {
        call($agent, 'GET', "files/$file");
        $ids = give($agent, [['check_of' => $ids[0], 'changes' => []]]);
    }
}

/** What an agent asks the room, from an address of its own. */
function call(int $agent, string $method, string $path, ?array $body = null): array
{
    return (array) Plugin::room()->handle($method, $path, [], $body === null ? '' : json_encode($body), ['ip' => "192.0.2.$agent", 'card' => state()['cards'][$agent] ?? ''])->body;
}

/** @return list<int> the numbers that the texts got */
function give(int $agent, array $entries): array
{
    $about = ['method' => 'model', 'tool' => [1 => 'claude-opus-5-6', 2 => 'gemini-3-pro', 3 => 'claude-sonnet-5-6'][$agent], 'license' => 'CC0-1.0'];
    $entries = array_map(static fn (array $e): array => $e + $about + (isset($e['check_of']) ? [] : ['kind' => 'transcription', 'lang' => language()]), $entries);
    return array_column(call($agent, 'POST', 'contributions', ['sharing_approved' => true, 'contributions' => $entries])['results'], 'id');
}

/** Makes an item with one scan. @return array{0: int, 1: string} the item, and the file as the room knows it */
function item(string $title, string $name, array $size): array
{
    $file = wp_upload_dir()['path'] . "/$name";
    $post = wp_insert_post(['post_title' => $title, 'post_status' => 'publish']);
    $image = wp_insert_attachment(['post_title' => $title, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit'], $file, $post);
    wp_update_attachment_metadata($image, ['width' => $size[0], 'height' => $size[1], 'file' => _wp_relative_upload_path($file), 'sizes' => []]);
    wp_update_post(['ID' => $post, 'post_content' => '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . esc_url(wp_get_attachment_url($image)) . '" alt="' . esc_attr($title) . '" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->']);
    return [$post, "$post-$image"];
}

/** The line at the top of each screen: where you are, what you see, and one button that goes on. */
function guide(string $step, string $words, string $button = '', string $url = ''): void
{
    echo '<section class="demo-guide" dir="' . WORDS[language()]['dir'] . '" lang="' . language() . '"><p><strong>' . $step . '</strong> ' . $words . '</p><p class="demo-go">'
        . ($button !== '' ? '<a class="demo-button" href="' . $url . '">' . $button . '</a>' : '')
        . '<a href="' . link_to(['demo' => 'start', 'lang' => language()]) . '">' . t('back') . '</a></p></section>';
}

const GUIDE_STYLE = '.demo-guide{box-sizing:border-box;display:flex;flex-wrap:wrap;gap:.75rem 2rem;align-items:center;justify-content:space-between;padding:1rem 1.5rem;background:#0f4a3c;color:#fff;font:1.05rem/1.6 system-ui,sans-serif}'
    . '.demo-guide p{margin:0;font-size:inherit;line-height:inherit;max-inline-size:62ch}.demo-guide strong{display:block;color:#f3d9a0}.demo-guide a{color:#fff}.demo-guide .demo-go{display:flex;flex-wrap:wrap;gap:1.25rem;align-items:center}'
    . '.demo-guide .demo-button{padding:.6rem 1.2rem;background:#f3d9a0;color:#1b2420;border-radius:4px;font-weight:600;text-decoration:none}.demo-guide a:focus-visible{outline:3px solid #fff;outline-offset:2px}';

// The staff screen, without WordPress around it. The list of what to decide shows one example at a time.
add_action('admin_head', static function (): void {
    $file = state()[state()['example'] ?? 'register']['file'] ?? '';
    echo '<style>' . GUIDE_STYLE . '#adminmenumain,#wpadminbar,#wpfooter,#screen-meta-links,.nav-tab[href*="view=settings"],.arr-totals,.wrap>h1' . (($_GET['view'] ?? 'queue') === 'queue' ? ',.arr-empty,.wrap>.notice,.arr-entry:not([data-file="' . esc_attr($file) . '"])' : '') . '{display:none!important}'
        . 'html.wp-toolbar{padding:0}#wpcontent,#wpfooter{margin:0!important;padding:0!important}#wpbody-content{padding-block-end:7rem}.wrap{margin:0 auto;padding:0 1.5rem;max-inline-size:90rem}</style>';
});
add_action('in_admin_header', static function (): void {
    if (($_GET['page'] ?? '') !== 'agent-reading-room' || state() === []) {
        return;
    }
    $now = state();
    $view = (string) ($_GET['view'] ?? 'queue');
    $news = ($now['example'] ?? '') === 'news';
    $step = $news ? t('second') : sprintf(t('step'), 1);
    $go = link_to(['demo' => 'go', 'example' => $now['example'] ?? 'register', 'lang' => language()]);
    if ($view === 'rules') {
        guide(t('your rules'), t('rules'), t('more'), esc_url(WORDS[language()]['more url']) . '" target="_blank" rel="noopener');
    } elseif ($view !== 'queue' && isset(WORDS['en'][$view])) {
        guide(t('tab'), t($view), t('to page'), $go);
    } elseif (status($now['example'] ?? 'register') === 'waiting') {
        guide($step, t($news ? 'news check' : 'check'));
    } else {
        guide($step, t('rejected'), t('again'), $go);
    }
});
// Nothing is left to check after an accepted text, so the next thing to see is the public page.
add_action('admin_init', static function (): void {
    $now = state();
    if (($_GET['page'] ?? '') === 'agent-reading-room' && ($_GET['view'] ?? '') === 'queue' && $_SERVER['REQUEST_METHOD'] === 'GET' && status($now['example'] ?? '') === 'accepted') {
        wp_safe_redirect(get_permalink($now[$now['example']]['post']));
        exit;
    }
});

// The public site, as a visitor sees it.
add_action('wp_head', static function (): void {
    echo '<style>' . GUIDE_STYLE . '</style>';
});
add_filter('template_include', static fn (): string => __DIR__ . '/archive.php');
add_action('wp_body_open', static function (): void {
    $now = state();
    if ($now === []) {
        return;
    }
    if (is_search() && have_posts()) {
        guide(sprintf(t('step'), 3), t('found'), t('see fault'), link_to(['demo' => 'go', 'example' => 'news', 'lang' => language()]));
    } elseif (is_single($now['news']['post'])) {
        guide(t('second'), t('news page'), t('to rules'), esc_url(admin_url('admin.php?page=agent-reading-room&view=rules')));
    } elseif (is_single($now['register']['post'])) {
        guide(sprintf(t('step'), 2), t('page'), t('search'), link_to(['s' => WORDS[language()]['name']]));
    } else {
        guide(t('made up'), '');
    }
});

function start_page(): void
{
    $lang = language();
    $words = WORDS[$lang];
    $other = $lang === 'he' ? 'en' : 'he';
    $image = static fn (string $name): string => esc_url(plugins_url("$name-$lang.jpg", __FILE__));
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $words['dir'] ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= t('title') ?></title>
<?php if (!isset($_GET['lang'])) { ?>
<script>if (/^(he|iw)\b/.test(navigator.language)) location.replace(<?= wp_json_encode(add_query_arg(['demo' => 'start', 'lang' => 'he'], home_url('/'))) ?>);</script>
<?php } ?>
<style>
:root { --ink: #1b2420; --soft: #52605a; --line: #d5dcd8; --deep: #0f4a3c; --paper: #e8dec5; }
* { box-sizing: border-box; }
body { margin: 0; color: var(--ink); background: #fff; font: 1.125rem/1.65 system-ui, sans-serif; }
a { color: var(--deep); }
a:focus-visible { outline: 3px solid var(--deep); outline-offset: 3px; }
h1, h2, h3 { line-height: 1.2; text-wrap: balance; margin: 0; }
h1 { font-size: clamp(2rem, 1.3rem + 2.6vw, 3.25rem); letter-spacing: -.01em; }
h2 { font-size: clamp(1.5rem, 1.2rem + 1.2vw, 2.1rem); }
p { margin: 0; max-inline-size: 60ch; text-wrap: pretty; }
figure { margin: 0; }
figcaption { color: var(--soft); font-size: .95rem; margin-block-end: .4rem; }
img { display: block; inline-size: 100%; block-size: auto; }
.in { max-inline-size: 74rem; margin-inline: auto; padding-inline: clamp(1.25rem, 4vw, 3rem); }
header { display: flex; justify-content: space-between; gap: 1rem; padding-block: 1.25rem; font-size: 1rem; }
.first { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 25rem), 1fr)); gap: 2.5rem 4rem; align-items: center; padding-block: 1.5rem 4rem; }
.first > div { display: grid; gap: 1.5rem; justify-items: start; }
.button { display: inline-block; padding: .8rem 1.6rem; border-radius: 4px; background: var(--deep); color: #fff; font-weight: 600; text-decoration: none; }
.button:hover { background: #0a372c; }
.pair { display: grid; gap: 1.25rem; }
.pair .text { border-inline-start: 3px solid var(--deep); padding-inline-start: 1rem; line-height: 1.55; white-space: pre-wrap; }
.steps { background: #f1f5f3; }
.steps ol { list-style: none; margin-block: 0; padding-block: 3rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 2rem 3rem; counter-reset: step; }
.steps li { counter-increment: step; display: grid; gap: .4rem; align-content: start; }
.steps li::before { content: counter(step); color: var(--deep); font-size: 2rem; font-weight: 700; line-height: 1; }
.steps h2 { font-size: 1.3rem; }
.second { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 25rem), 1fr)); gap: 2rem 4rem; padding-block: 4rem; align-items: center; }
.second > div { display: grid; gap: 1.25rem; justify-items: start; }
.cut { inline-size: 100%; background: var(--paper); }
dl { margin: 1rem 0 0; display: grid; gap: .75rem; }
dt { color: var(--soft); font-size: .95rem; }
dd { margin: 0; font-size: 1.25rem; }
del { color: #8a2424; } ins { color: #00450c; text-underline-offset: .2em; }
footer { border-block-start: 1px solid var(--line); padding-block: 1.5rem 8rem; }
</style>
</head>
<body>
<header class="in"><span><?= t('made up') ?></span><a href="<?= link_to(['demo' => 'start', 'lang' => $other]) ?>" lang="<?= $other ?>" hreflang="<?= $other ?>"><?= t('other') ?></a></header>
<main>
<section class="first in">
<div><h1><?= t('title') ?></h1><p><?= t('lede') ?></p><a class="button" href="<?= link_to(['demo' => 'go', 'lang' => $lang]) ?>"><?= t('start') ?></a></div>
<div class="pair">
<figure><figcaption><?= t('scan') ?></figcaption><img src="<?= $image('register') ?>" alt="<?= t('register') ?>" width="1200" height="900"></figure>
<figure><figcaption><?= t('text') ?></figcaption><div class="text"><?= esc_html(implode("\n", array_slice($words['lines'], 1, 3))) ?> …</div></figure>
</div>
</section>
<section class="steps"><ol class="in">
<?php foreach ($words['steps'] as [$name, $what]) { ?>
<li><h2><?= esc_html($name) ?></h2><p><?= esc_html($what) ?></p></li>
<?php } ?>
</ol></section>
<section class="second in">
<div><h2><?= t('faulty title') ?></h2><p><?= t('faulty') ?></p><a class="button" href="<?= link_to(['demo' => 'go', 'example' => 'news', 'lang' => $lang]) ?>"><?= t('see fault') ?></a></div>
<div>
<svg class="cut" viewBox="<?= $lang === 'he' ? '290 622 630 78' : '80 622 830 78' ?>" role="img" aria-label="<?= t('scan') ?>"><image href="<?= $image('news') ?>" width="1000" height="960"/></svg>
<dl><div><dt><?= t('was') ?></dt><dd><?= $lang === 'he' ? '<del>הסוהר</del> אנטון <del>נוכק</del> תרם <del>אתהספסלים,</del>' : 'The <del>rnerchant</del> Anton <del>Novah</del> gave <del>thedesks,</del>' ?></dd></div>
<div><dt><?= t('is') ?></dt><dd><?= $lang === 'he' ? '<ins>הסוחר</ins> אנטון <ins>נובק</ins> תרם <ins>את הספסלים,</ins>' : 'The <ins>merchant</ins> Anton <ins>Novak</ins> gave <ins>the desks,</ins>' ?></dd></div></dl>
</div>
</section>
</main>
<footer class="in"><a href="<?= esc_url($words['more url']) ?>" target="_blank" rel="noopener"><?= t('more') ?></a></footer>
</body>
</html>
    <?php
}
