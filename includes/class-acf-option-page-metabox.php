<?php

/**
 * ACF Option Page Metabox Handler
 * Facade class that delegates to specialized handlers
 * 
 * This class acts as a facade, delegating to:
 * - PLGT_Metabox_Base - Base functionality
 * - PLGT_ACF_Option_Page_Metabox - Main metabox class
 */

if (!defined('ABSPATH')) {
    exit;
}

// Classes are autoloaded via Composer

// Keep old class name for backward compatibility
if (!class_exists('PLGT_ACF_Option_Page_Metabox')) {
    // The actual class is already defined in admin/metaboxes/class-option-page-metabox.php
    // This file just ensures backward compatibility
}
