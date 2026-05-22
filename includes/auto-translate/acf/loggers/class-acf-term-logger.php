<?php

/**
 * Logger utilities for ACF term translation
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

class PLGT_ACF_Term_Logger
{
    public static function log_all_acf_fields_for_all_languages($term_id)
    {
        $translations = function_exists('pll_get_term_translations') ? pll_get_term_translations($term_id) : [];
        PLGT_Logger::acf_term('Listing ACF fields for term and translations', [
            'term_id' => $term_id,
            'translations' => $translations
        ], 'info');

        // Use Collection to process translations
        Collection::collect($translations)
            ->each(function ($translated_term_id, $lang) use ($translations) {
                // Clear cache before reading to ensure we get fresh data
                wp_cache_delete($translated_term_id, 'term_meta');
                clean_term_cache($translated_term_id);
                
                // CRITICAL: Cleanup duplicate or incorrect meta key entries before logging
                // Some filters may restore old entries, so we need to ensure only correct keys exist
                global $wpdb;
                $fields_to_check = ['flag']; // Add more field names if needed
                // Use Collection to check fields
                Collection::collect($fields_to_check)
                    ->each(function ($field_name) use ($translated_term_id, $translations, $wpdb) {
                        $meta_key_ref = '_' . $field_name;
                        $all_entries = $wpdb->get_results($wpdb->prepare(
                            "SELECT meta_id, meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id",
                            $translated_term_id,
                            $meta_key_ref
                        ), ARRAY_A);
                        
                        // Get the correct field key from original term (default language term)
                        $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
                        $original_term_id = null;
                        if (!empty($default_lang) && isset($translations[$default_lang])) {
                            $original_term_id = $translations[$default_lang];
                        }
                        
                        $original_meta_key = null;
                        if ($original_term_id) {
                            $original_meta_key = $wpdb->get_var($wpdb->prepare(
                                "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                                $original_term_id,
                                $meta_key_ref
                            ));
                        }
                        
                        // Fallback to field definition if original term doesn't have it
                        if (empty($original_meta_key) && function_exists('acf_get_field')) {
                            $field_obj = acf_get_field($field_name);
                            $original_meta_key = $field_obj['key'] ?? '';
                        }
                        
                        if (!empty($original_meta_key) && count($all_entries) > 0) {
                            // Check if any entry has wrong key using Collection
                            $has_wrong_key = Collection::collect($all_entries)
                                ->contains(function ($entry) use ($original_meta_key) {
                                    return $entry['meta_value'] !== $original_meta_key;
                                });
                            
                            // CRITICAL: Also check if raw meta value format needs to be restored
                            // Get original raw meta value to compare format
                            $original_raw_value = null;
                            if ($original_term_id) {
                                $original_raw_value = $wpdb->get_var($wpdb->prepare(
                                    "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                                    $original_term_id,
                                    $field_name
                                ));
                                // Unserialize if needed
                                if ($original_raw_value !== null && is_serialized($original_raw_value)) {
                                    $original_raw_value = unserialize($original_raw_value);
                                }
                            }
                            
                            // Get current raw meta value
                            $current_raw_value = $wpdb->get_var($wpdb->prepare(
                                "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                                $translated_term_id,
                                $field_name
                            ));
                            // Unserialize if needed
                            if ($current_raw_value !== null && is_serialized($current_raw_value)) {
                                $current_raw_value = unserialize($current_raw_value);
                            }
                            
                            // Check if format needs to be restored (original is ID but current is array)
                            $needs_format_restore = false;
                            if ($original_raw_value !== null && is_numeric($original_raw_value) && is_array($current_raw_value)) {
                                $needs_format_restore = true;
                                PLGT_Logger::acf_term('Field format mismatch - will restore ID format', [
                                    'field_name' => $field_name,
                                    'original_format' => 'ID(' . $original_raw_value . ')',
                                    'current_format' => 'array(' . count($current_raw_value) . ')',
                                    'translated_term_id' => $translated_term_id
                                ], 'warning');
                            }
                            
                            if ($has_wrong_key || count($all_entries) > 1 || $needs_format_restore) {
                                PLGT_Logger::acf_term('Found entries for meta key - cleaning up', [
                                    'meta_key_ref' => $meta_key_ref,
                                    'entries_count' => count($all_entries),
                                    'translated_term_id' => $translated_term_id,
                                    'correct_key' => $original_meta_key
                                ], 'info');
                                // Delete all entries with wrong keys using Collection
                                $entries_to_delete = Collection::collect($all_entries)
                                    ->filter(function ($entry) use ($original_meta_key) {
                                        return $entry['meta_value'] !== $original_meta_key;
                                    });
                                
                                $deleted_count = $entries_to_delete->count();
                                $entries_to_delete->each(function ($entry) use ($wpdb, $translated_term_id) {
                                    $wpdb->delete($wpdb->termmeta, ['meta_id' => $entry['meta_id']], ['%d']);
                                    PLGT_Logger::acf_term('Deleted entry with wrong key', [
                                        'meta_id' => $entry['meta_id'],
                                        'wrong_key' => $entry['meta_value'],
                                        'translated_term_id' => $translated_term_id
                                    ], 'debug');
                                });
                                
                                // If no entry with correct key exists, create one using Collection
                                $has_correct_key = Collection::collect($all_entries)
                                    ->contains(function ($entry) use ($original_meta_key) {
                                        return $entry['meta_value'] === $original_meta_key;
                                    });
                                
                                if (!$has_correct_key) {
                                    $wpdb->insert(
                                        $wpdb->termmeta,
                                        [
                                            'term_id' => $translated_term_id,
                                            'meta_key' => $meta_key_ref,
                                            'meta_value' => $original_meta_key
                                        ],
                                        ['%d', '%s', '%s']
                                    );
                                    PLGT_Logger::acf_term('Created entry with correct key', [
                                        'meta_key_ref' => $meta_key_ref,
                                        'correct_key' => $original_meta_key,
                                        'translated_term_id' => $translated_term_id
                                    ], 'info');
                                }
                                
                                // CRITICAL: Restore raw meta value format if needed
                                if ($needs_format_restore && is_numeric($original_raw_value)) {
                                    // Use direct SQL to bypass all filters and ensure ID format is preserved
                                    $wpdb->query($wpdb->prepare(
                                        "UPDATE {$wpdb->termmeta} SET meta_value = %s WHERE term_id = %d AND meta_key = %s",
                                        $original_raw_value,
                                        $translated_term_id,
                                        $field_name
                                    ));
                                    PLGT_Logger::acf_term('Restored raw meta value to ID format using direct SQL', [
                                        'field_name' => $field_name,
                                        'original_raw_value' => $original_raw_value,
                                        'translated_term_id' => $translated_term_id
                                    ], 'info');
                                }
                                
                                if ($deleted_count > 0 || !$has_correct_key || $needs_format_restore) {
                                    // Clear WordPress cache
                                    wp_cache_delete($translated_term_id, 'term_meta');
                                    clean_term_cache($translated_term_id);
                                    
                                    // Clear ACF cache aggressively
                                    if (function_exists('acf_get_store')) {
                                        $store = acf_get_store('values');
                                        if ($store && method_exists($store, 'remove')) {
                                            $store->remove('term_' . $translated_term_id);
                                            $store->remove("term_{$translated_term_id}_{$field_name}");
                                            $store->remove("term_{$translated_term_id}_{$original_meta_key}");
                                        }
                                    }
                                    
                                    // Clear ACF field cache
                                    if (function_exists('wp_cache_delete')) {
                                        wp_cache_delete('term_' . $translated_term_id, 'acf');
                                        wp_cache_delete("term_{$translated_term_id}_{$field_name}", 'acf');
                                    }
                                    
                                    $cleanup_summary = "Cleaned up {$deleted_count} incorrect entries";
                                    if (!$has_correct_key) {
                                        $cleanup_summary .= " and created correct entry";
                                    }
                                    if ($needs_format_restore) {
                                        $cleanup_summary .= " and restored ID format";
                                    }
                                    $cleanup_summary .= " and cleared ACF cache";
                                    PLGT_Logger::acf_term($cleanup_summary, [
                                        'meta_key_ref' => $meta_key_ref,
                                        'deleted_count' => $deleted_count,
                                        'created_entry' => !$has_correct_key,
                                        'restored_format' => $needs_format_restore,
                                        'translated_term_id' => $translated_term_id
                                    ], 'info');
                                }
                            }
                        }
                    });
                
                $fields = function_exists('get_field_objects') ? get_field_objects('term_' . $translated_term_id) : [];
                PLGT_Logger::acf_term('Term logging section', [
                    'translated_term_id' => $translated_term_id,
                    'lang' => $lang
                ], 'debug');

                if ($fields) {
                // Use Collection to log fields
                Collection::collect($fields)
                    ->each(function ($field, $field_key) use ($translated_term_id, $lang) {
                        // Get value via ACF API
                            $value = get_field($field_key, 'term_' . $translated_term_id);
                        
                        // Also check raw meta value for debugging - use direct DB query to avoid cache issues
                        global $wpdb;
                        $raw_meta_value = $wpdb->get_var($wpdb->prepare(
                            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                            $translated_term_id,
                            $field['name']
                        ));
                        $raw_meta_key = $wpdb->get_var($wpdb->prepare(
                            "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                            $translated_term_id,
                            '_' . $field['name']
                        ));
                        
                        // Unserialize if needed
                        if ($raw_meta_value !== null && is_serialized($raw_meta_value)) {
                            $raw_meta_value = unserialize($raw_meta_value);
                        }
                        
                        $summary = self::get_value_summary($value, $field['type']);
                        $raw_summary = self::get_value_summary($raw_meta_value, $field['type']);
                        PLGT_Logger::acf_term('Field logging', [
                            'field_label' => $field['label'],
                            'field_type' => $field['type'],
                            'field_key' => $field_key,
                            'value_summary' => $summary,
                            'raw_meta_value' => $raw_summary,
                            'raw_meta_key' => $raw_meta_key,
                            'translated_term_id' => $translated_term_id
                        ], 'debug');

                        // Log detailed value for repeater/group
                        if (in_array($field['type'], ['group', 'repeater', 'flexible_content', 'clone'])) {
                            $formatted_value = self::format_field_value_for_log($value, $field['type']);
                            PLGT_Logger::acf_term('Detailed value for field', [
                                'field_label' => $field['label'],
                                'field_type' => $field['type'],
                                'formatted_value' => $formatted_value,
                                'translated_term_id' => $translated_term_id
                            ], 'debug');
                        }
                    });
                } else {
                    PLGT_Logger::acf_term('No ACF fields found for term', [
                        'translated_term_id' => $translated_term_id,
                        'lang' => $lang
                    ], 'debug');
                }
            });
    }

    private static function format_field_value_for_log($value, $field_type)
    {
        if ($field_type === 'repeater' && is_array($value)) {
            // Use Collection to format repeater rows
            return Collection::collect_repeater_rows($value)
                ->map(function ($row, $row_index) {
                    // Use Collection to format row data
                    $formatted_row = Collection::collect($row)
                        ->map(function ($item, $key) {
                            return self::get_value_summary($item, gettype($item));
                        })
                        ->all();
                    return "Row {$row_index}: " . print_r($formatted_row, true);
                })
                ->values()
                ->all();
        }

        if ($field_type === 'group' && is_array($value)) {
            // Use Collection to format group data
            return Collection::collect($value)
                ->map(function ($item, $key) {
                    return self::get_value_summary($item, gettype($item));
                })
                ->all();
        }

        return self::get_value_summary($value, $field_type);
    }

    private static function get_value_summary($value, $field_type)
    {
        if (is_array($value)) {
            return 'array(' . count($value) . ')';
        }
        if (is_object($value)) {
            if (isset($value->ID)) {
                return 'object(ID:' . $value->ID . ')';
            }
            if (isset($value->term_id)) {
                return 'term_object(term_id:' . $value->term_id . ')';
            }
            return 'object(' . get_class($value) . ')';
        }
        if (is_string($value)) {
            return 'string(' . strlen($value) . '): ' . substr($value, 0, 80);
        }
        if (is_numeric($value)) {
            return 'number(' . $value . ')';
        }
        if (is_bool($value)) {
            return $value ? 'bool(true)' : 'bool(false)';
        }
        if ($value === null) {
            return 'null';
        }
        return gettype($value);
    }
}

