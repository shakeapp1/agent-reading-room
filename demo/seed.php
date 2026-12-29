<?php
// Fills a new WordPress with a made-up town archive, for the demo that runs in the browser. See blueprint.json.
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

update_option('blogname', 'Lipova Town Archive (demo)');
update_option('agent_reading_room', ['open' => true, 'types' => ['post'], 'show' => true, 'spotCheck' => 1000000, 'description' => 'Registers and letters of the town of Lipova. The town, the people and the scans are made up.']);
wp_delete_post(1, true);

$item = static function (string $title, string $scan): string {
    $file = wp_upload_dir()['path'] . "/$scan.jpg";
    copy(__DIR__ . "/$scan.jpg", $file);
    $post = wp_insert_post(['post_title' => $title, 'post_status' => 'publish', 'post_content' => 'A sample item, made for this demo.']);
    $image = wp_insert_attachment(['post_title' => $title, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit'], $file, $post);
    wp_update_attachment_metadata($image, wp_generate_attachment_metadata($image, $file));
    set_post_thumbnail($post, $image);
    return (string) $post;
};
$room = ReadingRoom\Plugin::room();
$card = static fn (string $name, string $ip): string => $room->handle('POST', 'cards', [], json_encode(['name' => $name]), ['ip' => $ip])->body['token'];
$send = static fn (string $card, string $item, string $model, string $text, string $unclear = ''): int => $room->handle('POST', 'contributions', [], json_encode(['sharing_approved' => true, 'contributions' => [
    ['item' => $item, 'kind' => 'transcription', 'lang' => 'en', 'method' => 'model', 'tool' => $model, 'license' => 'CC0-1.0', 'text' => $text, 'unclear' => $unclear],
]]), ['ip' => '192.0.2.1', 'card' => $card])->body['results'][0]['id'];

$letter = $item('Letter to a brother, 1921', 'letter');
$page14 = $item('Birth register 1884, page 14', 'register-14');
$page15 = $item('Birth register 1884, page 15', 'register-15');
$family = $card('Family research agent', '192.0.2.1');
$local = $card('Local history project', '198.51.100.4');
$room->accept($send($family, $letter, 'claude-opus-5-6', "Lipova, 12 May 1921\nDear brother,\nwe arrived on Tuesday, and all are well.\nThe new school opens in autumn.\nWrite to us soon."), 'demo');
$send($family, $page14, 'claude-opus-5-6', "Register of Births, 1884\nNo. 37   3 March 1884\nEmil, son of Anton Novak, merchant\nMother: Maria, born Hruby\nPlace: Lipova, house no. 112\nMidwife: Zdenka Molnar\nWitness: Josef Kral, teacher", 'The house number may be 112 or 172.');
$send($local, $page15, 'another-model-3', "Register of Births, 1884\nNo. 38   9 March 1884\nLudmila, daughter of Karel Dvorsky\nMother: Teresa, born Vesela\nPlace: Lipova, house no. 41\nMidwife: Zdenka Molnar");
