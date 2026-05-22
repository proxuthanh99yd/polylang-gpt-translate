<?php

/**
 * ACF Term Field Processor
 * Processes individual ACF fields for translation
 * 
 * Single Responsibility: Process a single field
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Field_Processor')) {
    class PLGT_ACF_Term_Field_Processor
    {
        private $field_updater_factory;
        private $media_copier;
        private $original_id;
        private $group_handler;
        private $repeater_handler;
        private $simple_handler;

        /**
         * Constructor with Dependency Injection
         * 
         * @param callable $field_updater_factory Factory function to create Field Updater
         * @param PLGT_ACF_Term_Media_Copier $media_copier Media copier instance
         * @param int $original_id Original term ID
         */
        public function __construct(
            callable $field_updater_factory,
            PLGT_ACF_Term_Media_Copier $media_copier,
            int $original_id
        ) {
            $this->field_updater_factory = $field_updater_factory;
            $this->media_copier = $media_copier;
            $this->original_id = $original_id;
            
            // Initialize handlers
            $this->group_handler = new PLGT_ACF_Term_Group_Handler($media_copier, $original_id);
            $this->repeater_handler = new PLGT_ACF_Term_Repeater_Handler($media_copier, $original_id);
            $this->simple_handler = new PLGT_ACF_Term_Simple_Handler($media_copier, $original_id);
        }

        /**
         * Set original ID for this processor instance
         * 
         * @param int $original_id Original term ID
         * @return void
         */
        public function set_original_id(int $original_id): void
        {
            $this->original_id = $original_id;
            $this->group_handler->set_original_id($original_id);
            $this->repeater_handler->set_original_id($original_id);
            $this->simple_handler->set_original_id($original_id);
        }

        /**
         * Process a single field
         * 
         * @param int $term_id Target term ID
         * @param int $original_id Original term ID (for this translation)
         * @param string $field_key Field key
         * @param array $field Field object from ACF
         * @param mixed $original_value Original field value
         * @param mixed $current_value Current field value
         * @param string $pll_state Polylang translation state
         * @param string $original_lang Original language code
         * @param string $new_lang New language code
         * @param string $mode Translation mode ('full' or 'only_empty')
         * @return bool Success status
         */
        public function process_field(
            int $term_id,
            int $original_id,
            string $field_key,
            array $field,
            $original_value,
            $current_value,
            string $pll_state,
            string $original_lang,
            string $new_lang,
            string $mode
        ): bool {
            // Update original_id for this translation
            $this->original_id = $original_id;
            try {
                // Ignore certain field types
                if (in_array($field['type'], ['oembed', 'icon_picker'])) {
                    return true;
                }
                
                // Skip fields marked as ignore
                if ($pll_state === 'ignore') {
                    PLGT_Logger::acf_term('Skipping field - pll_state=ignore', [
                        'field_label' => $field['label'],
                        'field_type' => $field['type'],
                        'field_key' => $field_key
                    ], 'debug');
                    return true;
                }

                $field_name = $field['name'] ?? $field_key;

                // Handle media fields with copy_once/sync/empty pll_state - use Media Copier to preserve ID format
                $is_media_field = in_array($field['type'], ['image', 'link', 'file', 'gallery']);
                if ($is_media_field && in_array($pll_state, ['copy_once', 'sync', 'copy', ''])) {
                    return $this->media_copier->copy_media_field(
                        $term_id,
                        $this->original_id,
                        $field_name,
                        $field_key,
                        $field['type'],
                        $field
                    );
                }

                // Translate field value
                $translated_value = PLGT_ACF_Term_Translator::translate_field(
                    $field,
                    $original_value,
                    $current_value,
                    $pll_state,
                    $original_lang,
                    $new_lang,
                    $mode
                );

                if ($translated_value === null) {
                    return true; // No translation needed
                }

                // Delegate to specialized handlers based on field type
                if ($field['type'] === 'group' && is_array($translated_value)) {
                    return $this->group_handler->process_group_field($term_id, $field_key, $field, $translated_value, $original_lang, $new_lang);
                }

                if ($field['type'] === 'repeater' && is_array($translated_value)) {
                    return $this->repeater_handler->process_repeater_field($term_id, $field_key, $field, $translated_value, $original_lang, $new_lang);
                }

                // Use simple handler or Field Updater for other field types
                return $this->simple_handler->process_simple_field($term_id, $field_key, $field, $translated_value, $pll_state, $this->field_updater_factory);

            } catch (Exception $e) {
                PLGT_Logger::acf_term('Error processing field', [
                    'field_key' => $field_key,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ], 'error');
                return false;
            }
        }




    }
}

