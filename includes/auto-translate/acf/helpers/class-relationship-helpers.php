<?php

/**
 * ACF Relationship Field Helpers
 * Handles linking relationship fields (post_object, page_link, relationship) with translated posts
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers')) {
    class Relationship_Helpers
    {
        /**
         * Link relationship field (post_object, page_link, relationship) with translated posts
         * 
         * @param mixed $value The relationship value
         * @param array $field Field configuration
         * @param string $target_lang Target language code
         * @return mixed Translated relationship value
         */
        public static function link_relationship_field($value, $field, $target_lang)
        {
            if ($value === null || $value === '' || $value === false) {
                return $value;
            }

            $acf_type = $field['type'];
            $is_multiple = isset($field['multiple']) && $field['multiple'];

            // Helper: get post object, ID, or URL for translated post
            $get_translated = function ($item, $acf_type) use ($target_lang) {
                $post_id = null;
                // Xử lý cả trường hợp string số
                if (is_numeric($item) && (string)(int)$item === (string)$item) {
                    $post_id = (int)$item;
                } elseif (is_object($item) && isset($item->ID)) {
                    $post_id = (int)$item->ID;
                } elseif ($acf_type === 'page_link' && is_string($item)) {
                    // Nếu là số, coi như post ID
                    if (is_numeric($item) && (string)(int)$item === (string)$item) {
                        $post_id = (int)$item;
                    } else {
                        $post_id = url_to_postid($item);
                    }
                }
                if (!$post_id) {
                    PLGT_Logger::acf_field_helpers('link_relationship_field - Could not extract post_id from item', [
                        'item' => is_object($item) ? get_class($item) : gettype($item),
                        'acf_type' => $acf_type,
                        'target_lang' => $target_lang
                    ], 'debug');
                    return null;
                }
                error_log("RELATIONSHIP_DEBUG: calling get_post_translation for post_id={$post_id}, target_lang={$target_lang}");
                $translated_post_id = \PLGT_Language_Utils::get_post_translation($post_id, $target_lang);
                error_log("RELATIONSHIP_DEBUG: get_post_translation result - post_id={$post_id}, translated_post_id={$translated_post_id}, has_translation=" . ($translated_post_id && $translated_post_id !== $post_id ? 'YES' : 'NO'));
                if (!$translated_post_id) {
                    PLGT_Logger::acf_field_helpers('link_relationship_field - No translation found', [
                        'post_id' => $post_id,
                        'target_lang' => $target_lang
                    ], 'debug');
                    return null;
                }
                PLGT_Logger::acf_field_helpers('link_relationship_field - Found translation', [
                    'post_id' => $post_id,
                    'translated_post_id' => $translated_post_id,
                    'target_lang' => $target_lang
                ], 'debug');
                if ($acf_type === 'page_link') {
                    return $translated_post_id;
                } elseif (is_object($item)) {
                    $translated_post = get_post($translated_post_id);
                    return $translated_post ? $translated_post : null;
                } else {
                    return $translated_post_id;
                }
            };

            // Nếu là object WP_Post
            if (is_object($value) && isset($value->ID)) {
                $translated = $get_translated($value, $acf_type);
                return $translated ? $translated : null;
            }
            // Nếu là string (page_link) hoặc string số
            if ($acf_type === 'page_link' && is_string($value)) {
                $translated = $get_translated($value, $acf_type);
                return $translated ? $translated : null;
            }
            if (is_string($value) && is_numeric($value) && (string)(int)$value === (string)$value) {
                $translated = $get_translated($value, $acf_type);
                return $translated ? $translated : null;
            }
            // Nếu là số (ID)
            if (is_int($value)) {
                $translated = $get_translated($value, $acf_type);
                return $translated ? $translated : null;
            }
            // Nếu là array (multiple) - use Collection
            if (is_array($value)) {
                return Collection::collect($value)
                    ->map(function ($item) use ($get_translated, $acf_type) {
                        return $get_translated($item, $acf_type);
                    })
                    ->filter(function ($translated) {
                        return $translated !== null && $translated !== false;
                    })
                    ->values()
                    ->all();
            }
            // Trường hợp khác, trả về null
            PLGT_Logger::acf_field_helpers('link_relationship_field - Unsupported value type, returning null', [
                'value' => $value,
                'value_type' => gettype($value),
                'acf_type' => $acf_type
            ], 'debug');
            return null;
        }

        /**
         * Convert relationship field value to ID format based on return_format
         * Used to normalize relationship field values for ACF storage
         * 
         * @param mixed $linked_value The linked value (object, array, or ID)
         * @param array $field Field configuration with return_format
         * @return mixed ID, array of IDs, or original value
         */
        public static function convert_relationship_to_id_format($linked_value, $field)
        {
            if ($linked_value === null) {
                return null;
            }

            $return_format = isset($field['return_format']) ? $field['return_format'] : 'id';

            // If return_format is 'id' or empty, convert to ID format
            if ($return_format === 'id' || $return_format === '') {
                if (is_object($linked_value) && isset($linked_value->ID)) {
                    return $linked_value->ID;
                } elseif (is_array($linked_value)) {
                    // Use Collection to extract IDs
                    return Collection::collect($linked_value)
                        ->filter(function ($item) {
                            return (is_object($item) && isset($item->ID)) || is_numeric($item);
                        })
                        ->map(function ($item) {
                            return is_object($item) ? $item->ID : $item;
                        })
                        ->values()
                        ->all();
                } else {
                    return $linked_value;
                }
            } else {
                // Keep object format
                return $linked_value;
            }
        }

        /**
         * Convert original relationship value to ID format
         * Used when translation is not found and we need to copy original value
         * 
         * @param mixed $original_value The original value (object, array, or ID)
         * @param array $field Field configuration with return_format
         * @return mixed ID, array of IDs, or original value
         */
        public static function convert_original_relationship_to_id_format($original_value, $field)
        {
            if (empty($original_value)) {
                return $original_value;
            }

            $return_format = isset($field['return_format']) ? $field['return_format'] : 'id';

            // If return_format is 'id' or empty, convert to ID format
            if ($return_format === 'id' || $return_format === '') {
                if (is_object($original_value) && isset($original_value->ID)) {
                    return $original_value->ID;
                } elseif (is_array($original_value)) {
                    // Use Collection to extract IDs
                    return Collection::collect($original_value)
                        ->filter(function ($item) {
                            return (is_object($item) && isset($item->ID)) || is_numeric($item);
                        })
                        ->map(function ($item) {
                            return is_object($item) ? $item->ID : $item;
                        })
                        ->values()
                        ->all();
                } elseif (is_numeric($original_value)) {
                    return $original_value;
                } else {
                    return $original_value;
                }
            } else {
                // Keep original format
                return $original_value;
            }
        }

        /**
         * Handle relationship field linking with fallback
         * Links relationship field to translation, or converts original value to ID format if translation not found
         * 
         * @param mixed $original_value The original relationship value
         * @param array $field Field configuration with return_format
         * @param string $target_lang Target language code
         * @param string $field_label Field label for logging (optional)
         * @param string $context Context for logging (optional, e.g., 'group sub field', 'repeater sub field')
         * @param bool $keep_current_on_fail Whether to keep current value (null) if translation not found, instead of copying original
         * @return array Array with keys: 'value' (linked or converted value, or null), 'linked' (bool, whether translation was found)
         */
        public static function handle_relationship_field_linking($original_value, $field, $target_lang, $field_label = '', $context = '', $keep_current_on_fail = false)
        {
            if (empty($original_value)) {
                return ['value' => null, 'linked' => false];
            }

            $linked_value = self::link_relationship_field($original_value, $field, $target_lang);

            if ($linked_value !== null) {
                $converted_value = self::convert_relationship_to_id_format($linked_value, $field);
                $log_label = $context ? "{$context} '{$field_label}'" : "field '{$field_label}'";
                $value_log = is_numeric($converted_value) ? $converted_value : (is_array($converted_value) ? 'array(' . count($converted_value) . ')' : gettype($converted_value));
                PLGT_Logger::acf_field_helpers("Linked relationship {$log_label} to translation", [
                    'log_label' => $log_label,
                    'saving_value' => $value_log,
                    'target_lang' => $target_lang
                ], 'info');
                return ['value' => $converted_value, 'linked' => true];
            } else {
                // No translation found
                if ($keep_current_on_fail) {
                    $log_label = $context ? "{$context} '{$field_label}'" : "field '{$field_label}'";
                    PLGT_Logger::acf_field_helpers("No translation found for relationship {$log_label}, keeping current value", [
                        'log_label' => $log_label,
                        'target_lang' => $target_lang
                    ], 'debug');
                    return ['value' => null, 'linked' => false];
                } else {
                    // Copy from main language
                    $converted_value = self::convert_original_relationship_to_id_format($original_value, $field);
                    $log_label = $context ? "{$context} '{$field_label}'" : "field '{$field_label}'";
                    $value_log = is_numeric($converted_value) ? $converted_value : (is_array($converted_value) ? 'array(' . count($converted_value) . ')' : gettype($converted_value));
                    PLGT_Logger::acf_field_helpers("No translation found for relationship {$log_label}, copying from main language", [
                        'log_label' => $log_label,
                        'saving_value' => $value_log,
                        'target_lang' => $target_lang
                    ], 'debug');
                    return ['value' => $converted_value, 'linked' => false];
                }
            }
        }
    }
}