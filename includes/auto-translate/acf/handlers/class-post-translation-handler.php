<?php

/**
 * ACF Post Translation Handler
 * Main translation logic for ACF post fields
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Translation_Handler')) {
    // Base class is autoloaded via Composer
    class PLGT_ACF_Post_Translation_Handler extends PLGT_ACF_Post_Handler_Base
    {
        /**
         * Recursively check if field contains blocked sub-fields (relationship, taxonomy, post_object, page_link)
         */
        private static function has_blocked_sub_fields($field, $blocked_types = ['relationship', 'taxonomy', 'post_object', 'page_link'])
        {
            if (isset($field['sub_fields']) && is_array($field['sub_fields'])) {
                foreach ($field['sub_fields'] as $sub_field) {
                    // Check direct field type
                    if (isset($sub_field['type']) && in_array($sub_field['type'], $blocked_types)) {
                        return true;
                    }

                    // Recursively check nested sub-fields (for groups, clones, etc.)
                    if (self::has_blocked_sub_fields($sub_field, $blocked_types)) {
                        return true;
                    }
                }
            }

            return false;
        }

        /**
         * Translate ACF fields for post without triggering duplicate hooks
         * Main entry point for full translation
         */
        public static function translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
        {
            if (!self::is_acf_active()) {
                return;
            }

            // CRITICAL: For cross-site sync, switch to target language context before getting fields
            // This ensures we get field definitions with correct translations settings from target language
            $is_cross_site_sync = ($original_id === $post_id);
            $acf_entity_sync_policy = 'import';
            if ($is_cross_site_sync) {
                $acf_entity_sync_policy = sanitize_key(get_post_meta($post_id, '_plgt_acf_entity_sync_policy', true));
                if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
                    $acf_entity_sync_policy = 'skip';
                }
            }
            $skip_acf_entity_fields = $is_cross_site_sync && $acf_entity_sync_policy === 'skip';
            $old_curlang = null;

            if ($is_cross_site_sync && function_exists('PLL') && isset(PLL()->curlang)) {
                $old_curlang = PLL()->curlang;
                // Switch to target language to get field definitions from target language context
                if (function_exists('pll_languages_list')) {
                    $languages = pll_languages_list(['fields' => 'slug']);
                    if (in_array($new_lang, $languages)) {
                        $target_lang_obj = PLL()->model->get_language($new_lang);
                        if ($target_lang_obj) {
                            PLL()->curlang = $target_lang_obj;
                            PLGT_Logger::acf_post('Switched to target language context for getting ACF field definitions', [
                                'post_id' => $post_id,
                                'target_lang' => $new_lang,
                                'old_lang' => $old_curlang ? $old_curlang->slug : 'null'
                            ], 'debug');
                        }
                    }
                }
            }

            $fields = self::get_acf_fields($original_id);

            // Add clone fields detected from meta keys
            $clone_fields = self::get_clone_fields_from_meta($original_id);
            foreach ($clone_fields as $clone_field_key => $clone_field) {
                if (!isset($fields[$clone_field_key])) {
                    $fields[$clone_field_key] = $clone_field;
                    PLGT_Logger::acf_post('Added clone field from meta keys to translation', [
                        'field_key' => $clone_field_key,
                        'field_name' => $clone_field['name'] ?? '',
                        'post_id' => $post_id
                    ], 'debug');
                }
            }

            if (empty($fields)) {
                PLGT_Logger::acf_post('No ACF fields found for translation', [
                    'post_id' => $post_id,
                    'original_id' => $original_id
                ], 'warning');

                // Restore language context
                if ($old_curlang !== null && function_exists('PLL') && isset(PLL()->curlang)) {
                    PLL()->curlang = $old_curlang;
                }
                return;
            }

            // Restore language context after getting fields
            if ($old_curlang !== null && function_exists('PLL') && isset(PLL()->curlang)) {
                PLL()->curlang = $old_curlang;
                PLGT_Logger::acf_post('Restored language context after getting ACF field definitions', [
                    'post_id' => $post_id,
                    'restored_lang' => $old_curlang->slug ?? 'null'
                ], 'debug');
            }

            // Log field types to identify group/repeater fields
            $field_types = [];
            foreach ($fields as $field_key => $field) {
                $field_types[$field_key] = [
                    'type' => $field['type'] ?? 'unknown',
                    'label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                    'has_sub_fields' => !empty($field['sub_fields']),
                    'sub_fields_count' => !empty($field['sub_fields']) ? count($field['sub_fields']) : 0
                ];
            }

            PLGT_Logger::acf_post('Starting ACF fields translation', [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'is_cross_site_sync' => $is_cross_site_sync,
                'acf_entity_sync_policy' => $acf_entity_sync_policy,
                'skip_acf_entity_fields' => $skip_acf_entity_fields,
                'fields_count' => count($fields),
                'field_keys' => array_keys($fields),
                'field_types' => $field_types,
                'source_lang' => $original_lang,
                'target_lang' => $new_lang
            ], 'info');

            // Process fields using Collection
            Collection::collect($fields)
                ->filter(function ($field) {
                    // Skip ignored fields
                    return !self::should_ignore_field($field);
                })
                ->each(function ($field, $field_key) use ($post_id, $original_id, $original_lang, $new_lang, $is_cross_site_sync, $skip_acf_entity_fields) {
                    try {
                        // CRITICAL: For cross-site sync (when original_id === post_id), force update all fields
                        // that should be translated, regardless of whether they are empty or not.
                        // This is because imported data from source site needs to be translated to target language.
                        $is_cross_site_sync = ($original_id === $post_id);

                        $pll_state = self::get_pll_state($field);
                        // CRITICAL: Read original value directly from database to bypass Polylang language context
                        $field_name = $field['name'] ?? $field_key;
                        $original_value = self::get_field_value_directly_from_db($original_id, $field_key, $field_name, $field);
                        $current_value = self::get_field_value($field_key, $field, $post_id);

                        // Debug logging for cross-site sync
                        if ($is_cross_site_sync) {
                            PLGT_Logger::acf_post('Processing field in cross-site sync', [
                                'field_key' => $field_key,
                                'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                'field_type' => $field['type'] ?? 'unknown',
                                'pll_state' => $pll_state,
                                'original_value_type' => gettype($original_value),
                                'original_value_empty' => empty($original_value),
                                'original_value_length' => is_string($original_value) ? strlen($original_value) : null,
                                'original_value_count' => is_array($original_value) ? count($original_value) : null,
                                'current_value_type' => gettype($current_value),
                                'current_value_empty' => empty($current_value),
                                'current_value_length' => is_string($current_value) ? strlen($current_value) : null,
                                'current_value_count' => is_array($current_value) ? count($current_value) : null
                            ], 'debug');
                        }

                        // Use unified handler for pll_state logic
                        $is_current_empty = empty($current_value);
                        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
                            $field,
                            $original_value,
                            $current_value,
                            $pll_state,
                            $original_lang,
                            $new_lang,
                            'full',
                            $is_current_empty
                        );

                        // For cross-site sync, force should_update to true if field should be translated
                        if ($is_cross_site_sync && ($pll_state === '' || $pll_state === 'translate' || $pll_state === 'translate_once')) {
                            if ($result['value'] !== null) {
                                $result['should_update'] = true;
                                PLGT_Logger::acf_post('Force should_update for cross-site sync', [
                                    'field_key' => $field_key,
                                    'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                    'pll_state' => $pll_state,
                                    'original_value_type' => gettype($original_value),
                                    'original_value_length' => is_string($original_value) ? strlen($original_value) : null,
                                    'current_value_type' => gettype($current_value),
                                    'current_value_length' => is_string($current_value) ? strlen($current_value) : null,
                                    'translated_value_type' => gettype($result['value']),
                                    'translated_value_length' => is_string($result['value']) ? strlen($result['value']) : null
                                ], 'debug');
                            }
                        }

                        if (!$result['should_update'] || $result['value'] === null) {
                            if ($is_cross_site_sync) {
                                PLGT_Logger::acf_post('Skipping field update in cross-site sync', [
                                    'field_key' => $field_key,
                                    'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                    'pll_state' => $pll_state,
                                    'should_update' => $result['should_update'] ?? false,
                                    'value_is_null' => $result['value'] === null
                                ], 'debug');
                            }
                            return; // Use return instead of continue in closure
                        }

                        $translated_value = $result['value'];

                        // Only update if field is empty (for sync functionality)
                        if (empty($current_value)) {
                            self::update_field($post_id, $field, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
                        } elseif ($pll_state === '' || $pll_state === 'translate') {
                            // For default and translate cases:
                            // - In normal translation: only update if empty
                            // - In cross-site sync: always update (force translate imported data)
                            if ($is_cross_site_sync) {
                                $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
                                if ($skip_acf_entity_fields && isset($field['type']) && in_array($field['type'], $blocked_field_types)) {
                                    PLGT_Logger::acf_post('SKIPPING field update for entity field during cross-site sync', [
                                        'field_key' => $field_key,
                                        'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                        'field_type' => $field['type'],
                                        'pll_state' => $pll_state,
                                        'post_id' => $post_id,
                                        'target_lang' => $new_lang
                                    ], 'warning');
                                    return;
                                }

                                PLGT_Logger::acf_post('Force updating field for cross-site sync', [
                                    'field_key' => $field_key,
                                    'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                    'pll_state' => $pll_state,
                                    'post_id' => $post_id,
                                    'original_id' => $original_id,
                                    'source_lang' => $original_lang,
                                    'target_lang' => $new_lang
                                ], 'info');
                                self::update_field($post_id, $field, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
                            } else {
                                // For normal translation, only update if empty
                                return; // Use return instead of continue in closure
                            }
                        } else {
                            // For copy/copy_once, update even if not empty
                            $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
                            if ($skip_acf_entity_fields && isset($field['type']) && in_array($field['type'], $blocked_field_types)) {
                                PLGT_Logger::acf_post('SKIPPING field update for entity field during cross-site sync', [
                                    'field_key' => $field_key,
                                    'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                                    'field_type' => $field['type'],
                                    'pll_state' => $pll_state,
                                    'post_id' => $post_id,
                                    'target_lang' => $new_lang
                                ], 'warning');
                                return;
                            }

                            self::update_field($post_id, $field, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
                        }
                    } catch (Exception $e) {
                        PLGT_Logger::acf_post('Error translating ACF post field', [
                            'field_key' => $field_key,
                            'post_id' => $post_id,
                            'error' => $e->getMessage(),
                            'file' => $e->getFile(),
                            'line' => $e->getLine()
                        ], 'error');
                    }
                });
        }

        /**
         * Get field value directly from database for original post
         * This bypasses Polylang language context issues
         */
        protected static function get_field_value_directly_from_db(int $post_id, string $field_key, string $field_name, array $field)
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
                $raw_meta_value = maybe_unserialize($raw_meta_value);
            }

            return $raw_meta_value;
        }

        /**
         * Get field value respecting return_format
         * NOTE: For ORIGINAL values, use get_field_value_directly_from_db() to bypass Polylang context
         */
        protected static function get_field_value(string $field_key, array $field, $post_id)
        {
            // For relationship fields, get raw meta first
            if (in_array($field['type'], ['post_object', 'page_link', 'relationship'])) {
                return get_post_meta($post_id, $field_key, true);
            }

            // Special handling for clone fields stored as meta keys (detected by field key pattern)
            if (strpos($field_key, '_field_') !== false) {
                PLGT_Logger::acf_post('Reading clone field value via meta keys', [
                    'field_key' => $field_key,
                    'field_type' => $field['type'] ?? 'unknown',
                    'post_id' => $post_id
                ], 'debug');
                return self::get_clone_field_value($field_key, $post_id);
            }

            // CRITICAL: Use format_value = false to get raw values, especially important for group/repeater fields
            // This ensures we get the full nested structure with all sub fields
            return get_field($field_key, $post_id, false);
        }

        /**
         * Get clone field value from meta keys
         */
        protected static function get_clone_field_value(string $field_key, $post_id)
        {
            // Extract clone field name from key
            $field_name = self::extract_clone_field_name($field_key);
            PLGT_Logger::acf_post('Extracted clone field name', [
                'field_key' => $field_key,
                'extracted_name' => $field_name,
                'post_id' => $post_id
            ], 'debug');

            if (empty($field_name)) {
                PLGT_Logger::acf_post('Could not extract clone field name', [
                    'field_key' => $field_key,
                    'post_id' => $post_id
                ], 'warning');
                return null;
            }

            // Get all meta keys for this clone field
            $meta_keys = self::get_clone_field_meta_keys($post_id, $field_name);
            PLGT_Logger::acf_post('Found meta keys for clone field', [
                'field_key' => $field_key,
                'field_name' => $field_name,
                'post_id' => $post_id,
                'meta_keys' => $meta_keys
            ], 'debug');

            if (empty($meta_keys)) {
                PLGT_Logger::acf_post('No meta keys found for clone field', [
                    'field_key' => $field_key,
                    'field_name' => $field_name,
                    'post_id' => $post_id
                ], 'debug');
                return null;
            }

            // Reconstruct the clone field value
            $clone_value = [];
            foreach ($meta_keys as $meta_key) {
                $sub_field_name = str_replace($field_name . '_', '', $meta_key);
                $meta_value = get_post_meta($post_id, $meta_key, true);

                // Unserialize if needed (for arrays stored as serialized strings)
                if (is_string($meta_value) && strpos($meta_value, 'a:') === 0) {
                    $unserialized = maybe_unserialize($meta_value);
                    if ($unserialized !== false) {
                        $meta_value = $unserialized;
                    }
                }

                $clone_value[$sub_field_name] = $meta_value;
                PLGT_Logger::acf_post('Reconstructed clone subfield', [
                    'field_key' => $field_key,
                    'meta_key' => $meta_key,
                    'sub_field_name' => $sub_field_name,
                    'meta_value_type' => gettype($meta_value),
                    'meta_value_length' => is_string($meta_value) ? strlen($meta_value) : null,
                    'meta_value_count' => is_array($meta_value) ? count($meta_value) : null
                ], 'debug');
            }

            PLGT_Logger::acf_post('Reconstructed clone field value', [
                'field_key' => $field_key,
                'field_name' => $field_name,
                'post_id' => $post_id,
                'meta_keys_count' => count($meta_keys),
                'clone_value_keys' => array_keys($clone_value),
                'clone_value_count' => count($clone_value)
            ], 'debug');

            return $clone_value;
        }

        /**
         * Extract clone field name from field key
         */
        protected static function extract_clone_field_name(string $field_key): string
        {
            // Extract the part after the last '_field_'
            $parts = explode('_field_', $field_key);
            if (count($parts) >= 2) {
                $name_part = $parts[count($parts) - 1];
                // Remove any trailing field key parts
                $name_part = preg_replace('/_field_[a-f0-9]+$/', '', $name_part);
                return $name_part;
            }
            return '';
        }

        /**
         * Get all meta keys for a clone field
         */
        protected static function get_clone_field_meta_keys($post_id, string $field_name): array
        {
            global $wpdb;

            $meta_keys = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                $field_name . '_%'
            ));

            return $meta_keys ?: [];
        }

        /**
         * Update clone field stored as meta keys
         */
        protected static function update_clone_field($post_id, string $field_key, array $translated_value, $original_id, string $original_lang, string $new_lang): void
        {
            // Extract clone field name from key
            $field_name = self::extract_clone_field_name($field_key);
            PLGT_Logger::acf_post('Updating clone field during translation', [
                'field_key' => $field_key,
                'field_name' => $field_name,
                'translated_value_keys' => array_keys($translated_value),
                'post_id' => $post_id,
                'target_lang' => $new_lang
            ], 'info');

            if (empty($field_name)) {
                PLGT_Logger::acf_post('Could not extract clone field name for update', [
                    'field_key' => $field_key,
                    'post_id' => $post_id
                ], 'warning');
                return;
            }

            $is_cross_site_sync = $original_id && $original_id === $post_id;
            $acf_entity_sync_policy = $is_cross_site_sync ? sanitize_key(get_post_meta($post_id, '_plgt_acf_entity_sync_policy', true)) : 'import';
            if (!in_array($acf_entity_sync_policy, ['skip', 'import'], true)) {
                $acf_entity_sync_policy = 'skip';
            }
            $skip_acf_entity_fields = $is_cross_site_sync && $acf_entity_sync_policy === 'skip';
            if ($skip_acf_entity_fields) {
                $blocked_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
                $has_blocked_fields = self::clone_has_blocked_sub_fields($translated_value, $blocked_types);

                if ($has_blocked_fields) {
                    PLGT_Logger::acf_post('CLONE FIELD CONTAINS ENTITY SUB-FIELDS - will skip entity sub-fields during translation', [
                        'field_key' => $field_key,
                        'field_name' => $field_name,
                        'post_id' => $post_id,
                        'target_lang' => $new_lang
                    ], 'warning');
                }
            }

            // Update each sub-field in the clone
            foreach ($translated_value as $sub_field_name => $sub_value) {
                $meta_key = $field_name . '_' . $sub_field_name;

                if ($skip_acf_entity_fields && \PLGT_ACF_Post_Blocker_Manager::is_translating()) {
                    $sub_value_type = gettype($sub_value);
                    $is_entity_field = false;

                    // Check if this is an entity field by value type (relationships are arrays of IDs, taxonomy terms are arrays/strings)
                    if (is_array($sub_value) && !empty($sub_value)) {
                        $first_value = reset($sub_value);
                        if (is_numeric($first_value)) {
                            $is_entity_field = true;
                        }
                    } elseif (is_string($sub_value) && is_numeric($sub_value)) {
                        $is_entity_field = true;
                    }

                    if ($is_entity_field) {
                        PLGT_Logger::acf_post('SKIPPING entity sub-field in clone field during cross-site sync translation', [
                            'field_key' => $field_key,
                            'field_name' => $field_name,
                            'sub_field_name' => $sub_field_name,
                            'sub_value_type' => $sub_value_type,
                            'sub_value_length' => is_string($sub_value) ? strlen($sub_value) : null,
                            'sub_value_count' => is_array($sub_value) ? count($sub_value) : null,
                            'post_id' => $post_id,
                            'target_lang' => $new_lang
                        ], 'warning');
                        continue; // Skip updating this sub-field
                    }
                }

                // Serialize arrays for storage
                $meta_value = is_array($sub_value) ? serialize($sub_value) : $sub_value;

                update_post_meta($post_id, $meta_key, $meta_value);

                PLGT_Logger::acf_post('Updated clone sub-field', [
                    'field_key' => $field_key,
                    'field_name' => $field_name,
                    'meta_key' => $meta_key,
                    'sub_field_name' => $sub_field_name,
                    'sub_value_type' => gettype($sub_value),
                    'meta_value_type' => gettype($meta_value),
                    'post_id' => $post_id,
                    'target_lang' => $new_lang
                ], 'debug');
            }
        }

        /**
         * Check if clone field contains blocked sub-fields
         */
        protected static function clone_has_blocked_sub_fields(array $translated_value, array $blocked_types): bool
        {
            foreach ($translated_value as $sub_field_name => $sub_value) {
                // Check if sub_value looks like an entity field
                if (is_array($sub_value) && !empty($sub_value)) {
                    $first_value = reset($sub_value);
                    if (is_numeric($first_value)) {
                        return true; // Likely relationship or taxonomy field
                    }
                } elseif (is_string($sub_value) && is_numeric($sub_value)) {
                    return true; // Likely post_object or taxonomy field
                }
            }
            return false;
        }

        /**
         * Get clone fields from meta keys
         */
        protected static function get_clone_fields_from_meta($post_id): array
        {
            global $wpdb;

            // Get all meta keys for this post
            $all_meta_keys = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT LIKE '\_%'",
                $post_id
            ));

            $clone_fields = [];
            $field_groups = [];

            // Group meta keys by field name (everything before first underscore)
            foreach ($all_meta_keys as $meta_key) {
                if (strpos($meta_key, '_') === false) {
                    continue; // Not a field with subfields
                }

                $field_name = substr($meta_key, 0, strpos($meta_key, '_'));
                if (!isset($field_groups[$field_name])) {
                    $field_groups[$field_name] = [];
                }
                $field_groups[$field_name][] = $meta_key;
            }

            // Find field groups that have multiple subfields (likely clone fields)
            foreach ($field_groups as $field_name => $meta_keys) {
                if (count($meta_keys) > 1) {
                    // Check if this is actually a clone field by looking for the field key meta
                    $field_key_meta = get_post_meta($post_id, '_' . $field_name, true);
                    if ($field_key_meta && strpos($field_key_meta, '_field_') !== false) {
                        $field_key = $field_key_meta;

                        // Create a mock field object for the clone field
                        $clone_fields[$field_key] = [
                            'key' => $field_key,
                            'name' => $field_name,
                            'type' => 'clone',
                            'label' => $field_name,
                            'sub_fields' => [], // We'll populate this from meta keys
                        ];

                        PLGT_Logger::acf_post('Detected clone field from meta keys', [
                            'field_key' => $field_key,
                            'field_name' => $field_name,
                            'meta_keys_count' => count($meta_keys),
                            'meta_keys' => $meta_keys,
                            'post_id' => $post_id
                        ], 'debug');
                    }
                }
            }

            return $clone_fields;
        }


        /**
         * Update field based on type
         */
        protected static function update_field($post_id, array $field, string $field_key, $translated_value, $original_id, string $original_lang, string $new_lang): void
        {
            // BLOCK: Check if field contains relationship/taxonomy fields during cross-site sync (including nested)
            $is_cross_site_sync = $original_id && $original_id === $post_id;
            if ($is_cross_site_sync) {
                $has_sub_fields = isset($field['sub_fields']) && is_array($field['sub_fields']);
                $has_blocked_fields = self::has_blocked_sub_fields($field);

                // Debug: Log field info to understand why blocking doesn't work
                PLGT_Logger::acf_post('DEBUG: Checking field for blocking', [
                    'field_key' => $field_key,
                    'field_type' => $field['type'] ?? 'unknown',
                    'has_sub_fields' => $has_sub_fields,
                    'sub_fields_count' => $has_sub_fields ? count($field['sub_fields']) : 0,
                    'has_blocked_fields' => $has_blocked_fields,
                    'post_id' => $post_id
                ], 'debug');

                if ($has_blocked_fields) {
                    PLGT_Logger::acf_post('GROUP FIELD CONTAINS BLOCKED SUB-FIELDS - will skip entity sub-fields during translation', [
                        'field_key' => $field_key,
                        'field_label' => $field['label'] ?? $field['name'] ?? 'unnamed',
                        'field_type' => $field['type'] ?? 'unknown',
                        'post_id' => $post_id,
                        'target_lang' => $new_lang
                    ], 'warning');
                    // Continue processing - entity sub-fields will be skipped in group updater
                }
            }

            // For group/clone fields, use specialized handler
            if (($field['type'] === 'group' || $field['type'] === 'clone') && is_array($translated_value)) {
                \PLGT\AutoTranslate\ACF\Fields\Post\Post_Group_Updater::update_field(
                    $post_id,
                    $field,
                    $field_key,
                    $translated_value,
                    $original_id,
                    $original_lang,
                    $new_lang
                );
                // Handle clone fields stored as meta keys (detected by field key pattern)
            } elseif (strpos($field_key, '_field_') !== false && is_array($translated_value)) {
                self::update_clone_field($post_id, $field_key, $translated_value, $original_id, $original_lang, $new_lang);
            } elseif ($field['type'] === 'repeater' && is_array($translated_value)) {
                // For repeater fields, use repeater handler
                \PLGT\AutoTranslate\ACF\Fields\Post\Post_Repeater_Updater::update_field(
                    $post_id,
                    $field,
                    $field_key,
                    $translated_value,
                    $original_id,
                    $original_lang,
                    $new_lang
                );
            } else {
                // For simple fields, use standard update
                update_field($field_key, $translated_value, $post_id);
            }
        }
    }
}
