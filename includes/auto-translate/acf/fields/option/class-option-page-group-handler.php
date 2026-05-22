<?php

/**
 * ACF Option Page Group Handler
 * Handles group field processing for option pages
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Option_Page_Group_Handler')) {
    class PLGT_ACF_Option_Page_Group_Handler
    {
        /**
         * Recursively update nested group sub fields for option page
         * 
         * NOTE (RULE 4): This method handles option page-specific nested logic (uses update_field with option_slug).
         * It does NOT duplicate core nested traversal logic from Group_Nested_Handler, which is post-specific.
         * Each context (post/term/option) has its own handler due to different storage mechanisms.
         */
        public function update_nested_group_fields($option_slug, $source_option_slug, $field_name, $field_config, $field_value, $original_lang = '', $new_lang = '')
        {
            if (!is_array($field_value) || empty($field_config['sub_fields'])) {
                return;
            }

            PLGT_Logger::option_page('Updating nested sub fields for group', [
                'field_name' => $field_name,
                'option_slug' => $option_slug
            ], 'debug');

            // Process each sub field using Collection
            Collection::get_processable_sub_fields($field_config['sub_fields'])
                ->filter(function ($sub_field) use ($field_value) {
                    $sub_key = $sub_field['name'];
                    return isset($field_value[$sub_key]);
                })
                ->each(function ($sub_field) use ($field_name, $field_value, $option_slug, $source_option_slug, $original_lang, $new_lang) {
                    $sub_key = $sub_field['name'];
                    $sub_value = $field_value[$sub_key];
                    $sub_field_meta_key = $field_name . '_' . $sub_key;
                    $sub_field_type = $sub_field['type'] ?? '';

                    // RULE 2: Use early return pattern instead of elseif chain
                    // Handle nested group/clone fields recursively
                    if (($sub_field_type === 'group' || $sub_field_type === 'clone') && is_array($sub_value)) {
                        PLGT_Logger::option_page('Processing nested group/clone sub field recursively', [
                            'sub_field_label' => $sub_field['label'],
                            'field_name' => $field_name,
                            'option_slug' => $option_slug
                        ], 'debug');
                        
                        update_field($sub_field['key'], $sub_value, $option_slug);

                        // Get nested group sub fields
                        $nested_group_sub_fields = isset($sub_field['sub_fields']) ? $sub_field['sub_fields'] : (isset($sub_field['clone_fields']) ? $sub_field['clone_fields'] : []);

                        // Recursively update each nested group sub field using Collection
                        Collection::get_processable_sub_fields($nested_group_sub_fields)
                            ->filter(function ($nested_group_sub_field) use ($sub_value) {
                                $nested_group_sub_key = $nested_group_sub_field['name'];
                                return isset($sub_value[$nested_group_sub_key]);
                            })
                            ->each(function ($nested_group_sub_field) use ($sub_value, $sub_field_meta_key, $option_slug) {
                                $nested_group_sub_key = $nested_group_sub_field['name'];
                                $nested_group_sub_field_meta_key = $sub_field_meta_key . '_' . $nested_group_sub_key;
                                $nested_group_sub_value = $sub_value[$nested_group_sub_key];

                                if (in_array($nested_group_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($nested_group_sub_value) && !empty($nested_group_sub_value)) {
                                    $value_preview = strlen($nested_group_sub_value) > 100 ? substr($nested_group_sub_value, 0, 100) . '...' : $nested_group_sub_value;
                                    PLGT_Logger::option_page('Updating nested group sub field with translated value', [
                                        'sub_field_label' => $nested_group_sub_field['label'],
                                        'sub_field_type' => $nested_group_sub_field['type'],
                                        'value_preview' => $value_preview,
                                        'option_slug' => $option_slug
                                    ], 'debug');
                                }

                                update_field($nested_group_sub_field['key'], $nested_group_sub_value, $option_slug);
                                PLGT_Logger::option_page('Updated nested group sub field', [
                                    'sub_field_label' => $nested_group_sub_field['label'],
                                    'sub_field_type' => $nested_group_sub_field['type'],
                                    'meta_key' => $nested_group_sub_field_meta_key,
                                    'option_slug' => $option_slug
                                ], 'debug');
                            });
                        return; // Early return for group/clone
                    }
                    
                    // Handle repeater sub fields
                    if ($sub_field_type === 'repeater' && is_array($sub_value)) {
                        // For repeater sub fields, update each row
                        update_field($sub_field['key'], $sub_value, $option_slug);
                        
                        // Process repeater rows for relationship/taxonomy fields using Collection
                        Collection::collect_repeater_rows($sub_value)
                            ->each(function ($row, $row_index) use ($sub_field, $sub_field_meta_key, $source_option_slug, $option_slug, $original_lang, $new_lang) {
                                // Process repeater row sub fields using Collection
                                Collection::get_processable_sub_fields($sub_field['sub_fields'])
                                    ->filter(function ($row_sub_field) use ($row) {
                                        $row_sub_key = $row_sub_field['name'];
                                        return isset($row[$row_sub_key]);
                                    })
                                    ->each(function ($row_sub_field) use ($row, $row_index, $sub_field_meta_key, $source_option_slug, $option_slug, $original_lang, $new_lang) {
                                        $row_sub_key = $row_sub_field['name'];
                                        $row_sub_field_key = $sub_field_meta_key . '_' . $row_index . '_' . $row_sub_key;
                                        $row_sub_value = $row[$row_sub_key];
                                        
                                        // For relationship/taxonomy fields, try to link to translation first
                                        if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                                            $original_row_sub_value = null;
                                            if ($source_option_slug) {
                                                $source_storage_key = self::has_language_suffix($source_option_slug) ? $source_option_slug : 'option';
                                                $original_row_sub_value = get_option($row_sub_field_key);
                                                if (empty($original_row_sub_value)) {
                                                    $original_row_sub_value = get_field($row_sub_field['key'], $source_option_slug);
                                                }
                                            }
                                            
                                            $final_row_sub_value = $row_sub_value;
                                            if (!empty($original_row_sub_value) && $original_lang && $new_lang) {
                                                // RULE 2: Use separate if instead of elseif
                                                if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                                                    $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($original_row_sub_value, $row_sub_field, $new_lang);
                                                    if ($linked_value !== null) {
                                                        $final_row_sub_value = PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $row_sub_field);
                                                    } else {
                                                        $final_row_sub_value = PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_row_sub_value, $row_sub_field);
                                                    }
                                                }
                                                
                                                if ($row_sub_field['type'] === 'taxonomy') {
                                                    $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_row_sub_value, $row_sub_field, $new_lang);
                                                    if ($linked_value !== null) {
                                                        $final_row_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                                                    } else {
                                                        $final_row_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_row_sub_value);
                                                    }
                                                }
                                            }
                                            
                                            $source_storage_key = self::has_language_suffix($option_slug) ? $option_slug : 'option';
                                            update_option($row_sub_field_key, $final_row_sub_value);
                                        }
                                    });
                            });
                        return; // Early return for repeater
                    }
                    
                    // Handle relationship/taxonomy sub fields
                    if (in_array($sub_field_type, ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                        $sub_original_value = null;
                        if ($source_option_slug) {
                            $sub_original_value = get_field($sub_field['key'], $source_option_slug);
                            if (empty($sub_original_value)) {
                                $source_storage_key = self::has_language_suffix($source_option_slug) ? $source_option_slug : 'option';
                                $sub_original_value = get_option($sub_field_meta_key);
                            }
                        }
                        
                        $final_sub_value = $sub_value;
                        if (!empty($sub_original_value) && $original_lang && $new_lang) {
                            // RULE 2: Use separate if statements instead of elseif chain
                            if (in_array($sub_field_type, ['post_object', 'page_link', 'relationship'])) {
                                $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang);
                                if ($linked_value !== null) {
                                    $final_sub_value = PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $sub_field);
                                } else {
                                    $final_sub_value = PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($sub_original_value, $sub_field);
                                }
                            }
                            
                            if ($sub_field_type === 'taxonomy') {
                                $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                                if ($linked_value !== null) {
                                    $final_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                                } else {
                                    $final_sub_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                                }
                            }
                        }
                        
                        update_field($sub_field['key'], $final_sub_value, $option_slug);
                        return; // Early return for relationship/taxonomy
                    }
                    
                    // Default: update simple fields
                    update_field($sub_field['key'], $sub_value, $option_slug);
                });
        }

        /**
         * Check if option slug has a language suffix
         */
        private static function has_language_suffix($option_slug)
        {
            if (!function_exists('pll_languages_list')) {
                return false;
            }
            
            $languages = pll_languages_list();
            $parts = explode('-', $option_slug);
            $last_part = end($parts);
            
            return in_array($last_part, $languages);
        }
    }
}
