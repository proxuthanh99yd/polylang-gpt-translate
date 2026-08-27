<?php

/**
 * ACF Post Group Relationship Handler
 * Handles relationship/taxonomy field linking within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Relationship_Handler
{
    /**
     * Handle relationship/taxonomy sub field in group
     */
    public static function handle_sub_field($post_id, $sub_field, $sub_field_key, $sub_value, $sub_field_object, $original_id, $original_lang, $new_lang)
    {
        $sub_field_label = $sub_field['label'] ?? $sub_field['name'] ?? '';

        // BLOCK: Don't update relationship/taxonomy fields during cross-site sync
        // Check if this is a cross-site sync by checking if original_id === post_id (same as in translation handler)
        $is_cross_site_sync = ($original_id === $post_id);
        $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
        if ($is_cross_site_sync && isset($sub_field['type']) && in_array($sub_field['type'], $blocked_field_types)) {
            PLGT_Logger::acf_post('BLOCKED sub field update for relationship/taxonomy field during cross-site sync', [
                'sub_field_key' => $sub_field_key,
                'sub_field_label' => $sub_field_label,
                'sub_field_type' => $sub_field['type'],
                'post_id' => $post_id,
                'original_id' => $original_id,
                'target_lang' => $new_lang
            ], 'warning');
            return $sub_value; // Return original value without updating
        }

        // Get original value from original post
        $sub_original_value = null;
        if ($original_id) {
            $sub_original_value = get_post_meta($original_id, $sub_field_key, true);
            PLGT_Logger::acf_post('DEBUG: Original value from get_post_meta', [
                'sub_field_key' => $sub_field_key,
                'original_id' => $original_id,
                'sub_original_value_type' => gettype($sub_original_value),
                'sub_original_value_count' => is_array($sub_original_value) ? count($sub_original_value) : null,
                'get_post_meta_result_type' => gettype(get_post_meta($original_id, $sub_field_key, true)),
                'all_meta_for_original_count' => count(get_post_meta($original_id))
            ], 'debug');

            if (empty($sub_original_value) && function_exists('get_field')) {
                $sub_original_value = get_field($sub_field_key, $original_id);
                PLGT_Logger::acf_post('DEBUG: Original value from get_field (fallback)', [
                    'sub_field_key' => $sub_field_key,
                    'original_id' => $original_id,
                    'sub_original_value_type' => gettype($sub_original_value),
                    'sub_original_value_count' => is_array($sub_original_value) ? count($sub_original_value) : null
                ], 'debug');
            }
        }

        // CRITICAL: Always copy relationship/taxonomy values from original post if available
        // This ensures relationship fields are properly linked even when target post has empty values
        $final_sub_value = $sub_value;
        PLGT_Logger::acf_post('DEBUG: Checking relationship linking conditions', [
            'sub_field_type' => $sub_field['type'],
            'original_lang' => $original_lang,
            'new_lang' => $new_lang,
            'sub_original_value_type' => gettype($sub_original_value),
            'sub_original_value_count' => is_array($sub_original_value) ? count($sub_original_value) : null,
            'sub_original_value_empty' => empty($sub_original_value)
        ], 'debug');

        if ($original_lang && $new_lang) {
            PLGT_Logger::acf_post('DEBUG: Inside language condition, checking field type', [
                'sub_field_type' => $sub_field['type'],
                'is_relationship_type' => in_array($sub_field['type'], ['post_object', 'page_link', 'relationship'])
            ], 'debug');

            if (in_array($sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                PLGT_Logger::acf_post('DEBUG: Inside relationship field type condition', [
                    'sub_field_type' => $sub_field['type'],
                    'sub_original_value_not_empty' => !empty($sub_original_value)
                ], 'debug');

                // If original post has a value, always copy/link it
                if (!empty($sub_original_value)) {
                    PLGT_Logger::acf_post('DEBUG: About to call link_relationship_field', [
                        'sub_field_label' => $sub_field_label,
                        'sub_original_value_type' => gettype($sub_original_value),
                        'sub_original_value_count' => is_array($sub_original_value) ? count($sub_original_value) : null,
                        'target_lang' => $new_lang
                    ], 'debug');
                    PLGT_Logger::acf_post('Attempting to link relationship sub field from original post', [
                        'sub_field_label' => $sub_field_label,
                        'original_value' => \PLGT_ACF_Field_Helpers::format_relationship_value_for_log($sub_original_value),
                        'target_lang' => $new_lang,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                    $linked_value = \PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang);
                    PLGT_Logger::acf_post('DEBUG: After calling link_relationship_field', [
                        'sub_field_label' => $sub_field_label,
                        'linked_value_type' => gettype($linked_value),
                        'linked_value_count' => is_array($linked_value) ? count($linked_value) : null
                    ], 'debug');
                    PLGT_Logger::acf_post('DEBUG: link_relationship_field returned', [
                        'sub_field_label' => $sub_field_label,
                        'linked_value_type' => gettype($linked_value),
                        'linked_value_count' => is_array($linked_value) ? count($linked_value) : null,
                        'original_value_type' => gettype($sub_original_value)
                    ], 'debug');
                    if ($linked_value !== null) {
                        $final_sub_value = \PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $sub_field);
                        PLGT_Logger::acf_post('Linked relationship sub field to translation', [
                            'sub_field_label' => $sub_field_label,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'post_id' => $post_id
                        ], 'info');
                    } else {
                        // No translation found, use original value converted to ID format
                        $final_sub_value = \PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($sub_original_value, $sub_field);
                        PLGT_Logger::acf_post('No translation found for relationship sub field, copying from main language', [
                            'sub_field_label' => $sub_field_label,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'post_id' => $post_id
                        ], 'debug');
                    }
                } elseif (empty($sub_value)) {
                    // If both original and current values are empty, keep empty
                    PLGT_Logger::acf_post('Relationship sub field is empty in both original and target posts', [
                        'sub_field_label' => $sub_field_label,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                }
            } elseif ($sub_field['type'] === 'taxonomy') {
                // If original post has a value, always copy/link it
                if (!empty($sub_original_value)) {
                    PLGT_Logger::acf_post('Attempting to link taxonomy sub field from original post', [
                        'sub_field_label' => $sub_field_label,
                        'original_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($sub_original_value),
                        'target_lang' => $new_lang,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                    $linked_value = \PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                    if ($linked_value !== null) {
                        $final_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                        PLGT_Logger::acf_post('Linked taxonomy sub field to translation', [
                            'sub_field_label' => $sub_field_label,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'post_id' => $post_id
                        ], 'info');
                    } else {
                        // No translation found, use original value converted to term_id format
                        $final_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                        PLGT_Logger::acf_post('No translation found for taxonomy sub field, copying from main language', [
                            'sub_field_label' => $sub_field_label,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
                            'post_id' => $post_id
                        ], 'debug');
                    }
                } elseif (empty($sub_value)) {
                    // If both original and current values are empty, keep empty
                    PLGT_Logger::acf_post('Taxonomy sub field is empty in both original and target posts', [
                        'sub_field_label' => $sub_field_label,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                }
            }
        }

        PLGT_Logger::acf_post('Updating relationship/taxonomy sub field', [
            'sub_field_label' => $sub_field_label,
            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
            'final_sub_value_type' => gettype($final_sub_value),
            'final_sub_value_count' => is_array($final_sub_value) ? count($final_sub_value) : null,
            'post_id' => $post_id,
            'sub_field_object' => $sub_field_object ? 'valid' : 'null/false',
            'sub_field_key' => $sub_field['key']
        ], 'debug');

        // CRITICAL: Update relationship sub-field directly to ensure proper ACF meta structure
        // ACF group fields store both group meta AND separate meta for each sub-field
        if (!empty($final_sub_value)) {
            PLGT_Logger::acf_post('Updating relationship sub-field directly for ACF meta structure', [
                'sub_field_label' => $sub_field_label,
                'sub_field_key' => $sub_field_key,
                'final_sub_value_type' => gettype($final_sub_value),
                'final_sub_value_count' => is_array($final_sub_value) ? count($final_sub_value) : null,
                'post_id' => $post_id
            ], 'debug');

            // Ensure ACF stores IDs as integers so serialized meta uses integer format (i:...)
            if (is_array($final_sub_value)) {
                // Cast values to ints to match expected stored structure like: a:5:{i:0;i:7102;i:1;i:7105;...}
                $sub_value_for_acf = array_map('intval', $final_sub_value);
            } else {
                $sub_value_for_acf = intval($final_sub_value);
            }

            // Update via ACF and ensure both the _field_key meta and the plain sub-field meta are written
            acf_update_value($sub_value_for_acf, $post_id, $sub_field_object);
            update_post_meta($post_id, '_' . $sub_field_key, $sub_field['key']);
            // Write the plain meta key (serialized array of ints) to mirror ACF's storage in the original post
            update_post_meta($post_id, $sub_field_key, $sub_value_for_acf);
        }

        PLGT_Logger::acf_post('Relationship sub field processed, returning updated value to group updater', [
            'sub_field_label' => $sub_field_label,
            'final_sub_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_sub_value),
            'post_id' => $post_id
        ], 'debug');

        // Return the updated value for group processing
        return $final_sub_value;
    }

    /**
     * Handle relationship/taxonomy sub field in repeater row
     * 
     * @param int $post_id
     * @param array $row_sub_field
     * @param string $row_sub_field_key
     * @param mixed $row_sub_value
     * @param array|false $row_sub_field_object
     * @param int|null $original_id
     * @param string|null $original_lang
     * @param string|null $new_lang
     * @param int $row_index
     * @return void
     */
    public static function handle_repeater_row_sub_field($post_id, $row_sub_field, $row_sub_field_key, $row_sub_value, $row_sub_field_object, $original_id, $original_lang, $new_lang, $row_index)
    {
        $row_sub_field_label = $row_sub_field['label'] ?? $row_sub_field['name'] ?? '';

        // Get original value from original post
        $original_row_sub_value = null;
        if ($original_id) {
            $original_row_sub_value = get_post_meta($original_id, $row_sub_field_key, true);
            if (empty($original_row_sub_value) && function_exists('get_field')) {
                $original_row_sub_value = get_field($row_sub_field_key, $original_id);
            }
        }

        // CRITICAL: Always copy relationship/taxonomy values from original post if available
        // This ensures relationship fields are properly linked even when target post has empty values
        $final_row_sub_value = $row_sub_value;
        if ($original_lang && $new_lang) {
            if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                // If original post has a value, always copy/link it
                if (!empty($original_row_sub_value)) {
                    PLGT_Logger::acf_post('Attempting to link relationship repeater row sub field from original post', [
                        'row_sub_field_label' => $row_sub_field_label,
                        'row_index' => $row_index,
                        'original_value' => \PLGT_ACF_Field_Helpers::format_relationship_value_for_log($original_row_sub_value),
                        'target_lang' => $new_lang,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                    $linked_value = \PLGT_ACF_Field_Helpers::link_relationship_field($original_row_sub_value, $row_sub_field, $new_lang);
                    PLGT_Logger::acf_post('DEBUG: link_relationship_field returned for repeater row', [
                        'row_sub_field_label' => $row_sub_field_label,
                        'row_index' => $row_index,
                        'linked_value_type' => gettype($linked_value),
                        'linked_value_count' => is_array($linked_value) ? count($linked_value) : null,
                        'original_value_type' => gettype($original_row_sub_value)
                    ], 'debug');
                    if ($linked_value !== null) {
                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $row_sub_field);
                        PLGT_Logger::acf_post('Linked relationship repeater row sub field to translation', [
                            'row_sub_field_label' => $row_sub_field_label,
                            'row_index' => $row_index,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value),
                            'post_id' => $post_id
                        ], 'info');
                    } else {
                        // No translation found, use original value converted to ID format
                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_row_sub_value, $row_sub_field);
                        PLGT_Logger::acf_post('No translation found for relationship repeater row sub field, copying from main language', [
                            'row_sub_field_label' => $row_sub_field_label,
                            'row_index' => $row_index,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value),
                            'post_id' => $post_id
                        ], 'debug');
                    }
                } elseif (empty($row_sub_value)) {
                    // If both original and current values are empty, keep empty
                    PLGT_Logger::acf_post('Relationship repeater row sub field is empty in both original and target posts', [
                        'row_sub_field_label' => $row_sub_field_label,
                        'row_index' => $row_index,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                }
            } elseif ($row_sub_field['type'] === 'taxonomy') {
                // If original post has a value, always copy/link it
                if (!empty($original_row_sub_value)) {
                    PLGT_Logger::acf_post('Attempting to link taxonomy repeater row sub field from original post', [
                        'row_sub_field_label' => $row_sub_field_label,
                        'row_index' => $row_index,
                        'original_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($original_row_sub_value),
                        'target_lang' => $new_lang,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                    $linked_value = \PLGT_ACF_Field_Helpers::link_taxonomy_field($original_row_sub_value, $row_sub_field, $new_lang);
                    if ($linked_value !== null) {
                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                        PLGT_Logger::acf_post('Linked taxonomy repeater row sub field to translation', [
                            'row_sub_field_label' => $row_sub_field_label,
                            'row_index' => $row_index,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value),
                            'post_id' => $post_id
                        ], 'info');
                    } else {
                        // No translation found, use original value converted to term_id format
                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_row_sub_value);
                        PLGT_Logger::acf_post('No translation found for taxonomy repeater row sub field, copying from main language', [
                            'row_sub_field_label' => $row_sub_field_label,
                            'row_index' => $row_index,
                            'saving_value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value),
                            'post_id' => $post_id
                        ], 'debug');
                    }
                } elseif (empty($row_sub_value)) {
                    // If both original and current values are empty, keep empty
                    PLGT_Logger::acf_post('Taxonomy repeater row sub field is empty in both original and target posts', [
                        'row_sub_field_label' => $row_sub_field_label,
                        'row_index' => $row_index,
                        'post_id' => $post_id,
                        'original_id' => $original_id
                    ], 'debug');
                }
            }
        }

        PLGT_Logger::acf_post('Updating relationship/taxonomy repeater row sub field', [
            'row_sub_field_label' => $row_sub_field_label,
            'row_index' => $row_index,
            'value' => \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value),
            'post_id' => $post_id
        ], 'debug');
        update_post_meta($post_id, $row_sub_field_key, $final_row_sub_value);
        update_post_meta($post_id, '_' . $row_sub_field_key, $row_sub_field['key']);
    }
}
