<?php

/**
 * Yoast SEO Post Handler
 * Handles Yoast SEO translation for posts
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT_Yoast_Post_Handler')) {
    class PLGT_Yoast_Post_Handler extends PLGT_Yoast_Integration_Base
    {
        /**
         * Get Yoast SEO fields for a post from wp_postmeta
         * Post stores in wp_postmeta with meta_key like _yoast_wpseo_title, _yoast_wpseo_metadesc, etc.
         */
        public static function get_yoast_post_fields($post_id, $skip_log = false)
        {
            if (!self::is_yoast_active()) {
                return [];
            }

            $meta_keys = [
                '_yoast_wpseo_title',
                '_yoast_wpseo_metadesc',
                '_yoast_wpseo_focuskw',
                '_yoast_wpseo_bctitle',
                '_yoast_wpseo_canonical',
                '_yoast_wpseo_meta-robots-noindex',
                '_yoast_wpseo_meta-robots-nofollow',
                '_yoast_wpseo_opengraph-title',
                '_yoast_wpseo_opengraph-description',
                '_yoast_wpseo_opengraph-image',
                '_yoast_wpseo_opengraph-image-id',
                '_yoast_wpseo_twitter-title',
                '_yoast_wpseo_twitter-description',
                '_yoast_wpseo_twitter-image',
                '_yoast_wpseo_twitter-image-id'
            ];

            // Use Collection to collect fields
            $fields = Collection::collect($meta_keys)
                ->filter(function ($meta_key) use ($post_id) {
                    $value = get_post_meta($post_id, $meta_key, true);
                    return $value !== '' && $value !== false && $value !== null;
                })
                ->mapWithKeys(function ($meta_key) use ($post_id) {
                    $value = get_post_meta($post_id, $meta_key, true);
                    return [$meta_key => $value];
                })
                ->all();

            if (!$skip_log && !empty($fields)) {
                PLGT_Logger::general('Found Yoast fields for post', [
                    'post_id' => $post_id,
                    'fields_count' => count($fields),
                    'field_keys' => array_keys($fields)
                ], 'debug');
            }

            return $fields;
        }

        /**
         * Translate Yoast SEO fields for a post
         */
        public static function translate_yoast_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::general('translate_yoast_fields_for_post called', [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'info');
            
            if (!self::is_yoast_active()) {
                PLGT_Logger::general('Yoast plugin not active', [], 'warning');
                return;
            }

            $original_fields = self::get_yoast_post_fields($original_id);
            PLGT_Logger::general('Found fields from original post', [
                'original_id' => $original_id,
                'fields_count' => count($original_fields)
            ], 'debug');
            
            if (empty($original_fields)) {
                PLGT_Logger::general('No Yoast fields found for original post', [
                    'original_id' => $original_id
                ], 'info');
                return;
            }

            // Log all original SEO fields using Collection
            $fields_preview = Collection::collect($original_fields)
                ->map(function ($field_value, $field_key) {
                    return is_string($field_value) ? (strlen($field_value) > 100 ? substr($field_value, 0, 100) . '...' : $field_value) : $field_value;
                })
                ->all();
            PLGT_Logger::general('Original post SEO fields', [
                'original_id' => $original_id,
                'fields' => $fields_preview
            ], 'debug');

            // Get translation settings
            $settings = self::get_yoast_translation_settings();

            // Fields that should be translated based on settings
            $translatable_fields = self::get_translatable_fields($settings);
            $copy_fields = self::get_copy_fields();

            // Use Collection to process fields
            $translated_count = Collection::collect($original_fields)
                ->filter(function ($value, $meta_key) use ($translatable_fields) {
                    return in_array($meta_key, $translatable_fields) && !empty($value);
                })
                ->each(function ($value, $meta_key) use ($post_id, $original_lang, $new_lang) {
                    $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                    update_post_meta($post_id, $meta_key, $translated_value);
                    self::log_translation($meta_key, $post_id, $value, $translated_value);
                })
                ->count();

            // Process copy fields
            $copied_count = Collection::collect($original_fields)
                ->filter(function ($value, $meta_key) use ($copy_fields) {
                    return in_array($meta_key, $copy_fields) && !empty($value);
                })
                ->each(function ($value, $meta_key) use ($post_id) {
                    update_post_meta($post_id, $meta_key, $value);
                    self::log_copy($meta_key, $post_id, $value);
                })
                ->count();

            // Count skipped fields
            $skipped_count = Collection::collect($original_fields)
                ->filter(function ($value, $meta_key) use ($translatable_fields, $copy_fields) {
                    return !in_array($meta_key, $translatable_fields) && !in_array($meta_key, $copy_fields);
                })
                ->count();

            // Log summary
            PLGT_Logger::general('Translation summary', [
                'post_id' => $post_id,
                'translated_count' => $translated_count,
                'copied_count' => $copied_count,
                'skipped_count' => $skipped_count
            ], 'info');

            // Verify final state
            self::log_final_state($post_id);
        }

        /**
         * Translate Yoast SEO fields for a post - only update empty fields
         * Used for sync functionality
         */
        public static function translate_yoast_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::general('translate_yoast_fields_for_post_only_empty called', [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'info');
            
            if (!self::is_yoast_active()) {
                PLGT_Logger::general('Yoast plugin not active', [], 'warning');
                return;
            }

            $original_fields = self::get_yoast_post_fields($original_id);
            PLGT_Logger::general('Found fields from original post', [
                'original_id' => $original_id,
                'fields_count' => count($original_fields)
            ], 'debug');
            
            if (empty($original_fields)) {
                PLGT_Logger::general('No Yoast fields found for original post', [
                    'original_id' => $original_id
                ], 'info');
                return;
            }

            // Get translation settings
            $settings = self::get_yoast_translation_settings();
            $translatable_fields = self::get_translatable_fields($settings);
            $copy_fields = self::get_copy_fields();

            // Cache current fields once before loop to avoid multiple calls
            $current_fields = self::get_yoast_post_fields($post_id, true);
            
            // Use Collection to process fields - only update empty fields
            $translated_count = Collection::collect($original_fields)
                ->filter(function ($value, $meta_key) use ($current_fields, $translatable_fields) {
                    $current_value = isset($current_fields[$meta_key]) ? $current_fields[$meta_key] : null;
                    return ($current_value === '' || $current_value === null || $current_value === false) &&
                           in_array($meta_key, $translatable_fields) && !empty($value);
                })
                ->each(function ($value, $meta_key) use ($post_id, $original_lang, $new_lang) {
                    $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                    update_post_meta($post_id, $meta_key, $translated_value);
                    self::log_translation($meta_key, $post_id, $value, $translated_value);
                })
                ->count();

            // Process copy fields - only update empty fields
            $copied_count = Collection::collect($original_fields)
                ->filter(function ($value, $meta_key) use ($current_fields, $copy_fields) {
                    $current_value = isset($current_fields[$meta_key]) ? $current_fields[$meta_key] : null;
                    return ($current_value === '' || $current_value === null || $current_value === false) &&
                           in_array($meta_key, $copy_fields) && !empty($value);
                })
                ->each(function ($value, $meta_key) use ($post_id) {
                    update_post_meta($post_id, $meta_key, $value);
                    self::log_copy($meta_key, $post_id, $value);
                })
                ->count();

            // Log summary
            PLGT_Logger::general('Translation summary', [
                'post_id' => $post_id,
                'translated_count' => $translated_count,
                'copied_count' => $copied_count
            ], 'info');

            // Verify final state
            self::log_final_state($post_id);
        }

        /**
         * Get translatable fields based on settings
         */
        private static function get_translatable_fields($settings)
        {
            $translatable_fields = [];

            if ($settings['translate_title']) {
                $translatable_fields[] = '_yoast_wpseo_title';
            }
            if ($settings['translate_description']) {
                $translatable_fields[] = '_yoast_wpseo_metadesc';
            }
            if ($settings['translate_focus_keyword']) {
                $translatable_fields[] = '_yoast_wpseo_focuskw';
            }
            if ($settings['translate_social_media']) {
                $translatable_fields[] = '_yoast_wpseo_opengraph-title';
                $translatable_fields[] = '_yoast_wpseo_opengraph-description';
                $translatable_fields[] = '_yoast_wpseo_twitter-title';
                $translatable_fields[] = '_yoast_wpseo_twitter-description';
            }
            if ($settings['translate_breadcrumb']) {
                $translatable_fields[] = '_yoast_wpseo_bctitle';
            }

            return $translatable_fields;
        }

        /**
         * Get copy fields (not translated)
         */
        private static function get_copy_fields()
        {
            return [
                '_yoast_wpseo_canonical',
                '_yoast_wpseo_meta-robots-noindex',
                '_yoast_wpseo_meta-robots-nofollow',
                '_yoast_wpseo_opengraph-image',
                '_yoast_wpseo_opengraph-image-id',
                '_yoast_wpseo_twitter-image',
                '_yoast_wpseo_twitter-image-id'
            ];
        }

        /**
         * Log translation action
         */
        private static function log_translation($meta_key, $post_id, $value, $translated_value)
        {
            $value_preview = is_string($value) ? (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) : $value;
            $translated_preview = is_string($translated_value) ? (strlen($translated_value) > 50 ? substr($translated_value, 0, 50) . '...' : $translated_value) : $translated_value;
            PLGT_Logger::general('Translated Yoast field', [
                'meta_key' => $meta_key,
                'post_id' => $post_id,
                'original_preview' => $value_preview,
                'translated_preview' => $translated_preview
            ], 'info');
        }

        /**
         * Log copy action
         */
        private static function log_copy($meta_key, $post_id, $value)
        {
            $value_preview = is_string($value) ? (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) : $value;
            PLGT_Logger::general('Copied Yoast field', [
                'meta_key' => $meta_key,
                'post_id' => $post_id,
                'value_preview' => $value_preview
            ], 'info');
        }

        /**
         * Log final state
         */
        private static function log_final_state($post_id)
        {
            $final_fields = self::get_yoast_post_fields($post_id, true);
            $fields_preview = !empty($final_fields) ? Collection::collect($final_fields)
                ->map(function ($field_value) {
                    return is_string($field_value) ? (strlen($field_value) > 100 ? substr($field_value, 0, 100) . '...' : $field_value) : $field_value;
                })
                ->all() : [];
            PLGT_Logger::general('Final state', [
                'post_id' => $post_id,
                'fields_count' => count($final_fields),
                'fields' => $fields_preview
            ], 'debug');
        }
    }
}
