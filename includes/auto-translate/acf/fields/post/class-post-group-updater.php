<?php

/**
 * ACF Post Group Field Updater
 * Handles updating group/clone fields with nested sub-fields for posts
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post;

use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Hook_Manager;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Field_Type_Dispatcher;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy;
use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Post_Group_Updater
{
    /**
     * Recursively check if field contains blocked sub-fields (relationship, taxonomy, post_object, page_link)
     */
    private static function has_blocked_sub_fields($field, $blocked_types = ['relationship', 'taxonomy', 'post_object', 'page_link'])
    {
        if (isset($field['sub_fields']) && is_array($field['sub_fields'])) {
            foreach ($field['sub_fields'] as $sub_field) {
                // Check direct field type
                if (isset($sub_field['type']) && in_array($sub_field['type'], $blocked_types)) {
                    return true;
                }

                // Recursively check nested sub-fields (for groups, clones, etc.)
                if (self::has_blocked_sub_fields($sub_field, $blocked_types)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function update_field($post_id, $field, $field_key, $translated_value, $original_id = null, $original_lang = null, $new_lang = null)
    {
        // INFO: Check if group contains relationship/taxonomy fields during cross-site sync
        $is_cross_site_sync = $original_id && $original_id === $post_id;
        $acf_entity_sync_policy = $is_cross_site_sync ? sanitize_key(get_post_meta($post_id, '_plgt_acf_entity_sync_policy', true)) : 'import';
        if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
            $acf_entity_sync_policy = 'skip';
        }
        $skip_acf_entity_fields = $is_cross_site_sync && $acf_entity_sync_policy === 'skip';

        if ($skip_acf_entity_fields && self::has_blocked_sub_fields($field)) {
            PLGT_Logger::acf_post('GROUP CONTAINS BLOCKED SUB-FIELDS - will skip entity sub-fields during translation', [
                'field_key' => $field_key,
                'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                'field_type' => $field['type'] ?? 'group',
                'post_id' => $post_id,
                'target_lang' => $new_lang
            ], 'warning');
            // Continue processing - entity sub-fields will be skipped
        }

        $field_name = $field['name'] ?? $field_key;
        $field_label = $field['label'] ?? $field['name'] ?? $field_key;
        $field_type = $field['type'] ?? 'unknown';
        // RULE 6: Use Clone_Storage_Strategy instead of direct is_seamless check
        $is_seamless = Clone_Storage_Strategy::is_seamless($field);

        // Get languages if not provided
        if (!$original_lang && $original_id) {
            $original_lang = function_exists('pll_get_post_language') ? pll_get_post_language($original_id) : 'vi';
        }
        if (!$new_lang && $post_id) {
            $new_lang = function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : 'en';
        }

        // CRITICAL: For cross-site sync, $translated_value may have field keys instead of sub field names
        // Get original value to use as fallback for sub field names
        $original_value = get_field($field_name, $original_id ?: $post_id, false);

        // PRE-PROCESS: Reconstruct repeater fields in translated_value if they are missing/broken
        // This prevents group field updates from losing repeater data
        if (is_array($translated_value)) {
            $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : [];
            foreach ($sub_fields as $sub_field) {
                if ($sub_field['type'] === 'repeater') {
                    $sub_field_name = $sub_field['name'];
                    $field_key_name = $sub_field['key'];

                    // Check if repeater value is missing or invalid in translated_value
                    $current_repeater_value = $translated_value[$sub_field_name] ??
                        $translated_value[$field_key_name] ??
                        null;

                    if (!is_array($current_repeater_value) || empty($current_repeater_value)) {
                        PLGT_Logger::acf_post('Pre-processing repeater reconstruction for group field', [
                            'field_name' => $field_name,
                            'sub_field_name' => $sub_field_name,
                            'current_value_type' => gettype($current_repeater_value),
                            'post_id' => $post_id
                        ], 'debug');

                        // Try to reconstruct from meta keys
                        $repeater_meta_prefix = $field_name . '_' . $sub_field_name;

                        // FIRST: Try to get data from backup storage
                        $backup_meta_key = '_plgt_repeater_backup_' . $repeater_meta_prefix;
                        $backup_data = get_post_meta($post_id, $backup_meta_key, true);

                        if (!empty($backup_data) && is_array($backup_data)) {
                            PLGT_Logger::acf_post('Pre-processing: found backup repeater data', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'backup_meta_key' => $backup_meta_key,
                                'backup_data_count' => count($backup_data),
                                'post_id' => $post_id
                            ], 'debug');

                            // Use backup data directly
                            $translated_value[$sub_field_name] = $backup_data;

                            PLGT_Logger::acf_post('Pre-processing: restored repeater from backup', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'restored_count' => count($backup_data),
                                'post_id' => $post_id
                            ], 'debug');
                        }

                        // FALLBACK: Try regular meta key approach
                        $repeater_count = get_post_meta($post_id, $repeater_meta_prefix, true);
                        $actual_count = 0;

                        PLGT_Logger::acf_post('Pre-processing: backup not found, checking regular meta keys', [
                            'field_name' => $field_name,
                            'sub_field_name' => $sub_field_name,
                            'repeater_meta_prefix' => $repeater_meta_prefix,
                            'repeater_count_raw' => $repeater_count,
                            'repeater_count_type' => gettype($repeater_count),
                            'backup_meta_key' => $backup_meta_key,
                            'post_id' => $post_id
                        ], 'debug');

                        if (is_numeric($repeater_count) && $repeater_count > 0) {
                            $actual_count = intval($repeater_count);
                            PLGT_Logger::acf_post('Pre-processing: using count from meta key', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'actual_count' => $actual_count,
                                'post_id' => $post_id
                            ], 'debug');
                        } else {
                            // Infer from existing meta keys
                            $repeater_sub_fields = $sub_field['sub_fields'] ?? [];
                            PLGT_Logger::acf_post('Pre-processing: inferring count from meta keys', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'repeater_sub_fields_count' => count($repeater_sub_fields),
                                'post_id' => $post_id
                            ], 'debug');

                            if (!empty($repeater_sub_fields)) {
                                $first_subfield_name = $repeater_sub_fields[0]['name'];
                                PLGT_Logger::acf_post('Pre-processing: checking first subfield', [
                                    'field_name' => $field_name,
                                    'sub_field_name' => $sub_field_name,
                                    'first_subfield_name' => $first_subfield_name,
                                    'post_id' => $post_id
                                ], 'debug');

                                for ($i = 0; $i < 100; $i++) {
                                    $test_meta_key = $repeater_meta_prefix . '_' . $i . '_' . $first_subfield_name;
                                    $test_value = get_post_meta($post_id, $test_meta_key, true);
                                    PLGT_Logger::acf_post('Pre-processing: checking meta key existence', [
                                        'field_name' => $field_name,
                                        'sub_field_name' => $sub_field_name,
                                        'test_meta_key' => $test_meta_key,
                                        'test_value_type' => gettype($test_value),
                                        'test_value_length' => is_string($test_value) ? strlen($test_value) : null,
                                        'test_value_empty' => ($test_value === ''),
                                        'current_i' => $i,
                                        'post_id' => $post_id
                                    ], 'debug');

                                    if ($test_value === '') {
                                        PLGT_Logger::acf_post('Pre-processing: found empty meta key, stopping inference', [
                                            'field_name' => $field_name,
                                            'sub_field_name' => $sub_field_name,
                                            'stop_at_i' => $i,
                                            'post_id' => $post_id
                                        ], 'debug');
                                        break;
                                    }
                                    $actual_count = $i + 1;
                                }
                            }

                            PLGT_Logger::acf_post('Pre-processing: finished inferring count', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'inferred_count' => $actual_count,
                                'post_id' => $post_id
                            ], 'debug');
                        }


                        if ($actual_count > 0) {
                            $reconstructed_data = [];
                            $repeater_sub_fields = $sub_field['sub_fields'] ?? [];

                            for ($row_index = 0; $row_index < $actual_count; $row_index++) {
                                $row_data = [];
                                foreach ($repeater_sub_fields as $repeater_sub_field) {
                                    $row_meta_key = $repeater_meta_prefix . '_' . $row_index . '_' . $repeater_sub_field['name'];
                                    $row_meta_value = get_post_meta($post_id, $row_meta_key, true);
                                    if ($row_meta_value !== '') {
                                        $row_data[$repeater_sub_field['name']] = $row_meta_value;
                                    }
                                }
                                if (!empty($row_data)) {
                                    $reconstructed_data[] = $row_data;
                                }
                            }

                            // Update translated_value with reconstructed data
                            $translated_value[$sub_field_name] = $reconstructed_data;

                            PLGT_Logger::acf_post('Pre-processed repeater reconstruction completed', [
                                'field_name' => $field_name,
                                'sub_field_name' => $sub_field_name,
                                'reconstructed_count' => count($reconstructed_data),
                                'post_id' => $post_id
                            ], 'debug');
                        }
                    }
                }
            }
        }

        // If original_value is empty or doesn't have expected structure, try getting from post meta directly
        // This is especially important for cross-site sync where fields might be stored differently
        if (empty($original_value) || !is_array($original_value)) {
            // Try to reconstruct group value from individual meta keys
            $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : [];
            if (!empty($sub_fields)) {
                $original_value = [];
                foreach ($sub_fields as $sub_field) {
                    $sub_field_name = $sub_field['name'] ?? '';
                    if (!$sub_field_name) {
                        continue;
                    }
                    // Build meta key for group subfield: field_name_sub_field_name
                    $meta_key = $field_name . '_' . $sub_field_name;
                    $meta_value = get_post_meta($original_id ?: $post_id, $meta_key, true);
                    if ($meta_value !== false && $meta_value !== '' && $meta_value !== null) {
                        $original_value[$sub_field_name] = $meta_value;
                    }
                }
            }
        }

        PLGT_Logger::acf_post('Updating field with sub fields', [
            'field_type' => $field_type,
            'field_label' => $field_label,
            'field_name' => $field_name,
            'field_key' => $field_key,
            'sub_fields_count' => count($translated_value),
            'post_id' => $post_id
        ], 'info');

        // CRITICAL: Temporarily disable Polylang ACF sync to prevent updating other translations
        $polylang_hooks_removed = Group_Hook_Manager::disable_hooks($field_name);

        try {
            // CRITICAL: Process sub fields FIRST to update translated_value before group update
            // Clone field can have 'sub_fields' or 'clone_fields' depending on configuration
            $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : (isset($field['clone_fields']) ? $field['clone_fields'] : []);
            PLGT_Logger::acf_post('Processing sub fields to update translated_value', [
                'field_type' => $field_type,
                'field_label' => $field_label,
                'sub_fields_count' => count($sub_fields),
                'post_id' => $post_id
            ], 'debug');

            // Use Collection to process sub fields and update translated_value
            Collection::get_processable_sub_fields($sub_fields)
                ->each(function ($sub_field) use ($field, $field_name, $field_label, $field_type, &$translated_value, $original_value, $post_id, $original_id, $original_lang, $new_lang, $is_seamless) {
                    $sub_key = $sub_field['name'];
                    $sub_field_label = $sub_field['label'] ?? $sub_key;

                    // SKIP: Skip entity sub-fields during cross-site sync
                    $is_cross_site_sync = $original_id && $original_id === $post_id;
                    $acf_entity_sync_policy = $is_cross_site_sync ? sanitize_key(get_post_meta($post_id, '_plgt_acf_entity_sync_policy', true)) : 'import';
                    if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
                        $acf_entity_sync_policy = 'skip';
                    }
                    $skip_acf_entity_fields = $is_cross_site_sync && $acf_entity_sync_policy === 'skip';
                    $entity_types = ['post_object', 'relationship', 'page_link', 'taxonomy'];
                    if ($skip_acf_entity_fields && isset($sub_field['type']) && in_array($sub_field['type'], $entity_types)) {
                        PLGT_Logger::acf_post('SKIPPING entity sub-field during cross-site sync translation', [
                            'field_label' => $field_label,
                            'sub_field_label' => $sub_field_label,
                            'sub_field_type' => $sub_field['type'],
                            'post_id' => $post_id,
                            'target_lang' => $new_lang
                        ], 'warning');
                        return; // Skip this sub-field
                    }

                    // RULE 6: Use Clone_Storage_Strategy to resolve meta key
                    if ($field_type === 'group') {
                        // Standard group fields always use prefix
                        $sub_field_key = $field_name . '_' . $sub_key;
                        $has_prefix = true;
                    } else {
                        // Use strategy to resolve meta key for clone fields
                        $sub_field_key = Clone_Storage_Strategy::resolve_meta_key($field, $sub_key, $field_name);
                        $has_prefix = ($sub_field_key !== $sub_key);
                    }

                    PLGT_Logger::acf_post('Processing sub field', [
                        'sub_field_label' => $sub_field_label,
                        'sub_field_type' => $sub_field['type'],
                        'field_type' => $field_type,
                        'field_label' => $field_label,
                        'sub_key' => $sub_key,
                        'sub_field_key' => $sub_field_key,
                        'has_prefix' => $has_prefix ? 'yes' : 'no',
                        'post_id' => $post_id,
                        'translated_value_keys' => array_keys($translated_value),
                        'sub_key_in_translated_value' => isset($translated_value[$sub_key]) ? 'yes' : 'no'
                    ], 'debug');

                    // CRITICAL: Try to get value from translated_value by sub_key (sub field name)
                    // If not found, try by field key, or fallback to original_value
                    $sub_value = null;


                    // If reconstruction didn't work, try to get value from translated_value array
                    if ($sub_value === null) {
                        if (isset($translated_value[$sub_key])) {
                            // Found by sub field name (preferred)
                            $sub_value = $translated_value[$sub_key];
                        } elseif (isset($sub_field['key']) && isset($translated_value[$sub_field['key']])) {
                            // Found by field key
                            $sub_value = $translated_value[$sub_field['key']];
                        } elseif (is_array($original_value) && isset($original_value[$sub_key])) {
                            // Fallback to original value (for cross-site sync, this contains the imported data)
                            $sub_value = $original_value[$sub_key];
                        }
                    }

                    if ($sub_value !== null) {
                        $value_type_desc = gettype($sub_value) . (is_array($sub_value) ? ', count=' . count($sub_value) : '');
                        PLGT_Logger::acf_post('Sub field has value', [
                            'sub_field_label' => $sub_field_label,
                            'value_type' => $value_type_desc,
                            'post_id' => $post_id
                        ], 'debug');

                        // For group/clone sub fields, log nested sub field values to verify translation
                        if (($sub_field['type'] === 'group' || $sub_field['type'] === 'clone') && is_array($sub_value)) {
                            $nested_sub_fields_to_log = isset($sub_field['sub_fields']) ? $sub_field['sub_fields'] : (isset($sub_field['clone_fields']) ? $sub_field['clone_fields'] : []);
                            Collection::collect_sub_fields($nested_sub_fields_to_log)
                                ->filter(function ($nested_sub_field_to_log) use ($sub_value) {
                                    $nested_sub_key_to_log = $nested_sub_field_to_log['name'];
                                    return isset($sub_value[$nested_sub_key_to_log]);
                                })
                                ->filter(function ($nested_sub_field_to_log) use ($sub_value) {
                                    $nested_sub_key_to_log = $nested_sub_field_to_log['name'];
                                    $nested_sub_value_to_log = $sub_value[$nested_sub_key_to_log];
                                    return in_array($nested_sub_field_to_log['type'], ['text', 'textarea', 'wysiwyg', 'editor'])
                                        && is_string($nested_sub_value_to_log)
                                        && !empty($nested_sub_value_to_log);
                                })
                                ->each(function ($nested_sub_field_to_log) use ($sub_value, $post_id) {
                                    $nested_sub_key_to_log = $nested_sub_field_to_log['name'];
                                    $nested_sub_value_to_log = $sub_value[$nested_sub_key_to_log];
                                    PLGT_Logger::acf_post('Nested sub field translated value', [
                                        'nested_sub_field_label' => $nested_sub_field_to_log['label'],
                                        'nested_sub_field_type' => $nested_sub_field_to_log['type'],
                                        'value_length' => strlen($nested_sub_value_to_log),
                                        'post_id' => $post_id
                                    ], 'debug');
                                });
                        }

                        // Get sub field object
                        // For clone fields, sub fields might not have 'key' or might need to be fetched by name
                        // NOTE: Use different variable name to avoid overriding $sub_field_key (which is the meta key for storage)
                        PLGT_Logger::acf_post('DEBUG: Processing sub field array', [
                            'sub_field_label' => $sub_field_label,
                            'sub_field_array' => $sub_field,
                            'sub_field_keys' => array_keys($sub_field),
                            'post_id' => $post_id
                        ], 'debug');

                        $sub_field_key_for_lookup = isset($sub_field['key']) ? $sub_field['key'] : '';
                        $sub_field_object = false;

                        if ($sub_field_key_for_lookup) {
                            $sub_field_object = acf_get_field($sub_field_key_for_lookup);
                        }

                        // If not found by key, try to get by name (for clone fields)
                        if (!$sub_field_object && isset($sub_field['name'])) {
                            $sub_field_object = acf_get_field($sub_field['name']);
                        }

                        PLGT_Logger::acf_post('acf_get_field result for sub field', [
                            'sub_field_label' => $sub_field_label,
                            'sub_field_key_for_lookup' => $sub_field_key_for_lookup ?: 'empty',
                            'sub_field_name' => isset($sub_field['name']) ? $sub_field['name'] : 'empty',
                            'found' => $sub_field_object ? 'yes' : 'no',
                            'post_id' => $post_id
                        ], 'debug');

                        if ($sub_field_object) {
                            PLGT_Logger::acf_post('Got sub field object', [
                                'sub_field_label' => $sub_field_label,
                                'sub_field_type' => $sub_field['type'],
                                'is_array_sub_value' => is_array($sub_value) ? 'yes' : 'no',
                                'post_id' => $post_id
                            ], 'debug');

                            // Process all sub fields normally - relationship fields will return updated values to be included in translated_value
                            {
                                // RULE 2: Use dispatcher instead of elseif chain
                                $sub_pll_state = $sub_field['translations'] ?? '';
                                $updated_sub_value = Field_Type_Dispatcher::dispatch_sub_field(
                                    $post_id,
                                    $sub_field,
                                    $sub_field_key,
                                    $sub_value,
                                    $sub_field_object,
                                    $original_id,
                                    $original_lang,
                                    $new_lang,
                                    $is_seamless,
                                    $sub_pll_state,
                                    $sub_field_label
                                );

                                // If dispatcher returned an updated value, use it
                                if ($updated_sub_value !== null) {
                                    $translated_value[$sub_key] = $updated_sub_value;
                                    PLGT_Logger::acf_post('Updated translated_value with returned sub field value', [
                                        'sub_field_label' => $sub_field_label,
                                        'sub_key' => $sub_key,
                                        'updated_value_type' => gettype($updated_sub_value),
                                        'updated_value_count' => is_array($updated_sub_value) ? count($updated_sub_value) : null,
                                        'translated_value_keys_after_update' => array_keys($translated_value),
                                        'post_id' => $post_id
                                    ], 'debug');
                                }
                            }
                        }
                    }
                });

            // CRITICAL: Update group field to create proper ACF meta structure
            // ACF stores group fields both as complete structure AND separate meta for each sub-field
            $field_object = acf_get_field($field_key);
            if ($field_object) {
                PLGT_Logger::acf_post('Updating group field to create ACF meta structure', [
                    'field_name' => $field_name,
                    'field_key' => $field_key,
                    'translated_value_keys' => array_keys($translated_value),
                    'translated_value_count' => is_array($translated_value) ? count($translated_value) : null,
                    'post_id' => $post_id
                ], 'debug');

                acf_update_value($translated_value, $post_id, $field_object);
                // RULE 11: update_post_meta required for field reference meta (_field_name)
                update_post_meta($post_id, '_' . $field_name, $field_key);
            }

            PLGT_Logger::acf_post('Group field update completed with processed sub fields', [
                'field_name' => $field_name,
                'translated_value_keys' => array_keys($translated_value),
                'translated_value_sample' => count($translated_value) > 0 ? array_slice($translated_value, 0, 2, true) : [],
                'post_id' => $post_id
            ], 'info');

            PLGT_Logger::acf_post('Updated group field with all sub fields directly', [
                'field_name' => $field_name,
                'post_id' => $post_id
            ], 'info');
        } finally {
            // CRITICAL: Always restore Polylang hooks, even if exception occurs
            Group_Hook_Manager::restore_hooks($polylang_hooks_removed);

            // Clear ACF cache for this specific post
            Group_Hook_Manager::clear_cache($post_id);
        }
    }
}