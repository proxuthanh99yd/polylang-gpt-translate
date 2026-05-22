<?php

/**
 * ACF Term Blocker Manager
 * Manages all blockers (ACF and term meta) to prevent overwriting source/default terms
 * 
 * Single Responsibility: Only manages blockers
 */

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Blocker_Manager')) {
    class PLGT_ACF_Term_Blocker_Manager
    {
        private static $blocker_registered = false;
        private static $term_meta_blocker_registered = false;
        private static $is_translating = false;
        private static $current_original_lang = null;
        private static $current_target_term_id = null; // Track the term being translated TO

        /**
         * Start translation mode - register all blockers
         * 
         * @param string $original_lang Original language code
         * @param int $target_term_id Target term ID being translated TO (only this term can be updated)
         * @return void
         */
        public static function start_translation(string $original_lang, int $target_term_id = 0): void
        {
            self::$is_translating = true;
            self::$current_original_lang = $original_lang;
            self::$current_target_term_id = $target_term_id;
            self::register_acf_blocker();
            self::register_term_meta_blocker();
        }

        /**
         * End translation mode - unregister all blockers
         * 
         * @return void
         */
        public static function end_translation(): void
        {
            self::$is_translating = false;
            self::$current_original_lang = null;
            self::$current_target_term_id = null;
            self::unregister_term_meta_blocker();
        }

        /**
         * Register ACF update_value blocker
         * 
         * @return void
         */
        private static function register_acf_blocker(): void
        {
            if (self::ensure_acf_blocker_present()) {
                return;
            }

            add_filter('acf/update_value', [self::class, 'block_source_term_updates'], 1, 4);
            self::$blocker_registered = true;
            PLGT_Logger::acf_term('Registered global ACF update blocker for term writes', [], 'info');
        }

        /**
         * Register term meta blockers
         * 
         * @return void
         */
        private static function register_term_meta_blocker(): void
        {
            if (self::$term_meta_blocker_registered) {
                return;
            }

            add_filter('update_term_metadata', [self::class, 'block_term_meta_updates'], 1, 5);
            add_filter('add_term_metadata', [self::class, 'block_term_meta_updates'], 1, 5);
            add_filter('delete_term_metadata', [self::class, 'block_term_meta_deletes'], 1, 5);
            self::$term_meta_blocker_registered = true;
            PLGT_Logger::acf_term('Registered term meta blocker for translation run', [], 'info');
        }

        /**
         * Unregister term meta blockers
         * 
         * @return void
         */
        private static function unregister_term_meta_blocker(): void
        {
            if (!self::$term_meta_blocker_registered) {
                return;
            }
            remove_filter('update_term_metadata', [self::class, 'block_term_meta_updates'], 1);
            remove_filter('add_term_metadata', [self::class, 'block_term_meta_updates'], 1);
            remove_filter('delete_term_metadata', [self::class, 'block_term_meta_deletes'], 1);
            self::$term_meta_blocker_registered = false;
            PLGT_Logger::acf_term('Unregistered term meta blocker after translation run', [], 'info');
        }

        /**
         * Ensure ACF blocker is present (re-attach if removed)
         * 
         * @return bool True if blocker was re-attached
         */
        public static function ensure_acf_blocker_present(): bool
        {
            $has_blocker = has_filter('acf/update_value', [self::class, 'block_source_term_updates']);
            if ($has_blocker === false) {
                add_filter('acf/update_value', [self::class, 'block_source_term_updates'], 1, 4);
                self::$blocker_registered = true;
                PLGT_Logger::acf_term('Re-attached ACF update blocker after filters were cleared', [], 'info');
                return true;
            }
            return self::$blocker_registered;
        }

        /**
         * Block ACF update_value for source/default/unknown-language terms
         * CRITICAL: Only allow updates to the target term being translated
         * 
         * @param mixed $value Value to update
         * @param string|int $post_id Post/Term ID (format: 'term_123')
         * @param array $field Field object
         * @param mixed $original Original value
         * @return mixed Blocked value or original value
         */
        public static function block_source_term_updates($value, $post_id, $field, $original)
        {
            if (strpos((string)$post_id, 'term_') !== 0) {
                return $value;
            }

            $term_id = intval(str_replace('term_', '', (string)$post_id));
            if ($term_id <= 0) {
                return $value;
            }

            // CRITICAL: Only allow updates to the target term being translated
            // Block ALL other terms (source, default, and other translations)
            if (self::$is_translating && self::$current_target_term_id > 0 && $term_id !== self::$current_target_term_id) {
                $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
                $existing = function_exists('get_field') ? get_field($field['key'], $post_id) : null;
                PLGT_Logger::acf_term('BLOCKED acf/update_value for term (not target term)', [
                    'term_id' => $term_id,
                    'target_term_id' => self::$current_target_term_id,
                    'lang' => $lang,
                    'field_name' => $field['name']
                ], 'warning');
                return $existing;
            }

            $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
            $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
            $source_lang = self::$current_original_lang ?: '';

            // If no language, or matches source, or matches default, block the write
            if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
                $existing = function_exists('get_field') ? get_field($field['key'], $post_id) : null;
                PLGT_Logger::acf_term('BLOCKED acf/update_value for term', [
                    'term_id' => $term_id,
                    'lang' => $lang,
                    'source_lang' => $source_lang,
                    'default_lang' => $default_lang,
                    'field_name' => $field['name']
                ], 'warning');
                return $existing;
            }

            return $value;
        }

        /**
         * Block term_meta updates for source/default/unknown-language terms
         * CRITICAL: Only allow updates to the target term being translated
         * 
         * @param mixed $check Current check value
         * @param int $term_id Term ID
         * @param string $meta_key Meta key
         * @param mixed $meta_value Meta value
         * @param mixed $prev_value Previous value
         * @return mixed False to block, original check to allow
         */
        public static function block_term_meta_updates($check, $term_id, $meta_key, $meta_value, $prev_value)
        {
            if (!self::$is_translating) {
                return $check;
            }

            // CRITICAL: Only allow updates to the target term being translated
            // Block ALL other terms (source, default, and other translations)
            if (self::$current_target_term_id > 0 && $term_id !== self::$current_target_term_id) {
                $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
                PLGT_Logger::acf_term('BLOCKED term_meta update for term (not target term)', [
                    'term_id' => $term_id,
                    'target_term_id' => self::$current_target_term_id,
                    'lang' => $lang,
                    'meta_key' => $meta_key
                ], 'warning');
                return false; // block the update
            }

            $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
            $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
            $source_lang = self::$current_original_lang ?: '';

            if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
                PLGT_Logger::acf_term('BLOCKED term_meta update for term', [
                    'term_id' => $term_id,
                    'lang' => $lang,
                    'source_lang' => $source_lang,
                    'default_lang' => $default_lang,
                    'meta_key' => $meta_key
                ], 'warning');
                return false; // block the update
            }

            return $check;
        }

        /**
         * Block term_meta deletes for source/default/unknown-language terms
         * CRITICAL: Only allow deletes on the target term being translated
         * 
         * @param mixed $check Current check value
         * @param int $term_id Term ID
         * @param string $meta_key Meta key
         * @param mixed $meta_value Meta value
         * @param bool $delete_all Delete all flag
         * @return mixed False to block, original check to allow
         */
        public static function block_term_meta_deletes($check, $term_id, $meta_key, $meta_value, $delete_all)
        {
            if (!self::$is_translating) {
                return $check;
            }

            // CRITICAL: Only allow deletes on the target term being translated
            // Block ALL other terms (source, default, and other translations)
            if (self::$current_target_term_id > 0 && $term_id !== self::$current_target_term_id) {
                $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
                PLGT_Logger::acf_term('BLOCKED term_meta delete for term (not target term)', [
                    'term_id' => $term_id,
                    'target_term_id' => self::$current_target_term_id,
                    'lang' => $lang,
                    'meta_key' => $meta_key
                ], 'warning');
                return false; // block the delete
            }

            $lang = function_exists('pll_get_term_language') ? pll_get_term_language($term_id) : '';
            $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
            $source_lang = self::$current_original_lang ?: '';

            if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
                PLGT_Logger::acf_term('BLOCKED term_meta delete for term', [
                    'term_id' => $term_id,
                    'lang' => $lang,
                    'source_lang' => $source_lang,
                    'default_lang' => $default_lang,
                    'meta_key' => $meta_key
                ], 'warning');
                return false; // block the delete
            }

            return $check;
        }
    }
}

