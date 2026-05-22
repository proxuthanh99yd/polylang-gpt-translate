<?php

/**
 * ACF Field Helpers Base
 * Base utilities and common methods for ACF field helpers
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Field_Helpers_Base')) {
    class Field_Helpers_Base
    {
        /**
         * Get value summary for logging
         *
         * @param mixed $val
         * @return string
         */
        public static function get_value_summary_for_log($val)
        {
            if ($val === null) {
                return 'null';
            } elseif ($val === false) {
                return 'false';
            } elseif ($val === '') {
                return 'empty_string';
            } elseif (is_array($val)) {
                return 'array(' . count($val) . ')';
            } elseif (is_numeric($val)) {
                return "ID({$val})";
            } elseif (empty($val)) {
                return 'empty';
            } else {
                return substr(strval($val), 0, 30);
            }
        }

        /**
         * Format value for logging (short format)
         * Returns a concise string representation of a value for error_log
         * 
         * @param mixed $value The value to format
         * @return string Formatted string (e.g., "123", "array(5)", "object(ID:456)", "null")
         */
        public static function format_value_for_log($value)
        {
            if ($value === null) {
                return 'null';
            }

            if (is_numeric($value)) {
                return (string)$value;
            }

            if (is_array($value)) {
                return 'array(' . count($value) . ')';
            }

            if (is_object($value)) {
                if (isset($value->ID)) {
                    return 'object(ID:' . $value->ID . ')';
                } elseif (isset($value->term_id)) {
                    return 'object(term_id:' . $value->term_id . ')';
                } else {
                    return 'object(' . get_class($value) . ')';
                }
            }

            if (is_bool($value)) {
                return $value ? 'true' : 'false';
            }

            if (is_string($value)) {
                return strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value;
            }

            return gettype($value);
        }

        /**
         * Format relationship field value for detailed logging
         * Returns detailed string representation including ID extraction
         * 
         * @param mixed $value The relationship value (object, array, or ID)
         * @return string Formatted string (e.g., "object(ID:123)", "array(3)", "123")
         */
        public static function format_relationship_value_for_log($value)
        {
            if ($value === null) {
                return 'null';
            }

            if (is_object($value)) {
                if (isset($value->ID)) {
                    return 'object(ID:' . $value->ID . ')';
                } else {
                    return 'object(' . get_class($value) . ')';
                }
            }

            if (is_array($value)) {
                // Use Collection to extract IDs for logging
                $ids = Collection::collect($value)
                    ->filter(function ($item) {
                        return (is_object($item) && isset($item->ID)) || is_numeric($item);
                    })
                    ->map(function ($item) {
                        return is_object($item) ? $item->ID : $item;
                    })
                    ->take(5)
                    ->all();
                
                if (!empty($ids)) {
                    return 'array(' . count($value) . ' items, IDs: ' . implode(', ', $ids) . (count($value) > 5 ? '...' : '') . ')';
                }
                return 'array(' . count($value) . ')';
            }

            if (is_numeric($value)) {
                return (string)$value;
            }

            return gettype($value);
        }
    }
}
