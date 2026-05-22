<?php

/**
 * ACF Post Handler (Facade)
 * Mirrors term handler structure: thin facade delegating to a translation service.
 */

// Classes are autoloaded via Composer

    class PLGT_ACF_Post_Handler
    {
    /** @var PLGT_ACF_Post_Translation_Service|null */
    private static $translation_service = null;

    private static function get_translation_service()
    {
        if (self::$translation_service === null) {
            self::$translation_service = new PLGT_ACF_Post_Translation_Service();
        }
        return self::$translation_service;
    }

    /**
     * Translate ACF fields for post (full mode).
     */
    public static function translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
    {
        return self::get_translation_service()->translate_full($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Translate ACF fields for post - only update empty fields (kept for backward compatibility).
     */
    public static function translate_acf_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang)
    {
        return self::get_translation_service()->translate_only_empty($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Log all ACF fields for all post translations.
         */
        public static function log_all_acf_fields_for_all_languages($post_id)
        {
        return PLGT_ACF_Post_Logger::log_all_acf_fields_for_all_languages($post_id);
    }
}

