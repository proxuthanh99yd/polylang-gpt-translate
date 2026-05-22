<?php

/**
 * Small utilities for ACF term translation
 */
class PLGT_ACF_Term_Utils
{
    public static function deep_copy_array($array)
    {
        return unserialize(serialize($array));
    }

    /**
    * Check if media value (image/gallery/file) is effectively empty
    * @deprecated Use PLGT_ACF_Field_Helpers::is_empty_value() instead
    */
    public static function is_media_empty($field_type, $value)
    {
        return PLGT_ACF_Field_Helpers::is_empty_value($value, $field_type);
    }

    /**
    * Check if relationship/taxonomy value is empty
    * @deprecated Use PLGT_ACF_Field_Helpers::is_empty_value() instead
    * 
    * RULE 2: Use separate if statements instead of elseif
    */
    public static function is_relation_empty($value)
    {
        // Determine field type from value structure
        $field_type = 'relationship'; // Default
        if (is_object($value) && isset($value->term_id)) {
            $field_type = 'taxonomy';
        }
        
        if (is_array($value) && count($value) > 0) {
            $first_item = $value[0];
            if (is_object($first_item) && isset($first_item->term_id)) {
                $field_type = 'taxonomy';
            }
        }
        
        return PLGT_ACF_Field_Helpers::is_empty_value($value, $field_type);
    }
}

