<?php
/**
 * ACF Clone Storage Strategy
 * Handles meta key resolution for seamless vs non-seamless clone fields
 * 
 * Follows RULE 6: Seamless clone must be handled by strategy, not if statements
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

class Clone_Storage_Strategy
{
    /**
     * Resolve meta key for a sub field within a clone field
     * 
     * @param array $clone_field The clone field configuration
     * @param string $sub_field_name The sub field name
     * @param string|null $parent_field_name Optional parent field name (for nested clones)
     * @return string The resolved meta key
     */
    public static function resolve_meta_key(array $clone_field, string $sub_field_name, ?string $parent_field_name = null): string
    {
        $is_seamless = self::is_seamless($clone_field);
        $has_prefix = self::has_prefix_name($clone_field);
        
        // For seamless clone fields without prefix_name, sub fields are stored directly without prefix
        if ($is_seamless && !$has_prefix) {
            return $sub_field_name;
        }
        
        // For non-seamless or prefixed clone fields, sub fields are stored with prefix
        $field_name = $parent_field_name ?? ($clone_field['name'] ?? '');
        if ($field_name) {
            return $field_name . '_' . $sub_field_name;
        }
        
        // Fallback: return sub field name as-is
        return $sub_field_name;
    }
    
    /**
     * Check if clone field is seamless
     * 
     * @param array $clone_field The clone field configuration
     * @return bool
     */
    public static function is_seamless(array $clone_field): bool
    {
        return ($clone_field['type'] ?? '') === 'clone' 
            && isset($clone_field['display']) 
            && $clone_field['display'] === 'seamless';
    }
    
    /**
     * Check if clone field has prefix_name setting
     * 
     * @param array $clone_field The clone field configuration
     * @return bool
     */
    public static function has_prefix_name(array $clone_field): bool
    {
        return ($clone_field['type'] ?? '') === 'clone' 
            && !empty($clone_field['prefix_name']);
    }
    
    /**
     * Get sub field value from post based on storage strategy
     * 
     * @param int $post_id Post ID
     * @param array $clone_field The clone field configuration
     * @param string $sub_field_name The sub field name
     * @param array|null $clone_value Optional clone field value array
     * @return mixed The sub field value
     */
    public static function get_sub_field_value(int $post_id, array $clone_field, string $sub_field_name, ?array $clone_value = null)
    {
        $is_seamless = self::is_seamless($clone_field);
        
        // For seamless clone, get value directly from post (stored as top-level field)
        if ($is_seamless) {
            $meta_key = self::resolve_meta_key($clone_field, $sub_field_name);
            $value = get_field($meta_key, $post_id);
            if ($value !== null && $value !== false) {
                return $value;
            }
        }
        
        // Fallback: get from clone value array if available
        if ($clone_value !== null && isset($clone_value[$sub_field_name])) {
            return $clone_value[$sub_field_name];
        }
        
        return null;
    }
}
