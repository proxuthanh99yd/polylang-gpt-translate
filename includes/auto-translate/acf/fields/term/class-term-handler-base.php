<?php

/**
 * ACF Term Handler Base
 * Base class for term field handlers with common functionality
 */

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_ACF_Term_Handler_Base')) {
    class PLGT_ACF_Term_Handler_Base
    {
        protected $media_copier;
        protected $original_id;

        /**
         * Constructor
         */
        public function __construct(PLGT_ACF_Term_Media_Copier $media_copier, int $original_id)
        {
            $this->media_copier = $media_copier;
            $this->original_id = $original_id;
        }

        /**
         * Set original ID
         */
        public function set_original_id(int $original_id): void
        {
            $this->original_id = $original_id;
        }

        /**
         * ACF field types that reference other entities and must not be
         * force-translated during cross-site sync.
         */
        protected const ENTITY_FIELD_TYPES = ['post_object', 'relationship', 'page_link', 'taxonomy'];

        /**
         * Whether entity sub-fields must be skipped for this term.
         * Mirrors the post side: cross-site sync is signalled by translating a
         * term into itself, and the policy is stored as term meta on import.
         */
        protected function should_skip_entity_fields(int $term_id): bool
        {
            $is_cross_site_sync = $this->original_id && $this->original_id === $term_id;
            if (!$is_cross_site_sync) {
                return false;
            }

            return sanitize_key(get_term_meta($term_id, '_plgt_acf_entity_sync_policy', true)) === 'skip';
        }

        /**
         * Get sub field key based on field type
         */
        protected function get_sub_field_key(string $field_name, string $sub_key, array $field): string
        {
            $is_clone = ($field['type'] === 'clone');
            $has_prefix = ($is_clone && !empty($field['prefix_name']));

            if ($field['type'] === 'group') {
                return $field_name . '_' . $sub_key;
            }

            if ($is_clone && !$has_prefix) {
                return $sub_key;
            }

            return $field_name . '_' . $sub_key;
        }

        /**
         * Process relationship/taxonomy sub field - link to translation
         */
        protected function process_relationship_taxonomy_sub_field(
            int $term_id,
            array $sub_field,
            string $sub_field_key,
            $sub_value,
            string $original_lang = '',
            string $new_lang = ''
        ): void {
            $sub_field_object = acf_get_field($sub_field['key']);
            if (!$sub_field_object) {
                return;
            }

            // Get original value from original term
            $sub_original_value = null;
            if ($this->original_id) {
                $sub_original_value = get_term_meta($this->original_id, $sub_field_key, true);
                if (empty($sub_original_value) && function_exists('get_field')) {
                    $sub_original_value = get_field($sub_field_key, 'term_' . $this->original_id);
                }
            }
            
            // Try to link to translation if original value exists and we have language info
            $final_sub_value = $sub_value;
            if (!empty($sub_original_value) && $original_lang && $new_lang) {
                if (in_array($sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                    PLGT_Logger::acf_term('Attempting to link relationship sub field from original term', [
                        'sub_field_label' => $sub_field['label'],
                        'original_value' => PLGT_ACF_Field_Helpers::format_relationship_value_for_log($sub_original_value),
                        'target_lang' => $new_lang,
                        'term_id' => $term_id,
                        'original_id' => $this->original_id
                    ], 'debug');
                    $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang);
                    if ($linked_value !== null) {
                        $final_sub_value = PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $sub_field);
                        PLGT_Logger::acf_term('Linked relationship sub field to translation', [
                            'sub_field_label' => $sub_field['label'],
                            'saving_value' => PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'term_id' => $term_id
                        ], 'info');
                    } else {
                        $final_sub_value = PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($sub_original_value, $sub_field);
                        PLGT_Logger::acf_term('No translation found for relationship sub field, copying from main language', [
                            'sub_field_label' => $sub_field['label'],
                            'saving_value' => PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'term_id' => $term_id
                        ], 'debug');
                    }
                } elseif ($sub_field['type'] === 'taxonomy') {
                    PLGT_Logger::acf_term('Attempting to link taxonomy sub field from original term', [
                        'sub_field_label' => $sub_field['label'],
                        'original_value' => PLGT_ACF_Field_Helpers::format_value_for_log($sub_original_value),
                        'target_lang' => $new_lang,
                        'term_id' => $term_id,
                        'original_id' => $this->original_id
                    ], 'debug');
                    $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                    if ($linked_value !== null) {
                        $final_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                        PLGT_Logger::acf_term('Linked taxonomy sub field to translation', [
                            'sub_field_label' => $sub_field['label'],
                            'saving_value' => PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'term_id' => $term_id
                        ], 'info');
                    } else {
                        $final_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                        PLGT_Logger::acf_term('No translation found for taxonomy sub field, copying from main language', [
                            'sub_field_label' => $sub_field['label'],
                            'saving_value' => PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'term_id' => $term_id
                        ], 'debug');
                    }
                }
            }
            
            PLGT_Logger::acf_term('Updating relationship/taxonomy sub field with value', [
                'sub_field_label' => $sub_field['label'],
                'value' => PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                'term_id' => $term_id
            ], 'debug');
            acf_update_value($final_sub_value, 'term_' . $term_id, $sub_field_object);
            update_term_meta($term_id, '_' . $sub_field_key, $sub_field['key']);
        }
    }
}
