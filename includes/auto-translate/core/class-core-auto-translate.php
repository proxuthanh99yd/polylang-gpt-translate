<?php

/**
 * Core Auto Translate for Polylang GPT Translate
 * Main class handling auto-translation logic
 */

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class PLGT_Core_Auto_Translate
{
    private $is_translating = false; // Flag to prevent infinite loop
    private static $translated_terms = []; // Track translated terms to prevent duplicate calls

    // ============================================================================
    // CONSTRUCTOR & HOOKS
    // ============================================================================

    public function init_hooks()
    {
        // Post translation hooks
        add_action('pll_save_post', [$this, 'auto_translate_post'], 10, 2);

        // Taxonomy translation hooks - use created_term with proper checks
        add_action('created_term', [$this, 'auto_translate_term'], 10, 3);
    }

    // ============================================================================
    // MAIN TRANSLATION METHODS (PUBLIC)
    // ============================================================================

    /**
     * Main method to auto-translate posts when creating new Polylang translations
     */
    public function auto_translate_post($post_id, $lang)
    {
        // Prevent infinite loop
        if ($this->is_translating) {
            return;
        }

        // Skip if not a new translation creation
        if (!isset($_GET['from_post']) || !isset($_GET['new_lang'])) {
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            return;
        }

        // Skip if post is being trashed (but allow auto-draft for new translations)
        if ($post->post_status === 'trash') {
            return;
        }

        // Check if auto-translate is enabled for this post type
        if (!PLGT_Auto_Translate_Helper::should_auto_translate_post_type($post->post_type)) {
            return;
        }

        // Get original post ID from GET parameter
        $original_id = isset($_GET['from_post']) ? intval($_GET['from_post']) : null;
        if (!$original_id) {
            return;
        }

        // Get correct language - if $lang is WP_Post object, get language from post
        if (is_object($lang)) {
            $new_lang = isset($_GET['new_lang']) ? sanitize_text_field($_GET['new_lang']) : pll_get_post_language($post_id);
        } else {
            $new_lang = isset($_GET['new_lang']) ? sanitize_text_field($_GET['new_lang']) : $lang;
        }

        // Validate language codes
        if (!PLGT_Language_Utils::is_valid_language($new_lang)) {
            PLGT_Logger::general('Invalid target language', [
                'new_lang' => $new_lang,
                'post_id' => $post_id
            ], 'warning');
            return;
        }

        $original_post = get_post($original_id);
        if (!$original_post) {
            return;
        }

        $original_lang = pll_get_post_language($original_id);
        if (!$original_lang || $original_lang == $new_lang) {
            return;
        }

        // Set flag to prevent infinite loop
        $this->is_translating = true;

        // Translate title, content & excerpt (always translate, no empty check)
        $translated_title = PLGT_GPT_API_Handler::gpt_translate($original_post->post_title, $original_lang, $new_lang);
        $translated_content = PLGT_GPT_API_Handler::translate_editor($original_post->post_content, $original_lang, $new_lang);
        
        // Translate excerpt if exists
        $translated_excerpt = '';
        if (!empty($original_post->post_excerpt)) {
            $translated_excerpt = PLGT_GPT_API_Handler::gpt_translate($original_post->post_excerpt, $original_lang, $new_lang);
        }

        // Copy featured image from original post
        $featured_image_id = get_post_thumbnail_id($original_id);
        if ($featured_image_id) {
            set_post_thumbnail($post_id, $featured_image_id);
        }

        $update_data = [
            'ID' => $post_id,
            'post_title' => $translated_title,
            'post_content' => $translated_content,
            'post_status' => 'publish',
        ];
        
        // Add excerpt if translated
        if (!empty($translated_excerpt)) {
            $update_data['post_excerpt'] = $translated_excerpt;
        }
        
        $update_result = wp_update_post($update_data);

        // Handle ACF fields translation.
        // Full mode (not *_only_empty) on purpose - this matches Polylang.
        // Polylang copies metas unconditionally when a translation is CREATED
        // (PLL_Sync_Metas::copy() with $sync = false) and only synchronizes the
        // explicitly-marked "sync" fields on later saves. auto_translate_post()
        // bails out unless $_GET['from_post'] + $_GET['new_lang'] are present, so
        // this only ever runs at creation time - the same moment Polylang copies.
        if (!is_wp_error($update_result)) {
            PLGT_ACF_Integration::translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang);

            // Log all ACF fields for all languages after translation
            PLGT_ACF_Integration::log_all_acf_fields_for_all_languages_post($post_id);
        }

        // Handle RankMath SEO fields translation
        if (!is_wp_error($update_result) && PLGT_RankMath_Integration::is_rankmath_auto_translate_enabled()) {
            PLGT_RankMath_Integration::translate_rankmath_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
        }

        // Handle Yoast SEO fields translation
        if (!is_wp_error($update_result) && PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
            PLGT_Yoast_Integration::translate_yoast_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
        }

        // Copy taxonomy terms from original post
        PLGT_Auto_Translate_Helper::copy_taxonomy_terms($post_id, $original_id, $original_lang, $new_lang);

        // Set language for both posts
        if (function_exists('pll_set_post_language')) {
            pll_set_post_language($original_id, $original_lang);
            pll_set_post_language($post_id, $new_lang);
        }

        // Debug translations before saving
        PLGT_Auto_Translate_Helper::debug_translations($post_id, $original_id, $new_lang, $original_lang);

        // Log if creating translation from another translation
        if (PLGT_Auto_Translate_Helper::has_existing_translations($original_id)) {
            PLGT_Logger::general('Creating translation from existing translation', [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'info');
        }

        // Link translations using Polylang API - preserve existing translations
        if (function_exists('pll_save_post_translations')) {
            // Get existing translations for the original post
            $existing_translations = pll_get_post_translations($original_id);

            // Ensure we have a valid array
            if (!is_array($existing_translations)) {
                $existing_translations = [];
            }

            // Add the new translation to existing ones
            $translations = $existing_translations;
            $translations[$new_lang] = $post_id;

            // Ensure original post is included in translations
            if (!isset($translations[$original_lang])) {
                $translations[$original_lang] = $original_id;
            }

            // Save all translations together
            pll_save_post_translations($translations);
        }

        // Clear cache
        if (function_exists('clean_post_cache')) {
            clean_post_cache($post_id);
            clean_post_cache($original_id);
        }

        // Redirect to clean URL to prevent duplicate creation on refresh
        if (isset($_GET['from_post']) && isset($_GET['new_lang'])) {
            $edit_url = get_edit_post_link($post_id, '');
            wp_redirect($edit_url);
            exit;
        }

        // Reset flag
        $this->is_translating = false;
    }

    /**
     * Auto-translate taxonomy terms when creating new Polylang translations
     */
    public function auto_translate_term($term_id, $tt_id, $taxonomy)
    {
        // Prevent infinite loop
        if ($this->is_translating) {
            return;
        }

        // Prevent duplicate calls for the same term
        if (in_array($term_id, self::$translated_terms)) {
            return;
        }

        // Skip if not a new translation creation
        if (!isset($_GET['from_term']) || !isset($_GET['new_lang'])) {
            return;
        }

        $term = get_term($term_id);
        if (!$term || is_wp_error($term)) {
            return;
        }

        // Get original term ID from GET parameter
        $original_id = isset($_GET['from_term']) ? intval($_GET['from_term']) : null;
        if (!$original_id) {
            return;
        }

        // Get correct language
        $new_lang = isset($_GET['new_lang']) ? sanitize_text_field($_GET['new_lang']) : pll_get_term_language($term_id);

        // Validate language codes
        if (!PLGT_Language_Utils::is_valid_language($new_lang)) {
            PLGT_Logger::general('Invalid target language for term', [
                'new_lang' => $new_lang,
                'term_id' => $term_id
            ], 'warning');
            return;
        }

        // Skip if term already has content
        if (!empty($term->name) && !empty($term->description)) {
            return;
        }

        $original_term = get_term($original_id);
        if (!$original_term || is_wp_error($original_term)) {
            return;
        }

        $original_lang = pll_get_term_language($original_id);
        if (!$original_lang || $original_lang == $new_lang) {
            return;
        }

        // Check if auto-translate is enabled for this taxonomy
        if (!PLGT_Auto_Translate_Helper::should_auto_translate_taxonomy($original_term->taxonomy)) {
            return;
        }

        // Set flag to prevent infinite loop
        $this->is_translating = true;

        // Translate term name and description
        $translated_name = PLGT_GPT_API_Handler::gpt_translate($original_term->name, $original_lang, $new_lang);
        $translated_description = PLGT_GPT_API_Handler::gpt_translate($original_term->description, $original_lang, $new_lang);

        // Update term
        $update_result = wp_update_term($term_id, $term->taxonomy, [
            'name' => $translated_name,
            'description' => $translated_description,
            'slug' => sanitize_title($translated_name)
        ]);

        // Handle ACF fields translation separately to avoid duplicate calls
        if (!is_wp_error($update_result)) {
            PLGT_ACF_Integration::translate_acf_fields_for_term($term_id, $original_id, $original_lang, $new_lang);

            // Log all ACF fields for all languages after translation
            PLGT_ACF_Integration::log_all_acf_fields_for_all_languages($term_id);
        }

        // Handle RankMath SEO fields translation
        if (!is_wp_error($update_result) && PLGT_RankMath_Integration::is_rankmath_auto_translate_enabled()) {
            PLGT_RankMath_Integration::translate_rankmath_fields_for_term($term_id, $original_id, $original_lang, $new_lang);
        }

        // Handle Yoast SEO fields translation
        if (!is_wp_error($update_result) && PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
            PLGT_Yoast_Integration::translate_yoast_fields_for_term($term_id, $original_id, $original_lang, $new_lang);
        }

        if (!is_wp_error($update_result)) {
            // Set language for both terms
            if (function_exists('pll_set_term_language')) {
                pll_set_term_language($original_id, $original_lang);
                pll_set_term_language($term_id, $new_lang);
            }

            // Link translations using Polylang API - preserve existing translations
            if (function_exists('pll_save_term_translations')) {
                // Get existing translations for the original term
                $existing_translations = pll_get_term_translations($original_id);

                // Ensure we have a valid array
                if (!is_array($existing_translations)) {
                    $existing_translations = [];
                }

                // Add the new translation to existing ones
                $translations = $existing_translations;
                $translations[$new_lang] = $term_id;

                // Ensure original term is included in translations
                if (!isset($translations[$original_lang])) {
                    $translations[$original_lang] = $original_id;
                }

                // Save all translations together
                pll_save_term_translations($translations);
            }

            // Clear cache
            if (function_exists('clean_term_cache')) {
                clean_term_cache($term_id, $term->taxonomy);
                clean_term_cache($original_id, $original_term->taxonomy);
            }
        }

        // Add term to translated list to prevent duplicate calls
        self::$translated_terms[] = $term_id;
        // Reset flag
        $this->is_translating = false;
    }
}
