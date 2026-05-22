<?php

/**
 * Uninstall script for Polylang GPT Translate
 * 
 * This file is executed when the plugin is deleted from WordPress admin
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('plgt_settings');
delete_option('plgt_api_key');
delete_option('plgt_model');
delete_option('plgt_post_types');
delete_option('plgt_taxonomies');
delete_option('plgt_rankmath_fields');
delete_option('plgt_acf_fields');

// Delete transients
delete_transient('plgt_activated');
delete_transient('plgt_api_status');

// Clear any cached data
if (function_exists('wp_cache_flush')) {
    wp_cache_flush();
}

// Log uninstall for debugging (optional)
if (defined('WP_DEBUG') && WP_DEBUG) {
    error_log('Polylang GPT Translate plugin uninstalled');
}
