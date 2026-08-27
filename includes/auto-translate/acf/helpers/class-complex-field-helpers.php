<?php

/**
 * ACF Complex Field Helpers
 * Handles translation of complex fields (repeater, group, flexible_content)
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers')) {
    class Complex_Field_Helpers
    {
        /**
         * Recursively translate ACF complex fields (repeater, group, flexible_content)
         * 
         * @param mixed $value The field value
         * @param array $field Field configuration
         * @param string $from_lang Source language code
         * @param string $to_lang Target language code
         * @param int $depth Current recursion depth
         * @param callable $translate_field_by_type Callback to translate field by type
         * @param callable $get_value_summary_for_log Callback to get value summary for logging
         * @return mixed Translated value
         */
        public static function translate_acf_complex_field($value, $field, $from_lang, $to_lang, $depth = 0, $translate_field_by_type = null, $get_value_summary_for_log = null)
        {
            if (!$value) return $value;

            $indent = str_repeat('  ', $depth);
            $field_label = isset($field['label']) ? $field['label'] : (isset($field['name']) ? $field['name'] : 'unknown');
            PLGT_Logger::acf_field_helpers('Processing field', [
                'depth' => $depth,
                'field_label' => $field_label,
                'field_type' => $field['type']
            ], 'debug');

            // Handle basic field types
            if (in_array($field['type'], ['text', 'textarea'])) {
                return PLGT_GPT_API_Handler::gpt_translate($value, $from_lang, $to_lang);
            }

            if (in_array($field['type'], ['editor', 'wysiwyg'])) {
                return PLGT_GPT_API_Handler::translate_editor($value, $from_lang, $to_lang);
            }

            // Handle image field - copy image ID directly
            if ($field['type'] === 'image') {
                return $value; // Return image ID as is
            }

            // Handle gallery field - copy array of image IDs
            if ($field['type'] === 'gallery' && is_array($value)) {
                return $value; // Return array of image IDs as is
            }

            // Handle file field - copy file ID directly
            if ($field['type'] === 'file') {
                return $value; // Return file ID as is
            }

            // Handle link field - copy link array directly (url, title, target)
            if ($field['type'] === 'link' && is_array($value)) {
                return $value; // Return link array as is
            }

            // Handle repeater field with recursive translation
            if ($field['type'] === 'repeater' && is_array($value)) {
                $value = ACF_Batch_Translation_Helper::translate_batchable_fields($value, $field, $from_lang, $to_lang);
                return self::translate_repeater_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type, $get_value_summary_for_log);
            }

            // Handle group field with recursive translation
            if ($field['type'] === 'group' && is_array($value)) {
                $value = ACF_Batch_Translation_Helper::translate_batchable_fields($value, $field, $from_lang, $to_lang);
                return self::translate_group_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type);
            }

            // Handle flexible_content field with recursive translation
            if ($field['type'] === 'flexible_content' && is_array($value)) {
                $value = ACF_Batch_Translation_Helper::translate_batchable_fields($value, $field, $from_lang, $to_lang);
                return self::translate_flexible_content_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type);
            }

            return $value;
        }

        private static function is_batchable_text_field($field, $value)
        {
            $type = $field['type'] ?? '';
            $state = $field['translations'] ?? '';

            return in_array($type, ['text', 'textarea'], true)
                && in_array($state, ['translate', 'translate_once'], true)
                && is_string($value)
                && trim($value) !== '';
        }

        /**
         * Translate repeater field
         */
        private static function translate_repeater_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type, $get_value_summary_for_log)
        {
            $field_label = isset($field['label']) ? $field['label'] : (isset($field['name']) ? $field['name'] : 'unknown');
            $field_pll_state = isset($field['translations']) ? $field['translations'] : '';
            $total_rows = count($value);
            
            // Debug: Log the raw value structure
            $value_structure = Collection::collect_repeater_rows($value)
                ->mapWithKeys(function ($row, $idx) {
                    return [$idx => array_keys($row)];
                })
                ->toArray();
            PLGT_Logger::acf_field_helpers('Processing repeater', [
                'field_label' => $field_label,
                'pll_state' => $field_pll_state,
                'total_rows' => $total_rows,
                'value_structure' => $value_structure
            ], 'debug');

            // Get ignored sub field names using Collection
            $ignored_sub_fields = Collection::get_ignored_sub_field_names($field['sub_fields']);

            // Use Collection to transform repeater rows
            $translated_rows = Collection::collect_repeater_rows($value)
                ->map(function ($row, $row_index) use ($field, $field_label, $ignored_sub_fields, $from_lang, $to_lang, $depth, $translate_field_by_type, $get_value_summary_for_log) {
                    // Debug: Log original row keys
                    $row_keys = array_keys($row);
                    PLGT_Logger::acf_field_helpers('Repeater row original keys', [
                        'field_label' => $field_label,
                        'row_index' => $row_index,
                        'keys' => $row_keys
                    ], 'debug');

                    // Create deep copy of row, filtering out ignored fields
                    $translated_row = Collection::collect($row)
                        ->reject(function ($val, $key) use ($ignored_sub_fields, $field_label, $row_index) {
                            if (in_array($key, $ignored_sub_fields)) {
                                PLGT_Logger::acf_field_helpers('Skipping repeater key (ignore)', [
                                    'field_label' => $field_label,
                                    'row_index' => $row_index,
                                    'key' => $key
                                ], 'debug');
                                return true;
                            }
                            return false;
                        })
                        ->map(function ($val, $key) use ($field_label, $row_index, $get_value_summary_for_log) {
                            // Log value for debugging
                            if ($get_value_summary_for_log) {
                                $val_summary = call_user_func($get_value_summary_for_log, $val);
                            } else {
                                $val_summary = Field_Helpers_Base::get_value_summary_for_log($val);
                            }
                            PLGT_Logger::acf_field_helpers('Repeater row copying key', [
                                'field_label' => $field_label,
                                'row_index' => $row_index,
                                'key' => $key,
                                'value_summary' => $val_summary,
                                'value_type' => gettype($val)
                            ], 'debug');
                            
                            // Deep copy
                            if (is_array($val)) {
                                return Collection::collect($val)
                                    ->map(function ($sub_val) {
                                        return is_object($sub_val) ? clone $sub_val : $sub_val;
                                    })
                                    ->toArray();
                            }
                            return is_object($val) ? clone $val : $val;
                        })
                        ->toArray();

                    // Translate sub fields using Collection
                    Collection::get_processable_sub_fields($field['sub_fields'])
                        ->each(function ($sub_field) use (&$translated_row, $row_index, $field_label, $from_lang, $to_lang, $depth, $translate_field_by_type, $get_value_summary_for_log) {
                            $k = $sub_field['name'];
                            $sub_field_label = $sub_field['label'] ?? $k;
                            $sub_field_pll_state = $sub_field['translations'] ?? '';

                            if (isset($translated_row[$k])) {
                                // Debug field definition
                                $field_debug = isset($sub_field['translations']) ? "translations='{$sub_field['translations']}'" : 'NO translations key';
                                if ($get_value_summary_for_log) {
                                    $value_summary = call_user_func($get_value_summary_for_log, $translated_row[$k]);
                                } else {
                                    $value_summary = Field_Helpers_Base::get_value_summary_for_log($translated_row[$k]);
                                }
                                PLGT_Logger::acf_field_helpers('Processing repeater sub field', [
                                    'sub_field_label' => $sub_field_label,
                                    'sub_field_type' => $sub_field['type'],
                                    'row_index' => $row_index,
                                    'sub_field_pll_state' => $sub_field_pll_state,
                                    'value_summary' => $value_summary,
                                    'field_debug' => $field_debug
                                ], 'debug');

                                // Special handling for cross-site sync: always process media fields
                                $is_cross_site_sync = false;
                                if (function_exists('PLL') && isset(PLL()->curlang) && PLL()->curlang) {
                                    // In cross-site sync, we're processing imported posts with target language set
                                    // Check if we have sync source meta (indicates cross-site sync)
                                    global $post;
                                    if ($post && isset($post->ID) && get_post_meta($post->ID, '_plgt_sync_source_post_id', true)) {
                                        $is_cross_site_sync = true;
                                    }
                                }

                                $should_process_field = !empty($sub_field_pll_state) ||
                                                       in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg', 'group']) ||
                                                       ($is_cross_site_sync && in_array($sub_field['type'], ['image', 'file', 'gallery']));

                                if ($should_process_field) {
                                    if (self::is_batchable_text_field($sub_field, $translated_row[$k])) {
                                        return;
                                    }

                                    if ($translate_field_by_type) {
                                        $translated_row[$k] = call_user_func($translate_field_by_type, $translated_row[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                                    } else {
                                        // Fallback to class method if callback not provided
                                        $translated_row[$k] = PLGT_ACF_Field_Helpers::translate_field_by_type($translated_row[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                                    }
                                }
                                PLGT_Logger::acf_field_helpers('Completed repeater sub field', [
                                    'sub_field_label' => $sub_field_label,
                                    'row_index' => $row_index
                                ], 'debug');
                            } else {
                                PLGT_Logger::acf_field_helpers('Skipping repeater sub field - value not set', [
                                    'sub_field_label' => $sub_field_label,
                                    'row_index' => $row_index
                                ], 'debug');
                            }
                        });

                    return $translated_row;
                })
                ->toArray();
            PLGT_Logger::acf_field_helpers('Completed repeater', [
                'field_label' => $field_label,
                'total_rows' => $total_rows
            ], 'debug');
            return $translated_rows;
        }

        /**
         * Translate group field
         */
        private static function translate_group_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type)
        {
            // Get ignored sub field names using Collection
            $ignored_sub_fields = Collection::get_ignored_sub_field_names($field['sub_fields']);

            // CRITICAL: Create deep copy to avoid modifying original value, but skip ignore fields
            $translated_group = Collection::collect($value)
                ->reject(function ($val, $key) use ($ignored_sub_fields) {
                    if (in_array($key, $ignored_sub_fields)) {
                        PLGT_Logger::acf_field_helpers('Skipping group key (ignore)', [
                            'key' => $key
                        ], 'debug');
                        return true;
                    }
                    return false;
                })
                ->map(function ($val) {
                    // Deep copy
                    if (is_array($val)) {
                        return Collection::collect($val)
                            ->map(function ($sub_val) {
                                return is_object($sub_val) ? clone $sub_val : $sub_val;
                            })
                            ->toArray();
                    }
                    return is_object($val) ? clone $val : $val;
                })
                ->toArray();

            // Translate sub fields - each sub field checks its own pll_state
            Collection::get_processable_sub_fields($field['sub_fields'])
                ->each(function ($sub_field) use (&$translated_group, $from_lang, $to_lang, $depth, $translate_field_by_type) {
                    $k = $sub_field['name'];
                    $sub_field_label = $sub_field['label'] ?? $k;
                    $sub_field_pll_state = $sub_field['translations'] ?? '';

                    if (isset($translated_group[$k])) {
                        PLGT_Logger::acf_field_helpers('Processing group sub field', [
                            'sub_field_label' => $sub_field_label,
                            'sub_field_type' => $sub_field['type'],
                            'sub_field_pll_state' => $sub_field_pll_state
                        ], 'debug');
                        if (self::is_batchable_text_field($sub_field, $translated_group[$k])) {
                            return;
                        }

                        if ($translate_field_by_type) {
                            $translated_group[$k] = call_user_func($translate_field_by_type, $translated_group[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                        } else {
                            // Fallback to class method if callback not provided
                            $translated_group[$k] = PLGT_ACF_Field_Helpers::translate_field_by_type($translated_group[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                        }
                        PLGT_Logger::acf_field_helpers('Completed group sub field', [
                            'sub_field_label' => $sub_field_label
                        ], 'debug');
                    }
                });

            return $translated_group;
        }

        /**
         * Translate flexible_content field
         */
        private static function translate_flexible_content_field($value, $field, $from_lang, $to_lang, $depth, $translate_field_by_type)
        {
            $field_label = isset($field['label']) ? $field['label'] : (isset($field['name']) ? $field['name'] : 'unknown');
            $field_pll_state = isset($field['translations']) ? $field['translations'] : '';
            $total_rows = count($value);
            PLGT_Logger::acf_field_helpers('Processing flexible_content', [
                'field_label' => $field_label,
                'pll_state' => $field_pll_state,
                'total_rows' => $total_rows
            ], 'debug');

            if (empty($field['layouts']) || !is_array($field['layouts'])) {
                PLGT_Logger::acf_field_helpers('Flexible_content has no layouts', [
                    'field_label' => $field_label
                ], 'warning');
                return $value;
            }

            // Use Collection to process flexible_content rows
            $translated_rows = Collection::collect_repeater_rows($value)
                ->map(function ($row, $row_index) use ($field, $field_label, $from_lang, $to_lang, $depth, $translate_field_by_type) {
                    if (!is_array($row) || !isset($row['acf_fc_layout'])) {
                        PLGT_Logger::acf_field_helpers('Flexible_content row missing acf_fc_layout, skipping', [
                            'field_label' => $field_label,
                            'row_index' => $row_index
                        ], 'warning');
                        return $row;
                    }

                    $layout_name = $row['acf_fc_layout'];
                    if (!isset($field['layouts'][$layout_name])) {
                        PLGT_Logger::acf_field_helpers('Flexible_content row has unknown layout, skipping', [
                            'field_label' => $field_label,
                            'row_index' => $row_index,
                            'layout_name' => $layout_name
                        ], 'warning');
                        return $row;
                    }

                    $layout = $field['layouts'][$layout_name];
                    $layout_sub_fields = isset($layout['sub_fields']) ? $layout['sub_fields'] : [];

                    // Get ignored sub field names using Collection
                    $ignored_sub_fields = Collection::get_ignored_sub_field_names($layout_sub_fields);

                    // Create deep copy of row, but skip ignore fields
                    $translated_row = ['acf_fc_layout' => $layout_name]; // Preserve layout name
                    
                    Collection::collect($row)
                        ->reject(function ($val, $key) use ($ignored_sub_fields, $field_label, $row_index, $layout_name) {
                            // Skip layout name and ignore fields
                            if ($key === 'acf_fc_layout') {
                                return true; // Skip layout name, already added
                            }
                            if (in_array($key, $ignored_sub_fields)) {
                                PLGT_Logger::acf_field_helpers('Skipping flexible_content key (ignore)', [
                                    'field_label' => $field_label,
                                    'row_index' => $row_index,
                                    'layout_name' => $layout_name,
                                    'key' => $key
                                ], 'debug');
                                return true;
                            }
                            return false;
                        })
                        ->each(function ($val, $key) use (&$translated_row) {
                            // Deep copy value
                            if (is_array($val)) {
                                $translated_row[$key] = Collection::collect($val)
                                    ->map(function ($sub_val) {
                                        return is_object($sub_val) ? clone $sub_val : $sub_val;
                                    })
                                    ->toArray();
                            } else {
                                $translated_row[$key] = is_object($val) ? clone $val : $val;
                            }
                        });

                    // Translate sub fields recursively - each sub field checks its own pll_state
                    Collection::get_processable_sub_fields($layout_sub_fields)
                        ->each(function ($sub_field) use (&$translated_row, $row_index, $layout_name, $field_label, $from_lang, $to_lang, $depth, $translate_field_by_type) {
                            $k = $sub_field['name'];
                            $sub_field_label = $sub_field['label'] ?? $k;
                            $sub_field_pll_state = $sub_field['translations'] ?? '';

                            if (isset($translated_row[$k])) {
                                PLGT_Logger::acf_field_helpers('Processing flexible_content sub field', [
                                    'sub_field_label' => $sub_field_label,
                                    'sub_field_type' => $sub_field['type'],
                                    'row_index' => $row_index,
                                    'layout_name' => $layout_name,
                                    'sub_field_pll_state' => $sub_field_pll_state
                                ], 'debug');
                                if (self::is_batchable_text_field($sub_field, $translated_row[$k])) {
                                    return;
                                }

                                // Recursively translate - this will handle nested groups/repeaters/flexible_content
                                if ($translate_field_by_type) {
                                    $translated_row[$k] = call_user_func($translate_field_by_type, $translated_row[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                                } else {
                                    // Fallback to class method if callback not provided
                                    $translated_row[$k] = PLGT_ACF_Field_Helpers::translate_field_by_type($translated_row[$k], $sub_field, $from_lang, $to_lang, $depth + 1);
                                }
                                PLGT_Logger::acf_field_helpers('Completed flexible_content sub field', [
                                    'sub_field_label' => $sub_field_label,
                                    'row_index' => $row_index
                                ], 'debug');
                            }
                        });

                    return $translated_row;
                })
                ->toArray();

            PLGT_Logger::acf_field_helpers('Completed flexible_content', [
                'field_label' => $field_label,
                'total_rows' => $total_rows
            ], 'debug');
            return $translated_rows;
        }
    }
}
