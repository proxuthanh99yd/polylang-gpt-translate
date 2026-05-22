<?php

/**
 * Yoast SEO Term Handler
 * Handles Yoast SEO translation for terms
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT_Yoast_Term_Handler')) {
    class PLGT_Yoast_Term_Handler extends PLGT_Yoast_Integration_Base
    {
        /**
         * Get Yoast SEO fields for a term from wpseo_taxonomy_meta option
         * Structure: [taxonomy => [term_id => [wpseo_title => value, ...]]]
         */
        public static function get_yoast_term_fields($term_id, $skip_log = false)
        {
            if (!self::is_yoast_active()) {
                return [];
            }

            $taxonomy = self::get_term_taxonomy($term_id);
            if (!$taxonomy) {
                return [];
            }

            // Get wpseo_taxonomy_meta option
            $taxonomy_meta = get_option('wpseo_taxonomy_meta', []);
            
            if (empty($taxonomy_meta) || !is_array($taxonomy_meta)) {
                if (!$skip_log) {
                    PLGT_Logger::general('wpseo_taxonomy_meta option is empty or not an array', [], 'info');
                }
                return [];
            }

            // Check if taxonomy exists in option
            if (!isset($taxonomy_meta[$taxonomy]) || !is_array($taxonomy_meta[$taxonomy])) {
                return [];
            }

            // Check if term_id exists in taxonomy
            if (!isset($taxonomy_meta[$taxonomy][$term_id]) || !is_array($taxonomy_meta[$taxonomy][$term_id])) {
                return [];
            }

            // Return fields directly (keys are wpseo_title, wpseo_desc, etc. - no prefix)
            $fields = $taxonomy_meta[$taxonomy][$term_id];
            
            if (!$skip_log) {
                PLGT_Logger::general('Found Yoast fields for term', [
                    'term_id' => $term_id,
                    'taxonomy' => $taxonomy,
                    'fields_count' => count($fields),
                    'field_keys' => array_keys($fields)
                ], 'debug');
            }
            
            return $fields;
        }

        /**
         * Translate Yoast SEO fields for a term
         */
        public static function translate_yoast_fields_for_term($term_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::general('translate_yoast_fields_for_term called', [
                'term_id' => $term_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'info');
            
            if (!self::is_yoast_active()) {
                PLGT_Logger::general('Yoast plugin not active', [], 'warning');
                return;
            }

            $original_fields = self::get_yoast_term_fields($original_id);
            PLGT_Logger::general('Found fields from original term', [
                'original_id' => $original_id,
                'fields_count' => count($original_fields)
            ], 'debug');
            
            if (empty($original_fields)) {
                PLGT_Logger::general('No Yoast fields found for original term', [
                    'original_id' => $original_id
                ], 'info');
                return;
            }

            // Get translation settings
            $settings = self::get_yoast_translation_settings();
            $translatable_fields = self::get_translatable_fields($settings);
            $copy_fields = self::get_copy_fields();

            // Use Collection to process fields
            $translated_count = Collection::collect($original_fields)
                ->filter(function ($value, $field_key) use ($translatable_fields) {
                    return in_array($field_key, $translatable_fields) && !empty($value);
                })
                ->each(function ($value, $field_key) use ($term_id, $original_lang, $new_lang) {
                    $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                    self::update_yoast_taxonomy_meta($term_id, $field_key, $translated_value);
                    self::log_translation($field_key, $term_id, $value, $translated_value);
                })
                ->count();

            // Process copy fields
            $copied_count = Collection::collect($original_fields)
                ->filter(function ($value, $field_key) use ($copy_fields) {
                    return in_array($field_key, $copy_fields) && !empty($value);
                })
                ->each(function ($value, $field_key) use ($term_id) {
                    self::update_yoast_taxonomy_meta($term_id, $field_key, $value);
                    self::log_copy($field_key, $term_id, $value);
                })
                ->count();

            // Count skipped fields
            $skipped_count = Collection::collect($original_fields)
                ->filter(function ($value, $field_key) use ($translatable_fields, $copy_fields) {
                    return !in_array($field_key, $translatable_fields) && !in_array($field_key, $copy_fields);
                })
                ->count();

            // Log summary
            PLGT_Logger::general('Translation summary', [
                'term_id' => $term_id,
                'translated_count' => $translated_count,
                'copied_count' => $copied_count,
                'skipped_count' => $skipped_count
            ], 'info');

            // Verify final state
            self::log_final_state($term_id);
        }

        /**
         * Translate Yoast SEO fields for a term - only update empty fields
         * Used for sync functionality
         */
        public static function translate_yoast_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::general('translate_yoast_fields_for_term_only_empty called', [
                'term_id' => $term_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'info');
            
            if (!self::is_yoast_active()) {
                PLGT_Logger::general('Yoast plugin not active', [], 'warning');
                return;
            }

            $original_fields = self::get_yoast_term_fields($original_id);
            PLGT_Logger::general('Found fields from original term', [
                'original_id' => $original_id,
                'fields_count' => count($original_fields)
            ], 'debug');
            
            if (empty($original_fields)) {
                PLGT_Logger::general('No Yoast fields found for original term', [
                    'original_id' => $original_id
                ], 'info');
                return;
            }

            // Get translation settings
            $settings = self::get_yoast_translation_settings();
            $translatable_fields = self::get_translatable_fields($settings);
            $copy_fields = self::get_copy_fields();

            // Cache current fields once before loop to avoid multiple calls
            $current_fields = self::get_yoast_term_fields($term_id, true);
            
            // Use Collection to process fields - only update empty fields
            Collection::collect($original_fields)
                ->filter(function ($value, $field_key) use ($current_fields, $translatable_fields) {
                    $current_value = isset($current_fields[$field_key]) ? $current_fields[$field_key] : null;
                    if ($current_value !== '' && $current_value !== null && $current_value !== false) {
                        return false; // Skip if field already has value
                    }
                    return in_array($field_key, $translatable_fields) && !empty($value);
                })
                ->each(function ($value, $field_key) use ($term_id, $original_lang, $new_lang) {
                    $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                    self::update_yoast_taxonomy_meta($term_id, $field_key, $translated_value);
                    self::log_translation($field_key, $term_id, $value, $translated_value);
                });
            
            // Process copy fields - only update empty fields
            $copied_count = Collection::collect($original_fields)
                ->filter(function ($value, $field_key) use ($current_fields, $copy_fields) {
                    $current_value = isset($current_fields[$field_key]) ? $current_fields[$field_key] : null;
                    return ($current_value === '' || $current_value === null || $current_value === false) &&
                           in_array($field_key, $copy_fields) && !empty($value);
                })
                ->each(function ($value, $field_key) use ($term_id) {
                    self::update_yoast_taxonomy_meta($term_id, $field_key, $value);
                    self::log_copy($field_key, $term_id, $value);
                })
                ->count();

            // Verify final state
            self::log_final_state($term_id);
        }

        /**
         * Update field in wpseo_taxonomy_meta option
         * Structure: [taxonomy => [term_id => [wpseo_title => value, ...]]]
         * Automatically creates entry if term doesn't exist
         */
        private static function update_yoast_taxonomy_meta($term_id, $field_key, $value)
        {
            $taxonomy = self::get_term_taxonomy($term_id);
            if (!$taxonomy) {
                PLGT_Logger::general('Cannot get taxonomy for term', [
                    'term_id' => $term_id
                ], 'error');
                return;
            }

            // Get current wpseo_taxonomy_meta option
            $taxonomy_meta = get_option('wpseo_taxonomy_meta', []);
            
            // Ensure structure exists - CREATE IF NOT EXISTS
            if (!is_array($taxonomy_meta)) {
                $taxonomy_meta = [];
                PLGT_Logger::general('Created new wpseo_taxonomy_meta array', [], 'debug');
            }
            if (!isset($taxonomy_meta[$taxonomy]) || !is_array($taxonomy_meta[$taxonomy])) {
                $taxonomy_meta[$taxonomy] = [];
                PLGT_Logger::general('Created new entry for taxonomy in wpseo_taxonomy_meta', [
                    'taxonomy' => $taxonomy
                ], 'debug');
            }
            $term_existed = isset($taxonomy_meta[$taxonomy][$term_id]) && is_array($taxonomy_meta[$taxonomy][$term_id]);
            if (!isset($taxonomy_meta[$taxonomy][$term_id]) || !is_array($taxonomy_meta[$taxonomy][$term_id])) {
                $taxonomy_meta[$taxonomy][$term_id] = [];
                if (!$term_existed) {
                    PLGT_Logger::general('Created new entry for term in taxonomy', [
                        'term_id' => $term_id,
                        'taxonomy' => $taxonomy
                    ], 'debug');
                }
            }

            // Update the field value
            $old_value = isset($taxonomy_meta[$taxonomy][$term_id][$field_key]) ? $taxonomy_meta[$taxonomy][$term_id][$field_key] : null;
            $taxonomy_meta[$taxonomy][$term_id][$field_key] = $value;

            // Save back to option
            $result = update_option('wpseo_taxonomy_meta', $taxonomy_meta);
            
            $value_preview = is_string($value) ? (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) : $value;
            $action = ($old_value === null) ? 'Created' : 'Updated';
            PLGT_Logger::general("{$action} wpseo_taxonomy_meta field", [
                'taxonomy' => $taxonomy,
                'term_id' => $term_id,
                'field_key' => $field_key,
                'value_preview' => $value_preview,
                'update_result' => $result ? 'success' : 'no change'
            ], 'debug');
        }

        /**
         * Get translatable fields based on settings (for terms - uses wpseo_* keys)
         */
        private static function get_translatable_fields($settings)
        {
            $translatable_fields = [];

            if ($settings['translate_title']) {
                $translatable_fields[] = 'wpseo_title';
            }
            if ($settings['translate_description']) {
                $translatable_fields[] = 'wpseo_desc';
            }
            if ($settings['translate_focus_keyword']) {
                $translatable_fields[] = 'wpseo_focuskw';
            }
            if ($settings['translate_social_media']) {
                $translatable_fields[] = 'wpseo_opengraph-title';
                $translatable_fields[] = 'wpseo_opengraph-description';
                $translatable_fields[] = 'wpseo_twitter-title';
                $translatable_fields[] = 'wpseo_twitter-description';
            }
            if ($settings['translate_breadcrumb']) {
                $translatable_fields[] = 'wpseo_bctitle';
            }

            return $translatable_fields;
        }

        /**
         * Get copy fields (not translated) - for terms (uses wpseo_* keys)
         */
        private static function get_copy_fields()
        {
            return [
                'wpseo_canonical',
                'wpseo_noindex',
                'wpseo_nofollow',
                'wpseo_opengraph-image',
                'wpseo_opengraph-image-id',
                'wpseo_twitter-image',
                'wpseo_twitter-image-id'
            ];
        }

        /**
         * Log translation action
         */
        private static function log_translation($field_key, $term_id, $value, $translated_value)
        {
            $value_preview = is_string($value) ? (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) : $value;
            $translated_preview = is_string($translated_value) ? (strlen($translated_value) > 50 ? substr($translated_value, 0, 50) . '...' : $translated_value) : $translated_value;
            PLGT_Logger::general('Translated Yoast field', [
                'field_key' => $field_key,
                'term_id' => $term_id,
                'original_preview' => $value_preview,
                'translated_preview' => $translated_preview
            ], 'info');
        }

        /**
         * Log copy action
         */
        private static function log_copy($field_key, $term_id, $value)
        {
            $value_preview = is_string($value) ? (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) : $value;
            PLGT_Logger::general('Copied Yoast field', [
                'field_key' => $field_key,
                'term_id' => $term_id,
                'value_preview' => $value_preview
            ], 'info');
        }

        /**
         * Log final state
         */
        private static function log_final_state($term_id)
        {
            $final_fields = self::get_yoast_term_fields($term_id, true);
            PLGT_Logger::general('Final state', [
                'term_id' => $term_id,
                'fields_count' => count($final_fields),
                'fields' => array_map(function ($field_value) {
                    return is_string($field_value) ? (strlen($field_value) > 100 ? substr($field_value, 0, 100) . '...' : $field_value) : $field_value;
                }, $final_fields)
            ], 'debug');
        }
    }
}
