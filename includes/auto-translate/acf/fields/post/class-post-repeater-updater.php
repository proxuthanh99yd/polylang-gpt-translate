<?php

/**
 * ACF Post Repeater Field Updater
 * Handles updating repeater fields with sub-fields for posts
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Relationship_Handler;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Meta_Key_Builder;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Nested_Handler;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Sub_Field_Context;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Field_Translation_Context;
use PLGT\PLGT_Logger;
use PLGT_GPT_API_Handler;
use PLGT_ACF_Post_Blocker_Manager;

if (!defined('ABSPATH')) {
    exit;
}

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
class Post_Repeater_Updater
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

    /**
     * Update repeater field with sub fields directly to post_meta
     *
     * @param int $post_id The ID of the post to update.
     * @param array $field The ACF field definition.
     * @param string $field_key The ACF field key.
     * @param array $translated_value The translated repeater rows.
     * @param int|null $original_id The ID of the original post.
     * @param string|null $original_lang The language of the original post.
     * @param string|null $new_lang The language of the translated post.
     * @param string|null $meta_key_prefix Optional meta key prefix (for repeater in group).
     * @return void
     */
    public static function update_field($post_id, $field, $field_key, $translated_value, $original_id = null, $original_lang = null, $new_lang = null, $meta_key_prefix = null)
    {
        // INFO: Check if repeater contains relationship/taxonomy fields during cross-site sync
        $is_cross_site_sync = $original_id && $original_id === $post_id; // Same logic as translation handler
        $acf_entity_sync_policy = $is_cross_site_sync ? sanitize_key(get_post_meta($post_id, '_plgt_acf_entity_sync_policy', true)) : 'import';
        if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
            $acf_entity_sync_policy = 'skip';
        }
        $skip_acf_entity_fields = $is_cross_site_sync && $acf_entity_sync_policy === 'skip';

        if ($skip_acf_entity_fields && self::has_blocked_sub_fields($field)) {
            PLGT_Logger::acf_post('REPEATER CONTAINS BLOCKED SUB-FIELDS - will skip entity sub-fields during translation', [
                'field_key' => $field_key,
                'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                'field_type' => 'repeater',
                'post_id' => $post_id,
                'target_lang' => $new_lang
            ], 'warning');
            // Continue processing - entity sub-fields will be skipped in row processing
        }

        // If meta_key_prefix is provided (for repeater in group), use it as base for meta keys
        // Otherwise, use field name as usual
        $field_name = $meta_key_prefix ?? ($field['name'] ?? $field_key);
        $field_label = $field['label'] ?? $field['name'] ?? $field_key;

        // Get languages if not provided
        if (!$original_lang && $original_id) {
            $original_lang = function_exists('pll_get_post_language') ? pll_get_post_language($original_id) : 'vi';
        }
        if (!$new_lang && $post_id) {
            $new_lang = function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : 'en';
        }

        PLGT_Logger::acf_post('Updating repeater field with rows', [
            'field_label' => $field_label,
            'field_name' => $field['name'],
            'meta_key' => $field_name,
            'field_key' => $field_key,
            'rows_count' => count($translated_value),
            'meta_key_prefix' => $meta_key_prefix ?: null,
            'translated_value_type' => gettype($translated_value),
            'translated_value_empty' => empty($translated_value) ? 'yes' : 'no',
            'translated_value_keys' => is_array($translated_value) ? implode(', ', array_keys($translated_value)) : 'not_array',
            'first_row_keys' => is_array($translated_value) && !empty($translated_value) ? implode(', ', array_keys($translated_value[0] ?? [])) : 'no_first_row',
            'post_id' => $post_id
        ], 'info');

        // RULE 11: update_post_meta is required here for repeater count and field reference
        // ACF stores repeater count and field reference directly in post_meta
        update_post_meta($post_id, $field_name, count($translated_value));
        update_post_meta($post_id, '_' . $field_name, $field_key);

        // Get sub_fields from field object or ACF
        $sub_fields = $field['sub_fields'] ?? [];
        if (empty($sub_fields) && isset($field['key'])) {
            $field_object = acf_get_field($field['key']);
            if ($field_object && isset($field_object['sub_fields']) && is_array($field_object['sub_fields'])) {
                $sub_fields = $field_object['sub_fields'];
            }
        }

        // Update each repeater row field directly to post_meta
        if (is_array($translated_value)) {
            PLGT_Logger::acf_post('DEBUG SUB_FIELDS', [
                'field_name' => $field_name,
                'sub_fields_count' => count($sub_fields),
                'sub_fields_keys' => array_column($sub_fields, 'key'),
                'sub_fields_names' => array_column($sub_fields, 'name'),
                'post_id' => $post_id
            ], 'debug');

            foreach ($translated_value as $row_index => $row) {
                if (!is_array($row)) continue;

                foreach ($sub_fields as $row_sub_field) {
                    PLGT_Logger::acf_post('PROCESSING SUB_FIELD', [
                        'field_name' => $field_name,
                        'row_index' => $row_index,
                        'sub_field_name' => $row_sub_field['name'] ?? '',
                        'sub_field_key' => $row_sub_field['key'] ?? '',
                        'sub_field_type' => $row_sub_field['type'] ?? '',
                        'post_id' => $post_id
                    ], 'debug');

                    $row_sub_key = $row_sub_field['name'] ?? '';
                    $row_sub_field_key_for_lookup = $row_sub_field['key'] ?? '';

                    // SKIP: Skip entity sub-fields in repeater rows during cross-site sync
                    $entity_types = ['post_object', 'relationship', 'page_link', 'taxonomy'];
                    if ($skip_acf_entity_fields && isset($row_sub_field['type']) && in_array($row_sub_field['type'], $entity_types)) {
                        PLGT_Logger::acf_post('SKIPPING entity sub-field in repeater row during cross-site sync translation', [
                            'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                            'row_index' => $row_index,
                            'sub_field_label' => $row_sub_field['label'] ?? $row_sub_key,
                            'sub_field_type' => $row_sub_field['type'],
                            'post_id' => $post_id,
                            'target_lang' => $new_lang
                        ], 'warning');
                        continue; // Skip this sub-field
                    }

                    // RULE 14: Use Meta_Key_Builder instead of inline concatenation
                    $row_sub_field_key = Meta_Key_Builder::build_repeater_row_sub_field_key($field_name, $row_index, $row_sub_key);

                    // CRITICAL: $row array may have keys as field keys OR sub field names
                    // Try both approaches to handle different ACF versions/contexts (especially cross-site sync)
                    $row_sub_value = null;

                    // Priority 1: Try by sub field name (normal case)
                    if (!empty($row_sub_key) && isset($row[$row_sub_key])) {
                        $row_sub_value = $row[$row_sub_key];
                    }
                    // Priority 2: Try by field key (cross-site sync may return keys as field keys)
                    elseif (!empty($row_sub_field_key_for_lookup) && isset($row[$row_sub_field_key_for_lookup])) {
                        $row_sub_value = $row[$row_sub_field_key_for_lookup];
                    }

                    if ($row_sub_value === null) {
                        PLGT_Logger::acf_post('Repeater row sub field value not found', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? '',
                            'row_sub_key' => $row_sub_key,
                            'row_sub_field_key' => $row_sub_field_key_for_lookup,
                            'row_index' => $row_index,
                            'row_keys' => implode(', ', array_keys($row)),
                            'row_values_count' => count($row),
                            'post_id' => $post_id
                        ], 'debug');
                        continue; // Skip if value not set
                    }

                    PLGT_Logger::acf_post('Found repeater row sub field value', [
                        'row_sub_field_label' => $row_sub_field['label'] ?? '',
                        'row_sub_key' => $row_sub_key,
                        'row_sub_field_key' => $row_sub_field_key_for_lookup,
                        'row_index' => $row_index,
                        'row_sub_value_type' => gettype($row_sub_value),
                        'row_sub_value_empty' => empty($row_sub_value) ? 'yes' : 'no',
                        'row_sub_value_length' => is_string($row_sub_value) ? strlen($row_sub_value) : null,
                        'row_sub_value_count' => is_array($row_sub_value) ? count($row_sub_value) : null,
                        'post_id' => $post_id
                    ], 'debug');

                    // PRIORITY 1: Get from $row_sub_field directly (already from $sub_fields array, should have all settings)
                    // This is the most reliable source as it comes from the parent repeater's sub_fields
                    $row_sub_pll_state = '';
                    if (isset($row_sub_field['translations']) && $row_sub_field['translations'] !== '') {
                        $row_sub_pll_state = $row_sub_field['translations'];
                    }
                    // PRIORITY 2: Try to get from parent repeater field's sub_fields array (same as $row_sub_field but double-check)
                    elseif (!empty($sub_fields) && is_array($sub_fields)) {
                        foreach ($sub_fields as $parent_sub) {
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
                                $field_post = acf_get_field_post($row_sub_field['key']);
                                // Note: We don't call acf_get_field() on post ID here as it expects field key/name
                                // Field data will be extracted from post_content below
                            }

                            if ($row_sub_field_object && isset($row_sub_field_object['translations']) && $row_sub_field_object['translations'] !== '') {
                                $row_sub_pll_state = $row_sub_field_object['translations'];
                            }
                        }
                    }
                    // PRIORITY 4: Get directly from field definition post (ACF stores field settings in post_content)
                    if (empty($row_sub_pll_state) && isset($row_sub_field['key']) && function_exists('acf_get_field_post')) {
                        $field_post = acf_get_field_post($row_sub_field['key']);
                        if ($field_post instanceof \WP_Post && isset($field_post->ID)) {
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
                    if (!empty($sub_fields) && is_array($sub_fields)) {
                        foreach ($sub_fields as $parent_sub) {
                            if (isset($parent_sub['key']) && $parent_sub['key'] === $row_sub_field['key']) {
                                $parent_sub_field = $parent_sub;
                                break;
                            }
                        }
                    }

                    // Debug: Log field object and pll_state source for text fields
                    if (in_array($row_sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg'])) {
                        // Log full field object keys for debugging
                        $field_object_keys = $row_sub_field_object ? array_keys($row_sub_field_object) : [];
                        $sub_field_keys = array_keys($row_sub_field);

                        // Log all possible sources of translations
                        // Also dump field object keys to see what's available
                        $field_object_has_translations = $row_sub_field_object && isset($row_sub_field_object['translations']);
                        $row_sub_field_has_translations = isset($row_sub_field['translations']);
                        $parent_sub_field_has_translations = $parent_sub_field && isset($parent_sub_field['translations']);

                        // Check ACF options table
                        $option_key = isset($row_sub_field['key']) ? 'field_' . $row_sub_field['key'] . '_translations' : '';
                        $option_value = $option_key ? get_option($option_key, 'NOT_FOUND') : 'NO_KEY';

                        // Check field definition post (ACF stores field settings in post_content)
                        $field_post = isset($row_sub_field['key']) && function_exists('acf_get_field_post') ? acf_get_field_post($row_sub_field['key']) : null;
                        $field_post_content_translations = null;
                        $field_post_meta_translations = null;
                        $field_post_content_keys = null;
                        if ($field_post && isset($field_post->ID)) {
                            // Check post_content (serialized field data)
                            $post_content = $field_post instanceof \WP_Post ? $field_post->post_content : '';
                            if (!empty($post_content)) {
                                // Use acf_maybe_unserialize if available, otherwise fallback to maybe_unserialize
                                if (function_exists('acf_maybe_unserialize')) {
                                    $field_data = acf_maybe_unserialize($post_content);
                                } else {
                                    $field_data = maybe_unserialize($post_content);
                                }

                                if (is_array($field_data)) {
                                    $field_post_content_keys = array_keys($field_data);
                                    // Log first few keys for debugging
                                    $field_post_content_keys_preview = array_slice($field_post_content_keys, 0, 15);
                                    if (isset($field_data['translations'])) {
                                        $field_post_content_translations = $field_data['translations'] !== '' ? $field_data['translations'] : 'empty_string';
                                    }
                                }
                            }
                            // Also check post meta as fallback
                            $field_post_meta_translations = $field_post instanceof \WP_Post ? get_post_meta($field_post->ID, 'translations', true) : null;
                        }

                        PLGT_Logger::acf_post('Debug pll_state for text field', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? '',
                            'row_sub_field_key' => $row_sub_field['key'] ?? '',
                            'row_sub_field_name' => $row_sub_field['name'] ?? '',
                            // Source 1: $row_sub_field directly
                            'row_sub_field_has_translations_key' => $row_sub_field_has_translations ? 'yes' : 'no',
                            'row_sub_field_translations' => $row_sub_field_has_translations ? ($row_sub_field['translations'] !== '' ? $row_sub_field['translations'] : 'empty_string') : 'not_set',
                            // Source 2: parent_sub_field from $sub_fields
                            'parent_sub_field_found' => $parent_sub_field ? 'yes' : 'no',
                            'parent_sub_field_has_translations_key' => $parent_sub_field_has_translations ? 'yes' : 'no',
                            'parent_sub_field_translations' => $parent_sub_field_has_translations ? ($parent_sub_field['translations'] !== '' ? $parent_sub_field['translations'] : 'empty_string') : 'not_set',
                            // Source 3: field object from acf_get_field
                            'field_object_found' => $row_sub_field_object ? 'yes' : 'no',
                            'field_object_keys_count' => count($field_object_keys),
                            'field_object_has_translations_key' => $field_object_has_translations ? 'yes' : 'no',
                            'field_object_translations' => $field_object_has_translations ? ($row_sub_field_object['translations'] !== '' ? $row_sub_field_object['translations'] : 'empty_string') : 'not_set',
                            // Source 4: Field definition post (post_content and post meta)
                            'field_post_id' => ($field_post instanceof \WP_Post && isset($field_post->ID)) ? $field_post->ID : 'not_found',
                            'field_post_content_keys_count' => $field_post_content_keys ? count($field_post_content_keys) : 0,
                            'field_post_content_keys_preview' => isset($field_post_content_keys_preview) ? implode(', ', $field_post_content_keys_preview) : 'none',
                            'field_post_content_has_translations' => $field_post_content_translations !== null ? 'yes' : 'no',
                            'field_post_content_translations' => $field_post_content_translations !== null ? $field_post_content_translations : 'not_set',
                            'field_post_meta_translations' => $field_post_meta_translations !== null && $field_post_meta_translations !== '' ? $field_post_meta_translations : ($field_post_meta_translations === '' ? 'empty_string' : 'not_set'),
                            // Source 5: ACF options table
                            'option_key' => $option_key,
                            'option_value' => $option_value,
                            // Final result
                            'final_pll_state' => $row_sub_pll_state !== '' ? $row_sub_pll_state : 'empty',
                            'row_index' => $row_index,
                            'post_id' => $post_id
                        ], 'debug');

                        // WARNING: If field doesn't have translations setting, it means field hasn't been saved with this setting in ACF admin
                        if (empty($row_sub_pll_state) && $field_post && isset($field_post->ID)) {
                            PLGT_Logger::acf_post('WARNING: Field missing translations setting', [
                                'field_label' => $row_sub_field['label'] ?? '',
                                'field_name' => $row_sub_field['name'] ?? '',
                                'field_key' => $row_sub_field['key'] ?? '',
                                'field_type' => $row_sub_field['type'] ?? '',
                                'field_post_id' => $field_post instanceof \WP_Post && isset($field_post->ID) ? $field_post->ID : 'not_found',
                                'field_post_content_keys' => $field_post_content_keys_preview ?? 'N/A',
                                'message' => 'Field does not have "translations" setting in post_content. Please open this field in ACF admin, set "Translations" = "Copy once" (or desired setting), and save the field group.',
                                'row_index' => $row_index,
                                'post_id' => $post_id
                            ], 'warning');
                        }
                    }

                    PLGT_Logger::acf_post('Processing repeater row sub field', [
                        'row_sub_field_label' => $row_sub_field['label'] ?? '',
                        'row_sub_field_type' => $row_sub_field['type'],
                        'row_sub_field_key' => $row_sub_field_key,
                        'row_sub_pll_state' => $row_sub_pll_state,
                        'row_index' => $row_index,
                        'value_type' => gettype($row_sub_value),
                        'value_length' => is_string($row_sub_value) ? strlen($row_sub_value) : null,
                        'value_count' => is_array($row_sub_value) ? count($row_sub_value) : null,
                        'value_empty' => empty($row_sub_value) ? 'yes' : 'no',
                        'original_lang' => $original_lang ?: 'null',
                        'new_lang' => $new_lang ?: 'null',
                        'post_id' => $post_id
                    ], 'debug');

                    // RULE 2: Use separate if statements instead of elseif chain
                    // For relationship/taxonomy fields, delegate to relationship handler
                    if (in_array($row_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                        // Get sub field object for handler
                        $row_sub_field_object = acf_get_field($row_sub_field['key']);
                        if (!$row_sub_field_object && isset($row_sub_field['name'])) {
                            $row_sub_field_object = acf_get_field($row_sub_field['name']);
                        }

                        // Delegate to relationship handler (business logic)
                        Group_Relationship_Handler::handle_repeater_row_sub_field(
                            $post_id,
                            $row_sub_field,
                            $row_sub_field_key,
                            $row_sub_value,
                            $row_sub_field_object,
                            $original_id,
                            $original_lang,
                            $new_lang,
                            $row_index
                        );
                    }

                    // DEBUG: After relationship handler
                    PLGT_Logger::acf_post('AFTER RELATIONSHIP HANDLER', [
                        'field_name' => $field_name,
                        'row_index' => $row_index,
                        'sub_field_name' => $row_sub_field['name'] ?? '',
                        'sub_field_type' => $row_sub_field['type'] ?? '',
                        'post_id' => $post_id
                    ], 'debug');

                    // DEBUG: Before translation logic
                    PLGT_Logger::acf_post('BEFORE TRANSLATION LOGIC', [
                        'row_sub_field_label' => $row_sub_field['label'] ?? '',
                        'row_sub_field_type' => $row_sub_field['type'],
                        'row_index' => $row_index,
                        'post_id' => $post_id
                    ], 'debug');

                    // Handle text/wysiwyg fields translation
                    PLGT_Logger::acf_post('CHECKING TRANSLATION CONDITION', [
                        'row_sub_field_label' => $row_sub_field['label'] ?? '',
                        'row_sub_field_type' => $row_sub_field['type'],
                        'row_sub_pll_state' => $row_sub_pll_state,
                        'pll_state_check' => $row_sub_pll_state === 'translate' ? 'PASS' : 'FAIL',
                        'type_check' => in_array($row_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) ? 'PASS' : 'FAIL',
                        'value_check' => !empty($row_sub_value) ? 'PASS' : 'FAIL',
                        'row_sub_value_type' => gettype($row_sub_value),
                        'row_sub_value_length' => is_string($row_sub_value) ? strlen($row_sub_value) : null,
                        'row_sub_value_count' => is_array($row_sub_value) ? count($row_sub_value) : null,
                        'row_index' => $row_index,
                        'post_id' => $post_id
                    ], 'debug');

                    if ($row_sub_pll_state === 'translate' && in_array($row_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) && !empty($row_sub_value)) {
                        PLGT_Logger::acf_post('ABOUT TO TRANSLATE repeater row text field', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? '',
                            'row_sub_field_type' => $row_sub_field['type'],
                            'row_sub_pll_state' => $row_sub_pll_state,
                            'row_index' => $row_index,
                            'original_value_length' => is_string($row_sub_value) ? strlen($row_sub_value) : null,
                            'original_lang' => $original_lang,
                            'new_lang' => $new_lang,
                            'post_id' => $post_id
                        ], 'debug');

                        PLGT_Logger::acf_post('Translating repeater row text field', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? '',
                            'row_sub_field_type' => $row_sub_field['type'],
                            'row_index' => $row_index,
                            'original_value_length' => is_string($row_sub_value) ? strlen($row_sub_value) : null,
                            'original_lang' => $original_lang,
                            'new_lang' => $new_lang,
                            'post_id' => $post_id
                        ], 'debug');

                        // Call GPT translation
                        $translated_text = null;
                        try {
                            $translated_text = PLGT_GPT_API_Handler::gpt_translate($row_sub_value, $original_lang, $new_lang);

                            if ($translated_text && $translated_text !== $row_sub_value) {
                                $row_sub_value = $translated_text;
                                PLGT_Logger::acf_post('Translated repeater row text field', [
                                    'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                    'row_index' => $row_index,
                                    'translated_value_length' => is_string($translated_text) ? strlen($translated_text) : null,
                                    'post_id' => $post_id
                                ], 'debug');
                            } else {
                                PLGT_Logger::acf_post('Repeater row text field translation failed or unchanged', [
                                    'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                    'row_index' => $row_index,
                                    'post_id' => $post_id
                                ], 'debug');
                            }
                        } catch (\Exception $e) {
                            PLGT_Logger::acf_post('Repeater row text field translation error', [
                                'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                'row_index' => $row_index,
                                'error' => $e->getMessage(),
                                'post_id' => $post_id
                            ], 'error');
                        }

                        // Process WYSIWYG images in repeater rows
                        if ($row_sub_pll_state === 'translate' && in_array($row_sub_field['type'], ['wysiwyg', 'editor']) && !empty($row_sub_value) && is_string($row_sub_value)) {
                            try {
                                $processed_value = \PLGT_GPT_API_Handler::process_wysiwyg_images($row_sub_value, $post_id);
                                if ($processed_value !== $row_sub_value) {
                                    $row_sub_value = $processed_value;
                                    PLGT_Logger::acf_post('Processed WYSIWYG images in repeater row', [
                                        'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                        'row_index' => $row_index,
                                        'post_id' => $post_id
                                    ], 'debug');
                                }
                            } catch (\Exception $e) {
                                PLGT_Logger::acf_post('WYSIWYG image processing error in repeater row', [
                                    'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                    'row_index' => $row_index,
                                    'error' => $e->getMessage(),
                                    'post_id' => $post_id
                                ], 'error');
                            }
                        }
                    }

                    // CRITICAL: Update $row array with processed value so it gets saved to meta
                    if ($row_sub_pll_state === 'translate' && in_array($row_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor'])) {
                        $row[$row_sub_key] = $row_sub_value;
                    }

                    // Handle media fields in repeater rows for cross-site sync
                    if ($original_id === $post_id && in_array($row_sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
                        // Normalize to proper DB storage format (ACF compliant)
                        $normalized_value = self::normalize_media_value($row_sub_value, $row_sub_field['type']);

                        // For cross-site sync, download missing attachments
                        if (in_array($row_sub_field['type'], ['image', 'file']) && $normalized_value) {
                            $attachment_exists = get_post($normalized_value);
                            if (!$attachment_exists || $attachment_exists->post_type !== 'attachment') {
                                $source_url = null;
                                if (is_array($row_sub_value) && isset($row_sub_value['url'])) {
                                    $source_url = $row_sub_value['url'];
                                }

                                if ($source_url) {
                                    PLGT_Logger::acf_post('Repeater attachment not found in target site, attempting to download', [
                                        'attachment_id' => $normalized_value,
                                        'source_url' => $source_url,
                                        'row_sub_field_type' => $row_sub_field['type'],
                                        'post_id' => $post_id
                                    ], 'debug');

                                    // Get current blocker state before disabling
                                    $current_original_lang = PLGT_ACF_Post_Blocker_Manager::get_current_original_lang();
                                    $current_target_post_id = PLGT_ACF_Post_Blocker_Manager::get_current_target_post_id();
                                    $new_attachment_id = self::download_and_create_attachment($source_url, $post_id, $current_original_lang, $current_target_post_id);
                                    if ($new_attachment_id) {
                                        $normalized_value = $new_attachment_id;
                                        PLGT_Logger::acf_post('Successfully downloaded and created new repeater attachment', [
                                            'old_attachment_id' => $row_sub_value['id'] ?? null,
                                            'new_attachment_id' => $normalized_value,
                                            'source_url' => $source_url,
                                            'post_id' => $post_id
                                        ], 'debug');
                                    } else {
                                        PLGT_Logger::acf_post('Failed to download repeater attachment', [
                                            'source_url' => $source_url,
                                            'post_id' => $post_id
                                        ], 'error');
                                    }
                                }
                            }
                        }

                        // For gallery fields in repeater, handle missing attachments
                        if ($row_sub_field['type'] === 'gallery' && is_array($normalized_value)) {
                            foreach ($normalized_value as $index => $attachment_id) {
                                $attachment_exists = get_post($attachment_id);
                                if (!$attachment_exists || $attachment_exists->post_type !== 'attachment') {
                                    PLGT_Logger::acf_post('Gallery attachment in repeater not found in target site', [
                                        'attachment_id' => $attachment_id,
                                        'index' => $index,
                                        'post_id' => $post_id
                                    ], 'debug');
                                    // Gallery attachments should be handled at main post level
                                }
                            }
                        }

                        // Update the repeater row with normalized value
                        $row[$row_sub_key] = $normalized_value;

                        PLGT_Logger::acf_post('Normalized repeater row media field for cross-site sync', [
                            'row_sub_field_label' => $row_sub_field['label'] ?? $row_sub_key,
                            'row_sub_field_type' => $row_sub_field['type'],
                            'normalized_value' => $normalized_value,
                            'post_id' => $post_id
                        ], 'debug');
                    }

                    // Basic field update - save as-is for now
                    $row_sub_key = $row_sub_field['name'] ?? '';
                    $row_sub_field_key = $field_name . '_' . $row_index . '_' . $row_sub_key;

                    // Get value from row
                    $row_sub_value = null;
                    PLGT_Logger::acf_post('DEBUG: Getting repeater row sub value', [
                        'row_sub_field_name' => $row_sub_key,
                        'row_sub_field_key' => $row_sub_field['key'],
                        'row_keys' => array_keys($row),
                        'row_index' => $row_index,
                        'post_id' => $post_id
                    ], 'debug');

                    // First try by field name (preferred)
                    if (isset($row[$row_sub_key])) {
                        $row_sub_value = $row[$row_sub_key];
                        PLGT_Logger::acf_post('Found repeater row sub value by name', [
                            'row_sub_field_name' => $row_sub_key,
                            'row_index' => $row_index,
                            'post_id' => $post_id
                        ], 'debug');
                    }
                    // Then try by field key (fallback for when data uses field keys)
                    elseif (isset($row[$row_sub_field['key']])) {
                        $row_sub_value = $row[$row_sub_field['key']];
                        PLGT_Logger::acf_post('Using field key to get repeater row sub value', [
                            'row_sub_field_name' => $row_sub_key,
                            'row_sub_field_key' => $row_sub_field['key'],
                            'row_index' => $row_index,
                            'post_id' => $post_id
                        ], 'debug');
                    }
                    else {
                        PLGT_Logger::acf_post('Could not find repeater row sub value', [
                            'row_sub_field_name' => $row_sub_key,
                            'row_sub_field_key' => $row_sub_field['key'],
                            'row_keys' => array_keys($row),
                            'row_index' => $row_index,
                            'post_id' => $post_id
                        ], 'warning');
                    }

                    if ($row_sub_value !== null) {
                        // CRITICAL: Normalize media field values before saving to DB
                        // ACF internals require image/file to be stored as ID, gallery as array of IDs
                        if (in_array($row_sub_field['type'], ['image', 'file', 'gallery', 'link'])) {
                            $original_row_sub_value = $row_sub_value;
                            $row_sub_value = self::normalize_media_value($row_sub_value, $row_sub_field['type']);

                            if ($row_sub_value !== $original_row_sub_value) {
                                PLGT_Logger::acf_post('Normalized repeater row media field', [
                                    'row_sub_field_label' => $row_sub_field['label'] ?? '',
                                    'row_sub_field_type' => $row_sub_field['type'],
                                    'row_index' => $row_index,
                                    'original_value_type' => gettype($original_row_sub_value),
                                    'normalized_value_type' => gettype($row_sub_value),
                                    'normalized_value' => is_array($row_sub_value) ? 'array(' . count($row_sub_value) . ')' : (is_numeric($row_sub_value) ? 'ID=' . $row_sub_value : $row_sub_value),
                                    'post_id' => $post_id
                                ], 'debug');
                            }
                        }

                        // Handle media fields in repeater rows for cross-site sync
                        if ($original_id === $post_id && in_array($row_sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
                            // Extract attachment ID from value
                            $attachment_id = null;
                            if (is_numeric($row_sub_value)) {
                                $attachment_id = $row_sub_value;
                            } elseif (is_array($row_sub_value) && isset($row_sub_value['id'])) {
                                $attachment_id = $row_sub_value['id'];
                            }

                            if ($attachment_id && is_numeric($attachment_id)) {
                                update_post_meta($post_id, $row_sub_field_key, $attachment_id);
                                PLGT_Logger::acf_post('Refreshed repeater row media field in cross-site sync', [
                                    'field_key' => $row_sub_field_key,
                                    'attachment_id' => $attachment_id
                                ], 'debug');
                            } else {
                                update_post_meta($post_id, $row_sub_field_key, $row_sub_value);
                            }
                        } else {
                            update_post_meta($post_id, $row_sub_field_key, $row_sub_value);
                        }

                        update_post_meta($post_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                    }
                }
            }
        }

        PLGT_Logger::acf_post('Successfully updated repeater directly to post_meta', [
            'field_label' => $field_label,
            'field_name' => $field_name,
            'post_id' => $post_id
        ], 'info');
    }

    /**
     * Download and create attachment from URL
     *
     * @param string $url Source URL
     * @param int $post_id Post ID to attach to
     * @return int|false Attachment ID or false on failure
     */
    private static function download_and_create_attachment($url, $post_id, $original_lang = null, $target_post_id = null)
    {
        if (empty($url)) {
            return false;
        }

        // Validate and sanitize URL
        $url = trim($url);
        $url = esc_url_raw($url);

        // Validate URL format
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            PLGT_Logger::acf_post('Invalid URL format for attachment download', [
                'url' => $url,
                'post_id' => $post_id
            ], 'warning');
            return false;
        }

        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        // Check if already exists
        $existing_id = self::find_existing_attachment($url);
        if ($existing_id) {
            PLGT_Logger::acf_post('Attachment already exists, reusing', [
                'url' => $url,
                'existing_attachment_id' => $existing_id,
                'post_id' => $post_id
            ], 'debug');
            return $existing_id;
        }

        // Download and import
        PLGT_Logger::acf_post('Downloading attachment from URL', [
            'url' => $url,
            'post_id' => $post_id
        ], 'info');

        // Extract filename from URL
        $url_path = parse_url($url, PHP_URL_PATH);
        $file_name = '';
        if (is_string($url_path) && '' !== $url_path) {
            $file_name = basename($url_path);
        }
        if (!$file_name) {
            $file_name = md5($url);
        }

        $url = \plgt_is_safe_remote_media_url($url);
        if (!$url) {
            PLGT_Logger::acf_post('Blocked unsafe repeater media URL', [
                'post_id' => $post_id,
                'original_lang' => $original_lang,
                'target_post_id' => $target_post_id
            ], 'warning');
            return false;
        }

        PLGT_Logger::acf_post('Starting download from source URL', [
            'url' => $url,
            'post_id' => $post_id,
            'original_lang' => $original_lang,
            'target_post_id' => $target_post_id
        ], 'info');

        $response = wp_remote_get($url, [
            'timeout' => 60,
            'redirection' => 5,
            'httpversion' => '1.1',
            'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . get_bloginfo('url'),
            'headers' => [
                'Accept' => 'image/*,*/*',
            ],
        ]);

        if (is_wp_error($response)) {
            PLGT_Logger::acf_post('Failed to download file via wp_remote_get', [
                'url' => $url,
                'error' => $response->get_error_message(),
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            PLGT_Logger::acf_post('HTTP download failed with status code', [
                'url' => $url,
                'response_code' => $response_code,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        $file_content = wp_remote_retrieve_body($response);
        if (empty($file_content)) {
            PLGT_Logger::acf_post('Downloaded file is empty', [
                'url' => $url,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        // Save content to temporary file
        $tmp_file = wp_tempnam();
        if (!$tmp_file) {
            PLGT_Logger::acf_post('Failed to create temporary file', [
                'url' => $url,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        if (file_put_contents($tmp_file, $file_content) === false) {
            PLGT_Logger::acf_post('Failed to write content to temporary file', [
                'url' => $url,
                'tmp_file' => $tmp_file,
                'post_id' => $post_id
            ], 'error');
            @unlink($tmp_file);
            return false;
        }

        PLGT_Logger::acf_post('Successfully downloaded file via HTTP', [
            'url' => $url,
            'tmp_file' => $tmp_file,
            'file_size' => strlen($file_content),
            'post_id' => $post_id
        ], 'info');

        if (!$tmp_file || !file_exists($tmp_file)) {
            PLGT_Logger::acf_post('Failed to create or write to temporary file', [
                'url' => $url,
                'tmp_file' => $tmp_file,
                'file_exists' => $tmp_file ? file_exists($tmp_file) : false,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        // Prepare file array
        $file_array = [
            'name' => $file_name,
            'type' => wp_get_image_mime($tmp_file),
            'tmp_name' => $tmp_file,
            'error' => 0,
            'size' => filesize($tmp_file)
        ];

        // Temporarily disable post meta blocker for attachment creation
        // This allows media_handle_sideload to properly generate thumbnails and metadata
        $was_blocking = PLGT_ACF_Post_Blocker_Manager::is_translating();
        if ($was_blocking) {
            // Temporarily remove the post meta update blocker that interferes with attachment creation
            remove_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);
            remove_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);
        }

        // Upload and attach
        $attachment_id = media_handle_sideload($file_array, $post_id);

        // Re-enable blocker after attachment creation
        if ($was_blocking) {
            // Re-add the post meta update blocker
            add_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);
            add_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);
        }

        if (is_wp_error($attachment_id)) {
            PLGT_Logger::acf_post('Failed to create attachment', [
                'url' => $url,
                'error' => $attachment_id->get_error_message(),
                'post_id' => $post_id
            ], 'error');

            // Clean up temp file
            @unlink($tmp_file);
            return false;
        }

        PLGT_Logger::acf_post('Successfully created attachment', [
            'url' => $url,
            'attachment_id' => $attachment_id,
            'post_id' => $post_id
        ], 'info');

        // Store source URL for future reference
        update_post_meta($attachment_id, '_source_url', $url);

        return $attachment_id;
    }

    /**
     * Find existing attachment by source URL
     *
     * @param string $url Source URL
     * @return int|false Attachment ID or false
     */
    private static function find_existing_attachment($url)
    {
        global $wpdb;

        // Check by source URL meta
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_source_url' AND meta_value = %s LIMIT 1",
            $url
        ));

        if ($attachment_id) {
            return (int) $attachment_id;
        }

        // Check by attachment URL
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_type = 'attachment' LIMIT 1",
            $url
        ));

        if ($attachment_id) {
            return (int) $attachment_id;
        }

        return false;
    }
}