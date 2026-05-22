<?php

/**
 * ACF Term Translation Service
 * Main service orchestrator for translating ACF term fields
 * 
 * Single Responsibility: Orchestrate translation process
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Translation_Service')) {
    class PLGT_ACF_Term_Translation_Service
    {
        private $field_processor;
        private $sync_guard;

        /**
         * Constructor with Dependency Injection
         * 
         * @param PLGT_ACF_Term_Field_Processor $field_processor Field processor instance
         * @param PLGT_ACF_Term_Sync_Guard $sync_guard Sync guard instance
         */
        public function __construct(
            PLGT_ACF_Term_Field_Processor $field_processor,
            PLGT_ACF_Term_Sync_Guard $sync_guard
        ) {
            $this->field_processor = $field_processor;
            $this->sync_guard = $sync_guard;
        }

        /**
         * Translate ACF fields for term (full translation)
         * 
         * @param int $term_id Target term ID
         * @param int $original_id Original term ID
         * @param string $original_lang Original language code
         * @param string $new_lang New language code
         * @return void
         */
        public function translate_full(int $term_id, int $original_id, string $original_lang, string $new_lang): void
        {
            // Safety checks
            if (!$this->validate_translation_request($term_id, $original_id, $original_lang)) {
                return;
            }

            // Check if this is cross-site sync (term has _plgt_sync_source_term_id meta)
            $is_cross_site_sync = get_term_meta($term_id, '_plgt_sync_source_term_id', true);
            
            // Ensure original_id is the main language term (skip for cross-site sync)
            if (empty($is_cross_site_sync)) {
                $original_id = $this->ensure_main_language_term($original_id);
            }

            // Disable Polylang sync
            $this->sync_guard->disable();

            // Start translation mode (register blockers) - pass target term_id to only allow updates to this term
            PLGT_ACF_Term_Blocker_Manager::start_translation($original_lang, $term_id);

            try {
                // Get ACF fields
                $fields = get_field_objects('term_' . $original_id);
                if (!$fields) {
                    return;
                }

                // Process each field using Collection
                Collection::collect($fields)
                    ->each(function ($field, $field_key) use ($term_id, $original_id, $original_lang, $new_lang) {
                        // CRITICAL: Read original value DIRECTLY from database to bypass Polylang sync and ACF cache
                        // This ensures we always get the actual value stored in the original term, not synced from other translations
                        $field_name = $field['name'] ?? $field_key;
                        $original_value = $this->get_field_value_directly_from_db($original_id, $field_name, $field_key, $field);
                        
                        // Clear ACF cache before reading current value
                        if (function_exists('acf_get_store')) {
                            $store = acf_get_store('values');
                            if ($store && method_exists($store, 'remove')) {
                                $store->remove('term_' . $term_id);
                            }
                        }
                        $current_value = get_field($field_key, 'term_' . $term_id);
                        $pll_state = $field['translations'] ?? '';
                        
                        // Log which term we're reading from for debugging
                        $original_lang_check = function_exists('pll_get_term_language') ? pll_get_term_language($original_id) : '';
                        $original_value_summary = is_array($original_value) ? 'array(' . count($original_value) . ')' : (is_numeric($original_value) ? "ID({$original_value})" : (empty($original_value) ? 'empty' : gettype($original_value)));
                        PLGT_Logger::acf_term('Reading field from original_id', [
                            'field_name' => $field_name,
                            'original_id' => $original_id,
                            'target_term_id' => $term_id,
                            'original_lang' => $original_lang_check,
                            'original_value_summary' => $original_value_summary
                        ], 'debug');

                        $this->field_processor->process_field(
                            $term_id,
                            $original_id,
                            $field_key,
                            $field,
                            $original_value,
                            $current_value,
                            $pll_state,
                            $original_lang,
                            $new_lang,
                            'full'
                        );
                    });

                // Log all fields after translation
                PLGT_ACF_Term_Logger::log_all_acf_fields_for_all_languages($term_id);

            } finally {
                // Always restore sync and end translation mode
                $this->sync_guard->restore();
                PLGT_ACF_Term_Blocker_Manager::end_translation();
            }
        }


        /**
         * Validate translation request
         * 
         * @param int $term_id Target term ID
         * @param int $original_id Original term ID
         * @param string $original_lang Original language code
         * @return bool True if valid
         */
        private function validate_translation_request(int $term_id, int $original_id, string $original_lang): bool
        {
            // Check if ACF is active
            if (!function_exists('get_field_objects')) {
                return false;
            }

            // Prevent updating the same term (except for cross-site sync)
            if ($term_id === $original_id) {
                // Check if this is a cross-site sync (term has _plgt_sync_source_term_id meta)
                $is_cross_site_sync = get_term_meta($term_id, '_plgt_sync_source_term_id', true);
                if (!empty($is_cross_site_sync)) {
                    // This is cross-site sync - term_id === original_id is valid
                    PLGT_Logger::acf_term('Cross-site sync detected - term_id === original_id is valid', [
                        'term_id' => $term_id,
                        'source_term_id' => $is_cross_site_sync
                    ], 'debug');
                } else {
                    // This is local translation - term_id === original_id is invalid
                    PLGT_Logger::acf_term('ERROR - term_id and original_id are the same (not cross-site sync)', [
                        'term_id' => $term_id
                    ], 'error');
                    return false;
                }
            }

            // Check target term language
            $target_lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
            if (empty($target_lang)) {
                PLGT_Logger::acf_term('WARNING - target term has no language', [
                    'term_id' => $term_id
                ], 'warning');
                return false;
            }
            if ($target_lang === $original_lang) {
                PLGT_Logger::acf_term('INFO - target term lang matches source lang', [
                    'term_id' => $term_id,
                    'target_lang' => $target_lang,
                    'original_lang' => $original_lang
                ], 'info');
                return false;
            }

            return true;
        }

        /**
         * Ensure original_id is the main language term (default language)
         * 
         * @param int $original_id Original term ID
         * @return int Main language term ID
         */
        private function ensure_main_language_term(int $original_id): int
        {
            $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
            if (empty($default_lang)) {
                return $original_id;
            }

            $original_term_lang = function_exists('pll_get_term_language') ? pll_get_term_language($original_id) : '';
            if ($original_term_lang === $default_lang) {
                return $original_id;
            }

            // Find main language term from translations
            $translations = function_exists('pll_get_term_translations') ? pll_get_term_translations($original_id) : [];
            if (!empty($translations) && isset($translations[$default_lang])) {
                PLGT_Logger::acf_term('Using main language term_id instead of original_id', [
                    'original_id' => $original_id,
                    'main_lang_term_id' => $translations[$default_lang],
                    'default_lang' => $default_lang
                ], 'info');
                return $translations[$default_lang];
            }

            return $original_id;
        }

        /**
         * Get field value directly from database, bypassing Polylang sync and ACF cache
         * This ensures we always get the actual value stored in the original term, not synced from other translations
         * 
         * @param int $term_id Term ID
         * @param string $field_name Field name
         * @param string $field_key Field key
         * @param array $field Field object
         * @return mixed Field value
         */
        private function get_field_value_directly_from_db(int $term_id, string $field_name, string $field_key, array $field)
        {
            global $wpdb;
            
            // For group and repeater fields, we need to use get_field but with aggressive cache clearing
            // For simple fields, read directly from database
            if (in_array($field['type'], ['group', 'repeater', 'flexible_content', 'clone'])) {
                // For complex fields, temporarily disable Polylang sync filter and clear cache
                // Then use get_field which will properly parse the structure
                $sync_was_disabled = PLGT_ACF_Term_Sync_Guard::is_disabled();
                if (!$sync_was_disabled) {
                    PLGT_ACF_Term_Sync_Guard::disable();
                }
                
                // Aggressively clear ACF cache
                if (function_exists('acf_get_store')) {
                    $store = acf_get_store('values');
                    if ($store && method_exists($store, 'remove')) {
                        $store->remove('term_' . $term_id);
                        // Also clear for all related terms to prevent cross-contamination using Collection
                        if (function_exists('pll_get_term_translations')) {
                            $translations = pll_get_term_translations($term_id);
                            if ($translations) {
                                Collection::collect($translations)
                                    ->each(function ($translated_term_id) use ($store) {
                                        $store->remove('term_' . $translated_term_id);
                                    });
                            }
                        }
                    }
                }
                
                // Clear WordPress object cache
                wp_cache_delete($term_id, 'term_meta');
                clean_term_cache($term_id);
                
                // Read value using get_field (which will parse group/repeater structure correctly)
                $value = get_field($field_key, 'term_' . $term_id);
                
                if (!$sync_was_disabled) {
                    // Don't restore sync guard here - it's managed at a higher level
                }
                
                return $value;
            }
            
            // For simple fields, read directly from database
            $raw_meta_value = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
                $term_id,
                $field_name
            ));
            
            if ($raw_meta_value === null) {
                return null;
            }
            
            // Unserialize if needed
            if (is_serialized($raw_meta_value)) {
                $raw_meta_value = unserialize($raw_meta_value);
            }
            
            // For image/file fields, convert ID to array format if needed (based on return_format)
            if (in_array($field['type'], ['image', 'file']) && is_numeric($raw_meta_value)) {
                $return_format = $field['return_format'] ?? 'array';
                if ($return_format === 'array' && function_exists('acf_get_attachment')) {
                    return acf_get_attachment($raw_meta_value);
                }
                return $raw_meta_value; // Return as ID if return_format is 'id'
            }
            
            // For gallery fields, ensure array of IDs using Collection
            if ($field['type'] === 'gallery' && is_array($raw_meta_value)) {
                // If array contains objects, extract IDs
                $ids = Collection::collect($raw_meta_value)
                    ->filter(function ($item) {
                        return is_numeric($item) || (is_array($item) && isset($item['ID']));
                    })
                    ->map(function ($item) {
                        return is_numeric($item) ? $item : $item['ID'];
                    })
                    ->values()
                    ->all();
                return !empty($ids) ? $ids : $raw_meta_value;
            }
            
            return $raw_meta_value;
        }
    }
}

