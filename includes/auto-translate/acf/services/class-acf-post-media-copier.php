<?php

/**
 * ACF Post Media Copier
 * Placeholder to mirror term media copier; currently delegates to legacy behavior via update_field.
 */

use PLGT\PLGT_Logger;

class PLGT_ACF_Post_Media_Copier
{
    /**
    * Copy a media field by copying raw post meta, preserving format (ID/array/URL).
    */
    public function copy_media_field($post_id, $original_id, $field_key, array $field, ?string $override_meta_name = null)
    {
        $field_name = $override_meta_name ?: ($field['name'] ?? $field_key);

        // Read raw meta from original post to preserve exact format
        $original_value = get_post_meta($original_id, $field_name, true);

        // Fallback to get_field if meta is empty (ACF may serialize arrays)
        if ($original_value === '' || $original_value === null) {
            $original_value = get_field($field_key, $original_id);
        }

        // If still empty, nothing to do
        if ($original_value === '' || $original_value === null) {
            PLGT_Logger::acf_post('Skip empty media', [
                'field_name' => $field_name,
                'original_id' => $original_id
            ], 'debug');
            return false;
        }

        // Update raw meta on target post
        update_post_meta($post_id, $field_name, $original_value);
        update_post_meta($post_id, '_' . $field_name, $field_key);

        // Clear caches so ACF rereads values
        wp_cache_delete($post_id, 'post_meta');
        clean_post_cache($post_id);
        if (function_exists('acf_get_store')) {
            $store = acf_get_store('values');
            if ($store && method_exists($store, 'remove')) {
                $store->remove($post_id);
            }
        }

        $summary = is_array($original_value) ? 'array(' . count($original_value) . ')' : (is_numeric($original_value) ? "ID({$original_value})" : substr((string)$original_value, 0, 80));
        PLGT_Logger::acf_post('Copied media field', [
            'field_name' => $field_name,
            'field_type' => $field['type'],
            'original_id' => $original_id,
            'post_id' => $post_id,
            'value_summary' => $summary
        ], 'debug');
        return true;
    }

    public function copy_repeater_row_media_field($post_id, $original_id, $row_sub_field_key, array $row_sub_field, ?string $override_meta_name = null)
    {
        return $this->copy_media_field($post_id, $original_id, $row_sub_field_key, $row_sub_field, $override_meta_name);
    }
}

