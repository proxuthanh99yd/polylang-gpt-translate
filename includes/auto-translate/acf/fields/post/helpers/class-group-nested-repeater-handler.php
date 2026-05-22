<?php

/**
 * ACF Post Group Nested Repeater Handler
 * Handles nested repeater sub fields within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Meta_Key_Builder;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * MEDIA FIELD STORAGE RULE (ACF Internals)
 * - image/file: attachment_id (int) - DB always stores ID regardless of return_format
 * - gallery: array<int> - DB stores array of attachment IDs
 * - link: array - DB stores array
 * return_format is ignored at storage level, only affects get_field() display
 */
class Group_Nested_Repeater_Handler
{
    /**
     * Normalize media value to proper DB storage format (ACF compliant)
     * return_format is ignored - storage layer doesn't care about presentation
     */
    private static function normalize_media_value($value, string $type)
    {
        if ($type === 'link') {
            return is_array($value) ? $value : null;
        }

        if ($type === 'gallery') {
            if (!is_array($value)) return [];

            return array_values(array_filter(array_map(function ($item) {
                if (is_numeric($item)) return (int)$item;
                if (is_array($item) && isset($item['ID'])) return (int)$item['ID'];
                if (is_array($item) && isset($item['id'])) return (int)$item['id'];
                return null;
            }, $value)));
        }

        // image / file - ALWAYS convert to attachment ID for DB storage
        if (is_numeric($value)) {
            return (int)$value;
        }

        if (is_array($value)) {
            if (isset($value['ID'])) return (int)$value['ID'];
            if (isset($value['id'])) return (int)$value['id'];
            if (isset($value['url'])) {
                return \PLGT_ACF_Field_Helpers::convert_media_to_id_format($value, $type);
            }
        }

        if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
            return \PLGT_ACF_Field_Helpers::convert_media_to_id_format($value, $type);
        }

        return null;
    }

    /**
     * Handle nested repeater sub field
     * 
     * @param int $post_id
     * @param array $nested_sub_field
     * @param string $nested_sub_field_key
     * @param array $nested_sub_value
     * @param array|false $nested_sub_field_object
     * @param int $original_id
     * @param string $original_lang
     * @param string $new_lang
     */
    public static function handle($post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $original_id, $original_lang, $new_lang)
    {
        // RULE 11: update_post_meta required for repeater count and field reference
        update_post_meta($post_id, $nested_sub_field_key, count($nested_sub_value));
        update_post_meta($post_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);

        // Get sub_fields from nested_sub_field object or ACF
        $nested_sub_fields = $nested_sub_field['sub_fields'] ?? [];
        if (empty($nested_sub_fields) && isset($nested_sub_field['key'])) {
            $nested_field_object = acf_get_field($nested_sub_field['key']);
            if ($nested_field_object && isset($nested_field_object['sub_fields']) && is_array($nested_field_object['sub_fields'])) {
                $nested_sub_fields = $nested_field_object['sub_fields'];
            }
        }

        // Update each repeater row field using Collection
        Collection::collect_repeater_rows($nested_sub_value)
            ->each(function ($row, $row_index) use ($nested_sub_field, $nested_sub_field_key, $nested_sub_fields, $post_id, $original_id, $original_lang, $new_lang) {
                Collection::get_processable_sub_fields($nested_sub_fields)
                    ->each(function ($row_sub_field) use ($row, $row_index, $nested_sub_field_key, $nested_sub_fields, $post_id, $original_id, $original_lang, $new_lang) {
                        $row_sub_key = $row_sub_field['name'];
                        // RULE 14: Use Meta_Key_Builder instead of inline concatenation
                        $row_sub_field_key = Meta_Key_Builder::build_nested_repeater_row_sub_field_key($nested_sub_field_key, $row_index, $row_sub_key);

                        if (!isset($row[$row_sub_key])) {
                            return; // Skip if value not set
                        }

                        $row_sub_value = $row[$row_sub_key];

                        // PRIORITY 1: Get from $row_sub_field directly (already from $nested_sub_fields array, should have all settings)
                        // This is the most reliable source as it comes from the parent repeater's sub_fields
                        $row_sub_pll_state = '';
                        if (isset($row_sub_field['translations']) && $row_sub_field['translations'] !== '') {
                            $row_sub_pll_state = $row_sub_field['translations'];
                        } elseif (!empty($nested_sub_fields) && is_array($nested_sub_fields)) {
                            // PRIORITY 2: Try to get from parent repeater field's sub_fields array (same as $row_sub_field but double-check)
                            foreach ($nested_sub_fields as $parent_sub) {
                                if (isset($parent_sub['key']) && $parent_sub['key'] === $row_sub_field['key']) {
                                    if (isset($parent_sub['translations']) && $parent_sub['translations'] !== '') {
                                        $row_sub_pll_state = $parent_sub['translations'];
                                    }
                                    break;
                                }
                            }
                        }
                        // PRIORITY 3: Get full field object from ACF (might not have translations setting)
                        if (empty($row_sub_pll_state)) {
                            // Try to get raw field data directly from database (bypasses filters)
                            if (isset($row_sub_field['key']) && function_exists('acf_get_raw_field')) {
                                $raw_field = acf_get_raw_field($row_sub_field['key']);
                                if ($raw_field && isset($raw_field['translations']) && $raw_field['translations'] !== '') {
                                    $row_sub_pll_state = $raw_field['translations'];
                                }
                            }

                            // If still not found, try to get field object by key
                            if (empty($row_sub_pll_state)) {
                                $row_sub_field_object = acf_get_field($row_sub_field['key']);
                                if (!$row_sub_field_object && isset($row_sub_field['name'])) {
                                    $row_sub_field_object = acf_get_field($row_sub_field['name']);
                                }

                                // If still not found, try to get from post meta (ACF stores field definitions in post meta)
                                if (!$row_sub_field_object && isset($row_sub_field['key']) && function_exists('acf_get_field_post')) {
                                    $field_post = (object)acf_get_field_post($row_sub_field['key']);
                                    if ($field_post && isset($field_post->ID)) {
                                        $row_sub_field_object = acf_get_field($field_post->ID);
                                    }
                                }

                                if ($row_sub_field_object && isset($row_sub_field_object['translations']) && $row_sub_field_object['translations'] !== '') {
                                    $row_sub_pll_state = $row_sub_field_object['translations'];
                                }
                            }
                        }
                        // PRIORITY 4: Get directly from field definition post (ACF stores field settings in post_content)
                        if (empty($row_sub_pll_state) && isset($row_sub_field['key']) && function_exists('acf_get_field_post')) {
                            $field_post = (object)acf_get_field_post($row_sub_field['key']);
                            if ($field_post && isset($field_post->ID)) {
                                // ACF stores field settings in serialized post_content, not post meta
                                // Use acf_maybe_unserialize() which is ACF's own function (same as acf_get_raw_field uses)
                                $post_content = $field_post->post_content;
                                if (!empty($post_content)) {
                                    // Use acf_maybe_unserialize if available, otherwise fallback to maybe_unserialize
                                    if (function_exists('acf_maybe_unserialize')) {
                                        $field_data = acf_maybe_unserialize($post_content);
                                    } else {
                                        $field_data = maybe_unserialize($post_content);
                                    }

                                    if (is_array($field_data) && isset($field_data['translations']) && $field_data['translations'] !== '') {
                                        $row_sub_pll_state = $field_data['translations'];
                                    }
                                }

                                // Also try post meta as fallback (some plugins might store it here)
                                if (empty($row_sub_pll_state)) {
                                    $translations_meta = get_post_meta($field_post->ID, 'translations', true);
                                    if (!empty($translations_meta)) {
                                        $row_sub_pll_state = $translations_meta;
                                    }
                                }
                            }
                        }
                        // PRIORITY 5: From ACF options table (field_{key}_translations)
                        if (empty($row_sub_pll_state) && isset($row_sub_field['key'])) {
                            $option_key = 'field_' . $row_sub_field['key'] . '_translations';
                            $option_value = get_option($option_key, '');
                            if (!empty($option_value)) {
                                $row_sub_pll_state = $option_value;
                            }
                        }
                        // PRIORITY 6: From post meta (Polylang ACF integration might store it here)
                        if (empty($row_sub_pll_state) && isset($row_sub_field['key'])) {
                            $meta_key = '_' . $row_sub_field['key'] . '_translations';
                            $meta_value = get_post_meta($post_id, $meta_key, true);
                            if (!empty($meta_value)) {
                                $row_sub_pll_state = $meta_value;
                            }
                        }

                        // Get field object for logging (even if we already got pll_state)
                        $row_sub_field_object = acf_get_field($row_sub_field['key']);
                        if (!$row_sub_field_object && isset($row_sub_field['name'])) {
                            $row_sub_field_object = acf_get_field($row_sub_field['name']);
                        }

                        // Find parent sub_field for logging
                        $parent_sub_field = null;
                        if (!empty($nested_sub_fields) && is_array($nested_sub_fields)) {
                            foreach ($nested_sub_fields as $parent_sub) {
                                if (isset($parent_sub['key']) && $parent_sub['key'] === $row_sub_field['key']) {
                                    $parent_sub_field = $parent_sub;
                                    break;
                                }
                            }
                        }

                        // Log all nested repeater row sub fields for debugging
                        $nested_row_value_preview = '';
                        if (is_string($row_sub_value)) {
                            $nested_row_value_preview = strlen($row_sub_value) > 100 ? substr($row_sub_value, 0, 100) . '...' : $row_sub_value;
                        } elseif (is_array($row_sub_value)) {
                            $nested_row_value_preview = 'array(' . count($row_sub_value) . ' items)';
                        } elseif (is_numeric($row_sub_value)) {
                            $nested_row_value_preview = 'numeric: ' . $row_sub_value;
                        } else {
                            $nested_row_value_preview = gettype($row_sub_value);
                        }

                        PLGT_Logger::acf_post('Processing nested repeater row sub field', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? '',
                            'row_sub_field_type' => $row_sub_field['type'],
                            'row_sub_field_key' => $row_sub_field_key,
                            'row_sub_pll_state' => $row_sub_pll_state,
                            'row_index' => $row_index,
                            'value_preview' => $nested_row_value_preview,
                            'value_empty' => empty($row_sub_value) ? 'yes' : 'no',
                            'original_lang' => $original_lang ?: 'null',
                            'new_lang' => $new_lang ?: 'null',
                            'post_id' => $post_id
                        ], 'debug');

            // BLOCK: Don't update relationship/taxonomy fields during cross-site sync
            $is_cross_site_sync = ($original_id === $post_id);
                        $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
                        if ($is_cross_site_sync && in_array($row_sub_field['type'], $blocked_field_types)) {
                            PLGT_Logger::acf_post("BLOCKED nested repeater row sub field update for relationship/taxonomy field during cross-site sync", [
                                'row_sub_field_label' => $row_sub_field['label'],
                                'row_sub_field_type' => $row_sub_field['type'],
                                'row_index' => $row_index,
                                'post_id' => $post_id,
                                'original_id' => $original_id,
                                'target_lang' => $new_lang
                            ], 'warning');
                            return; // Skip updating this sub field (use return instead of continue in closure)
                        }

                        // For relationship/taxonomy fields, try to link to translation first
                        if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                            // Get original value from original post
                            $original_row_sub_value = null;
                            if ($original_id) {
                                $original_row_sub_value = get_post_meta($original_id, $row_sub_field_key, true);
                                if (empty($original_row_sub_value) && function_exists('get_field')) {
                                    $original_row_sub_value = get_field($row_sub_field_key, $original_id);
                                }
                            }

                            // Try to link to translation if original value exists and we have language info
                            $final_row_sub_value = $row_sub_value;
                            if (!empty($original_row_sub_value) && $original_lang && $new_lang) {
                                if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                                    $original_value_log = \PLGT_ACF_Field_Helpers::format_relationship_value_for_log($original_row_sub_value);
                                    PLGT_Logger::acf_post("Attempting to link relationship nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}) from original post", [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_index' => $row_index,
                                        'original_value' => $original_value_log,
                                        'target_lang' => $new_lang,
                                        'post_id' => $post_id
                                    ], 'debug');
                                    $linked_value = \PLGT_ACF_Field_Helpers::link_relationship_field($original_row_sub_value, $row_sub_field, $new_lang);
                                    if ($linked_value !== null) {
                                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $row_sub_field);
                                        $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value);
                                        PLGT_Logger::acf_post("Linked relationship nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}) to translation", [
                                            'row_sub_field_label' => $row_sub_field['label'],
                                            'row_index' => $row_index,
                                            'saving_value' => $saving_value_log,
                                            'post_id' => $post_id
                                        ], 'debug');
                                    } else {
                                        // No translation found, use original value converted to ID format
                                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_row_sub_value, $row_sub_field);
                                        $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value);
                                        PLGT_Logger::acf_post("No translation found for relationship nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}), copying from main language", [
                                            'row_sub_field_label' => $row_sub_field['label'],
                                            'row_index' => $row_index,
                                            'saving_value' => $saving_value_log,
                                            'post_id' => $post_id
                                        ], 'debug');
                                    }
                                } elseif ($row_sub_field['type'] === 'taxonomy') {
                                    $original_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($original_row_sub_value);
                                    PLGT_Logger::acf_post("Attempting to link taxonomy nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}) from original post", [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_index' => $row_index,
                                        'original_value' => $original_value_log,
                                        'target_lang' => $new_lang,
                                        'post_id' => $post_id
                                    ], 'debug');
                                    $linked_value = \PLGT_ACF_Field_Helpers::link_taxonomy_field($original_row_sub_value, $row_sub_field, $new_lang);
                                    if ($linked_value !== null) {
                                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                                        $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value);
                                        PLGT_Logger::acf_post("Linked taxonomy nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}) to translation", [
                                            'row_sub_field_label' => $row_sub_field['label'],
                                            'row_index' => $row_index,
                                            'saving_value' => $saving_value_log,
                                            'post_id' => $post_id
                                        ], 'debug');
                                    } else {
                                        // No translation found, use original value converted to term_id format
                                        $final_row_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_row_sub_value);
                                        $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value);
                                        PLGT_Logger::acf_post("No translation found for taxonomy nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index}), copying from main language", [
                                            'row_sub_field_label' => $row_sub_field['label'],
                                            'row_index' => $row_index,
                                            'saving_value' => $saving_value_log,
                                            'post_id' => $post_id
                                        ], 'debug');
                                    }
                                }
                            }

                            $value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_row_sub_value);
                            PLGT_Logger::acf_post("Updating relationship/taxonomy nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index})", [
                                'row_sub_field_label' => $row_sub_field['label'],
                                'row_index' => $row_index,
                                'value' => $value_log,
                                'post_id' => $post_id
                            ], 'debug');
                            // RULE 11: update_post_meta required for nested repeater row sub-fields (ACF stores these directly)
                            update_post_meta($post_id, $row_sub_field_key, $final_row_sub_value);
                            update_post_meta($post_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                        }
                        // If repeater row sub field is media field with copy/copy_once, copy raw meta from original post
                        // BUT: Skip if original_id === post_id (cross-site sync) - keep imported attachment IDs
                        elseif (in_array($row_sub_field['type'], ['image', 'link', 'file', 'gallery']) && in_array($row_sub_pll_state, ['copy', 'copy_once', ''])) {
                            // CRITICAL: Normalize media field values before saving to DB
                            // ACF internals require image/file to be stored as ID, gallery as array of IDs
                            if (in_array($row_sub_field['type'], ['image', 'file', 'gallery', 'link'])) {
                                $original_value = $row_sub_value;
                                $row_sub_value = self::normalize_media_value($row_sub_value, $row_sub_field['type']);

                                if ($row_sub_value !== $original_value) {
                                    PLGT_Logger::acf_post("Normalized nested repeater row media field '{$row_sub_field['label']}' (row {$row_index})", [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_sub_field_type' => $row_sub_field['type'],
                                        'row_index' => $row_index,
                                        'original_value_type' => gettype($original_value),
                                        'normalized_value_type' => gettype($row_sub_value),
                                        'normalized_value' => is_array($row_sub_value) ? 'array(' . count($row_sub_value) . ')' : (is_numeric($row_sub_value) ? 'ID=' . $row_sub_value : $row_sub_value),
                                        'post_id' => $post_id
                                    ], 'debug');
                                }
                            }

                            // Skip if original_id === post_id (cross-site sync) - keep imported attachment IDs, but refresh field
                            if ($original_id === $post_id) {
                                $current_attachment_id = is_numeric($row_sub_value) ? $row_sub_value : (is_array($row_sub_value) && !empty($row_sub_value) ? (is_numeric($row_sub_value[0]) ? $row_sub_value[0] : null) : null);

                                if ($current_attachment_id) {
                                    // Refresh field with normalized media value
                                    // For nested repeater row fields, ACF stores directly in post meta
                                    update_post_meta($post_id, $row_sub_field_key, $row_sub_value);
                                    update_post_meta($post_id, '_' . $row_sub_field_key, $row_sub_field['key']);

                                    // Verify the update
                                    $verify_meta = get_post_meta($post_id, $row_sub_field_key, true);
                                    $verify_meta_str = is_array($verify_meta) ? 'array(' . count($verify_meta) . ')' : (is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta)));

                                    PLGT_Logger::acf_post('Refreshed nested repeater row media field in cross-site sync (keeping imported attachment IDs)', [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_sub_field_key' => $row_sub_field_key,
                                        'post_id' => $post_id,
                                        'attachment_id' => is_numeric($row_sub_value) ? $row_sub_value : (is_array($row_sub_value) ? 'array(' . count($row_sub_value) . ')' : 'N/A'),
                                        'verify_meta' => $verify_meta_str
                                    ], 'debug');
                                } else {
                                    PLGT_Logger::acf_post('Skipping nested repeater row media field refresh in cross-site sync (no attachment ID found)', [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_sub_field_key' => $row_sub_field_key,
                                        'post_id' => $post_id,
                                        'current_value' => is_numeric($row_sub_value) ? 'ID=' . $row_sub_value : (is_array($row_sub_value) ? 'array(' . count($row_sub_value) . ')' : gettype($row_sub_value))
                                    ], 'debug');
                                }
                            } else {
                                // Get original meta value from original post
                                $original_row_meta_value = get_post_meta($original_id, $row_sub_field_key, true);
                                $original_row_meta_key   = get_post_meta($original_id, '_' . $row_sub_field_key, true);

                                // CRITICAL: Normalize media values even when copying from original post
                                // Original post might have old array format that needs conversion
                                if (in_array($row_sub_field['type'], ['image', 'file', 'gallery', 'link'])) {
                                    $original_value = $original_row_meta_value;
                                    $original_row_meta_value = self::normalize_media_value($original_row_meta_value, $row_sub_field['type']);

                                    if ($original_row_meta_value !== $original_value) {
                                        PLGT_Logger::acf_post("Normalized copied nested repeater row media field '{$row_sub_field['label']}' (row {$row_index})", [
                                            'row_sub_field_label' => $row_sub_field['label'],
                                            'row_sub_field_type' => $row_sub_field['type'],
                                            'row_index' => $row_index,
                                            'original_value_type' => gettype($original_value),
                                            'normalized_value_type' => gettype($original_row_meta_value),
                                            'normalized_value' => is_array($original_row_meta_value) ? 'array(' . count($original_row_meta_value) . ')' : (is_numeric($original_row_meta_value) ? 'ID=' . $original_row_meta_value : $original_row_meta_value),
                                            'post_id' => $post_id
                                        ], 'debug');
                                    }
                                }

                                // RULE 11: update_post_meta required for nested repeater row media fields (ACF stores these directly)
                                update_post_meta($post_id, $row_sub_field_key, $original_row_meta_value);
                                if (!empty($original_row_meta_key)) {
                                    update_post_meta($post_id, '_' . $row_sub_field_key, $original_row_meta_key);
                                }

                                // Keep raw meta value - ACF will handle format conversion via get_field()
                                $value_for_acf = $original_row_meta_value;

                                // Update via ACF API to trigger refresh
                                $row_sub_field_object = acf_get_field($row_sub_field['key']);
                                if ($row_sub_field_object) {
                                    acf_update_value($value_for_acf, $post_id, $row_sub_field_object);
                                }

                                // Clear ACF cache
                                if (function_exists('acf_get_store')) {
                                    $store = acf_get_store('values');
                                    if ($store && method_exists($store, 'remove')) {
                                        $store->remove("post_{$post_id}_{$row_sub_field_key}");
                                    }
                                }

                                PLGT_Logger::acf_post("Copied repeater row media field '{$row_sub_field['label']}' from main post via raw meta", [
                                    'row_sub_field_label' => $row_sub_field['label'],
                                    'row_sub_field_type' => $row_sub_field['type'],
                                    'pll_state' => $row_sub_pll_state,
                                    'row_index' => $row_index,
                                    'post_id' => $post_id
                                ], 'debug');
                            }
                        } else {
                            // Handle nested structures recursively (group in repeater, repeater in repeater, etc.)
                            if (($row_sub_field['type'] === 'group' || $row_sub_field['type'] === 'clone') && is_array($row_sub_value)) {
                                // Recursively handle nested group/clone sub field in repeater row
                                $row_sub_field_object = acf_get_field($row_sub_field['key']);
                                Group_Nested_Group_Clone_Handler::handle($post_id, $row_sub_field, $row_sub_field_key, $row_sub_value, $row_sub_field_object, $original_id, $original_lang, $new_lang);
                            } elseif ($row_sub_field['type'] === 'repeater' && is_array($row_sub_value)) {
                                // Recursively handle nested repeater sub field in repeater row
                                $row_sub_field_object = acf_get_field($row_sub_field['key']);
                                self::handle($post_id, $row_sub_field, $row_sub_field_key, $row_sub_value, $row_sub_field_object, $original_id, $original_lang, $new_lang);
                            } else {
                                // For text/textarea/wysiwyg fields, translate based on pll_state
                                $value_to_save = $row_sub_value;

                                // Translate if pll_state is empty (default) or translate/translate_once
                                // For nested subfields in repeaters: translate even if copy_once (user requested this behavior)
                                $should_translate = false;
                                if (in_array($row_sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($row_sub_value) && $original_lang && $new_lang) {
                                    // Skip translation only for copy/sync states, but allow copy_once for nested fields
                                    if (in_array($row_sub_pll_state, ['copy', 'sync'])) {
                                        $should_translate = false;
                                    } elseif (empty($row_sub_pll_state)) {
                                        // Default behavior: translate text fields when pll_state is empty
                                        $should_translate = true;
                                    } elseif (in_array($row_sub_pll_state, ['translate', 'translate_once'])) {
                                        // Explicit translate setting: always translate
                                        $should_translate = true;
                                    } elseif ($row_sub_pll_state === 'copy_once') {
                                        // For nested subfields: translate even if copy_once (user requested this behavior)
                                        $should_translate = true;
                                    }
                                }

                                if ($should_translate) {
                                    PLGT_Logger::acf_post("Translating nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index})", [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_sub_field_type' => $row_sub_field['type'],
                                        'row_sub_pll_state' => $row_sub_pll_state,
                                        'row_index' => $row_index,
                                        'original_lang' => $original_lang,
                                        'new_lang' => $new_lang,
                                        'value_preview' => is_string($row_sub_value) && strlen($row_sub_value) > 100 ? substr($row_sub_value, 0, 100) . '...' : $row_sub_value,
                                        'post_id' => $post_id
                                    ], 'debug');

                                    if (in_array($row_sub_field['type'], ['editor', 'wysiwyg'])) {
                                        $value_to_save = \PLGT_GPT_API_Handler::translate_editor($row_sub_value, $original_lang, $new_lang, $post_id);
                                    } elseif (in_array($row_sub_field['type'], ['text', 'textarea'])) {
                                        $value_to_save = \PLGT_GPT_API_Handler::gpt_translate($row_sub_value, $original_lang, $new_lang);
                                    }

                                    PLGT_Logger::acf_post("Translated nested repeater row sub field '{$row_sub_field['label']}' (row {$row_index})", [
                                        'row_sub_field_label' => $row_sub_field['label'],
                                        'row_sub_field_type' => $row_sub_field['type'],
                                        'row_index' => $row_index,
                                        'translated_preview' => is_string($value_to_save) && strlen($value_to_save) > 100 ? substr($value_to_save, 0, 100) . '...' : $value_to_save,
                                        'post_id' => $post_id
                                    ], 'debug');
                                }

                                // RULE 11: update_post_meta required for nested repeater row sub-fields (ACF stores these directly)
                                update_post_meta($post_id, $row_sub_field_key, $value_to_save);
                                update_post_meta($post_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                            }
                        }
                    });
            });
    }
}