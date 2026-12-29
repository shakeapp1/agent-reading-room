<?php
// Runs when the plugin is deleted. Contributed texts are kept unless the archive chose to erase them.
defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;
$arr_options = get_option('agent_reading_room', []);
if (!empty($arr_options['erase'])) {
    foreach (['cards', 'contributions', 'fetched', 'rules', 'helpers', 'advice', 'usage'] as $arr_table) {
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}arr_{$arr_table}");
    }
    delete_option('agent_reading_room');
    delete_option('agent_reading_room_secret');
    delete_option('agent_reading_room_tables');
}
