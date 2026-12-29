<?php
/**
 * The demo: a made-up archive with one register page and one newspaper page, and a guide that leads through them in three
 * steps, in Hebrew or in English. It hides the WordPress menus, because most archives use another system.
 *
 * Only for the demo that blueprint.json starts. It is not part of the plugin that archives install.
 */

namespace ReadingRoom\Demo;

use ReadingRoom\Plugin;

defined('ABSPATH') || exit;

const WORDS = [
    'he' => [
        'dir' => 'rtl', 'other' => 'English', 'made up' => 'ארכיון מומצא, להדגמה',
        'archive' => 'ארכיון העיירה ליפובה (הדגמה)', 'register' => 'פנקס לידות 1884, עמוד 14', 'news' => 'קול ליפובה, אייר תרפ״א', 'agent' => 'סוכן לחקר משפחה',
        'title' => 'סוכן קרא אצלכם עמוד. מה קורה אחר כך?',
        'lede' => 'זה ארכיון מומצא. בשלושה צעדים קצרים תבדקו עמוד שסוכן בינה מלאכותית תמלל, תפרסמו אותו, ותמצאו אותו בחיפוש. אפשר ללחוץ על הכול: זה קורה רק בדפדפן שלכם.',
        'start' => 'להתחיל בבדיקת העמוד',
        'steps' => [
            ['הסוכן מוסר', 'הסוכן קרא את הפנקס בשביל מישהו שחוקר את משפחתו. הוא מסר לארכיון את הטקסט, וכתב איזה מודל הוא.'],
            ['הצוות מחליט', 'הסריקה והטקסט מופיעים זה ליד זה. הצוות משווה, ומאשר או דוחה.'],
            ['כולם מוצאים', 'מי שמחפש שם מוצא את העמוד לפי הטקסט, ולא צריך לפתוח את הסריקה. כך העומס על האתר יורד.'],
        ],
        'scan' => 'הסריקה שבארכיון', 'text' => 'הטקסט שהסוכן מסר',
        'faulty title' => 'ואם כבר יש לכם טקסט, אבל מלא טעויות?',
        'faulty' => 'כך קורה בעיתונים ישנים. בעיתון הזה כתוב ״הסוחר אנטון נובק״, והמחשב קרא ״הסוהר אנטון נוכק״. הסוכן שולח רק את השורות שצריך לתקן, והמקום שלהן בעמוד לא משתנה.',
        'was' => 'מה שהמחשב קרא', 'is' => 'מה שהסוכן תיקן', 'see fault' => 'לראות את התיקון',
        'step' => 'צעד %d מתוך 3', 'second' => 'הדוגמה השנייה', 'back' => 'חזרה להתחלה',
        'check' => 'מצד אחד הסריקה, ומהצד השני מה שהסוכן קרא. השוו ביניהם, ולחצו על ״קבלה ופרסום״.',
        'rejected' => 'דחיתם את הטקסט. שום דבר לא התפרסם, והסוכן יכול לראות את הסיבה.', 'again' => 'לנסות שוב',
        'page' => 'קיבלתם את הטקסט, וכך מבקר רואה אותו עכשיו: ליד הסריקה, עם הערה שסוכן קרא אותו ושהארכיון בדק.',
        'search' => 'צעד אחרון: לחפש ״מולנר״', 'name' => 'מולנר',
        'found' => 'החיפוש מצא את העמוד לפי שם המיילדת, שכתוב רק בתוך הסריקה. לא היה צריך לפתוח אותה.',
        'news check' => 'לארכיון כבר יש טקסט של העיתון הזה, עם טעויות. הסוכן שלח רק את השורות שצריך לתקן. כל שורה גזורה מהסריקה, ומתחתיה הטקסט לפני התיקון ואחריו. השוו, ולחצו על ״קבלה ופרסום״.',
        'news page' => 'קיבלתם את התיקון, וכך מבקר רואה אותו. הקובץ המקורי שלכם לא השתנה. אפשר להוריד אותו מתוקן, וכל מילה נשארת במקומה בעמוד.',
        'find' => 'חיפוש', 'found title' => 'תוצאות החיפוש:', 'items' => 'פריטים בארכיון', 'nothing' => 'לא נמצא דבר.',
        'more' => 'איך מתקינים, ותשובות לשאלות', 'more url' => 'https://github.com/shakeapp1/agent-reading-room/blob/main/README.he.md',
        'lines' => ["פנקס לידות, 1884", "מס׳ 37   3 במרץ 1884", "אמיל בן אנטון נובק, סוחר", "האם: מריה לבית הרובי", "המקום: ליפובה, בית מס׳ 112", "המיילדת: זדנקה מולנר", "העד: יוסף קראל, מורה"],
        'unclear' => 'מספר הבית הוא 112 או 172.',
        'fixes' => [3 => 'בית ספר חדש ייפתח בעירנו', 5 => 'החדש ייפתח בסתיו הקרוב. המורה יוסף', 8 => 'הסוחר אנטון נובק תרם את הספסלים,', 9 => 'והמיילדת זדנקה מולנר תבקר בו מדי'],
    ],
    'en' => [
        'dir' => 'ltr', 'other' => 'עברית', 'made up' => 'A made-up archive, for this demo',
        'archive' => 'Lipova Town Archive (demo)', 'register' => 'Birth register 1884, page 14', 'news' => 'The Lipova Voice, May 1921', 'agent' => 'Family research agent',
        'title' => 'An agent read a page in your archive. What happens next?',
        'lede' => 'This is a made-up archive. In three short steps you check a page that an AI agent transcribed, publish it, and find it by searching. You can click on everything: it all stays in your browser.',
        'start' => 'Start by checking the page',
        'steps' => [
            ['The agent gives', 'It read the register for someone who studies their family. It gave the archive the text, and said which model it is.'],
            ['Your staff decide', 'The scan and the text are side by side. Staff compare them, and accept or reject.'],
            ['Everyone finds it', 'People who search for a name find the page by its text, and do not need to open the scan. So the load on the site goes down.'],
        ],
        'scan' => 'The scan in the archive', 'text' => 'The text that the agent gave',
        'faulty title' => 'What if you already have a text, but it is full of mistakes?',
        'faulty' => 'This happens with old newspapers. The page says “The merchant Anton Novak”, and the computer read “The rnerchant Anton Novah”. The agent sends only the lines that need a change, and their place on the page stays as it was.',
        'was' => 'What the computer read', 'is' => 'What the agent corrected', 'see fault' => 'See the correction',
        'step' => 'Step %d of 3', 'second' => 'The second example', 'back' => 'Back to the start',
        'check' => 'The scan is on one side, and what the agent read is on the other. Compare them, and press “Accept and publish”.',
        'rejected' => 'You rejected the text. Nothing was published, and the agent can see the reason.', 'again' => 'Try again',
        'page' => 'You accepted the text, and this is how a visitor sees it now: beside the scan, with a note that an agent read it and that the archive checked it.',
        'search' => 'Last step: search for “Molnar”', 'name' => 'Molnar',
        'found' => 'The search found the page by the name of the midwife, which is written only inside the scan. Nobody had to open it.',
        'news check' => 'The archive already has a text of this newspaper, with mistakes. The agent sent only the lines that need a change. Each line is cut out of the scan, with the text before and after. Compare them, and press “Accept and publish”.',
        'news page' => 'You accepted the correction, and this is how a visitor sees it. Your own file did not change. You can download it corrected, with every word still in its place on the page.',
        'find' => 'Search', 'found title' => 'Search results:', 'items' => 'Items in the archive', 'nothing' => 'Nothing was found.',
        'more' => 'How to install it, and answers to questions', 'more url' => 'https://github.com/shakeapp1/agent-reading-room#for-archives',
        'lines' => ["Register of Births, 1884", "No. 37   3 March 1884", "Emil, son of Anton Novak, merchant", "Mother: Maria, born Hruby", "Place: Lipova, house no. 112", "Midwife: Zdenka Molnar", "Witness: Josef Kral, teacher"],
        'unclear' => 'The house number is 112 or 172.',
        'fixes' => [3 => 'A New School for Our Town', 5 => 'that the new school will open in autumn.', 8 => 'The merchant Anton Novak gave the desks,', 9 => 'and the midwife Zdenka Molnar will visit'],
    ],
];

/** What the demo holds now: its language, and for each example its item, file and contribution. */
function state(): array
{
    return (array) get_option('reading_room_demo', []);
}

/** What the staff decided about an example: waiting, accepted or rejected. */
function status(string $example): string
{
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}arr_contributions WHERE id = %d", state()[$example]['id'] ?? 0));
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
        if (($now['lang'] ?? '') !== language() || status($example) !== 'waiting') {
            fill(language());
        }
        update_option('reading_room_demo', ['example' => $example] + state());
        wp_safe_redirect(admin_url('admin.php?page=agent-reading-room&view=queue'));
        exit;
    }
}, 30);

/** Empties the archive and puts the two examples in it. */
function fill(string $lang): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/image.php';
    // The scans of both languages stay in their place, so that a change of language never waits for a file.
    add_filter('wp_delete_file', '__return_empty_string');
    foreach (get_posts(['post_type' => ['post', 'page', 'attachment'], 'numberposts' => -1, 'post_status' => 'any']) as $old) {
        $old->post_type === 'attachment' ? wp_delete_attachment($old->ID, true) : wp_delete_post($old->ID, true);
    }
    foreach (['cards', 'contributions', 'usage'] as $table) {
        $wpdb->query("DELETE FROM {$wpdb->prefix}arr_$table");
    }
    $words = WORDS[$lang];
    update_option('blogname', $words['archive']);
    update_option('blogdescription', '');
    update_option('agent_reading_room', ['open' => true, 'types' => ['post'], 'show' => true, 'spotCheck' => 1000000]);
    $room = Plugin::room();
    $ask = static fn (string $path, array $body, string $card = ''): array => $room->handle('POST', $path, [], json_encode($body), ['ip' => '192.0.2.1', 'card' => $card])->body;
    $card = $ask('cards', ['name' => $words['agent']])['token'];
    $kept = ['lang' => $lang];
    foreach (['register', 'news'] as $name) {
        $file = wp_upload_dir()['path'] . "/$name-$lang.jpg";
        foreach (['jpg', 'xml'] as $type) {
            $from = __DIR__ . "/$name-$lang.$type";
            $to = substr($file, 0, -3) . $type;
            if (is_file($from) && !is_file($to)) {
                copy($from, $to);
            }
        }
        $post = wp_insert_post(['post_title' => $words[$name], 'post_status' => 'publish']);
        $image = wp_insert_attachment(['post_title' => $words['scan'], 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit'], $file, $post);
        wp_update_attachment_metadata($image, wp_generate_attachment_metadata($image, $file));
        wp_update_post(['ID' => $post, 'post_content' => '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . esc_url(wp_get_attachment_url($image)) . '" alt="' . esc_attr($words['scan']) . '" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->']);
        $entry = ['item' => (string) $post, 'file' => "$post-$image", 'kind' => 'transcription', 'lang' => $lang, 'method' => 'model', 'tool' => 'claude-opus-5-6', 'license' => 'CC0-1.0'];
        $entry += $name === 'register'
            ? ['text' => implode("\n", $words['lines']), 'unclear' => $words['unclear']]
            : ['lines' => $words['fixes'], 'layout' => $room->handle('GET', "files/$post-$image/lines", [], '', ['ip' => '192.0.2.1'])->body['layout'], 'complete' => true];
        $kept[$name] = ['post' => $post, 'id' => $ask('contributions', ['sharing_approved' => true, 'contributions' => [$entry]], $card)['results'][0]['id']];
    }
    update_option('reading_room_demo', $kept);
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

// The staff screen, without WordPress around it, and with one example at a time.
add_action('admin_head', static function (): void {
    $now = state();
    $id = (int) ($now[$now['example'] ?? 'register']['id'] ?? 0);
    echo '<style>' . GUIDE_STYLE . '#adminmenumain,#wpadminbar,#wpfooter,#screen-meta-links,.nav-tab-wrapper,.arr-totals,.wrap>h1,.wrap>.notice,.arr-empty,.arr-entry:not(#arr-' . $id . '){display:none!important}'
        . 'html.wp-toolbar{padding:0}#wpcontent,#wpfooter{margin:0!important;padding:0!important}#wpbody-content{padding-block-end:7rem}.wrap{margin:0 auto;padding:0 1.5rem;max-inline-size:90rem}</style>';
});
add_action('in_admin_header', static function (): void {
    if (($_GET['page'] ?? '') !== 'agent-reading-room' || state() === []) {
        return;
    }
    $now = state();
    $news = $now['example'] === 'news';
    $status = status($now['example']);
    $step = static fn (int $n): string => $news ? t('second') : sprintf(t('step'), $n);
    if ($status === 'waiting') {
        guide($step(1), t($news ? 'news check' : 'check'));
    } else {
        guide($step(1), t('rejected'), t('again'), link_to(['demo' => 'go', 'example' => $now['example'], 'lang' => language()]));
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
        guide(t('second'), t('news page'), t('more'), esc_url(WORDS[language()]['more url']) . '" target="_blank" rel="noopener');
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
