<?php

/**
 * Yoast SEO Integration Base
 * Base class with common functionality for Yoast SEO integration
 */

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_Yoast_Integration_Base')) {
    class PLGT_Yoast_Integration_Base
    {
        /**
         * Check if Yoast SEO plugin is active
         */
        public static function is_yoast_active()
        {
            $is_active = defined('WPSEO_VERSION') || class_exists('WPSEO_Options') || function_exists('yoast_seo_auto_load');
            PLGT_Logger::general('is_yoast_active check', [
                'wpseo_version' => defined('WPSEO_VERSION') ? WPSEO_VERSION : 'not defined',
                'class_exists' => class_exists('WPSEO_Options') ? 'yes' : 'no',
                'result' => $is_active ? 'true' : 'false',
                'context' => 'yoast_integration'
            ], 'debug');
            return $is_active;
        }

        /**
         * Check if Yoast auto-translate is enabled in settings
         * Defaults to enabled if Yoast is active (can be disabled via settings)
         */
        public static function is_yoast_auto_translate_enabled()
        {
            // Check if explicitly disabled
            $explicitly_disabled = get_option('plgt_enable_yoast_translation', null);
            if ($explicitly_disabled === '0' || $explicitly_disabled === 0) {
                PLGT_Logger::general('Auto-translate explicitly disabled in settings', [
                    'context' => 'yoast_integration'
                ], 'debug');
                return false;
            }
            
            // Default to enabled if Yoast is active (unless explicitly disabled)
            $enabled = self::is_yoast_active();
            PLGT_Logger::general('is_yoast_auto_translate_enabled check', [
                'yoast_active' => $enabled ? 'yes' : 'no',
                'result' => $enabled ? 'true' : 'false',
                'context' => 'yoast_integration'
            ], 'debug');
            return $enabled;
        }

        /**
         * Get Yoast translation settings
         */
        public static function get_yoast_translation_settings()
        {
            return [
                'enable_yoast_translation' => get_option('plgt_enable_yoast_translation', 0),
                'translate_title' => get_option('plgt_yoast_translate_title', 1),
                'translate_description' => get_option('plgt_yoast_translate_description', 1),
                'translate_focus_keyword' => get_option('plgt_yoast_translate_focus_keyword', 1),
                'translate_social_media' => get_option('plgt_yoast_translate_social_media', 1),
                'translate_breadcrumb' => get_option('plgt_yoast_translate_breadcrumb', 1)
            ];
        }

        /**
         * Get taxonomy name for a term
         */
        protected static function get_term_taxonomy($term_id)
        {
            $term = get_term($term_id);
            if (!$term || is_wp_error($term)) {
                return null;
            }
            return $term->taxonomy;
        }

        /**
         * Map internal field keys to Yoast field keys
         * Internal keys use _yoast_wpseo_ prefix, Yoast uses wpseo_ prefix
         */
        protected static function map_to_yoast_field_key($internal_key)
        {
            // If already using Yoast format (wpseo_*), return as-is
            if (strpos($internal_key, 'wpseo_') === 0) {
                return $internal_key;
            }
            
            // Map from internal format to Yoast format
            $key_map = [
                '_yoast_wpseo_title' => 'wpseo_title',
                '_yoast_wpseo_metadesc' => 'wpseo_desc',
                '_yoast_wpseo_bctitle' => 'wpseo_bctitle',
                '_yoast_wpseo_focuskw' => 'wpseo_focuskw',
                '_yoast_wpseo_opengraph-title' => 'wpseo_opengraph-title',
                '_yoast_wpseo_opengraph-description' => 'wpseo_opengraph-description',
                '_yoast_wpseo_opengraph-image' => 'wpseo_opengraph-image',
                '_yoast_wpseo_opengraph-image-id' => 'wpseo_opengraph-image-id',
                '_yoast_wpseo_twitter-title' => 'wpseo_twitter-title',
                '_yoast_wpseo_twitter-description' => 'wpseo_twitter-description',
                '_yoast_wpseo_twitter-image' => 'wpseo_twitter-image',
                '_yoast_wpseo_twitter-image-id' => 'wpseo_twitter-image-id',
                '_yoast_wpseo_canonical' => 'wpseo_canonical',
                '_yoast_wpseo_meta-robots-noindex' => 'wpseo_noindex',
                '_yoast_wpseo_meta-robots-nofollow' => 'wpseo_nofollow',
                '_yoast_wpseo_meta-robots-adv' => 'wpseo_meta-robots-adv'
            ];

            return $key_map[$internal_key] ?? $internal_key;
        }
    }
}
