<?php
/**
 * ACF Post Handler Base
 * Base class for post field translation handlers
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Handler_Base')) {
    abstract class PLGT_ACF_Post_Handler_Base
    {
        /**
         * Check if ACF is active
         */
        protected static function is_acf_active(): bool
        {
            return function_exists('get_field_objects');
        }

        /**
         * Get ACF fields for a post
         * Includes all fields from field groups, including group/repeater fields
         */
        protected static function get_acf_fields($post_id)
        {
            if (!self::is_acf_active()) {
                return [];
            }

            // Get all fields using get_field_objects (includes programmatically created fields)
            $fields = get_field_objects($post_id, false, true, false);

            // Also get fields from field groups to ensure we have complete field definitions
            // This is especially important for cross-site sync where we need all fields
            if (function_exists('acf_get_field_groups')) {
                $field_groups = acf_get_field_groups(['post_id' => $post_id]);
                
                foreach ($field_groups as $field_group) {
                    $group_fields = acf_get_fields($field_group);
                    if (!$group_fields) {
                        continue;
                    }
                    
                    foreach ($group_fields as $field) {
                        $field_key = $field['key'] ?? '';
                        $field_name = $field['name'] ?? '';
                        
                        // Skip if already in fields array
                        if (isset($fields[$field_key]) || isset($fields[$field_name])) {
                            continue;
                        }
                        
                        // Check if field has a value (for group/repeater, check if any subfield has value)
                        $has_value = false;
                        if (in_array($field['type'], ['group', 'repeater', 'flexible_content'])) {
                            // For group/repeater, check if field has any value
                            $field_value = get_field($field_name, $post_id, false);
                            $has_value = !empty($field_value);
                        } else {
                            // For simple fields, check directly
                            $field_value = get_field($field_name, $post_id, false);
                            $has_value = ($field_value !== false && $field_value !== null && $field_value !== '');
                        }
                        
                        // Only add if field has value or is a group/repeater (they may have nested values)
                        if ($has_value || in_array($field['type'], ['group', 'repeater', 'flexible_content'])) {
                            // Get full field object with value
                            $field_with_value = get_field_object($field_name, $post_id, false, false);
                            if ($field_with_value) {
                                $fields[$field_key] = $field_with_value;
                            } else {
                                // Fallback: construct field object manually
                                $field['value'] = $field_value;
                                $fields[$field_key] = $field;
                            }
                        }
                    }
                }
            }
            
            return $fields ?: [];
        }

        /**
         * Check if field should be ignored
         */
        protected static function should_ignore_field(array $field): bool
        {
            return in_array($field['type'] ?? '', ['oembed', 'icon_picker']);
        }

        /**
         * Get field pll_state
         */
        protected static function get_pll_state(array $field): string
        {
            return isset($field['translations']) ? $field['translations'] : '';
        }

        /**
         * Get languages for post
         */
        protected static function get_post_languages($post_id, $original_id, $original_lang = '', $new_lang = '')
        {
            if (!$original_lang && $original_id && function_exists('pll_get_post_language')) {
                $original_lang = pll_get_post_language($original_id) ?: 'vi';
            }

            if (!$new_lang && $post_id && function_exists('pll_get_post_language')) {
                $new_lang = pll_get_post_language($post_id) ?: 'en';
            }

            // Validate language mismatch
            if ($original_id && function_exists('pll_get_post_language')) {
                $actual_original_lang = pll_get_post_language($original_id);
                if ($actual_original_lang && $actual_original_lang !== $original_lang) {
                    PLGT_Logger::acf_post('Language mismatch for post - using actual', [
                        'post_id' => $original_id,
                        'passed_lang' => $original_lang,
                        'actual_lang' => $actual_original_lang
                    ], 'debug');
                    $original_lang = $actual_original_lang;
                }
            }

            return [
                'original' => $original_lang,
                'new' => $new_lang
            ];
        }

        /**
         * Temporarily disable Polylang hooks
         */
        protected static function disable_polylang_hooks(): array
        {
            $polylang_hooks_removed = [];
            global $wp_filter;

            if (!isset($wp_filter['acf/update_value'])) {
                return $polylang_hooks_removed;
            }

            // Use Collection to remove Polylang hooks
            Collection::collect($wp_filter['acf/update_value']->callbacks)
                ->each(function ($callbacks, $priority) use (&$polylang_hooks_removed) {
                    Collection::collect($callbacks)
                        ->each(function ($callback, $callback_id) use ($priority, &$polylang_hooks_removed) {
                            $function = $callback['function'];
                            $is_polylang = false;

                            if (is_array($function) && is_object($function[0])) {
                                $class_name = get_class($function[0]);
                                if (strpos($class_name, 'PLL') !== false || strpos($class_name, 'Polylang') !== false) {
                                    $is_polylang = true;
                                }
                            } elseif (is_string($function) && (strpos($function, 'pll_') === 0 || strpos($function, 'polylang') !== false)) {
                                $is_polylang = true;
                            }

                            if ($is_polylang) {
                                $polylang_hooks_removed[] = [
                                    'priority' => $priority,
                                    'function' => $function,
                                    'accepted_args' => $callback['accepted_args'] ?? 1
                                ];
                                remove_filter('acf/update_value', $function, $priority);
                            }
                        });
                });

            // Also disable all filters temporarily
            remove_all_filters('acf/update_value');
            
            return $polylang_hooks_removed;
        }

        /**
         * Restore Polylang hooks
         */
        protected static function restore_polylang_hooks(array $hooks): void
        {
            // Use Collection to restore hooks
            Collection::collect($hooks)
                ->each(function ($hook) {
                    add_filter('acf/update_value', $hook['function'], $hook['priority'], $hook['accepted_args']);
                });
        }

        /**
         * Log field value for debugging
         */
        protected static function log_field_value(string $label, $value, string $type, string $context = ''): void
        {
            $value_preview = self::format_value_for_log($value, $type);
            $context_str = $context ? " [{$context}]" : '';
            PLGT_Logger::acf_post("Field '{$label}' ({$type}){$context_str}", [
                'field_label' => $label,
                'field_type' => $type,
                'context' => $context,
                'value_preview' => $value_preview
            ], 'debug');
        }

        /**
         * Format value for logging
         */
        protected static function format_value_for_log($value, string $field_type): string
        {
            if ($value === null || $value === false) {
                return 'null';
            }

            if (is_array($value)) {
                return 'array(' . count($value) . ')';
            } elseif (is_object($value)) {
                if (isset($value->ID)) {
                    return 'object(ID:' . $value->ID . ')';
                } elseif (isset($value->term_id)) {
                    return 'object(term_id:' . $value->term_id . ')';
                }
                return 'object(' . get_class($value) . ')';
            } elseif (is_bool($value)) {
                return $value ? 'true' : 'false';
            } else {
                return is_string($value) && strlen($value) > 100 
                    ? substr($value, 0, 100) . '...' 
                    : (string)$value;
            }
        }

        /**
         * Get value summary
         */
        protected static function get_value_summary($value, string $field_type): string
        {
            if ($value === null || $value === false || $value === '') {
                return 'empty';
            }

            if (is_array($value)) {
                $count = count($value);
                if ($field_type === 'repeater') {
                    return "repeater with {$count} rows";
                } elseif ($field_type === 'group') {
                    return "group with {$count} sub fields";
                } else {
                    return "array with {$count} items";
                }
            } elseif (is_object($value)) {
                if (isset($value->ID)) {
                    return "object (ID={$value->ID})";
                }
                return "object (" . get_class($value) . ")";
            } else {
                $str_value = (string)$value;
                $length = strlen($str_value);
                return "string ({$length} chars)";
            }
        }
    }
}