<?php

/**
 * ACF Post Logger
 * Logging utilities for ACF post field translation
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Logger_Impl')) {
    class PLGT_ACF_Post_Logger_Impl
    {
        /**
         * Log all ACF fields for all languages
         */
        public static function log_all_acf_fields_for_all_languages($post_id)
        {
            if (!function_exists('get_field_objects') || !function_exists('pll_get_post_translations')) {
                return;
            }

            // Get all translations
            $translations = pll_get_post_translations($post_id);
            if (empty($translations)) {
                PLGT_Logger::acf_post('LOG ALL FIELDS - No translations found', [
                    'post_id' => $post_id
                ], 'info');
                return;
            }

            PLGT_Logger::acf_post('========== LOG ALL ACF FIELDS FOR ALL LANGUAGES ==========', [], 'info');
            PLGT_Logger::acf_post('Total translations', [
                'count' => count($translations)
            ], 'info');

            // First pass: collect all top-level field keys from all languages
            $all_field_keys = [];
            $fields_by_lang = [];
            $group_field_definitions = [];

            // Use Collection to process translations and collect field definitions
            Collection::collect($translations)
                ->filter(function ($translated_post_id) {
                    return !empty($translated_post_id);
                })
                ->filter(function ($translated_post_id) {
                    return get_post($translated_post_id) !== null;
                })
                ->each(function ($translated_post_id, $lang_code) use (&$all_field_keys, &$fields_by_lang, &$group_field_definitions) {
                    $post = get_post($translated_post_id);
                    $post_lang = function_exists('pll_get_post_language') ? pll_get_post_language($translated_post_id) : $lang_code;
                    $fields = get_field_objects($translated_post_id);

                    if ($fields && !empty($fields)) {
                        $fields_by_lang[$post_lang] = $fields;

                        // Collect group and clone field definitions using Collection
                        Collection::collect($fields)
                            ->each(function ($field, $field_key) use (&$group_field_definitions) {
                                $field_type = $field['type'] ?? '';
                                $field_name = $field['name'] ?? '';

                                // Collect group field definitions
                                if ($field_type === 'group' && !empty($field_name) && isset($field['sub_fields'])) {
                                    if (!isset($group_field_definitions[$field_name])) {
                                        $group_field_definitions[$field_name] = ['type' => 'group', 'sub_fields' => []];
                                    }
                                    // Use Collection to collect group sub fields
                                    $new_sub_fields = Collection::get_processable_sub_fields($field['sub_fields'])
                                        ->map(function ($sub_field) {
                                            return $sub_field['name'] ?? null;
                                        })
                                        ->filter(function ($sub_field_name) {
                                            return $sub_field_name !== null;
                                        })
                                        ->diff($group_field_definitions[$field_name]['sub_fields'])
                                        ->values()
                                        ->all();
                                    $group_field_definitions[$field_name]['sub_fields'] = array_merge(
                                        $group_field_definitions[$field_name]['sub_fields'],
                                        $new_sub_fields
                                    );
                                }

                                // Collect clone field definitions
                                if ($field_type === 'clone' && !empty($field_name)) {
                                    // RULE 6: Use Clone_Storage_Strategy instead of is_seamless check
                                    $is_seamless = Clone_Storage_Strategy::is_seamless($field);
                                    $clone_sub_fields = $field['sub_fields'] ?? ($field['clone_fields'] ?? []);

                                    if (!empty($clone_sub_fields)) {
                                        if (!isset($group_field_definitions[$field_name])) {
                                            $group_field_definitions[$field_name] = ['type' => 'clone', 'is_seamless' => $is_seamless, 'sub_fields' => []];
                                        }
                                        // Use Collection to collect clone sub fields
                                        Collection::get_processable_sub_fields($clone_sub_fields)
                                            ->each(function ($sub_field) use ($field, $field_name, &$group_field_definitions) {
                                                $sub_field_name = $sub_field['name'] ?? null;
                                                if ($sub_field_name) {
                                                    // RULE 6: Use strategy to resolve meta key
                                                    $field_name_to_add = Clone_Storage_Strategy::resolve_meta_key($field, $sub_field_name, $field_name);
                                                    if (!in_array($field_name_to_add, $group_field_definitions[$field_name]['sub_fields'])) {
                                                        $group_field_definitions[$field_name]['sub_fields'][] = $field_name_to_add;
                                                    }
                                                }
                                            });
                                    }
                                }
                            });

                        // Collect top-level field keys (exclude sub-fields of groups) using Collection
                        Collection::collect($fields)
                            ->filter(function ($field, $field_key) use ($group_field_definitions, $fields, &$all_field_keys) {
                                $field_name = $field['name'] ?? '';
                                $field_parent = $field['parent'] ?? '';
                                $is_sub_field = false;

                                // Check if field has a parent that is a group field
                                if (!empty($field_parent)) {
                                    $parent_field = acf_get_field($field_parent);
                                    if ($parent_field && ($parent_field['type'] ?? '') === 'group') {
                                        $is_sub_field = true;
                                    }
                                }

                                // Check if field name matches sub-field name of any group or clone using Collection
                                if (!$is_sub_field) {
                                    $is_sub_field = Collection::collect($group_field_definitions)
                                        ->first(function ($parent_info, $parent_name) use ($field_name, $fields, $field_parent) {
                                            $parent_type = $parent_info['type'] ?? 'group';
                                            $is_seamless = $parent_info['is_seamless'] ?? false;
                                            $sub_field_names = $parent_info['sub_fields'] ?? [];

                                            return Collection::collect($sub_field_names)
                                                ->contains(function ($sub_field_name) use ($field_name, $parent_name, $fields, $parent_type) {
                                                    if ($field_name === $sub_field_name || $field_name === ($parent_name . '_' . $sub_field_name)) {
                                                        // Check if parent field exists
                                                        $parent_exists = Collection::collect($fields)
                                                            ->contains(function ($check_field) use ($parent_type, $parent_name) {
                                                                return ($check_field['type'] ?? '') === $parent_type &&
                                                                    ($check_field['name'] ?? '') === $parent_name;
                                                            });
                                                        return $parent_exists;
                                                    }
                                                    return false;
                                                });
                                        }) !== null;
                                }

                                return !$is_sub_field && !in_array($field_key, $all_field_keys);
                            })
                            ->each(function ($field, $field_key) use (&$all_field_keys) {
                                $all_field_keys[] = $field_key;
                            });
                    }
                });

            PLGT_Logger::acf_post('Total unique top-level field keys across all languages', [
                'count' => count($all_field_keys)
            ], 'info');

            // Second pass: log fields for each language and mark missing ones using Collection
            Collection::collect($translations)
                ->filter(function ($translated_post_id) {
                    return !empty($translated_post_id);
                })
                ->filter(function ($translated_post_id) {
                    return get_post($translated_post_id) !== null;
                })
                ->each(function ($translated_post_id, $lang_code) use ($all_field_keys, $fields_by_lang) {
                    $post = get_post($translated_post_id);
                    $post_lang = function_exists('pll_get_post_language') ? pll_get_post_language($translated_post_id) : $lang_code;
                    PLGT_Logger::acf_post("========== LANGUAGE: {$post_lang} (post_id={$translated_post_id}, title={$post->post_title}) ==========", [
                        'post_lang' => $post_lang,
                        'post_id' => $translated_post_id,
                        'post_title' => $post->post_title
                    ], 'info');

                    $fields = $fields_by_lang[$post_lang] ?? get_field_objects($translated_post_id);
                    if (!$fields || empty($fields)) {
                        PLGT_Logger::acf_post('No ACF fields found', [
                            'post_id' => $translated_post_id
                        ], 'warning');
                        PLGT_Logger::acf_post('MISSING ALL FIELDS for this language!', [
                            'post_lang' => $post_lang,
                            'post_id' => $translated_post_id
                        ], 'warning');
                        return; // Use return instead of continue in closure
                    }

                    PLGT_Logger::acf_post('Total ACF fields', [
                        'count' => count($fields),
                        'post_lang' => $post_lang
                    ], 'info');

                    $current_field_keys = array_keys($fields);
                    $missing_fields = array_diff($all_field_keys, $current_field_keys);
                    if (!empty($missing_fields)) {
                        PLGT_Logger::acf_post('WARNING - Missing fields', [
                            'missing_count' => count($missing_fields),
                            'missing_fields' => $missing_fields,
                            'post_lang' => $post_lang
                        ], 'warning');
                    }

                    // Use Collection to log fields
                    Collection::collect($fields)
                        ->each(function ($field, $field_key) use ($translated_post_id, $post_lang) {
                            $field_label = isset($field['label']) ? $field['label'] : (isset($field['name']) ? $field['name'] : 'unknown');
                            $field_type = isset($field['type']) ? $field['type'] : 'unknown';
                            $field_value = get_field($field_key, $translated_post_id);

                            $formatted_value = self::format_field_value_for_log($field_value, $field_type);
                            $value_summary = self::get_value_summary($field_value, $field_type);

                            PLGT_Logger::acf_post("--- Field: '{$field_label}' ({$field_type}, key={$field_key}) ---", [
                                'field_label' => $field_label,
                                'field_type' => $field_type,
                                'field_key' => $field_key,
                                'post_lang' => $post_lang
                            ], 'debug');
                            PLGT_Logger::acf_post('Value summary', [
                                'field_label' => $field_label,
                                'value_summary' => $value_summary,
                                'post_lang' => $post_lang
                            ], 'debug');

                            if (in_array($field_type, ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($field_value) && !empty($field_value)) {
                                $actual_value = strlen($field_value) > 200 ? substr($field_value, 0, 200) . '...' : $field_value;
                                PLGT_Logger::acf_post('Actual value', [
                                    'field_label' => $field_label,
                                    'actual_value' => $actual_value,
                                    'post_lang' => $post_lang
                                ], 'debug');
                            }

                            if (in_array($field_type, ['repeater', 'group', 'flexible_content', 'clone'])) {
                                PLGT_Logger::acf_post('Detailed value', [
                                    'field_label' => $field_label,
                                    'formatted_value' => $formatted_value,
                                    'post_lang' => $post_lang
                                ], 'debug');

                                if (in_array($field_type, ['group', 'clone']) && is_array($field_value)) {
                                    $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : (isset($field['clone_fields']) ? $field['clone_fields'] : []);
                                    // RULE 6: Use Clone_Storage_Strategy instead of is_seamless check
                                    $field_name = isset($field['name']) ? $field['name'] : '';

                                    if (!empty($sub_fields)) {
                                        // Use Collection to log sub fields
                                        Collection::get_processable_sub_fields($sub_fields)
                                            ->each(function ($sub_field) use ($field_value, $translated_post_id, $field_type, $field, $field_name, $field_label, $post_lang) {
                                                $sub_key = $sub_field['name'];
                                                $sub_label = $sub_field['label'] ?? $sub_key;
                                                $sub_type = $sub_field['type'] ?? 'unknown';
                                                // RULE 6: Use strategy to resolve meta key
                                                $sub_field_key = ($field_type === 'clone')
                                                    ? Clone_Storage_Strategy::resolve_meta_key($field, $sub_key, $field_name)
                                                    : ($field_name ? $field_name . '_' . $sub_key : $sub_key);

                                                // RULE 6: Use strategy to get sub field value
                                                $sub_value = ($field_type === 'clone')
                                                    ? Clone_Storage_Strategy::get_sub_field_value($translated_post_id, $field, $sub_key, $field_value)
                                                    : ($field_value[$sub_key] ?? null);

                                                if ($sub_value === null) {
                                                    return;
                                                }

                                                // RULE 2: Use early returns instead of elseif chain
                                                if ($sub_type === 'repeater' && is_array($sub_value)) {
                                                    PLGT_Logger::acf_post("Sub field '{$sub_label}' (repeater)", [
                                                        'sub_label' => $sub_label,
                                                        'rows_count' => count($sub_value),
                                                        'field_label' => $field_label,
                                                        'post_lang' => $post_lang
                                                    ], 'debug');
                                                    // Use Collection to log repeater rows
                                                    Collection::collect_repeater_rows($sub_value)
                                                        ->take(5)
                                                        ->each(function ($row, $row_idx) use ($sub_label, $post_lang) {
                                                            if (!is_array($row)) {
                                                                return;
                                                            }
                                                            // Use Collection to format row data
                                                            $row_summary = Collection::collect($row)
                                                                ->take(5)
                                                                ->map(function ($r_val, $r_key) {
                                                                    if (is_string($r_val)) {
                                                                        return $r_key . '=' . (strlen($r_val) > 100 ? substr($r_val, 0, 100) . '...' : $r_val);
                                                                    }
                                                                    if (is_array($r_val)) {
                                                                        return $r_key . '=array(' . count($r_val) . ')';
                                                                    }
                                                                    return $r_key . '=' . (string)$r_val;
                                                                })
                                                                ->values()
                                                                ->all();
                                                            $has_more = count($row) > 5;
                                                            PLGT_Logger::acf_post("Repeater row {$row_idx}", [
                                                                'row_idx' => $row_idx,
                                                                'row_summary' => implode(', ', $row_summary) . ($has_more ? '...' : ''),
                                                                'sub_label' => $sub_label,
                                                                'post_lang' => $post_lang
                                                            ], 'debug');
                                                        });
                                                    return;
                                                }

                                                if ($sub_type === 'group' && is_array($sub_value)) {
                                                    $sub_sub_count = count($sub_value);
                                                    PLGT_Logger::acf_post("Sub field '{$sub_label}' (group)", [
                                                        'sub_label' => $sub_label,
                                                        'items_count' => $sub_sub_count,
                                                        'field_label' => $field_label,
                                                        'post_lang' => $post_lang
                                                    ], 'debug');
                                                    return;
                                                }

                                                if (in_array($sub_type, ['text', 'textarea', 'wysiwyg', 'editor']) && is_string($sub_value) && !empty($sub_value)) {
                                                    $sub_value_preview = strlen($sub_value) > 150 ? substr($sub_value, 0, 150) . '...' : $sub_value;
                                                    PLGT_Logger::acf_post("Sub field '{$sub_label}' ({$sub_type})", [
                                                        'sub_label' => $sub_label,
                                                        'sub_type' => $sub_type,
                                                        'value_preview' => $sub_value_preview,
                                                        'field_label' => $field_label,
                                                        'post_lang' => $post_lang
                                                    ], 'debug');
                                                }
                                            });
                                    }
                                }
                            }
                        });
                });

            PLGT_Logger::acf_post('========== END LOG ALL ACF FIELDS ==========', [], 'info');
        }

        /**
         * Format field value for logging
         */
        public static function format_field_value_for_log($value, $field_type)
        {
            if ($value === null || $value === false || $value === '') {
                return 'empty';
            }

            if (is_array($value)) {
                // RULE 2: Use early returns instead of elseif chain
                if ($field_type === 'repeater') {
                    // Use Collection to format repeater rows
                    $rows = Collection::collect_repeater_rows($value)
                        ->take(3)
                        ->map(function ($row, $row_index) {
                            if (!is_array($row)) {
                                return null;
                            }
                            // Use Collection to format row data
                            $row_data = Collection::collect($row)
                                ->map(function ($val, $key) {
                                    if (is_array($val)) {
                                        return 'array(' . count($val) . ' items)';
                                    }
                                    if (is_object($val)) {
                                        return 'object(' . get_class($val) . ')';
                                    }
                                    return is_string($val) && strlen($val) > 50 ? substr($val, 0, 50) . '...' : $val;
                                })
                                ->all();
                            return "row_{$row_index}=" . json_encode($row_data, JSON_UNESCAPED_UNICODE);
                        })
                        ->filter(function ($row_str) {
                            return $row_str !== null;
                        })
                        ->values()
                        ->all();
                    $has_more = count($value) > 3;
                    return 'repeater(' . count($value) . ' rows): ' . implode(', ', $rows) . ($has_more ? '...' : '');
                }

                if ($field_type === 'group') {
                    // Use Collection to format group data
                    $group_data = Collection::collect($value)
                        ->map(function ($val, $key) {
                            if (is_array($val)) {
                                return 'array(' . count($val) . ' items)';
                            }
                            if (is_object($val)) {
                                return 'object(' . get_class($val) . ')';
                            }
                            return is_string($val) && strlen($val) > 50 ? substr($val, 0, 50) . '...' : $val;
                        })
                        ->all();
                    return 'group: ' . json_encode($group_data, JSON_UNESCAPED_UNICODE);
                }

                return 'array(' . count($value) . ' items)';
            }

            if (is_object($value)) {
                if (isset($value->ID)) {
                    return 'post/term ID=' . $value->ID;
                }
                return 'object(' . get_class($value) . ')';
            }

            return is_string($value) && strlen($value) > 100 ? substr($value, 0, 100) . '...' : $value;
        }

        /**
         * Get summary of field value
         */
        public static function get_value_summary($value, $field_type)
        {
            if ($value === null || $value === false || $value === '') {
                return 'empty';
            }

            if (is_array($value)) {
                $count = count($value);
                // RULE 2: Use early returns instead of elseif chain
                if ($field_type === 'repeater') {
                    return "repeater with {$count} rows";
                }
                if ($field_type === 'group') {
                    return "group with {$count} sub fields";
                }
                return "array with {$count} items";
            }

            if (is_object($value)) {
                if (isset($value->ID)) {
                    return "object (ID={$value->ID})";
                }
                return "object (" . get_class($value) . ")";
            }

            $str_value = (string)$value;
            $length = strlen($str_value);
            return "string ({$length} chars)";
        }
    }
}