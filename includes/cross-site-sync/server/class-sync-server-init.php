<?php
/**
 * Sync Server Init
 * Initialize cross-site sync server functionality
 */

namespace PLGT\CrossSiteSync\Server;

if (!defined('ABSPATH')) {
    exit;
}

class Sync_Server_Init {
    /**
     * Constructor
     */
    public function __construct() {
        $this->init();
    }
    
    /**
     * Initialize
     */
    private function init() {
        // Register REST API routes
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
        
        // Register settings (file already required in main plugin file)
        if (is_admin()) {
            add_action('admin_init', [Sync_Settings::class, 'register_settings']);
        }
    }
    
    /**
     * Register REST API routes
     */
    public static function register_rest_routes() {
        Sync_REST_API::register_routes();
    }
}

// Initialize
new Sync_Server_Init();
