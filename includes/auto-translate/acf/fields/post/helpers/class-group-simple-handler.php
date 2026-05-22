<?php
/**
 * ACF Post Group Simple Field Handler
 * Handles simple field updates within group fields (text, textarea, number, etc.)
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Simple_Handler
    {
        /**
         * Handle simple sub field (non-complex, non-media fields)
         */
        public static function handle_sub_field($post_id, $sub_field, $sub_field_key, $sub_value, $original_id, $original_lang = null, $new_lang = null)
        {
            // Log all fields for debugging
            $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
            $value_preview = '';
            if (is_string($sub_value)) {
                $value_preview = strlen($sub_value) > 100 ? substr($sub_value, 0, 100) . '...' : $sub_value;
            } elseif (is_array($sub_value)) {
                $value_preview = 'array(' . count($sub_value) . ' items)';
            } elseif (is_numeric($sub_value)) {
                $value_preview = 'numeric: ' . $sub_value;
            } else {
                $value_preview = gettype($sub_value);
            }
            
            PLGT_Logger::acf_post('Processing group sub field', [
                'sub_field_label' => $sub_field['label'] ?? '',
                'sub_field_type' => $sub_field['type'],
                'sub_field_key' => $sub_field_key,
                'sub_pll_state' => $sub_pll_state,
                'value_preview' => $value_preview,
                'value_empty' => empty($sub_value) ? 'yes' : 'no',
                'original_lang' => $original_lang ?: 'null',
                'new_lang' => $new_lang ?: 'null',
                'post_id' => $post_id
            ], 'debug');
            
            // If sub field is media field with copy/copy_once, copy raw meta from original post
            if (in_array($sub_field['type'], ['image', 'link', 'file', 'gallery']) && in_array($sub_pll_state, ['copy', 'copy_once', ''])) {
                $original_sub_meta_value = get_post_meta($original_id, $sub_field_key, true);
                $original_sub_meta_key   = get_post_meta($original_id, '_' . $sub_field_key, true);

                // RULE 11: update_post_meta required for media fields with copy/copy_once (ACF stores these directly)
                update_post_meta($post_id, $sub_field_key, $original_sub_meta_value);
                if (!empty($original_sub_meta_key)) {
                    update_post_meta($post_id, '_' . $sub_field_key, $original_sub_meta_key);
                }
                PLGT_Logger::acf_post('Copied group media sub field via raw meta', [
                    'sub_field_label' => $sub_field['label'],
                    'sub_field_type' => $sub_field['type'],
                    'sub_field_key' => $sub_field_key,
                    'post_id' => $post_id
                ], 'debug');
            } else {
                // For text/textarea/wysiwyg fields, translate based on pll_state
                $value_to_save = $sub_value;
                
                // Debug: Log why translation might not run
                if (in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg'])) {
                    PLGT_Logger::acf_post('Checking text field for translation', [
                        'sub_field_label' => $sub_field['label'] ?? '',
                        'sub_field_type' => $sub_field['type'],
                        'sub_pll_state' => $sub_pll_state,
                        'sub_value_empty' => empty($sub_value) ? 'yes' : 'no',
                        'original_lang' => $original_lang ?: 'null',
                        'new_lang' => $new_lang ?: 'null',
                        'value_preview' => is_string($sub_value) && strlen($sub_value) > 100 ? substr($sub_value, 0, 100) . '...' : (is_string($sub_value) ? $sub_value : gettype($sub_value)),
                        'post_id' => $post_id
                    ], 'debug');
                }
                
                // Translate if pll_state is empty (default) or translate/translate_once
                // For nested subfields in groups: translate even if copy_once (user requested this behavior)
                $should_translate = false;
                if (in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($sub_value) && $original_lang && $new_lang) {
                    // Skip translation only for copy/sync states, but allow copy_once for nested fields
                    if (in_array($sub_pll_state, ['copy', 'sync'])) {
                        $should_translate = false;
                    } elseif (empty($sub_pll_state)) {
                        // Default behavior: translate text fields when pll_state is empty
                        $should_translate = true;
                    } elseif (in_array($sub_pll_state, ['translate', 'translate_once'])) {
                        // Explicit translate setting: always translate
                        $should_translate = true;
                    } elseif ($sub_pll_state === 'copy_once') {
                        // For nested subfields: translate even if copy_once (user requested this behavior)
                        $should_translate = true;
                    }
                }
                
                if ($should_translate) {
                    PLGT_Logger::acf_post('Translating text field', [
                        'sub_field_label' => $sub_field['label'] ?? '',
                        'sub_field_type' => $sub_field['type'],
                        'sub_field_key' => $sub_field_key,
                        'sub_pll_state' => $sub_pll_state,
                        'original_lang' => $original_lang,
                        'new_lang' => $new_lang,
                        'value_preview' => is_string($sub_value) && strlen($sub_value) > 100 ? substr($sub_value, 0, 100) . '...' : $sub_value,
                        'post_id' => $post_id
                    ], 'debug');
                    
                    if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                        $value_to_save = \PLGT_GPT_API_Handler::translate_editor($sub_value, $original_lang, $new_lang, $post_id);
                    } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                        $value_to_save = \PLGT_GPT_API_Handler::gpt_translate($sub_value, $original_lang, $new_lang);
                    }
                    
                    PLGT_Logger::acf_post('Translated text field', [
                        'sub_field_label' => $sub_field['label'] ?? '',
                        'sub_field_type' => $sub_field['type'],
                        'translated_preview' => is_string($value_to_save) && strlen($value_to_save) > 100 ? substr($value_to_save, 0, 100) . '...' : $value_to_save,
                        'post_id' => $post_id
                    ], 'debug');
                }
                
                // RULE 11: update_post_meta required for group sub-fields (ACF stores these directly)
                update_post_meta($post_id, $sub_field_key, $value_to_save);
                update_post_meta($post_id, '_' . $sub_field_key, $sub_field['key']);
            }
        }
    }
