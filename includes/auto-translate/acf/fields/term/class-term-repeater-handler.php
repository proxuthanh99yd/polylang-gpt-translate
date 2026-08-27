<?php

/**
 * ACF Term Repeater Handler
 * Handles repeater field processing for terms
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Repeater_Handler')) {
    class PLGT_ACF_Term_Repeater_Handler extends PLGT_ACF_Term_Handler_Base
    {
        /**
         * Process repeater field
         */
        public function process_repeater_field(
            int $term_id,
            string $field_key,
            array $field,
            array $translated_value,
            string $original_lang = '',
            string $new_lang = ''
        ): bool {
            $this->process_repeater_sub_field($term_id, $field, $field_key, $translated_value, $original_lang, $new_lang);
            return true;
        }

        /**
         * Process repeater sub field
         */
        public function process_repeater_sub_field(int $term_id, array $sub_field, string $sub_field_key, array $sub_value, string $original_lang = '', string $new_lang = ''): void
        {
            // Update repeater count
            update_term_meta($term_id, $sub_field_key, count($sub_value));
            update_term_meta($term_id, '_' . $sub_field_key, $sub_field['key']);

            $skip_acf_entity_fields = $this->should_skip_entity_fields($term_id);

            // Update each repeater row using Collection
            Collection::collect_repeater_rows($sub_value)
                ->each(function ($row, $row_index) use ($sub_field, $sub_field_key, $term_id, $original_lang, $new_lang, $skip_acf_entity_fields) {
                    // Process repeater row sub fields using Collection
                    Collection::get_processable_sub_fields($sub_field['sub_fields'])
                        ->filter(function ($row_sub_field) use ($row, $skip_acf_entity_fields) {
                            if ($skip_acf_entity_fields && in_array($row_sub_field['type'] ?? '', self::ENTITY_FIELD_TYPES, true)) {
                                return false;
                            }

                            $row_sub_key = $row_sub_field['name'];
                            return isset($row[$row_sub_key]);
                        })
                        ->each(function ($row_sub_field) use ($row, $row_index, $sub_field_key, $term_id, $original_lang, $new_lang) {
                            $row_sub_key = $row_sub_field['name'];
                            $row_sub_field_key = $sub_field_key . '_' . $row_index . '_' . $row_sub_key;
                            $row_sub_value = $row[$row_sub_key];

                            // For relationship/taxonomy fields, try to link to translation first
                            if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                                $this->process_relationship_taxonomy_sub_field($term_id, $row_sub_field, $row_sub_field_key, $row_sub_value, $original_lang, $new_lang);
                            }
                            // Handle nested group fields recursively
                            elseif ($row_sub_field['type'] === 'group' && is_array($row_sub_value)) {
                                $group_field_object = acf_get_field($row_sub_field['key']);
                                if ($group_field_object) {
                                    acf_update_value($row_sub_value, 'term_' . $term_id, $group_field_object);
                                    update_term_meta($term_id, '_' . $row_sub_field_key, $row_sub_field['key']);

                                    // Process nested sub fields within the group recursively using Collection
                                    if (isset($row_sub_field['sub_fields'])) {
                                        Collection::get_processable_sub_fields($row_sub_field['sub_fields'])
                                            ->filter(function ($nested_group_sub_field) use ($row_sub_value) {
                                                $nested_group_sub_key = $nested_group_sub_field['name'];
                                                return isset($row_sub_value[$nested_group_sub_key]);
                                            })
                                            ->each(function ($nested_group_sub_field) use ($row_sub_value, $row_sub_field_key, $term_id) {
                                                $nested_group_sub_key = $nested_group_sub_field['name'];
                                                $nested_group_sub_field_key = $row_sub_field_key . '_' . $nested_group_sub_key;
                                                $nested_group_sub_value = $row_sub_value[$nested_group_sub_key];
                                                $nested_group_sub_pll_state = $nested_group_sub_field['translations'] ?? '';

                                                // Handle media fields in nested group
                                                if (in_array($nested_group_sub_field['type'], ['image', 'link', 'file', 'gallery']) && 
                                                    in_array($nested_group_sub_pll_state, ['copy', 'copy_once', ''])) {
                                                    $this->media_copier->copy_repeater_row_media_field(
                                                        $term_id,
                                                        $this->original_id,
                                                        $nested_group_sub_field_key,
                                                        $nested_group_sub_field
                                                    );
                                                } else {
                                                    update_term_meta($term_id, $nested_group_sub_field_key, $nested_group_sub_value);
                                                    update_term_meta($term_id, '_' . $nested_group_sub_field_key, $nested_group_sub_field['key']);
                                                }
                                            });
                                    }
                                }
                            } elseif (in_array($row_sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
                                $row_sub_pll_state = $row_sub_field['translations'] ?? '';
                                if (in_array($row_sub_pll_state, ['copy', 'copy_once', ''])) {
                                    $this->media_copier->copy_repeater_row_media_field(
                                        $term_id,
                                        $this->original_id,
                                        $row_sub_field_key,
                                        $row_sub_field
                                    );
                                } else {
                                    update_term_meta($term_id, $row_sub_field_key, $row_sub_value);
                                    update_term_meta($term_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                                }
                            } else {
                                update_term_meta($term_id, $row_sub_field_key, $row_sub_value);
                                update_term_meta($term_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                            }
                        });
                });
        }
    }
}
