<?php
/**
 * Plugin Name:       Agent Reading Room
 * Plugin URI:        https://github.com/shakeapp1/agent-reading-room
 * Description:       AI agents that read your archive give their transcriptions back, and get orderly access in return.
 * Version:           0.5.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * License:           MIT
 * License URI:       https://opensource.org/license/mit
 * Text Domain:       agent-reading-room
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

require __DIR__ . '/src/autoload.php';

register_activation_hook(__FILE__, [ReadingRoom\Plugin::class, 'activate']);
ReadingRoom\Plugin::start(__FILE__);
