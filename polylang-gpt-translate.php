<?php
/*
Plugin Name: Polylang GPT Translate
Plugin URI: https://github.com/yourname/polylang-gpt-translate
Description: Auto translate strings for Polylang using ChatGPT/OpenAI API.
Version: 2.0.0
Author: OKHUB
Author URI: https://okhub.dev
License: GPLv2 or later
Text Domain: polylang-gpt-translate
Domain Path: /languages
*/

if (!defined('ABSPATH')) exit;

define('PLGT_PATH', plugin_dir_path(__FILE__));
define('PLGT_URL', plugin_dir_url(__FILE__));
define('PLGT_VERSION', '2.0.0');

// Load Composer autoloader
if (file_exists(PLGT_PATH . 'vendor/autoload.php')) {
    require_once PLGT_PATH . 'vendor/autoload.php';
}

require_once PLGT_PATH . 'includes/class-loader.php';

// Cross-Site Sync Server (Web B)
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-sync-settings.php';
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-rsa-key-manager.php';
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-sync-rest-api.php';
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-data-importer.php';
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-translation-service.php';
require_once PLGT_PATH . 'includes/cross-site-sync/server/class-sync-server-init.php';

register_activation_hook(__FILE__, ['PLGT_Loader', 'activate']);
register_deactivation_hook(__FILE__, ['PLGT_Loader', 'deactivate']);

add_action('plugins_loaded', function () {
    $plugin = new PLGT_Loader();
    $plugin->run();
});
