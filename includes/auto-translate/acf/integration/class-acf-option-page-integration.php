<?php

/**
 * ACF Option Page Integration for Polylang GPT Translate
 * Facade class that delegates to specialized handlers
 * 
 * This class acts as a facade, delegating to:
 * - PLGT_ACF_Option_Page_Handler - Main handler
 * - PLGT_ACF_Option_Page_Field_Processor - Field processing
 * - PLGT_ACF_Option_Page_Group_Handler - Group field handling
 */

if (!defined('ABSPATH')) {
    exit;
}

class PLGT_ACF_Option_Page_Integration
{
    private static $handler = null;

    /**
     * Get handler instance
     */
    private static function get_handler()
    {
        if (self::$handler === null) {
            self::$handler = new PLGT_ACF_Option_Page_Handler();
        }
        return self::$handler;
    }

    /**
     * Get option page translation mappings from wp_options
     */
    public static function get_option_translates()
    {
        return PLGT_ACF_Option_Page_Handler::get_option_translates();
    }

    /**
     * Save option page translation mappings to wp_options
     */
    public static function save_option_translates($mappings)
    {
        return PLGT_ACF_Option_Page_Handler::save_option_translates($mappings);
    }

    /**
     * Get ACF fields for an option page
     */
    public static function get_acf_option_fields($option_slug, $skip_log = false)
    {
        return PLGT_ACF_Option_Page_Handler::get_acf_option_fields($option_slug, $skip_log);
    }

    /**
     * Translate ACF fields for an option page
     */
    public static function translate_acf_fields_for_option_page($target_option_slug, $source_option_slug, $source_lang, $target_lang)
    {
        $handler = self::get_handler();
        return $handler->translate_acf_fields_for_option_page($target_option_slug, $source_option_slug, $source_lang, $target_lang);
    }

    /**
     * Translate all option pages based on configured mappings
     */
    public static function translate_all_option_pages()
    {
        return PLGT_ACF_Option_Page_Handler::translate_all_option_pages();
    }
}
