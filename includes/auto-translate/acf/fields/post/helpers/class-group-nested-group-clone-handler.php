<?php

/**
 * ACF Post Group Nested Group/Clone Handler
 * Handles nested group/clone sub fields recursively within group fields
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
class Group_Nested_Group_Clone_Handler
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
     * Handle nested group/clone sub field recursively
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
        PLGT_Logger::acf_post("Processing nested group/clone sub field '{$nested_sub_field['label']}' recursively", [
            'nested_sub_field_label' => $nested_sub_field['label'],
            'post_id' => $post_id
        ], 'debug');
        // Update main nested group/clone field value
        acf_update_value($nested_sub_value, $post_id, $nested_sub_field_object);
        // RULE 11: update_post_meta required for field reference meta (_field_name)
        update_post_meta($post_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);

        // Get nested group sub fields (group has sub_fields, clone can have sub_fields or clone_fields)
        $nested_group_sub_fields = isset($nested_sub_field['sub_fields']) ? $nested_sub_field['sub_fields'] : (isset($nested_sub_field['clone_fields']) ? $nested_sub_field['clone_fields'] : []);

        PLGT_Logger::acf_post("Updating nested group sub fields for '{$nested_sub_field['label']}'", [
            'nested_sub_field_label' => $nested_sub_field['label'],
            'nested_group_sub_fields_count' => count($nested_group_sub_fields),
            'post_id' => $post_id
        ], 'debug');

        // Recursively update each nested group sub field using Collection
        Collection::get_processable_sub_fields($nested_group_sub_fields)
            ->each(function ($nested_group_sub_field) use ($nested_sub_field_key, $nested_sub_value, $post_id, $original_id, $original_lang, $new_lang) {
                $nested_group_sub_key = $nested_group_sub_field['name'];
                // RULE 14: Use Meta_Key_Builder instead of inline concatenation
                $nested_group_sub_field_key = Meta_Key_Builder::build_nested_group_sub_field_key($nested_sub_field_key, $nested_group_sub_key);

                if (!isset($nested_sub_value[$nested_group_sub_key])) {
                    return; // Skip if value not set
                }

                $nested_group_sub_value = $nested_sub_value[$nested_group_sub_key];
                $nested_group_sub_field_object = acf_get_field($nested_group_sub_field['key']);

                if (!$nested_group_sub_field_object) {
                    return;
                }

                // Log all nested group sub fields for debugging
                $nested_group_sub_pll_state = isset($nested_group_sub_field['translations']) ? $nested_group_sub_field['translations'] : '';
                $nested_group_value_preview = '';
                if (is_string($nested_group_sub_value)) {
                    $nested_group_value_preview = strlen($nested_group_sub_value) > 100 ? substr($nested_group_sub_value, 0, 100) . '...' : $nested_group_sub_value;
                } elseif (is_array($nested_group_sub_value)) {
                    $nested_group_value_preview = 'array(' . count($nested_group_sub_value) . ' items)';
                } elseif (is_numeric($nested_group_sub_value)) {
                    $nested_group_value_preview = 'numeric: ' . $nested_group_sub_value;
                } else {
                    $nested_group_value_preview = gettype($nested_group_sub_value);
                }

                PLGT_Logger::acf_post('Processing nested group sub field', [
                    'nested_group_sub_field_label' => $nested_group_sub_field['label'] ?? '',
                    'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                    'nested_group_sub_field_key' => $nested_group_sub_field_key,
                    'nested_group_sub_pll_state' => $nested_group_sub_pll_state,
                    'value_preview' => $nested_group_value_preview,
                    'value_empty' => empty($nested_group_sub_value) ? 'yes' : 'no',
                    'original_lang' => $original_lang ?: 'null',
                    'new_lang' => $new_lang ?: 'null',
                    'post_id' => $post_id
                ], 'debug');

                // Log the value being updated for text/textarea fields to verify translation
                if (in_array($nested_group_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($nested_group_sub_value) && !empty($nested_group_sub_value)) {
                    $value_preview = strlen($nested_group_sub_value) > 100 ? substr($nested_group_sub_value, 0, 100) . '...' : $nested_group_sub_value;
                    PLGT_Logger::acf_post("Updating nested group sub field '{$nested_group_sub_field['label']}' with translated value", [
                        'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                        'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                        'value_preview' => $value_preview,
                        'post_id' => $post_id
                    ], 'debug');
                }

                // For relationship/taxonomy fields, try to link to translation first
                if (in_array($nested_group_sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                    // Get original value from original post
                    $nested_group_sub_original_value = null;
                    if ($original_id) {
                        $nested_group_sub_original_value = get_post_meta($original_id, $nested_group_sub_field_key, true);
                        if (empty($nested_group_sub_original_value) && function_exists('get_field')) {
                            $nested_group_sub_original_value = get_field($nested_group_sub_field_key, $original_id);
                        }
                    }

                    // Try to link to translation if original value exists and we have language info
                    $final_nested_group_sub_value = $nested_group_sub_value;
                    if (!empty($nested_group_sub_original_value) && $original_lang && $new_lang) {
                        if (in_array($nested_group_sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                            $original_value_log = \PLGT_ACF_Field_Helpers::format_relationship_value_for_log($nested_group_sub_original_value);
                            PLGT_Logger::acf_post("Attempting to link relationship nested group sub field '{$nested_group_sub_field['label']}' from original post", [
                                'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                'original_value' => $original_value_log,
                                'target_lang' => $new_lang,
                                'post_id' => $post_id
                            ], 'debug');
                            $linked_value = \PLGT_ACF_Field_Helpers::link_relationship_field($nested_group_sub_original_value, $nested_group_sub_field, $new_lang);
                            if ($linked_value !== null) {
                                $final_nested_group_sub_value = \PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $nested_group_sub_field);
                                $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_nested_group_sub_value);
                                PLGT_Logger::acf_post("Linked relationship nested group sub field '{$nested_group_sub_field['label']}' to translation", [
                                    'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                    'saving_value' => $saving_value_log,
                                    'post_id' => $post_id
                                ], 'debug');
                            } else {
                                // No translation found, use original value converted to ID format
                                $final_nested_group_sub_value = \PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($nested_group_sub_original_value, $nested_group_sub_field);
                                $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_nested_group_sub_value);
                                PLGT_Logger::acf_post("No translation found for relationship nested group sub field '{$nested_group_sub_field['label']}', copying from main language", [
                                    'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                    'saving_value' => $saving_value_log,
                                    'post_id' => $post_id
                                ], 'debug');
                            }
                        } elseif ($nested_group_sub_field['type'] === 'taxonomy') {
                            $original_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($nested_group_sub_original_value);
                            PLGT_Logger::acf_post("Attempting to link taxonomy nested group sub field '{$nested_group_sub_field['label']}' from original post", [
                                'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                'original_value' => $original_value_log,
                                'target_lang' => $new_lang,
                                'post_id' => $post_id
                            ], 'debug');
                            $linked_value = \PLGT_ACF_Field_Helpers::link_taxonomy_field($nested_group_sub_original_value, $nested_group_sub_field, $new_lang);
                            if ($linked_value !== null) {
                                $final_nested_group_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($linked_value);
                                $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_nested_group_sub_value);
                                PLGT_Logger::acf_post("Linked taxonomy nested group sub field '{$nested_group_sub_field['label']}' to translation", [
                                    'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                    'saving_value' => $saving_value_log,
                                    'post_id' => $post_id
                                ], 'debug');
                            } else {
                                // No translation found, use original value converted to term_id format
                                $final_nested_group_sub_value = \PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($nested_group_sub_original_value);
                                $saving_value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_nested_group_sub_value);
                                PLGT_Logger::acf_post("No translation found for taxonomy nested group sub field '{$nested_group_sub_field['label']}', copying from main language", [
                                    'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                    'saving_value' => $saving_value_log,
                                    'post_id' => $post_id
                                ], 'debug');
                            }
                        }
                    }

                    $value_log = \PLGT_ACF_Field_Helpers::format_value_for_log($final_nested_group_sub_value);
                    PLGT_Logger::acf_post("Updating relationship/taxonomy nested group sub field '{$nested_group_sub_field['label']}'", [
                        'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                        'value' => $value_log,
                        'post_id' => $post_id
                    ], 'debug');
                    acf_update_value($final_nested_group_sub_value, $post_id, $nested_group_sub_field_object);
                    // RULE 11: update_post_meta required for field reference meta (_field_name)
                    update_post_meta($post_id, '_' . $nested_group_sub_field_key, $nested_group_sub_field['key']);
                }
                // Update nested group sub field
                elseif (in_array($nested_group_sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
                    // CRITICAL: Normalize nested group media field values before saving to DB
                    // ACF internals require image/file to be stored as ID, gallery as array of IDs
                    $original_value = $nested_group_sub_value;
                    $nested_group_sub_value = self::normalize_media_value($nested_group_sub_value, $nested_group_sub_field['type']);

                    if ($nested_group_sub_value !== $original_value) {
                        PLGT_Logger::acf_post("Normalized nested group media field '{$nested_group_sub_field['label']}'", [
                            'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                            'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                            'original_value_type' => gettype($original_value),
                            'normalized_value_type' => gettype($nested_group_sub_value),
                            'normalized_value' => is_array($nested_group_sub_value) ? 'array(' . count($nested_group_sub_value) . ')' : (is_numeric($nested_group_sub_value) ? 'ID=' . $nested_group_sub_value : $nested_group_sub_value),
                            'post_id' => $post_id
                        ], 'debug');
                    }

                    // For media fields, use acf_update_value with normalized value
                    acf_update_value($nested_group_sub_value, $post_id, $nested_group_sub_field_object);
                    // RULE 11: update_post_meta required for field reference meta (_field_name)
                    update_post_meta($post_id, '_' . $nested_group_sub_field_key, $nested_group_sub_field['key']);
                } else {
                    // Handle nested structures recursively (group in group, repeater in group, etc.)
                    if (($nested_group_sub_field['type'] === 'group' || $nested_group_sub_field['type'] === 'clone') && is_array($nested_group_sub_value)) {
                        // Recursively handle nested group/clone sub field
                        $nested_group_sub_field_object = acf_get_field($nested_group_sub_field['key']);
                        self::handle($post_id, $nested_group_sub_field, $nested_group_sub_field_key, $nested_group_sub_value, $nested_group_sub_field_object, $original_id, $original_lang, $new_lang);
                    } elseif ($nested_group_sub_field['type'] === 'repeater' && is_array($nested_group_sub_value)) {
                        // Recursively handle nested repeater sub field
                        $nested_group_sub_field_object = acf_get_field($nested_group_sub_field['key']);
                        Group_Nested_Repeater_Handler::handle($post_id, $nested_group_sub_field, $nested_group_sub_field_key, $nested_group_sub_value, $nested_group_sub_field_object, $original_id, $original_lang, $new_lang);
                    } else {
                        // For text/textarea/wysiwyg fields, translate based on pll_state
                        $nested_group_sub_pll_state = isset($nested_group_sub_field['translations']) ? $nested_group_sub_field['translations'] : '';
                        $value_to_save = $nested_group_sub_value;

                        // Translate if pll_state is empty (default) or translate/translate_once
                        // For nested subfields in groups: translate even if copy_once (user requested this behavior)
                        $should_translate = false;
                        if (in_array($nested_group_sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($nested_group_sub_value) && $original_lang && $new_lang) {
                            // Skip translation only for copy/sync states, but allow copy_once for nested fields
                            if (in_array($nested_group_sub_pll_state, ['copy', 'sync'])) {
                                $should_translate = false;
                            } elseif (empty($nested_group_sub_pll_state)) {
                                // Default behavior: translate text fields when pll_state is empty
                                $should_translate = true;
                            } elseif (in_array($nested_group_sub_pll_state, ['translate', 'translate_once'])) {
                                // Explicit translate setting: always translate
                                $should_translate = true;
                            } elseif ($nested_group_sub_pll_state === 'copy_once') {
                                // For nested subfields: translate even if copy_once (user requested this behavior)
                                $should_translate = true;
                            }
                        }

                        if ($should_translate) {
                            PLGT_Logger::acf_post("Translating nested group sub field '{$nested_group_sub_field['label']}'", [
                                'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                                'nested_group_sub_pll_state' => $nested_group_sub_pll_state,
                                'original_lang' => $original_lang,
                                'new_lang' => $new_lang,
                                'value_preview' => is_string($nested_group_sub_value) && strlen($nested_group_sub_value) > 100 ? substr($nested_group_sub_value, 0, 100) . '...' : $nested_group_sub_value,
                                'post_id' => $post_id
                            ], 'debug');

                            if (in_array($nested_group_sub_field['type'], ['editor', 'wysiwyg'])) {
                                $value_to_save = \PLGT_GPT_API_Handler::translate_editor($nested_group_sub_value, $original_lang, $new_lang, $post_id);
                            } elseif (in_array($nested_group_sub_field['type'], ['text', 'textarea'])) {
                                $value_to_save = \PLGT_GPT_API_Handler::gpt_translate($nested_group_sub_value, $original_lang, $new_lang);
                            }

                            PLGT_Logger::acf_post("Translated nested group sub field '{$nested_group_sub_field['label']}'", [
                                'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                                'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                                'translated_preview' => is_string($value_to_save) && strlen($value_to_save) > 100 ? substr($value_to_save, 0, 100) . '...' : $value_to_save,
                                'post_id' => $post_id
                            ], 'debug');
                        }

                        // RULE 11: update_post_meta required for nested group sub-fields (ACF stores these directly)
                        update_post_meta($post_id, $nested_group_sub_field_key, $value_to_save);
                        update_post_meta($post_id, '_' . $nested_group_sub_field_key, $nested_group_sub_field['key']);
                    }
                }
                PLGT_Logger::acf_post("Updated nested group sub field '{$nested_group_sub_field['label']}'", [
                    'nested_group_sub_field_label' => $nested_group_sub_field['label'],
                    'nested_group_sub_field_type' => $nested_group_sub_field['type'],
                    'nested_group_sub_field_key' => $nested_group_sub_field_key,
                    'post_id' => $post_id
                ], 'debug');
            });
    }
}
