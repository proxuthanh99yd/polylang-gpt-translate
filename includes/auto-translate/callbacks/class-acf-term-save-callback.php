<?php

/**
 * ACF Term Save Callback
 * Handles ACF field translation when creating a Polylang translation via term save
 * 
 * Single Responsibility: Handle term save callback
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Save_Callback')) {
    class PLGT_ACF_Term_Save_Callback
    {
        private $translation_service;

        /**
         * Constructor with Dependency Injection
         * 
         * @param PLGT_ACF_Term_Translation_Service $translation_service Translation service instance
         */
        public function __construct(PLGT_ACF_Term_Translation_Service $translation_service)
        {
            $this->translation_service = $translation_service;
        }

        /**
         * Callback for term save to auto-translate ACF fields when creating a Polylang translation
         * 
         * @param int $term_id Term ID
         * @param int $tt_id Term taxonomy ID
         * @param string $taxonomy Taxonomy name
         * @return void
         */
        public function handle_term_save(int $term_id, int $tt_id, string $taxonomy): void
        {
            // Only run when creating a Polylang translation (check GET param)
            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }
            if (!isset($_GET['from_term']) || !isset($_GET['new_lang'])) {
                return;
            }

            $from_term_id = intval($_GET['from_term']);
            $from_lang = pll_get_term_language($from_term_id);
            $to_lang = pll_get_term_language($term_id);

            // Validate languages
            if (!$from_lang || !$to_lang || $from_lang === $to_lang) {
                PLGT_Logger::acf_term('Invalid languages for ACF term translation', [
                    'from_lang' => $from_lang,
                    'to_lang' => $to_lang,
                    'term_id' => $term_id,
                    'from_term_id' => $from_term_id
                ], 'warning');
                return;
            }

            // Check if ACF is active
            if (!function_exists('get_field_objects')) {
                PLGT_Logger::acf_term('ACF plugin not active', [
                    'term_id' => $term_id
                ], 'warning');
                return;
            }

            // Check if taxonomy should be auto-translated
            if (!PLGT_Auto_Translate_Helper::should_auto_translate_taxonomy($taxonomy)) {
                return;
            }

            // Get ACF fields
            $fields = get_field_objects('term_' . $from_term_id);
            if (!$fields) {
                return;
            }

            // Process each field using Collection (for backward compatibility)
            Collection::collect($fields)
                ->each(function ($field, $field_key) use ($term_id, $from_term_id, $from_lang, $to_lang) {
                    try {
                        $this->process_field_for_save($term_id, $from_term_id, $field_key, $field, $from_lang, $to_lang);
                    } catch (Exception $e) {
                        PLGT_Logger::acf_term('Error processing field', [
                            'field_key' => $field_key,
                            'term_id' => $term_id,
                            'from_term_id' => $from_term_id,
                            'error' => $e->getMessage(),
                            'file' => $e->getFile(),
                            'line' => $e->getLine()
                        ], 'error');
                    }
                });
        }

        /**
         * Process a single field for term save callback
         * 
         * @param int $term_id Target term ID
         * @param int $from_term_id Source term ID
         * @param string $field_key Field key
         * @param array $field Field object
         * @param string $from_lang Source language
         * @param string $to_lang Target language
         * @return void
         */
        private function process_field_for_save(
            int $term_id,
            int $from_term_id,
            string $field_key,
            array $field,
            string $from_lang,
            string $to_lang
        ): void {
            // Ignore certain field types
            if (in_array($field['type'], ['oembed', 'icon_picker'])) {
                return;
            }

            $pll_state = isset($field['translations']) ? $field['translations'] : '';
            $original_value = get_field($field_key, 'term_' . $from_term_id);
            $current_value = get_field($field_key, 'term_' . $term_id);
            $field_type = $field['type'] ?? '';
            $is_current_empty = PLGT_ACF_Field_Helpers::is_empty_value($current_value, $field_type);

            // RULE 2: Use unified handler for pll_state logic instead of switch statement
            $result = PLGT_ACF_Field_Helpers::handle_pll_state(
                $field,
                $original_value,
                $current_value,
                $pll_state,
                $from_lang,
                $to_lang,
                'full',
                $is_current_empty
            );

            if (!$result['should_update'] || $result['value'] === null) {
                return;
            }

            $translated_value = $result['value'];

            // Handle media fields specially (they need Media Copier for copy operations)
            if ($result['action'] === 'copy' && in_array($field_type, ['image', 'link', 'file', 'gallery'])) {
                $this->handle_media_field_copy($term_id, $from_term_id, $field_key, $field);
                return;
            }

            // Update field value
            update_field($field_key, $translated_value, 'term_' . $term_id);
            PLGT_Logger::acf_term('Updated field for term_id', [
                'field_key' => $field_key,
                'term_id' => $term_id,
                'action' => $result['action']
            ], 'info');
        }

        /**
         * Handle media field copy operation
         * 
         * @param int $term_id Target term ID
         * @param int $from_term_id Source term ID
         * @param string $field_key Field key
         * @param array $field Field object
         * @return void
         */
        private function handle_media_field_copy(int $term_id, int $from_term_id, string $field_key, array $field): void
        {
            $value_converter = new PLGT_ACF_Term_Value_Converter();
            $media_copier = new PLGT_ACF_Term_Media_Copier($value_converter);
            $field_name = $field['name'] ?? $field_key;
            $field_type = $field['type'] ?? '';
            
            $media_copier->copy_media_field(
                $term_id,
                $from_term_id,
                $field_name,
                $field_key,
                $field_type,
                $field
            );
            
            PLGT_Logger::acf_term('Copied media field via Media Copier', [
                'field_key' => $field_key,
                'field_type' => $field_type,
                'term_id' => $term_id
            ], 'debug');
        }
    }
}

