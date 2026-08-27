<?php

/**
 * ACF Post Blocker Manager
 * Manages blockers to prevent overwriting source/default/other translations during post translation.
 * Mirrors term blocker logic.
 */

use PLGT\PLGT_Logger;

class PLGT_ACF_Post_Blocker_Manager
{
    private static $blocker_registered = false;
    private static $post_meta_blocker_registered = false;
    private static $is_translating = false;
    private static $current_original_lang = null;
    private static $current_target_post_id = null; // Only this post can be updated during translation

    /**
     * Start translation mode - register all blockers.
     *
     * @param string $original_lang
     * @param int    $target_post_id
     * @return string Token for ending translation
     */
    public static function start_translation(string $original_lang, int $target_post_id = 0): string
    {
        self::$is_translating = true;
        self::$current_original_lang = $original_lang;
        self::$current_target_post_id = $target_post_id;
        self::register_acf_blocker();
        self::register_post_meta_blocker();
        self::register_wp_set_post_terms_blocker();
        return 'translation_started';
    }

    /**
     * End translation mode - unregister meta blocker and reset state.
     *
     * @param string $token Token from start_translation
     */
    public static function end_translation(string $token): void
    {
        self::$is_translating = false;
        self::$current_original_lang = null;
        self::$current_target_post_id = null;
        self::unregister_acf_blocker();
        self::unregister_post_meta_blocker();
    }

    /**
     * Get current original language.
     */
    public static function get_current_original_lang(): ?string
    {
        return self::$current_original_lang;
    }

    /**
     * Get current target post ID.
     */
    public static function get_current_target_post_id(): ?int
    {
        return self::$current_target_post_id;
    }

    /**
     * Check if currently translating.
     */
    public static function is_translating(): bool
    {
        return self::$is_translating;
    }

    /**
     * Ensure ACF blocker is present (re-attach if removed).
     */
    public static function ensure_acf_blocker_present(): bool
    {
        $has_blocker = has_filter('acf/update_value', [self::class, 'block_source_post_updates']);
        if ($has_blocker === false) {
            add_filter('acf/update_value', [self::class, 'block_source_post_updates'], 1, 4);
            self::$blocker_registered = true;
            PLGT_Logger::acf_post('Re-attached ACF update blocker for post writes', [], 'info');
            return true;
        }
        return self::$blocker_registered;
    }

    /**
     * Register ACF update_value blocker.
     */
    private static function register_acf_blocker(): void
    {
        if (self::ensure_acf_blocker_present()) {
            return;
        }
        add_filter('acf/update_value', [self::class, 'block_source_post_updates'], 1, 4);
        self::$blocker_registered = true;
        PLGT_Logger::acf_post('Registered global ACF update blocker for post writes', [], 'info');
    }

    /**
     * Unregister ACF update_value blocker.
     */
    private static function unregister_acf_blocker(): void
    {
        if (!self::$blocker_registered) {
            return;
        }

        remove_filter('acf/update_value', [self::class, 'block_source_post_updates'], 1);
        self::$blocker_registered = false;
        PLGT_Logger::acf_post('Unregistered global ACF update blocker after translation run', [], 'info');
    }

    /**
     * Register wp_set_post_terms blocker.
     */
    private static function register_wp_set_post_terms_blocker(): void
    {
        add_filter('wp_set_post_terms', [self::class, 'block_wp_set_post_terms'], 1, 6);
        add_filter('wp_set_object_terms', [self::class, 'block_wp_set_object_terms'], 1, 6);
        add_action('save_post', [self::class, 'block_save_post_taxonomy_sync'], 1, 3);
        add_action('added_term_relationship', [self::class, 'block_added_term_relationship'], 1, 3);
        PLGT_Logger::acf_post('Registered wp_set_post_terms and wp_set_object_terms blockers for taxonomy term assignments', [], 'info');
    }

    /**
     * Register post meta blockers.
     */
    private static function register_post_meta_blocker(): void
    {
        if (self::$post_meta_blocker_registered) {
            return;
        }

        add_filter('update_post_metadata', [self::class, 'block_post_meta_updates'], 1, 5);
        add_filter('add_post_metadata', [self::class, 'block_post_meta_updates'], 1, 5);
        add_filter('delete_post_metadata', [self::class, 'block_post_meta_deletes'], 1, 5);

        // Block ACF update_field for relationship/taxonomy fields
        add_filter('acf/update_field', [self::class, 'block_acf_field_updates'], 1, 3);

        // Block term and post updates during cross-site sync
        add_filter('wp_insert_post_data', [self::class, 'block_post_inserts'], 1, 2);
        add_filter('wp_update_term_data', [self::class, 'block_term_updates'], 1, 4);

        self::$post_meta_blocker_registered = true;
        PLGT_Logger::acf_post('Registered ACF field, post meta and entity blocker for translation run', [], 'info');
    }

    /**
     * Unregister post meta blockers.
     */
    private static function unregister_post_meta_blocker(): void
    {
        if (!self::$post_meta_blocker_registered) {
            return;
        }
        remove_filter('update_post_metadata', [self::class, 'block_post_meta_updates'], 1);
        remove_filter('add_post_metadata', [self::class, 'block_post_meta_updates'], 1);
        remove_filter('delete_post_metadata', [self::class, 'block_post_meta_deletes'], 1);

        // Remove ACF field blocker
        remove_filter('acf/update_field', [self::class, 'block_acf_field_updates'], 1);

        // Remove entity blockers
        remove_filter('wp_insert_post_data', [self::class, 'block_post_inserts'], 1);
        remove_filter('wp_update_term_data', [self::class, 'block_term_updates'], 1);
        remove_filter('wp_set_post_terms', [self::class, 'block_wp_set_post_terms'], 1);
        remove_filter('wp_set_object_terms', [self::class, 'block_wp_set_object_terms'], 1);
        remove_action('save_post', [self::class, 'block_save_post_taxonomy_sync'], 1);
        remove_action('added_term_relationship', [self::class, 'block_added_term_relationship'], 1);

        self::$post_meta_blocker_registered = false;
        PLGT_Logger::acf_post('Unregistered ACF field, post meta and entity blocker after translation run', [], 'info');
    }

    /**
     * Block ACF update_value for source/default/unknown-language posts.
     * Only allow updates to the target post being translated.
     */
    public static function block_source_post_updates($value, $post_id, $field, $original)
    {
        // Normalize post_id (ACF may pass "post_123" or int)
        $normalized_post_id = self::normalize_post_id($post_id);
        if ($normalized_post_id <= 0) {
            return $value;
        }

        // BLOCK: Always block relationship/taxonomy/post_object fields during cross-site sync
        $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
        if (self::$is_translating && isset($field['type']) && in_array($field['type'], $blocked_field_types)) {
            $existing = function_exists('get_field') ? get_field($field['key'], $normalized_post_id) : null;
            PLGT_Logger::acf_post('BLOCKED relationship/taxonomy field update during cross-site sync', [
                'post_id' => $normalized_post_id,
                'field_name' => $field['name'],
                'field_type' => $field['type'],
                'target_post_id' => self::$current_target_post_id
            ], 'warning');
            return $existing;
        }

        // Only allow target post during translation
        if (self::$is_translating && self::$current_target_post_id > 0 && $normalized_post_id !== self::$current_target_post_id) {
            $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
            $existing = function_exists('get_field') ? get_field($field['key'], $normalized_post_id) : null;
            PLGT_Logger::acf_post('BLOCKED acf/update_value for post (not target)', [
                'post_id' => $normalized_post_id,
                'target_post_id' => self::$current_target_post_id,
                'lang' => $lang,
                'field_name' => $field['name']
            ], 'warning');
            return $existing;
        }

        $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
        $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
        $source_lang = self::$current_original_lang ?: '';

        // Block if no lang, or matches source, or matches default
        if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
            $existing = function_exists('get_field') ? get_field($field['key'], $normalized_post_id) : null;
            PLGT_Logger::acf_post('BLOCKED acf/update_value for post', [
                'post_id' => $normalized_post_id,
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
     * Block post_meta updates for source/default/unknown-language posts.
     * Only allow updates to the target post being translated.
     */
    public static function block_post_meta_updates($check, $post_id, $meta_key, $meta_value, $prev_value)
    {
        if (!self::$is_translating) {
            return $check;
        }

        $normalized_post_id = self::normalize_post_id($post_id);

        // Only allow target post
        if (self::$current_target_post_id > 0 && $normalized_post_id !== self::$current_target_post_id) {
            $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
            PLGT_Logger::acf_post('BLOCKED post_meta update for post (not target)', [
                'post_id' => $normalized_post_id,
                'target_post_id' => self::$current_target_post_id,
                'lang' => $lang,
                'meta_key' => $meta_key
            ], 'warning');
            return false;
        }

        $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
        $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
        $source_lang = self::$current_original_lang ?: '';

        if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
            PLGT_Logger::acf_post('BLOCKED post_meta update for post', [
                'post_id' => $normalized_post_id,
                'lang' => $lang,
                'source_lang' => $source_lang,
                'default_lang' => $default_lang,
                'meta_key' => $meta_key
            ], 'warning');
            return false;
        }

        return $check;
    }

    /**
     * Block post_meta deletes for source/default/unknown-language posts.
     * Only allow deletes on the target post being translated.
     */
    public static function block_post_meta_deletes($check, $post_id, $meta_key, $meta_value, $delete_all)
    {
        if (!self::$is_translating) {
            return $check;
        }

        $normalized_post_id = self::normalize_post_id($post_id);

        // Only allow target post
        if (self::$current_target_post_id > 0 && $normalized_post_id !== self::$current_target_post_id) {
            $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
            PLGT_Logger::acf_post('BLOCKED post_meta delete for post (not target)', [
                'post_id' => $normalized_post_id,
                'target_post_id' => self::$current_target_post_id,
                'lang' => $lang,
                'meta_key' => $meta_key
            ], 'warning');
            return false;
        }

        $lang = function_exists('pll_get_post_language') ? pll_get_post_language($normalized_post_id) : '';
        $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';
        $source_lang = self::$current_original_lang ?: '';

        if (empty($lang) || (!empty($source_lang) && $lang === $source_lang) || (!empty($default_lang) && $lang === $default_lang)) {
            PLGT_Logger::acf_post('BLOCKED post_meta delete for post', [
                'post_id' => $normalized_post_id,
                'lang' => $lang,
                'source_lang' => $source_lang,
                'default_lang' => $default_lang,
                'meta_key' => $meta_key
            ], 'warning');
            return false;
        }

        return $check;
    }

    /**
     * Block ACF update_field for relationship/taxonomy fields during cross-site sync.
     */
    public static function block_acf_field_updates($value, $post_id, $field)
    {
        if (!self::$is_translating) {
            return $value;
        }

        // Block relationship/taxonomy/post_object fields
        $blocked_field_types = ['relationship', 'taxonomy', 'post_object', 'page_link'];
        if (isset($field['type']) && in_array($field['type'], $blocked_field_types)) {
            $existing = function_exists('get_field') ? get_field($field['key'], $post_id) : null;
            PLGT_Logger::acf_post('BLOCKED acf/update_field for relationship/taxonomy field during cross-site sync', [
                'post_id' => $post_id,
                'field_name' => $field['name'],
                'field_type' => $field['type'],
                'target_post_id' => self::$current_target_post_id
            ], 'warning');
            return $existing;
        }

        return $value;
    }

    /**
     * Block post inserts/updates during cross-site sync.
     */
    public static function block_post_inserts($data, $postarr)
    {
        if (!self::$is_translating) {
            return $data;
        }

        // Block post creation/updates during cross-site sync
        PLGT_Logger::acf_post('BLOCKED post insert/update during cross-site sync', [
            'post_title' => $data['post_title'] ?? '',
            'post_type' => $data['post_type'] ?? '',
            'target_post_id' => self::$current_target_post_id
        ], 'warning');

        // Return unchanged data to prevent the insert/update
        return $data;
    }

    /**
     * Block term updates during cross-site sync.
     */
    public static function block_term_updates($data, $term_id, $taxonomy, $args)
    {
        if (!self::$is_translating) {
            return $data;
        }

        // Block term updates during cross-site sync
        PLGT_Logger::acf_post('BLOCKED term update during cross-site sync', [
            'term_id' => $term_id,
            'taxonomy' => $taxonomy,
            'term_name' => $data['name'] ?? '',
            'target_post_id' => self::$current_target_post_id
        ], 'warning');

        // Return unchanged data to prevent the update
        return $data;
    }

    /**
     * Block wp_set_post_terms during cross-site sync.
     */
    public static function block_wp_set_post_terms($terms, $post_id, $taxonomy)
    {
        if (!self::$is_translating || $post_id !== self::$current_target_post_id) {
            return $terms;
        }

        // Block taxonomy term assignments during cross-site sync
        PLGT_Logger::acf_post('BLOCKED wp_set_post_terms during cross-site sync', [
            'post_id' => $post_id,
            'taxonomy' => $taxonomy,
            'terms_count' => is_array($terms) ? count($terms) : 1,
            'target_post_id' => self::$current_target_post_id
        ], 'warning');

        // Return empty array to prevent term assignment
        return [];
    }

    /**
     * Block wp_set_object_terms during cross-site sync.
     */
    public static function block_wp_set_object_terms($terms, $object_id, $taxonomy)
    {
        if (!self::$is_translating || $object_id !== self::$current_target_post_id) {
            return $terms;
        }

        // Block taxonomy term assignments during cross-site sync
        PLGT_Logger::acf_post('BLOCKED wp_set_object_terms during cross-site sync', [
            'object_id' => $object_id,
            'taxonomy' => $taxonomy,
            'terms_count' => is_array($terms) ? count($terms) : 1,
            'target_post_id' => self::$current_target_post_id
        ], 'warning');

        // Return empty array to prevent term assignment
        return [];
    }

    /**
     * Normalize post_id to int (handles "post_123" or int).
     */
    private static function normalize_post_id($post_id): int
    {
        if (is_numeric($post_id)) {
            return intval($post_id);
        }
        if (is_string($post_id) && strpos($post_id, 'post_') === 0) {
            return intval(substr($post_id, 5));
        }
        return intval($post_id);
    }

    /**
     * Block taxonomy sync during save_post if in translation mode.
     */
    public static function block_save_post_taxonomy_sync($post_id, $post, $update)
    {
        if (!self::$is_translating || $post_id !== self::$current_target_post_id) {
            return;
        }

        // Remove taxonomy sync actions temporarily during translation
        remove_action('save_post', 'pll_save_post', 10);
        remove_action('save_post', 'PLL_Sync_Post_Model::copy_post_metas', 10);

        PLGT_Logger::acf_post('BLOCKED taxonomy sync during save_post in translation mode', [
            'post_id' => $post_id,
            'post_type' => $post->post_type,
            'target_post_id' => self::$current_target_post_id
        ], 'warning');
    }

    /**
     * Block added_term_relationship during translation.
     */
    public static function block_added_term_relationship($object_id, $tt_id, $taxonomy)
    {
        if (!self::$is_translating || $object_id !== self::$current_target_post_id) {
            return;
        }

        // Remove the term relationship that was just added
        wp_remove_object_terms($object_id, get_term_by('term_taxonomy_id', $tt_id)->term_id, $taxonomy);

        PLGT_Logger::acf_post('BLOCKED added_term_relationship during translation', [
            'object_id' => $object_id,
            'tt_id' => $tt_id,
            'taxonomy' => $taxonomy,
            'target_post_id' => self::$current_target_post_id
        ], 'warning');
    }
}

