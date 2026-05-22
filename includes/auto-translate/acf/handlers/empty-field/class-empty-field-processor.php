<?php

/**
 * ACF Post Empty Field Processor
 * Main entry point for processing empty fields (sync functionality)
 * 
 * Follows CHECKLIST: 1️⃣ KIẾN TRÚC & TRÁCH NHIỆM - Single responsibility
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

// Dispatcher is autoloaded via Composer

if (!class_exists('PLGT_Empty_Field_Processor')) {
    class PLGT_Empty_Field_Processor
    {
        /**
         * Process fields - main entry point
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @return void
         */
        public static function process_fields($post_id, $original_id, $original_lang, $new_lang)
        {
            // Ensure we use the actual language of the original post
            $actual_original_lang = function_exists('pll_get_post_language') ? pll_get_post_language($original_id) : $original_lang;
            if ($actual_original_lang && $actual_original_lang !== $original_lang) {
                PLGT_Logger::acf_post("Detected language mismatch for source post {$original_id}", [
                    'original_id' => $original_id,
                    'passed_lang' => $original_lang,
                    'actual_lang' => $actual_original_lang
                ], 'warning');
                $original_lang = $actual_original_lang;
            }

            // Check if ACF is active
            if (!function_exists('get_field_objects')) {
                return;
            }

            // Get ACF fields for post
            $fields = get_field_objects($original_id);
            if (!$fields) {
                return;
            }

            // Process fields using Collection
            Collection::collect($fields)
                ->filter(function ($field) {
                    // Ignore oEmbed and Icon Picker field
                    $field_label = $field['label'] ?? $field['name'] ?? 'unnamed';
                    $should_skip = in_array($field['type'], ['oembed', 'icon_picker']);
                    if ($should_skip) {
                        PLGT_Logger::acf_post("Skipping field '{$field_label}' - ignored type", [
                            'field_label' => $field_label,
                            'field_type' => $field['type']
                        ], 'debug');
                    }
                    return !$should_skip;
                })
                ->each(function ($field, $field_key) use ($post_id, $original_id, $original_lang, $new_lang) {
                    self::process_single_field($post_id, $original_id, $original_lang, $new_lang, $field, $field_key);
                });

            PLGT_Logger::acf_post("Finished processing empty fields", [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'fields_count' => count($fields)
            ], 'info');
        }

        /**
         * Process single field
         * 
         * Extracted logic from class-post-empty-field-handler.php::translate_only_empty()
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @param array $field
         * @param string $field_key
         * @return void
         */
        public static function process_single_field($post_id, $original_id, $original_lang, $new_lang, $field, $field_key)
        {
            try {
                $field_label = $field['label'] ?? $field['name'] ?? 'unnamed';
                $pll_state = isset($field['translations']) ? $field['translations'] : '';
                // CRITICAL: Read original value directly from database to bypass Polylang language context
                $field_name = $field['name'] ?? $field_key;
                $original_value = self::get_field_value_directly_from_db($original_id, $field_key, $field_name, $field);
                $current_value = get_field($field_key, $post_id);

                // Handle post_object/relationship fields - get value using get_field to respect return_format
                if (in_array($field['type'], ['post_object', 'page_link', 'relationship'])) {
                    $return_format = isset($field['return_format']) ? $field['return_format'] : 'id';
                    $original_meta = get_post_meta($original_id, $field_key, true);
                    $current_meta = get_post_meta($post_id, $field_key, true);

                    // If get_field returns false/empty but get_post_meta has value, use meta value and convert
                    if (($original_value === false || $original_value === null || empty($original_value)) && !empty($original_meta) && is_numeric($original_meta)) {
                        if ($return_format === 'object') {
                            $post = get_post($original_meta);
                            $original_value = $post ? $post : $original_meta;
                        } else {
                            $original_value = $original_meta;
                        }
                    }

                    if (($current_value === false || $current_value === null || empty($current_value)) && !empty($current_meta) && is_numeric($current_meta)) {
                        if ($return_format === 'object') {
                            $post = get_post($current_meta);
                            $current_value = $post ? $post : $current_meta;
                        } else {
                            $current_value = $current_meta;
                        }
                    }
                }

                // For group/repeater/clone fields with copy_once/sync, don't skip - we need to process sub_fields
                $is_group_type = in_array($field['type'], ['group', 'repeater', 'flexible_content', 'clone']);
                $should_process_sub_fields = $is_group_type && in_array($pll_state, ['copy_once', 'sync', '']);

                // Use unified helper method to check if field value is empty
                $is_current_empty = PLGT_ACF_Field_Helpers::is_empty_value($current_value, $field['type'], $field);

                // Define field type flags
                $is_media_field = in_array($field['type'], ['image', 'gallery', 'file', 'link']);
                $is_relationship_field = in_array($field['type'], ['post_object', 'page_link', 'relationship']);
                $is_taxonomy_field = $field['type'] === 'taxonomy';

                // CRITICAL: Always process relationship/taxonomy fields to link translations if original has value
                // This ensures relationship fields are properly linked even when target post has values
                $should_link_relationship = ($is_relationship_field || $is_taxonomy_field) && !empty($original_value);

                // Skip if current field already has value (except for group/repeater with copy_once/sync, media fields that are empty, or relationship fields that need linking)
                if (!$is_current_empty && !$should_process_sub_fields && !$should_link_relationship) {
                    PLGT_Logger::acf_post("Skipping field '{$field_label}' - already has value", [
                        'field_key' => $field_key,
                        'field_type' => $field['type']
                    ], 'debug');
                    return;
                }

                // Skip if original value is empty
                PLGT_Logger::acf_post("Checking field '{$field_label}' for processing", [
                    'field_key' => $field_key,
                    'field_type' => $field['type'],
                    'pll_state' => $pll_state,
                    'is_current_empty' => $is_current_empty,
                    'should_process_sub_fields' => $should_process_sub_fields,
                    'should_link_relationship' => $should_link_relationship,
                    'original_value' => $original_value,
                    'original_value_empty' => empty($original_value)
                ], 'debug');

                if (empty($original_value)) {
                    PLGT_Logger::acf_post("Skipping field '{$field_label}' - original value is empty", [
                        'field_key' => $field_key,
                        'field_type' => $field['type']
                    ], 'debug');
                    return;
                }

                PLGT_Logger::acf_post("Processing field '{$field_label}'", [
                    'field_key' => $field_key,
                    'field_type' => $field['type'],
                    'pll_state' => $pll_state,
                    'is_group' => $is_group_type
                ], 'debug');

                // Delegate to Dispatcher
                $translated_value = PLGT_Empty_Field_Dispatcher::dispatch(
                    $post_id,
                    $original_id,
                    $original_lang,
                    $new_lang,
                    $field,
                    $field_key,
                    $original_value,
                    $current_value,
                    $is_current_empty,
                    $pll_state
                );

                // Update field if translated value is not null
                if ($translated_value !== null) {
                    // For group/clone/repeater fields, update each sub field separately
                    if (($field['type'] === 'group' || $field['type'] === 'clone') && is_array($translated_value)) {
                        \PLGT\AutoTranslate\ACF\Fields\Post\Post_Group_Updater::update_field($post_id, $field, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
                    } elseif ($field['type'] === 'repeater' && is_array($translated_value)) {
                        \PLGT\AutoTranslate\ACF\Fields\Post\Post_Repeater_Updater::update_field($post_id, $field, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
                    } else {
                        update_field($field_key, $translated_value, $post_id);
                    }

                    PLGT_Logger::acf_post("Successfully updated field '{$field_label}'", [
                        'field_key' => $field_key,
                        'field_type' => $field['type']
                    ], 'debug');
                } else {
                    PLGT_Logger::acf_post("Field '{$field_label}' - translated_value is null, not updated", [
                        'field_key' => $field_key,
                        'field_type' => $field['type']
                    ], 'debug');
                }
            } catch (Exception $e) {
                $field_label = $field['label'] ?? $field['name'] ?? 'unnamed';
                PLGT_Logger::acf_post("Error processing field '{$field_label}'", [
                    'field_key' => $field_key,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ], 'error');
            }
        }

        /**
         * Get field value directly from database for original post
         * This bypasses Polylang language context issues
         */
        public static function get_field_value_directly_from_db($post_id, $field_key, $field_name, $field)
        {
            global $wpdb;

            // For group, repeater, flexible_content, clone fields - use get_field with cache clearing
            if (in_array($field['type'], ['group', 'repeater', 'flexible_content', 'clone'])) {
                // Aggressively clear ACF cache
                if (function_exists('acf_get_store')) {
                    $store = acf_get_store('values');
                    if ($store && method_exists($store, 'remove')) {
                        $store->remove($post_id);
                        // Also clear for all translated posts to prevent cross-contamination
                        if (function_exists('pll_get_post_translations')) {
                            $translations = pll_get_post_translations($post_id);
                            if ($translations) {
                                Collection::collect($translations)
                                    ->each(function ($translated_post_id) use ($store) {
                                        $store->remove($translated_post_id);
                                    });
                            }
                        }
                    }
                }

                // Clear WordPress object cache
                wp_cache_delete($post_id, 'post_meta');
                clean_post_cache($post_id);

                // Temporarily switch to original post's language context to ensure get_field returns correct value
                $original_lang = function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : null;
                $old_lang = null;
                if ($original_lang && function_exists('PLL') && isset(PLL()->curlang)) {
                    $old_lang = PLL()->curlang;
                    $target_lang_obj = PLL()->model->get_language($original_lang);
                    if ($target_lang_obj) {
                        PLL()->curlang = $target_lang_obj;
                    }
                }

                // Read value using get_field (which will parse group/repeater structure correctly)
                $value = get_field($field_key, $post_id);

                // Restore language context
                if ($old_lang !== null) {
                    PLL()->curlang = $old_lang;
                }

                return $value;
            }

            // For simple fields (text, textarea, wysiwyg, etc.), read directly from database
            $raw_meta_value = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                $post_id,
                $field_name
            ));

            if ($raw_meta_value === null) {
                return null;
            }

            // Unserialize if needed
            if (is_serialized($raw_meta_value)) {
                $raw_meta_value = unserialize($raw_meta_value);
            }

            return $raw_meta_value;
        }
    }
}
