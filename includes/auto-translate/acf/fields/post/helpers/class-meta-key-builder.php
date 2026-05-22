<?php
/**
 * ACF Meta Key Builder
 * Centralized helper for building ACF meta keys
 * 
 * Follows RULE 14: Meta key building must be centralized, not inline
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

class Meta_Key_Builder
{
    /**
     * Build meta key for group sub field
     * 
     * @param string $field_name Parent field name
     * @param string $sub_key Sub field name
     * @return string Meta key
     */
    public static function build_group_sub_field_key(string $field_name, string $sub_key): string
    {
        return $field_name . '_' . $sub_key;
    }
    
    /**
     * Build meta key for repeater row sub field
     * 
     * @param string $field_name Repeater field name
     * @param int $row_index Row index
     * @param string $sub_key Sub field name
     * @return string Meta key
     */
    public static function build_repeater_row_sub_field_key(string $field_name, int $row_index, string $sub_key): string
    {
        return $field_name . '_' . $row_index . '_' . $sub_key;
    }
    
    /**
     * Build meta key for nested group sub field
     * 
     * @param string $parent_field_key Parent field meta key
     * @param string $nested_sub_key Nested sub field name
     * @return string Meta key
     */
    public static function build_nested_group_sub_field_key(string $parent_field_key, string $nested_sub_key): string
    {
        return $parent_field_key . '_' . $nested_sub_key;
    }
    
    /**
     * Build meta key for nested repeater row sub field
     * 
     * @param string $nested_field_key Nested field meta key
     * @param int $row_index Row index
     * @param string $sub_key Sub field name
     * @return string Meta key
     */
    public static function build_nested_repeater_row_sub_field_key(string $nested_field_key, int $row_index, string $sub_key): string
    {
        return $nested_field_key . '_' . $row_index . '_' . $sub_key;
    }
    
    /**
     * Build field reference meta key (_field_name)
     * 
     * @param string $field_name Field name
     * @return string Field reference meta key
     */
    public static function build_field_reference_key(string $field_name): string
    {
        return '_' . $field_name;
    }
}
