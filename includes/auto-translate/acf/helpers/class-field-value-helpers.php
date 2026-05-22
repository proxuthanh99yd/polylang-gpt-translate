<?php

/**
 * ACF Field Value Helpers
 * Handles value conversion, formatting, and empty checks
 */

namespace PLGT\AutoTranslate\ACF\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Field_Value_Helpers')) {
    class Field_Value_Helpers
    {
        /**
         * Check if a field value is empty based on field type
         * Unified logic for post, term, and option page handlers
         * 
         * @param mixed $value The field value to check
         * @param string $field_type Field type (image, gallery, file, relationship, taxonomy, etc.)
         * @param array $field_config Optional field configuration for complex checks
         * @return bool True if value is empty, false otherwise
         */
        public static function is_empty_value($value, $field_type, $field_config = [])
        {
            // Basic empty check
            if ($value === null || $value === '' || $value === false) {
                return true;
            }

            // Array empty check
            if (is_array($value) && empty($value)) {
                return true;
            }

            // Media fields (image, file, gallery)
            if (in_array($field_type, ['image', 'file', 'gallery'])) {
                if ($value === 0 || $value === '0' || (is_array($value) && empty($value))) {
                    return true;
                }
                // Check if array has valid items using Collection
                if ($field_type === 'gallery' && is_array($value)) {
                    return !Collection::collect($value)
                        ->contains(function ($item) {
                            return is_numeric($item) || (is_array($item) && isset($item['ID']));
                        });
                }
                // For image/file, check if ID is valid
                if (is_numeric($value) && $value > 0) {
                    return false;
                }
                if (is_array($value) && !empty($value['ID'])) {
                    return false;
                }
                return true;
            }

            // Link field
            if ($field_type === 'link') {
                if (empty($value) || !is_array($value)) {
                    return true;
                }
                return empty($value['url']);
            }

            // Relationship/taxonomy fields
            if (in_array($field_type, ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                if (is_numeric($value) && $value > 0) {
                    return false;
                }
                if (is_object($value)) {
                    if (isset($value->ID) && $value->ID > 0) {
                        return false;
                    }
                    if (isset($value->term_id) && $value->term_id > 0) {
                        return false;
                    }
                    return true;
                }
                if (is_array($value) && count($value) > 0) {
                    // Use Collection to check if any item is valid
                    $has_valid_item = Collection::collect($value)
                        ->contains(function ($item) {
                            return (is_numeric($item) && $item > 0) || 
                                   (is_object($item) && (isset($item->ID) || isset($item->term_id)));
                        });
                    return !$has_valid_item; // Return true if no valid items
                }
                return true;
            }

            // Group/repeater fields
            if (in_array($field_type, ['group', 'repeater', 'flexible_content'])) {
                if (empty($value) || !is_array($value)) {
                    return true;
                }
                if ($field_type === 'repeater') {
                    return count($value) === 0;
                }
                if ($field_type === 'group') {
                    // Use Collection to check if any sub-field is non-empty
                    return Collection::collect($value)
                        ->every(function ($sub_value) {
                            return empty($sub_value);
                        });
                }
            }

            // Default: standard empty check
            return empty($value);
        }
    }
}
