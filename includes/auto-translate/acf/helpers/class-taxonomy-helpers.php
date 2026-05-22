<?php

/**
 * ACF Taxonomy Field Helpers
 * Handles linking taxonomy fields with translated terms
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers')) {
    class Taxonomy_Helpers
    {
        /**
         * Link taxonomy field with translated terms
         * 
         * @param mixed $value The taxonomy value
         * @param array $field Field configuration
         * @param string $target_lang Target language code
         * @return mixed Translated taxonomy value
         */
        public static function link_taxonomy_field($value, $field, $target_lang)
        {
            if (empty($value)) {
                return $value;
            }

            // Handle single term ID
            if (is_numeric($value)) {
                $translated_term_id = \PLGT_Language_Utils::get_term_translation($value, $target_lang);
                return $translated_term_id ? $translated_term_id : null;
            }

            // Handle array of term IDs using Collection
            if (is_array($value)) {
                return Collection::collect($value)
                    ->filter(function ($term_id) {
                        return is_numeric($term_id);
                    })
                    ->map(function ($term_id) use ($target_lang) {
                        return \PLGT_Language_Utils::get_term_translation($term_id, $target_lang);
                    })
                    ->filter(function ($translated_term_id) {
                        return $translated_term_id !== null && $translated_term_id !== false;
                    })
                    ->values()
                    ->all();
            }

            return $value;
        }

        /**
         * Convert taxonomy value to term_id format
         * Used when translation is not found and we need to copy original value
         * 
         * @param mixed $value The taxonomy value (object, array, or term_id)
         * @return mixed term_id, array of term_ids, or original value
         */
        public static function convert_taxonomy_to_term_id_format($value)
        {
            if (empty($value)) {
                return $value;
            }

            if (is_object($value) && isset($value->term_id)) {
                return $value->term_id;
            } elseif (is_array($value)) {
                // Use Collection to extract term IDs
                return Collection::collect($value)
                    ->filter(function ($item) {
                        return (is_object($item) && isset($item->term_id)) || is_numeric($item);
                    })
                    ->map(function ($item) {
                        return is_object($item) ? $item->term_id : $item;
                    })
                    ->values()
                    ->all();
            } elseif (is_numeric($value)) {
                return $value;
            } else {
                return $value;
            }
        }

        /**
         * Handle taxonomy field linking and fallback to original value
         * Links taxonomy field to translation, or converts original value to term_id format if translation not found
         * 
         * @param mixed $original_value The original taxonomy value
         * @param array $field Field configuration
         * @param string $target_lang Target language code
         * @param string $field_label Field label for logging (optional)
         * @param string $context Context for logging (optional, e.g., 'group sub field', 'repeater sub field')
         * @return array Array with keys: 'value' (linked or converted value), 'linked' (bool, whether translation was found)
         */
        public static function handle_taxonomy_field_linking($original_value, $field, $target_lang, $field_label = '', $context = '')
        {
            if (empty($original_value)) {
                return ['value' => $original_value, 'linked' => false];
            }

            $linked_value = self::link_taxonomy_field($original_value, $field, $target_lang);

            if ($linked_value !== null) {
                PLGT_Logger::acf_term('Linked taxonomy field to translation', [
                    'field_label' => $field_label,
                    'context' => $context,
                    'target_lang' => $target_lang
                ], 'debug');
                return ['value' => $linked_value, 'linked' => true];
            } else {
                // No translation found, convert original to term_id format
                $converted_value = self::convert_taxonomy_to_term_id_format($original_value);
                PLGT_Logger::acf_term('No translation found for taxonomy field, copying from main language', [
                    'field_label' => $field_label,
                    'context' => $context,
                    'target_lang' => $target_lang
                ], 'debug');
                return ['value' => $converted_value, 'linked' => false];
            }
        }
    }
}