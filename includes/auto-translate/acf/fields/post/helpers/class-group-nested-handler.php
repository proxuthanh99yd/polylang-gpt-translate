<?php

/**
 * ACF Post Group Nested Handler
 * Handles nested group/clone fields within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Meta_Key_Builder;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Sub_Field_Context;
use PLGT\PLGT_Logger;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Nested_Media_Handler;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Nested_Group_Clone_Handler;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Nested_Repeater_Handler;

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
class Group_Nested_Handler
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
     * Handle nested group/clone sub field
     * 
     * @param Sub_Field_Context $context Context object containing all parameters
     */
    public static function handle_nested_sub_field(Sub_Field_Context $context)
    {
        if (($context->sub_field['type'] === 'group' || $context->sub_field['type'] === 'clone') && is_array($context->sub_value)) {
            PLGT_Logger::acf_post("Entering group/clone sub field update block for '{$context->sub_field_label}'", [
                'sub_field_label' => $context->sub_field_label,
                'sub_field_type' => $context->sub_field['type'],
                'sub_value_keys' => implode(', ', array_keys($context->sub_value)),
                'sub_value_preview' => json_encode(array_slice($context->sub_value, 0, 2)),
                'post_id' => $context->post_id
            ], 'debug');
            // Update main group/clone field value
            acf_update_value($context->sub_value, $context->post_id, $context->sub_field_object);
            update_post_meta($context->post_id, '_' . $context->sub_field_key, $context->sub_field['key']);

            // Get nested sub fields (group has sub_fields, clone can have sub_fields or clone_fields)
            $nested_sub_fields = isset($context->sub_field['sub_fields']) ? $context->sub_field['sub_fields'] : (isset($context->sub_field['clone_fields']) ? $context->sub_field['clone_fields'] : []);

            // Note: $context->is_seamless refers to the parent clone field, not the current sub field
            // For nested sub fields within a group/clone sub field, they are always stored with prefix: sub_field_key_nested_sub_key
            // The seamless setting only affects how the immediate sub field of the clone is stored
            PLGT_Logger::acf_post("Updating nested sub fields for '{$context->sub_field_label}'", [
                'sub_field_label' => $context->sub_field_label,
                'nested_sub_fields_count' => count($nested_sub_fields),
                'post_id' => $context->post_id
            ], 'debug');

            // Update each nested sub field using Collection
            Collection::get_processable_sub_fields($nested_sub_fields)
                ->each(function ($nested_sub_field) use ($context) {
                    $nested_sub_key = $nested_sub_field['name'];

                    // RULE 14: Use Meta_Key_Builder instead of inline concatenation
                    $nested_sub_field_key = Meta_Key_Builder::build_nested_group_sub_field_key($context->sub_field_key, $nested_sub_key);

                    PLGT_Logger::acf_post("Processing nested sub field '{$nested_sub_field['label']}'", [
                        'nested_sub_field_label' => $nested_sub_field['label'],
                        'nested_sub_field_type' => $nested_sub_field['type'],
                        'nested_sub_key' => $nested_sub_key,
                        'nested_sub_field_key' => $nested_sub_field_key,
                        'post_id' => $context->post_id
                    ], 'debug');

                    // CRITICAL FIX: In cross-site sync, nested subfield values may be stored with field keys OR field names
                    // Try multiple approaches to find the nested subfield value
                    $nested_sub_value = null;

                    // Priority 1: Try by nested sub field name (normal case)
                    if (isset($context->sub_value[$nested_sub_key])) {
                        $nested_sub_value = $context->sub_value[$nested_sub_key];
                    }
                    // Priority 2: Try by nested sub field key (cross-site sync case)
                    elseif (isset($context->sub_value[$nested_sub_field['key']])) {
                        $nested_sub_value = $context->sub_value[$nested_sub_field['key']];
                    }
                    // Priority 3: Fallback to get_field for seamless clones or when value not found in array
                    elseif ($context->is_seamless) {
                        $nested_sub_value = get_field($nested_sub_field_key, $context->post_id);
                    }

                    // Log nested sub field value for debugging
                    if ($nested_sub_field['type'] === 'image' || $nested_sub_field['type'] === 'link') {
                        $value_preview = '';
                        if (is_array($nested_sub_value)) {
                            $value_preview = 'array(' . count($nested_sub_value) . ' items)';
                            if (isset($nested_sub_value['ID'])) {
                                $value_preview .= ', ID=' . $nested_sub_value['ID'];
                            } elseif (isset($nested_sub_value['id'])) {
                                $value_preview .= ', id=' . $nested_sub_value['id'];
                            } elseif (isset($nested_sub_value['url'])) {
                                $value_preview .= ', url=' . $nested_sub_value['url'];
                            }
                        } elseif (is_numeric($nested_sub_value)) {
                            $value_preview = 'ID=' . $nested_sub_value;
                        } else {
                            $value_preview = gettype($nested_sub_value);
                        }
                        PLGT_Logger::acf_post("Nested sub field '{$nested_sub_field['label']}' value", [
                            'nested_sub_field_label' => $nested_sub_field['label'],
                            'nested_sub_field_type' => $nested_sub_field['type'],
                            'value_preview' => $value_preview,
                            'post_id' => $context->post_id
                        ], 'debug');
                    }

                            if ($nested_sub_value !== null && $nested_sub_value !== false) {
                                // CRITICAL: Normalize nested media field values before saving
                                // ACF internals require image/file to be stored as ID, gallery as array of IDs
                                if (in_array($nested_sub_field['type'], ['image', 'file', 'gallery', 'link'])) {
                                    // Use the same normalization logic as other media handlers
                                    $original_value = $nested_sub_value;
                                    $nested_sub_value = self::normalize_media_value($nested_sub_value, $nested_sub_field['type']);

                                    if ($nested_sub_value !== $original_value) {
                                        PLGT_Logger::acf_post("Normalized nested media field '{$nested_sub_field['label']}'", [
                                            'nested_sub_field_label' => $nested_sub_field['label'],
                                            'nested_sub_field_type' => $nested_sub_field['type'],
                                            'original_value_type' => gettype($original_value),
                                            'normalized_value_type' => gettype($nested_sub_value),
                                            'normalized_value' => is_array($nested_sub_value) ? 'array(' . count($nested_sub_value) . ')' : (is_numeric($nested_sub_value) ? 'ID=' . $nested_sub_value : $nested_sub_value),
                                            'post_id' => $context->post_id
                                        ], 'debug');
                                    }
                                }

                                $nested_sub_field_object = acf_get_field($nested_sub_field['key']);

                                if ($nested_sub_field_object) {
                            // Log the value being updated for text/textarea fields to verify translation
                            if (in_array($nested_sub_field['type'], ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($nested_sub_value) && !empty($nested_sub_value)) {
                                $value_preview = strlen($nested_sub_value) > 100 ? substr($nested_sub_value, 0, 100) . '...' : $nested_sub_value;
                                PLGT_Logger::acf_post("Updating nested sub field '{$nested_sub_field['label']}' with translated value", [
                                    'nested_sub_field_label' => $nested_sub_field['label'],
                                    'nested_sub_field_type' => $nested_sub_field['type'],
                                    'value_preview' => $value_preview,
                                    'post_id' => $context->post_id
                                ], 'debug');
                            }

                            // If nested media field is copy/copy_once, copy raw meta from original post instead of using ACF API
                            $nested_pll_state = isset($nested_sub_field['translations']) ? $nested_sub_field['translations'] : '';
                            if (Group_Nested_Media_Handler::handle($context->post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $context->original_id, $nested_pll_state)) {
                                // Done for this nested media sub field - return from closure
                                return;
                            }

                            // For nested group/clone fields, recursively update nested sub fields
                            if (($nested_sub_field['type'] === 'group' || $nested_sub_field['type'] === 'clone') && is_array($nested_sub_value)) {
                                Group_Nested_Group_Clone_Handler::handle($context->post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $context->original_id, $context->original_lang, $context->new_lang);
                            }
                            // For nested repeater, update directly to post_meta
                            elseif ($nested_sub_field['type'] === 'repeater' && is_array($nested_sub_value)) {
                                Group_Nested_Repeater_Handler::handle($context->post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $context->original_id, $context->original_lang, $context->new_lang);
                            } else {
                                // For text/textarea/wysiwyg fields, translate based on pll_state
                                $nested_pll_state = isset($nested_sub_field['translations']) ? $nested_sub_field['translations'] : '';
                                $value_to_save = $nested_sub_value;

                                // Translate if pll_state is empty (default) or translate/translate_once
                                // NOTE: For nested subfields, we translate text fields even if pll_state is copy_once
                                // because nested field pll_state settings may not be properly configured
                                $should_translate = false;

                                // DEBUG: Log pll_state for nested subfields
                                if (in_array($nested_sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg'])) {
                                    PLGT_Logger::acf_post('Nested subfield pll_state check', [
                                        'nested_sub_field_label' => $nested_sub_field['label'],
                                        'nested_sub_field_type' => $nested_sub_field['type'],
                                        'nested_pll_state' => $nested_pll_state ?: 'empty',
                                        'nested_sub_field_key' => $nested_sub_field['key'] ?? 'no_key',
                                        'value_not_empty' => !empty($nested_sub_value) ? 'yes' : 'no',
                                        'is_string' => is_string($nested_sub_value) ? 'yes' : 'no',
                                        'has_languages' => ($context->original_lang && $context->new_lang) ? 'yes' : 'no',
                                        'should_translate' => $should_translate ? 'yes' : 'no',
                                        'post_id' => $context->post_id
                                    ], 'debug');
                                }
                                if (in_array($nested_sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($nested_sub_value) && is_string($nested_sub_value) && $context->original_lang && $context->new_lang) {
                                    if (empty($nested_pll_state)) {
                                        // Default behavior: translate text fields when pll_state is empty
                                        $should_translate = true;
                                    } elseif (in_array($nested_pll_state, ['translate', 'translate_once'])) {
                                        // Explicit translate setting: always translate
                                        $should_translate = true;
                                    } elseif ($nested_pll_state === 'copy_once') {
                                        // For nested subfields: translate even if copy_once (user requested this behavior)
                                        $should_translate = true;
                                    }
                                }

                                if ($should_translate) {
                                    PLGT_Logger::acf_post("Translating nested sub field '{$nested_sub_field['label']}'", [
                                        'nested_sub_field_label' => $nested_sub_field['label'],
                                        'nested_sub_field_type' => $nested_sub_field['type'],
                                        'nested_pll_state' => $nested_pll_state,
                                        'original_lang' => $context->original_lang,
                                        'new_lang' => $context->new_lang,
                                        'value_preview' => strlen($nested_sub_value) > 100 ? substr($nested_sub_value, 0, 100) . '...' : $nested_sub_value,
                                        'post_id' => $context->post_id
                                    ], 'debug');

                                if (in_array($nested_sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $value_to_save = \PLGT_GPT_API_Handler::translate_editor($nested_sub_value, $context->original_lang, $context->new_lang, $context->post_id);
                                    } elseif (in_array($nested_sub_field['type'], ['text', 'textarea'])) {
                                        $value_to_save = \PLGT_GPT_API_Handler::gpt_translate($nested_sub_value, $context->original_lang, $context->new_lang);
                                    }

                                    PLGT_Logger::acf_post("Translated nested sub field '{$nested_sub_field['label']}'", [
                                        'nested_sub_field_label' => $nested_sub_field['label'],
                                        'nested_sub_field_type' => $nested_sub_field['type'],
                                        'translated_preview' => strlen($value_to_save) > 100 ? substr($value_to_save, 0, 100) . '...' : $value_to_save,
                                        'post_id' => $context->post_id
                                    ], 'debug');
                                }

                                // For other nested sub fields, update directly
                                if (!in_array($nested_sub_field['type'], ['image', 'link', 'file', 'gallery', 'post_object', 'page_link', 'relationship', 'taxonomy', 'group', 'clone', 'repeater'])) {
                                    // RULE 11: update_post_meta required for nested sub-fields (ACF stores these directly)
                                    update_post_meta($context->post_id, $nested_sub_field_key, $value_to_save);
                                    update_post_meta($context->post_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);
                                }
                            }
                        } else {
                            PLGT_Logger::acf_post("WARNING - Could not find nested sub field object for '{$nested_sub_field['label']}'", [
                                'nested_sub_field_label' => $nested_sub_field['label'],
                                'nested_sub_field_key' => $nested_sub_field['key'],
                                'post_id' => $context->post_id
                            ], 'warning');
                        }
                    } else {
                        PLGT_Logger::acf_post("WARNING - Nested sub field '{$nested_sub_field['label']}' not found", [
                            'nested_sub_field_label' => $nested_sub_field['label'],
                            'is_seamless' => $context->is_seamless ? 'yes' : 'no',
                            'tried_key' => $nested_sub_field_key,
                            'post_id' => $context->post_id
                        ], 'warning');
                    }
                });

            PLGT_Logger::acf_post("Updated group/clone sub field '{$context->sub_field_label}' with nested sub fields", [
                'sub_field_label' => $context->sub_field_label,
                'post_id' => $context->post_id
            ], 'debug');
        }
    }
}
