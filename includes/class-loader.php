<?php
if (!defined('ABSPATH')) exit;

class PLGT_Loader
{
    public function __construct()
    {
        // All classes are now autoloaded via Composer (PSR-4 + classmap)
        // No need for require_once statements
    }

    public function run()
    {
        add_action('init', [$this, 'load_textdomain']);
        if (is_admin()) {
            $admin = new PLGT_Admin();
            $admin->init_hooks();
            
            // Initialize ACF Option Page Metabox
            new PLGT_ACF_Option_Page_Metabox();
        } else {
            $public = new PLGT_Public();
            $public->init_hooks();
        }
        // AJAX
        if (defined('DOING_AJAX') && DOING_AJAX) {
            $ajax = new PLGT_Ajax();
        }

        // Initialize auto translate modules
        PLGT_Auto_Translate_Loader::init();

        // Initialize taxonomy columns
        $taxonomy_columns = new PLGT_Taxonomy_Columns();
        $taxonomy_columns->init_hooks();
    }

    public function load_textdomain()
    {
        load_plugin_textdomain('polylang-gpt-translate', false, dirname(plugin_basename(__FILE__), 2) . '/languages');
    }

    public static function activate()
    {
        // Set transient to show activation notice
        set_transient('plgt_activated', true, 60);

        // Optionally: flush_rewrite_rules();
    }
    public static function deactivate()
    {
        // Optionally: flush_rewrite_rules();
    }
}
