<?php

/**
 * ACF Post Group Nested Media Handler
 * Handles nested media sub fields (image, link, file, gallery) within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Nested_Media_Handler
{
    /**
     * Normalize media value for DB storage
     * 
     * @param mixed $value
     * @param string $type
     * @return mixed
     */
    private static function normalize_media($value, $type)
    {
        if ($type === 'link') {
            return is_array($value) ? $value : null;
        }

        if ($type === 'gallery') {
            if (!is_array($value)) return [];
            return array_values(array_filter(array_map(function ($v) {
                if (is_numeric($v)) return (int)$v;
                if (is_array($v) && isset($v['ID'])) return (int)$v['ID'];
                if (is_array($v) && isset($v['id'])) return (int)$v['id'];
                return null;
            }, $value)));
        }

        // image / file - ALWAYS convert to attachment ID for DB storage
        if (is_numeric($value)) {
            return (int)$value;
        }

        if (is_array($value)) {
            if (isset($value['ID'])) return (int)$value['ID'];
            if (isset($value['id'])) return (int)$value['id'];
            if (isset($value['url'])) {
                return \PLGT_ACF_Field_Helpers::convert_media_to_id_format($value, $type);
            }
        }

        if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
            return \PLGT_ACF_Field_Helpers::convert_media_to_id_format($value, $type);
        }

        return null;
    }

    /**
     * Handle nested media sub field (copy/copy_once)
     * 
     * @param int $post_id
     * @param array $nested_sub_field
     * @param string $nested_sub_field_key
     * @param mixed $nested_sub_value
     * @param array|false $nested_sub_field_object
     * @param int $original_id
     * @param string $nested_pll_state
     * @return bool True if handled, false otherwise
     */
    public static function handle($post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $original_id, $nested_pll_state)
    {
        if (!in_array($nested_sub_field['type'], ['image', 'link', 'file', 'gallery']) || !in_array($nested_pll_state, ['copy', 'copy_once', ''])) {
            return false;
        }

        // Determine value to save
        $value_to_save = null;

        // Case 1: Refreshing existing value (Cross-site sync or same post)
        if ($original_id === $post_id) {
            $value_to_save = $nested_sub_value;
        } 
        // Case 2: Copying from original post
        else {
             // Get raw meta from original post to ensure fidelity
             $value_to_save = get_post_meta($original_id, $nested_sub_field_key, true);
        }

        // CRITICAL: Normalize media before saving to DB
        // ACF requires specific formats in DB (int for image/file, array<int> for gallery)
        // acf_update_value() is NOT used here because it can serialize arrays incorrectly for media fields
        $normalized_value = self::normalize_media($value_to_save, $nested_sub_field['type']);

        // Update DB directly
        update_post_meta($post_id, $nested_sub_field_key, $normalized_value);
        update_post_meta($post_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);

        // Flush ACF cache to ensure next get_field reads from DB
        if (function_exists('acf_flush_value_cache')) {
            acf_flush_value_cache($post_id, $nested_sub_field_key);
        } elseif (function_exists('acf_get_store')) {
            $store = acf_get_store('values');
            if ($store && method_exists($store, 'remove')) {
                $store->remove("post_{$post_id}_{$nested_sub_field_key}");
            }
        }

        // Verification (READ DB ONLY)
        $verify_meta = get_post_meta($post_id, $nested_sub_field_key, true);
        
        // Log result
        $log_action = ($original_id === $post_id) ? 'Refreshed' : 'Copied';
        $verify_meta_str = is_array($verify_meta) ? 'array(' . count($verify_meta) . ')' : (is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta)));
        
        PLGT_Logger::acf_post("{$log_action} nested media field '{$nested_sub_field['label']}' (DB Only Rule)", [
            'nested_sub_field_key' => $nested_sub_field_key,
            'type' => $nested_sub_field['type'],
            'pll_state' => $nested_pll_state,
            'post_id' => $post_id,
            'original_id' => $original_id,
            'saved_db_value' => $verify_meta_str
        ], 'debug');

        return true;
    }
}
