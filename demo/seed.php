<?php
// Prepares a new WordPress for the demo that runs in the browser. See blueprint.json, and guide.php for the demo itself.
require '/wordpress/wp-load.php';

wp_mkdir_p(WPMU_PLUGIN_DIR);
file_put_contents(WPMU_PLUGIN_DIR . '/reading-room-demo.php', '<?php require ' . var_export(__DIR__ . '/guide.php', true) . ';');
require __DIR__ . '/guide.php';
ReadingRoom\Demo\copy_scans();
ReadingRoom\Demo\fill('en');
