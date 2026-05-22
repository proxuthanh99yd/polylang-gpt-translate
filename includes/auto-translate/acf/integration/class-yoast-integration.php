<?php

/**
 * Yoast SEO Integration for Polylang GPT Translate
 * Facade class that delegates to specialized handlers
 * 
 * This class acts as a facade, delegating to:
 * - PLGT_Yoast_Integration_Base - Base functionality
 * - PLGT_Yoast_Post_Handler - Post SEO translation
 * - PLGT_Yoast_Term_Handler - Term SEO translation
 */

class PLGT_Yoast_Integration extends PLGT_Yoast_Integration_Base
{
    /**
     * Check if Yoast SEO plugin is active
     * Delegates to base class
     */
    public static function is_yoast_active()
    {
        return parent::is_yoast_active();
    }

    /**
     * Check if Yoast auto-translate is enabled in settings
     * Delegates to base class
     */
    public static function is_yoast_auto_translate_enabled()
    {
        return parent::is_yoast_auto_translate_enabled();
    }

    /**
     * Get Yoast translation settings
     * Delegates to base class
     */
    public static function get_yoast_translation_settings()
    {
        return parent::get_yoast_translation_settings();
    }

    /**
     * Get Yoast SEO fields for a term
     * Delegates to Term Handler
     */
    public static function get_yoast_term_fields($term_id, $skip_log = false)
    {
        return PLGT_Yoast_Term_Handler::get_yoast_term_fields($term_id, $skip_log);
    }

    /**
     * Translate Yoast SEO fields for a term
     * Delegates to Term Handler
     */
    public static function translate_yoast_fields_for_term($term_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_Yoast_Term_Handler::translate_yoast_fields_for_term($term_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Translate Yoast SEO fields for a term - only update empty fields
     * Delegates to Term Handler
     */
    public static function translate_yoast_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_Yoast_Term_Handler::translate_yoast_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Get Yoast SEO fields for a post
     * Delegates to Post Handler
     */
    public static function get_yoast_post_fields($post_id, $skip_log = false)
    {
        return PLGT_Yoast_Post_Handler::get_yoast_post_fields($post_id, $skip_log);
    }

    /**
     * Translate Yoast SEO fields for a post
     * Delegates to Post Handler
     */
    public static function translate_yoast_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_Yoast_Post_Handler::translate_yoast_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Translate Yoast SEO fields for a post - only update empty fields
     * Delegates to Post Handler
     */
    public static function translate_yoast_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_Yoast_Post_Handler::translate_yoast_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang);
    }
}
