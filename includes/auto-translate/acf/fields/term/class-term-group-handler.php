<?php

/**
 * ACF Term Group Handler
 * Handles group and clone field processing for terms
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Group_Handler')) {
    class PLGT_ACF_Term_Group_Handler extends PLGT_ACF_Term_Handler_Base
    {
        /**
         * Process group field with sub fields
         */
        public function process_group_field(
            int $term_id,
            string $field_key,
            array $field,
            array $translated_value,
            string $original_lang = '',
            string $new_lang = ''
        ): bool {
            $field_name = $field['name'] ?? $field_key;

            // Remove all filters temporarily
            remove_all_filters('acf/update_value');
            remove_all_filters('acf/update_value/type=group');
            remove_all_filters('acf/update_value/name=' . $field_name);

            // Update group field main value
            $field_object = acf_get_field($field_key);
            if ($field_object) {
                acf_update_value($translated_value, 'term_' . $term_id, $field_object);
                update_term_meta($term_id, '_' . $field_name, $field_key);
            }

            $skip_acf_entity_fields = $this->should_skip_entity_fields($term_id);

            // Update each sub field separately using Collection
            Collection::get_processable_sub_fields($field['sub_fields'])
                ->filter(function ($sub_field) use ($translated_value, $skip_acf_entity_fields) {
                    if ($skip_acf_entity_fields && in_array($sub_field['type'] ?? '', self::ENTITY_FIELD_TYPES, true)) {
                        PLGT_Logger::acf_term('Skipping entity sub-field during cross-site sync translation', [
                            'sub_field_name' => $sub_field['name'] ?? '',
                            'sub_field_type' => $sub_field['type'] ?? ''
                        ], 'debug');
                        return false;
                    }

                    $sub_key = $sub_field['name'];
                    return isset($translated_value[$sub_key]);
                })
                ->each(function ($sub_field) use ($term_id, $field_name, $field, $translated_value, $original_lang, $new_lang) {
                    $sub_key = $sub_field['name'];
                    $sub_field_key = $this->get_sub_field_key($field_name, $sub_key, $field);
                    $sub_value = $translated_value[$sub_key];
                    $this->process_sub_field($term_id, $sub_field, $sub_field_key, $sub_value, $original_lang, $new_lang);
                });

            // Restore blocker
            PLGT_ACF_Term_Blocker_Manager::ensure_acf_blocker_present();

            return true;
        }

        /**
         * Process sub field (can be nested)
         */
        public function process_sub_field(int $term_id, array $sub_field, string $sub_field_key, $sub_value, string $original_lang = '', string $new_lang = ''): void
        {
            $sub_field_object = acf_get_field($sub_field['key']);
            if (!$sub_field_object) {
                return;
            }

            // For relationship/taxonomy fields, try to link to translation first
            if (in_array($sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                $this->process_relationship_taxonomy_sub_field($term_id, $sub_field, $sub_field_key, $sub_value, $original_lang, $new_lang);
            }
            // Handle nested group/clone fields
            elseif (($sub_field['type'] === 'group' || $sub_field['type'] === 'clone') && is_array($sub_value)) {
                acf_update_value($sub_value, 'term_' . $term_id, $sub_field_object);
                update_term_meta($term_id, '_' . $sub_field_key, $sub_field['key']);

                // Process nested sub fields using Collection
                $nested_sub_fields = isset($sub_field['sub_fields']) ? $sub_field['sub_fields'] : (isset($sub_field['clone_fields']) ? $sub_field['clone_fields'] : []);
                Collection::get_processable_sub_fields($nested_sub_fields)
                    ->filter(function ($nested_sub_field) use ($sub_value) {
                        $nested_sub_key = $nested_sub_field['name'];
                        return isset($sub_value[$nested_sub_key]);
                    })
                    ->each(function ($nested_sub_field) use ($term_id, $sub_field_key, $sub_value, $original_lang, $new_lang) {
                        $nested_sub_key = $nested_sub_field['name'];
                        $nested_sub_field_key = $sub_field_key . '_' . $nested_sub_key;
                        $nested_sub_value = $sub_value[$nested_sub_key];
                        $this->process_nested_sub_field($term_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $original_lang, $new_lang);
                    });
            } elseif ($sub_field['type'] === 'repeater' && is_array($sub_value)) {
                // Handle repeater sub fields - delegate to repeater handler
                // Note: We need to pass repeater handler instance, but for now we'll handle it here
                // This should be refactored to inject repeater handler dependency
                $repeater_handler = new PLGT_ACF_Term_Repeater_Handler($this->media_copier, $this->original_id);
                $repeater_handler->process_repeater_sub_field($term_id, $sub_field, $sub_field_key, $sub_value, $original_lang, $new_lang);
            } else {
                // Handle simple sub fields
                $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                if (in_array($sub_field['type'], ['image', 'link', 'file', 'gallery']) && in_array($sub_pll_state, ['copy', 'copy_once', ''])) {
                    $this->media_copier->copy_media_field(
                        $term_id,
                        $this->original_id,
                        $sub_field_key,
                        $sub_field['key'],
                        $sub_field['type'],
                        $sub_field
                    );
                } else {
                    update_term_meta($term_id, $sub_field_key, $sub_value);
                    update_term_meta($term_id, '_' . $sub_field_key, $sub_field['key']);
                }
            }
        }

        /**
         * Process nested sub field (recursive)
         * 
         * NOTE (RULE 4): This method handles term-specific nested logic (uses term_meta).
         * It does NOT duplicate core nested traversal logic from Group_Nested_Handler, which is post-specific.
         * Each context (post/term/option) has its own handler due to different storage mechanisms.
         */
        private function process_nested_sub_field(int $term_id, array $nested_sub_field, string $nested_sub_field_key, $nested_sub_value, string $original_lang = '', string $new_lang = ''): void
        {
            $nested_sub_field_object = acf_get_field($nested_sub_field['key']);
            if (!$nested_sub_field_object) {
                return;
            }

            // Handle nested group/clone fields recursively
            if (($nested_sub_field['type'] === 'group' || $nested_sub_field['type'] === 'clone') && is_array($nested_sub_value)) {
                PLGT_Logger::acf_term('Processing nested group/clone sub field recursively', [
                    'sub_field_label' => $nested_sub_field['label'],
                    'term_id' => $term_id
                ], 'debug');
                acf_update_value($nested_sub_value, 'term_' . $term_id, $nested_sub_field_object);
                update_term_meta($term_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);

                // Get nested group sub fields
                $nested_group_sub_fields = isset($nested_sub_field['sub_fields']) ? $nested_sub_field['sub_fields'] : (isset($nested_sub_field['clone_fields']) ? $nested_sub_field['clone_fields'] : []);

                // Recursively update each nested group sub field using Collection
                Collection::get_processable_sub_fields($nested_group_sub_fields)
                    ->filter(function ($nested_group_sub_field) use ($nested_sub_value) {
                        $nested_group_sub_key = $nested_group_sub_field['name'];
                        return isset($nested_sub_value[$nested_group_sub_key]);
                    })
                    ->each(function ($nested_group_sub_field) use ($term_id, $nested_sub_field_key, $nested_sub_value, $original_lang, $new_lang) {
                        $nested_group_sub_key = $nested_group_sub_field['name'];
                        $nested_group_sub_field_key = $nested_sub_field_key . '_' . $nested_group_sub_key;
                        $nested_group_sub_value = $nested_sub_value[$nested_group_sub_key];
                        $nested_group_sub_field_object = acf_get_field($nested_group_sub_field['key']);

                        if ($nested_group_sub_field_object) {
                            if (in_array($nested_group_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($nested_group_sub_value) && !empty($nested_group_sub_value)) {
                                PLGT_Logger::acf_term('Updating nested group sub field with translated value', [
                                    'sub_field_label' => $nested_group_sub_field['label'],
                                    'sub_field_type' => $nested_group_sub_field['type'],
                                    'value_length' => strlen($nested_group_sub_value),
                                    'term_id' => $term_id
                                ], 'debug');
                            }

                            $nested_group_sub_pll_state = isset($nested_group_sub_field['translations']) ? $nested_group_sub_field['translations'] : '';

                            // For relationship/taxonomy fields, try to link to translation first
                            if (in_array($nested_group_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                                $this->process_relationship_taxonomy_sub_field($term_id, $nested_group_sub_field, $nested_group_sub_field_key, $nested_group_sub_value, $original_lang, $new_lang);
                            }
                            // Handle media fields in nested group
                            elseif (in_array($nested_group_sub_field['type'], ['image', 'link', 'file', 'gallery']) && 
                                in_array($nested_group_sub_pll_state, ['copy', 'copy_once', ''])) {
                                $this->media_copier->copy_media_field(
                                    $term_id,
                                    $this->original_id,
                                    $nested_group_sub_field_key,
                                    $nested_group_sub_field['key'],
                                    $nested_group_sub_field['type'],
                                    $nested_group_sub_field
                                );
                            } else {
                                update_term_meta($term_id, $nested_group_sub_field_key, $nested_group_sub_value);
                                update_term_meta($term_id, '_' . $nested_group_sub_field_key, $nested_group_sub_field['key']);
                            }
                            PLGT_Logger::acf_term('Updated nested group sub field', [
                                'sub_field_label' => $nested_group_sub_field['label'],
                                'sub_field_type' => $nested_group_sub_field['type'],
                                'meta_key' => $nested_group_sub_field_key,
                                'term_id' => $term_id
                            ], 'debug');
                        }
                    });
            } elseif ($nested_sub_field['type'] === 'repeater' && is_array($nested_sub_value)) {
                // Handle nested repeater - delegate to repeater handler
                $repeater_handler = new PLGT_ACF_Term_Repeater_Handler($this->media_copier, $this->original_id);
                $repeater_handler->process_repeater_sub_field($term_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $original_lang, $new_lang);
            } else {
                update_term_meta($term_id, $nested_sub_field_key, $nested_sub_value);
                update_term_meta($term_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);
            }
        }
    }
}
