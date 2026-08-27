<?php

/**
 * ACF Post Group Media Handler
 * Handles media field (image/link/file/gallery) updates within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Logger;
use PLGT_ACF_Post_Blocker_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Media_Handler
{
    /**
     * Handle nested media sub field
     * 
     * NOTE (RULE 4): This method handles media-specific nested logic (media field conversion).
     * It does NOT duplicate core nested traversal logic from Group_Nested_Handler.
     * This is a specialized handler for media fields within nested structures.
     */
    public static function handle_nested_media_sub_field($post_id, $nested_sub_field, $nested_sub_field_key, $nested_sub_value, $nested_sub_field_object, $original_id, $is_seamless, $sub_field_key, $sub_field_object, $nested_sub_key)
    {
        if (!in_array($nested_sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
            return;
        }

        // Normalize media value to proper DB storage format
        // return_format is ignored - storage layer doesn't care about presentation
        $value_to_update = self::normalize_media_value($nested_sub_value, $nested_sub_field['type']);


        // For media fields, use acf_update_value() with field object for nested sub fields
        acf_update_value($value_to_update, $post_id, $nested_sub_field_object);

        // Also ensure meta key is set correctly
        update_post_meta($post_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);

        // CRITICAL: For nested sub fields in seamless clone, need to update parent group field
        // to ensure ACF recognizes the nested field update and get_field() can read it
        if ($is_seamless && $sub_field_key && $sub_field_object) {
            // Get current parent group value and update the nested sub field in it
            $parent_value = get_field($sub_field_key, $post_id);
            if ($parent_value !== false && is_array($parent_value)) {
                // Update nested sub field in parent array
                $parent_value[$nested_sub_key] = $value_to_update;
                // Update parent group field to trigger ACF hooks
                acf_update_value($parent_value, $post_id, $sub_field_object);
                PLGT_Logger::acf_post('Updated parent group field to include nested sub field', [
                    'sub_field_key' => $sub_field_key,
                    'nested_sub_key' => $nested_sub_key,
                    'post_id' => $post_id
                ], 'debug');
            }
        }

        // Verify value was saved correctly by reading it back
        $verify_value = get_field($nested_sub_field_key, $post_id);
        $verify_meta = get_post_meta($post_id, $nested_sub_field_key, true);
        $value_type_desc = gettype($value_to_update) . (is_array($value_to_update) ? ', count=' . count($value_to_update) : '') . (is_numeric($value_to_update) ? ', value=' . $value_to_update : '');
        PLGT_Logger::acf_post('Updated nested sub field using acf_update_value', [
            'nested_sub_field_label' => $nested_sub_field['label'],
            'nested_sub_field_type' => $nested_sub_field['type'],
            'nested_sub_field_key' => $nested_sub_field_key,
            'value_type' => $value_type_desc,
            'post_id' => $post_id
        ], 'debug');
        $verify_value_desc = is_array($verify_value) ? 'array(' . count($verify_value) . ')' : (is_numeric($verify_value) ? 'ID=' . $verify_value : (empty($verify_value) ? 'empty' : gettype($verify_value)));
        $verify_meta_desc = is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta));
        PLGT_Logger::acf_post('Verification after update', [
            'nested_sub_field_key' => $nested_sub_field_key,
            'verify_value' => $verify_value_desc,
            'verify_meta' => $verify_meta_desc,
            'post_id' => $post_id
        ], 'debug');
    }

    /**
     * MEDIA FIELD STORAGE RULE (ACF Internals)
     * - image/file: attachment_id (int) - DB always stores ID regardless of return_format
     * - gallery: array<int> - DB stores array of attachment IDs
     * - link: array - DB stores array
     * return_format is ignored at storage level, only affects get_field() display
     */
    private static function normalize_media_value($value, string $type)
    {
        if ($type === 'link') {
            return is_array($value) ? $value : null;
        }

        if ($type === 'gallery') {
            if (!is_array($value)) return [];

            return array_values(array_filter(array_map(function ($item) {
                if (is_numeric($item)) return (int)$item;
                if (is_array($item) && isset($item['ID'])) return (int)$item['ID'];
                if (is_array($item) && isset($item['id'])) return (int)$item['id'];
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
     * Handle sub field media (for direct sub fields in group)
     */
    public static function handle_sub_field_media($post_id, $sub_field, $sub_field_key, $sub_value, $sub_field_object, $original_id, $sub_field_label)
    {
        if (!in_array($sub_field['type'], ['image', 'link', 'file', 'gallery'])) {
            return;
        }

        // Normalize media value to proper DB storage format
        // return_format is ignored - storage layer doesn't care about presentation
        $normalized_value = self::normalize_media_value($sub_value, $sub_field['type']);

        // For cross-site sync, download missing attachments
        if (in_array($sub_field['type'], ['image', 'file']) && $normalized_value && $original_id && $original_id !== $post_id) {
            $attachment_exists = get_post($normalized_value);
            if (!$attachment_exists || $attachment_exists->post_type !== 'attachment') {
                PLGT_Logger::acf_post('Media attachment not found on target site, attempting to download', [
                    'sub_field_label' => $sub_field_label,
                    'field_type' => $sub_field['type'],
                    'attachment_id' => $normalized_value,
                    'original_id' => $original_id,
                    'post_id' => $post_id
                ], 'debug');

                // Try to get URL from source post
                $source_url = get_post_meta($original_id, $sub_field_key, true);
                if (is_array($source_url) && isset($source_url['url'])) {
                    $source_url = $source_url['url'];
                } elseif (!is_string($source_url) || !filter_var($source_url, FILTER_VALIDATE_URL)) {
                    // Try to get URL from sub_value array
                    $source_url = isset($sub_value['url']) ? $sub_value['url'] : null;
                }

                if ($source_url && filter_var($source_url, FILTER_VALIDATE_URL)) {
                    $new_attachment_id = self::download_and_create_attachment($source_url, $post_id);
                    if ($new_attachment_id) {
                        $normalized_value = $new_attachment_id;
                        PLGT_Logger::acf_post('Successfully downloaded and created new attachment', [
                            'sub_field_label' => $sub_field_label,
                            'field_type' => $sub_field['type'],
                            'old_attachment_id' => $sub_value['ID'] ?? null,
                            'new_attachment_id' => $normalized_value,
                            'source_url' => $source_url,
                            'post_id' => $post_id
                        ], 'info');
                    } else {
                        PLGT_Logger::acf_post('Failed to download attachment', [
                            'sub_field_label' => $sub_field_label,
                            'field_type' => $sub_field['type'],
                            'source_url' => $source_url,
                            'post_id' => $post_id
                        ], 'warning');
                    }
                }
            }
        }

        // For gallery fields, download missing attachments
        if ($sub_field['type'] === 'gallery' && is_array($normalized_value) && $original_id && $original_id !== $post_id) {
            foreach ($normalized_value as $index => $attachment_id) {
                $attachment_exists = get_post($attachment_id);
                if (!$attachment_exists || $attachment_exists->post_type !== 'attachment') {
                    PLGT_Logger::acf_post('Gallery attachment not found on target site', [
                        'sub_field_label' => $sub_field_label,
                        'attachment_id' => $attachment_id,
                        'index' => $index,
                        'original_id' => $original_id,
                        'post_id' => $post_id
                    ], 'debug');

                    // For gallery, we can't easily determine source URL, so skip for now
                    // Gallery attachments should be handled at the main post level
                }
            }
        }

        $value_to_update = $normalized_value;

        // For media fields, use acf_update_value() with field object
        // This ensures proper ACF field context and storage
        acf_update_value($value_to_update, $post_id, $sub_field_object);

        // Also ensure meta key is set correctly
        update_post_meta($post_id, '_' . $sub_field_key, $sub_field['key']);

        // Verify value was saved correctly by reading it back
        $verify_value = get_field($sub_field_key, $post_id);
        $verify_meta = get_post_meta($post_id, $sub_field_key, true);
        $value_type_desc = gettype($value_to_update) . (is_array($value_to_update) ? ', count=' . count($value_to_update) : '') . (is_numeric($value_to_update) ? ', value=' . $value_to_update : '');
        PLGT_Logger::acf_post('Updated media field using acf_update_value', [
            'sub_field_label' => $sub_field_label,
            'sub_field_type' => $sub_field['type'],
            'sub_field_key' => $sub_field_key,
            'value_type' => $value_type_desc,
            'post_id' => $post_id
        ], 'debug');
        $verify_value_desc = is_array($verify_value) ? 'array(' . count($verify_value) . ')' : (is_numeric($verify_value) ? 'ID=' . $verify_value : (empty($verify_value) ? 'empty' : gettype($verify_value)));
        $verify_meta_desc = is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta));
        PLGT_Logger::acf_post('Verification after update', [
            'sub_field_key' => $sub_field_key,
            'verify_value' => $verify_value_desc,
            'verify_meta' => $verify_meta_desc,
            'post_id' => $post_id
        ], 'debug');
    }

    /**
     * Download and create attachment from URL
     *
     * @param string $url Source URL
     * @param int $post_id Post ID to attach to
     * @return int|false Attachment ID or false on failure
     */
    private static function download_and_create_attachment($url, $post_id)
    {
        $url = \plgt_is_safe_remote_media_url($url);
        if (!$url) {
            PLGT_Logger::acf_post('Blocked unsafe group media URL', [
                'post_id' => $post_id
            ], 'warning');
            return false;
        }

        // Check if already exists
        $existing_id = attachment_url_to_postid($url);
        if ($existing_id) {
            PLGT_Logger::acf_post('Attachment already exists for URL', [
                'url' => $url,
                'existing_attachment_id' => $existing_id,
                'post_id' => $post_id
            ], 'debug');
            return $existing_id;
        }

        // Download and create attachment
        PLGT_Logger::acf_post('Downloading attachment from URL', [
            'url' => $url,
            'post_id' => $post_id
        ], 'info');

        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        // Extract filename from URL
        $url_path = parse_url($url, PHP_URL_PATH);
        $file_name = '';
        if (is_string($url_path) && '' !== $url_path) {
            $file_name = basename($url_path);
        }
        if (!$file_name) {
            $file_name = md5($url);
        }

        // Download file using wp_remote_get for better control over localhost URLs
        $response = wp_remote_get($url, [
            'timeout' => 30,
            'redirection' => 5,
            'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . get_bloginfo('url'),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            PLGT_Logger::acf_post('Failed to download attachment from URL', [
                'url' => $url,
                'error' => is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response),
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        $image_data = wp_remote_retrieve_body($response);
        if (empty($image_data)) {
            PLGT_Logger::acf_post('Empty response body when downloading attachment', [
                'url' => $url,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        // Create temp file
        $temp_file = wp_tempnam($file_name);
        if (!$temp_file) {
            PLGT_Logger::acf_post('Failed to create temp file for attachment download', [
                'url' => $url,
                'file_name' => $file_name,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        // Write image data to temp file
        $fp = fopen($temp_file, 'wb');
        if (!$fp) {
            PLGT_Logger::acf_post('Failed to open temp file for writing', [
                'temp_file' => $temp_file,
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        fwrite($fp, $image_data);
        fclose($fp);

        // Prepare file array for media_handle_sideload
        $file_array = [
            'name' => $file_name,
            'type' => wp_get_image_mime($temp_file) ?: 'image/jpeg',
            'tmp_name' => $temp_file,
            'error' => 0,
            'size' => filesize($temp_file)
        ];

        // Temporarily disable post meta blocker for attachment creation
        // This allows media_handle_sideload to properly generate thumbnails and metadata
        $was_blocking = PLGT_ACF_Post_Blocker_Manager::is_translating();
        if ($was_blocking) {
            // Temporarily remove the post meta update blocker that interferes with attachment creation
            remove_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);
            remove_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);
        }

        // Upload and attach
        $attachment_id = media_handle_sideload($file_array, $post_id);

        // Re-enable blocker after attachment creation
        if ($was_blocking) {
            // Re-add the post meta update blocker
            add_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);
            add_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);
        }

        // Clean up temp file
        if (file_exists($temp_file)) {
            unlink($temp_file);
        }

        if (is_wp_error($attachment_id)) {
            PLGT_Logger::acf_post('Failed to create attachment from downloaded file', [
                'url' => $url,
                'error' => $attachment_id->get_error_message(),
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        PLGT_Logger::acf_post('Successfully created attachment from downloaded URL', [
            'url' => $url,
            'attachment_id' => $attachment_id,
            'post_id' => $post_id
        ], 'info');

        return $attachment_id;
    }
}