<?php

/**
 * Copies media fields from original term to translated term
 * 
 * @package PLGT_ACF_Term
 */

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PLGT_ACF_Term_Media_Copier
 * 
 * Handles copying media fields (image, file, gallery, link) from original term
 */
class PLGT_ACF_Term_Media_Copier
{
    /**
     * @var PLGT_ACF_Term_Value_Converter
     */
    private $value_converter;

    /**
     * Constructor
     * 
     * @param PLGT_ACF_Term_Value_Converter $value_converter
     */
    public function __construct(PLGT_ACF_Term_Value_Converter $value_converter)
    {
        $this->value_converter = $value_converter;
    }

    /**
     * Check if field should be copied (based on pll_state)
     * 
     * @param string $pll_state The Polylang translation state
     * @return bool
     */
    public function should_copy(string $pll_state): bool
    {
        return in_array($pll_state, ['copy', 'copy_once', '']);
    }

    /**
     * Check if field type is a media field
     * 
     * @param string $field_type The ACF field type
     * @return bool
     */
    public function is_media_field(string $field_type): bool
    {
        return in_array($field_type, ['image', 'link', 'file', 'gallery']);
    }

    /**
     * Copy media field from original term to translated term
     * 
     * @param int $term_id Target term ID
     * @param int $original_id Original term ID
     * @param string $field_name Field name
     * @param string $field_key Field key
     * @param string $field_type Field type
     * @param array $field_object Field object from ACF
     * @return bool Success status
     */
    public function copy_media_field(
        int $term_id,
        int $original_id,
        string $field_name,
        string $field_key,
        string $field_type,
        array $field_object
    ): bool {
        // Get original meta values DIRECTLY from database to get exact format
        global $wpdb;
        $original_meta_value_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            $original_id,
            $field_name
        ));
        $original_meta_key = get_term_meta($original_id, '_' . $field_name, true);

        // Unserialize if needed to check format
        $original_meta_value = $original_meta_value_raw;
        if ($original_meta_value_raw !== null && is_serialized($original_meta_value_raw)) {
            $original_meta_value = unserialize($original_meta_value_raw);
        }

        // Log original values for debugging
        $original_format_desc = is_numeric($original_meta_value) ? 'ID(' . $original_meta_value . ')' : (is_array($original_meta_value) ? 'array(' . count($original_meta_value) . ')' : gettype($original_meta_value));
        PLGT_Logger::acf_term('Copying media field', [
            'field_name' => $field_name,
            'original_format_desc' => $original_format_desc,
            'original_meta_key' => $original_meta_key,
            'term_id' => $term_id,
            'original_id' => $original_id
        ], 'debug');

        // CRITICAL: Use the original field key if available, otherwise use the passed field_key
        // This ensures we use the same field key as the original term
        $target_field_key = !empty($original_meta_key) ? $original_meta_key : $field_key;

        PLGT_Logger::acf_term('Using field key', [
            'target_field_key' => $target_field_key,
            'original_meta_key' => $original_meta_key,
            'passed_field_key' => $field_key,
            'field_name' => $field_name
        ], 'debug');

        // SIMPLE: Copy raw meta value EXACTLY as it is in the original term
        // Use direct SQL to copy the exact serialized value from original term
        // This preserves the exact format (ID, array of IDs, or array of objects) as stored in database
        if ($original_meta_value_raw !== null) {
            // Copy raw serialized value directly using SQL
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
                $term_id,
                $field_name
            ));
            $wpdb->insert(
                $wpdb->termmeta,
                [
                    'term_id' => $term_id,
                    'meta_key' => $field_name,
                    'meta_value' => $original_meta_value_raw // Use raw serialized value
                ],
                ['%d', '%s', '%s']
            );

            // Set meta key reference
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
                $term_id,
                '_' . $field_name
            ));
            $wpdb->insert(
                $wpdb->termmeta,
                [
                    'term_id' => $term_id,
                    'meta_key' => '_' . $field_name,
                    'meta_value' => $target_field_key
                ],
                ['%d', '%s', '%s']
            );

            // Clear cache to ensure ACF reads the new value
            wp_cache_delete($term_id, 'term_meta');
            clean_term_cache($term_id);
            if (function_exists('acf_get_store')) {
                $store = acf_get_store('values');
                if ($store && method_exists($store, 'remove')) {
                    $store->remove('term_' . $term_id);
                    $store->remove("term_{$term_id}_{$field_name}");
                    $store->remove("term_{$term_id}_{$target_field_key}");
                }
            }

            // Verify meta key was set correctly
            $verify_key = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s LIMIT 1",
                $term_id,
                '_' . $field_name
            ));

            if ($verify_key === $target_field_key) {
                PLGT_Logger::acf_term('Successfully copied media field', [
                    'field_name' => $field_name,
                    'original_format_desc' => $original_format_desc,
                    'meta_key_verified' => $target_field_key,
                    'term_id' => $term_id
                ], 'info');
            } else {
                PLGT_Logger::acf_term('WARNING - Meta key verification failed', [
                    'field_name' => $field_name,
                    'expected_key' => $target_field_key,
                    'got_key' => $verify_key,
                    'term_id' => $term_id
                ], 'warning');
                // Fix meta key
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
                    $term_id,
                    '_' . $field_name
                ));
                $wpdb->insert(
                    $wpdb->termmeta,
                    [
                        'term_id' => $term_id,
                        'meta_key' => '_' . $field_name,
                        'meta_value' => $target_field_key
                    ],
                    ['%d', '%s', '%s']
                );
                wp_cache_delete($term_id, 'term_meta');
                clean_term_cache($term_id);
            }

            $result = true;
            PLGT_Logger::acf_term('Copied raw meta value directly from original term', [
                'field_name' => $field_name,
                'format' => $original_format_desc,
                'term_id' => $term_id,
                'original_id' => $original_id
            ], 'debug');
        } else {
            PLGT_Logger::acf_term('ERROR - Original meta value is null', [
                'field_name' => $field_name,
                'term_id' => $term_id,
                'original_id' => $original_id
            ], 'error');
            $result = false;
        }



        // Verify immediately after update using get_field with correct field key
        $verify_value = function_exists('get_field') ? get_field($target_field_key, 'term_' . $term_id) : null;
        $verify_value_desc = $verify_value ? (is_array($verify_value) ? 'array(' . count($verify_value) . ')' : (is_numeric($verify_value) ? $verify_value : 'non-empty')) : 'false/null';
        PLGT_Logger::acf_term('Verification after update - get_field with field key', [
            'target_field_key' => $target_field_key,
            'verify_value' => $verify_value_desc,
            'field_name' => $field_name,
            'term_id' => $term_id
        ], 'debug');

        // Also verify using field name
        $verify_by_name = function_exists('get_field') ? get_field($field_name, 'term_' . $term_id) : null;
        $verify_by_name_desc = $verify_by_name ? (is_array($verify_by_name) ? 'array(' . count($verify_by_name) . ')' : (is_numeric($verify_by_name) ? $verify_by_name : 'non-empty')) : 'false/null';
        PLGT_Logger::acf_term('Verification after update - get_field with field name', [
            'field_name' => $field_name,
            'verify_value' => $verify_by_name_desc,
            'term_id' => $term_id
        ], 'debug');

        // Verify the value was actually saved - use direct SQL to bypass cache
        $saved_value_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            $term_id,
            $field_name
        ));
        $saved_value = $saved_value_raw;
        if ($saved_value !== null && is_serialized($saved_value)) {
            $saved_value = unserialize($saved_value);
        }
        $saved_key = get_term_meta($term_id, '_' . $field_name, true);
        $saved_value_format = is_numeric($saved_value) ? "ID({$saved_value})" : (is_array($saved_value) ? "array(" . count($saved_value) . ")" : gettype($saved_value));
        PLGT_Logger::acf_term('Copied media field', [
            'field_name' => $field_name,
            'field_type' => $field_type,
            'original_id' => $original_id,
            'term_id' => $term_id,
            'result' => $result ? 'success' : 'failed',
            'saved_value_format' => $saved_value_format,
            'saved_key' => $saved_key
        ], 'info');

        return (bool) $result;
    }

    /**
     * Copy repeater row media sub field from original term
     * 
     * @param int $term_id Target term ID
     * @param int $original_id Original term ID
     * @param string $row_sub_field_key The meta key for the row sub field
     * @param array $row_sub_field The sub field configuration
     * @return bool Success status
     */
    public function copy_repeater_row_media_field(
        int $term_id,
        int $original_id,
        string $row_sub_field_key,
        array $row_sub_field
    ): bool {
        global $wpdb;

        // Get original meta values DIRECTLY from database to get exact format
        $original_meta_value_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            $original_id,
            $row_sub_field_key
        ));
        $original_meta_key = get_term_meta($original_id, '_' . $row_sub_field_key, true);

        // Unserialize if needed to check format
        $original_meta_value = $original_meta_value_raw;
        if ($original_meta_value_raw !== null && is_serialized($original_meta_value_raw)) {
            $original_meta_value = unserialize($original_meta_value_raw);
        }

        // Determine the target field key
        $target_field_key = !empty($original_meta_key) ? $original_meta_key : $row_sub_field['key'];

        // Determine the return format of the original field
        $original_field_obj = acf_get_field($target_field_key);
        $return_format = $original_field_obj['return_format'] ?? 'array'; // Default to array if not specified

        // CRITICAL: Copy raw meta value EXACTLY as it is in the original term
        // Use direct SQL to copy the exact serialized value from original term
        // This preserves the exact format (ID, array of IDs, or array of objects) as stored in database
        if ($original_meta_value_raw !== null) {
            // Delete any existing meta to avoid duplicates
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
                $term_id,
                $row_sub_field_key
            ));
            // Copy the raw serialized value directly from DB
            $wpdb->insert(
                $wpdb->termmeta,
                [
                    'term_id' => $term_id,
                    'meta_key' => $row_sub_field_key,
                    'meta_value' => $original_meta_value_raw
                ],
                ['%d', '%s', '%s']
            );
        }
        // Always use the target field key for the reference meta
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
            $term_id,
            '_' . $row_sub_field_key
        ));
        $wpdb->insert(
            $wpdb->termmeta,
            [
                'term_id' => $term_id,
                'meta_key' => '_' . $row_sub_field_key,
                'meta_value' => $target_field_key
            ],
            ['%d', '%s', '%s']
        );

        $original_format_desc = is_numeric($original_meta_value) ? 'ID(' . $original_meta_value . ')' : (is_array($original_meta_value) ? 'array(' . count($original_meta_value) . ')' : gettype($original_meta_value));
        PLGT_Logger::acf_term('Copied raw meta value for repeater row field', [
            'row_sub_field_key' => $row_sub_field_key,
            'original_format' => $original_format_desc,
            'return_format' => $return_format,
            'term_id' => $term_id,
            'original_id' => $original_id
        ], 'debug');

        // CRITICAL: Since we've already copied the raw value directly from DB,
        // we don't need to call acf_update_value which might change the format.
        // The raw value is already in the correct format as stored in the original term.
        // We only need to verify the format matches and restore if needed.
        // Clear ACF cache to ensure it reads the new value
        if (function_exists('acf_get_store')) {
            $store = acf_get_store('values');
            if ($store && method_exists($store, 'remove')) {
                $store->remove('term_' . $term_id);
            }
        }
        wp_cache_delete($term_id, 'term_meta');
        clean_term_cache($term_id);

        // CRITICAL: Final verification - compare raw DB values to ensure format matches
        // Since we copied the raw value directly, they should match, but verify anyway
        $final_check_value_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            $term_id,
            $row_sub_field_key
        ));

        // Compare raw serialized values directly
        $format_matches = ($original_meta_value_raw === $final_check_value_raw);

        if (!$format_matches && $original_meta_value_raw !== null) {
            // Unserialize for logging purposes
            $final_check_value = $final_check_value_raw;
            if ($final_check_value_raw !== null && is_serialized($final_check_value_raw)) {
                $final_check_value = unserialize($final_check_value_raw);
            }

            $original_format = is_numeric($original_meta_value) ? "ID({$original_meta_value})" : (is_array($original_meta_value) ? "array(" . count($original_meta_value) . ")" : gettype($original_meta_value));
            $final_format = is_numeric($final_check_value) ? "ID({$final_check_value})" : (is_array($final_check_value) ? "array(" . count($final_check_value) . ")" : gettype($final_check_value));
            PLGT_Logger::acf_term('CRITICAL - Final format check failed for repeater row field', [
                'row_sub_field_key' => $row_sub_field_key,
                'original_format' => $original_format,
                'final_format' => $final_format,
                'term_id' => $term_id,
                'original_id' => $original_id
            ], 'error');

            // Use direct SQL to restore original raw value
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s",
                $term_id,
                $row_sub_field_key
            ));
            $wpdb->insert(
                $wpdb->termmeta,
                [
                    'term_id' => $term_id,
                    'meta_key' => $row_sub_field_key,
                    'meta_value' => $original_meta_value_raw
                ],
                ['%d', '%s', '%s']
            );

            wp_cache_delete($term_id, 'term_meta');
            clean_term_cache($term_id);
            if (function_exists('acf_get_store')) {
                $store = acf_get_store('values');
                if ($store && method_exists($store, 'remove')) {
                    $store->remove('term_' . $term_id);
                    $store->remove("term_{$term_id}_{$row_sub_field_key}");
                }
            }
            $restored_format = is_numeric($original_meta_value) ? "ID({$original_meta_value})" : (is_array($original_meta_value) ? "array(" . count($original_meta_value) . ")" : gettype($original_meta_value));
            PLGT_Logger::acf_term('Restored original format via direct SQL for repeater row field', [
                'row_sub_field_key' => $row_sub_field_key,
                'restored_format' => $restored_format,
                'term_id' => $term_id
            ], 'info');
        }

        PLGT_Logger::acf_term('Copied repeater row media field', [
            'field_label' => $row_sub_field['label'],
            'field_type' => $row_sub_field['type'],
            'original_id' => $original_id,
            'term_id' => $term_id
        ], 'info');

        return true;
    }
}
