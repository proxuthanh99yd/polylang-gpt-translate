<?php

/**
 * Auto Translate Loader for Polylang GPT Translate
 * Loads all auto-translate modules and initializes the system
 */

use PLGT\PLGT_Collection_Helper as Collection;

class PLGT_Auto_Translate_Loader
{
    /**
     * Initialize the auto-translate system
     */
    public static function init()
    {
        // Load all required files
        self::load_dependencies();

        // Initialize the core auto-translate functionality
        $core_auto_translate = new PLGT_Core_Auto_Translate();
        $core_auto_translate->init_hooks();

        // Add ACF term translation callback
        add_action('created_term', [PLGT_ACF_Integration::class, 'acf_term_translate_on_save_callback'], 20, 3);
    }

    /**
     * Load all required dependencies
     * Note: All classes are now autoloaded via Composer (PSR-4 + classmap)
     * No need for manual require_once statements
     */
    private static function load_dependencies()
    {
        // All classes are autoloaded via Composer
        // This method is kept for backward compatibility but does nothing
    }
}
