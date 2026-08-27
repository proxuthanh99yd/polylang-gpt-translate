<?php

/**
 * AJAX Sync Handler
 * Handles sync-related AJAX requests (sync from main language)
 */

if (!defined('ABSPATH')) exit;

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_Ajax_Sync_Handler')) {
    class PLGT_Ajax_Sync_Handler extends PLGT_Ajax_Base
    {
        /**
         * Handle AJAX request to translate sync from main language
         */
        public function handle_translate_sync()
        {
            // Log incoming data
            PLGT_Logger::general('Translate Sync: Incoming POST metadata', [
                'post_keys' => array_keys($_POST),
                'post_count' => count($_POST)
            ], 'debug');

            check_ajax_referer('plgt_translate_sync', 'nonce');

            $post_id = intval($_POST['post_id'] ?? 0);
            $main_post_id = intval($_POST['main_post_id'] ?? 0);
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? '');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? '');

            PLGT_Logger::general('Translate Sync: Parsed data', [
                'post_id' => $post_id,
                'main_post_id' => $main_post_id,
                'from_lang' => $from_lang,
                'to_lang' => $to_lang
            ], 'debug');

            if (!$post_id || !$main_post_id) {
                $error_msg = __('Missing post ID or main post ID.', 'polylang-gpt-translate');
                PLGT_Logger::general('Translate Sync: Error', [
                    'error_msg' => $error_msg,
                    'post_id' => $post_id,
                    'main_post_id' => $main_post_id
                ], 'warning');
                $this->send_error($error_msg);
                return;
            }

            if (!$this->require_capability('edit_post', $post_id) || !$this->require_capability('edit_post', $main_post_id)) {
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            // Get posts
            $post = get_post($post_id);
            $main_post = get_post($main_post_id);

            if (!$post || !$main_post) {
                $error_msg = __('Post not found.', 'polylang-gpt-translate');
                PLGT_Logger::general('Translate Sync: Error', [
                    'error_msg' => $error_msg,
                    'post_id' => $post_id,
                    'main_post_id' => $main_post_id
                ], 'warning');
                $this->send_error($error_msg);
                return;
            }

            PLGT_Logger::general('Translate Sync: Posts found', [
                'post_id' => $post_id,
                'post_title' => $post->post_title,
                'main_post_id' => $main_post_id,
                'main_post_title' => $main_post->post_title
            ], 'info');

            // Verify main post is in default language
            $main_post_lang = pll_get_post_language($main_post_id);
            $default_lang = pll_default_language();

            if ($main_post_lang !== $default_lang) {
                $error_msg = __('Main post is not in default language.', 'polylang-gpt-translate');
                PLGT_Logger::general('Translate Sync: Error', [
                    'error_msg' => $error_msg,
                    'main_post_id' => $main_post_id,
                    'main_post_lang' => $main_post_lang,
                    'default_lang' => $default_lang
                ], 'warning');
                $this->send_error($error_msg);
                return;
            }

            // Prepare update data - only update empty fields
            $update_data = ['ID' => $post_id];
            $updated_fields = [];

            // Translate title (always translate, no empty check)
            $main_title = trim($main_post->post_title ?? '');
            if (!empty($main_title)) {
                $translated_title = PLGT_GPT_API_Handler::gpt_translate($main_title, $from_lang, $to_lang);
                if ($translated_title && $translated_title !== $main_title) {
                    $update_data['post_title'] = $translated_title;
                    $updated_fields[] = 'title';
                }
            }

            // Translate content (always translate, no empty check)
            $main_content = trim($main_post->post_content ?? '');
            if (!empty($main_content)) {
                $translated_content = PLGT_GPT_API_Handler::translate_editor($main_content, $from_lang, $to_lang);
                if ($translated_content && $translated_content !== $main_content) {
                    $update_data['post_content'] = $translated_content;
                    $updated_fields[] = 'content';
                }
            }

            // Translate excerpt (always translate, no empty check)
            $main_excerpt = trim($main_post->post_excerpt ?? '');
            if (!empty($main_excerpt)) {
                $translated_excerpt = PLGT_GPT_API_Handler::gpt_translate($main_excerpt, $from_lang, $to_lang);
                if ($translated_excerpt && $translated_excerpt !== $main_excerpt) {
                    $update_data['post_excerpt'] = $translated_excerpt;
                    $updated_fields[] = 'excerpt';
                }
            }

            // Update post if there are changes
            if (count($update_data) > 1) {
                $update_result = wp_update_post($update_data);
                if (is_wp_error($update_result)) {
                    $error_msg = __('Failed to update post: ', 'polylang-gpt-translate') . $update_result->get_error_message();
                    $this->send_error($error_msg);
                    return;
                }
            }

            // Translate ACF fields - only update empty fields
            if ($this->is_acf_active()) {
                PLGT_ACF_Integration::translate_acf_fields_for_post_only_empty($post_id, $main_post_id, $from_lang, $to_lang);
                $updated_fields[] = 'acf_fields';
            }

            // Translate RankMath SEO fields - only update empty fields
            if (PLGT_RankMath_Integration::is_rankmath_auto_translate_enabled()) {
                PLGT_RankMath_Integration::translate_rankmath_fields_for_post_only_empty($post_id, $main_post_id, $from_lang, $to_lang);
                $updated_fields[] = 'rankmath_seo';
            }

            // Translate Yoast SEO fields - always translate full
            if (PLGT_Yoast_Integration::is_yoast_active() && PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
                PLGT_Yoast_Integration::translate_yoast_fields_for_post($post_id, $main_post_id, $from_lang, $to_lang);
                $updated_fields[] = 'yoast_seo';
            }

            // Copy taxonomy terms
            PLGT_Auto_Translate_Helper::copy_taxonomy_terms($post_id, $main_post_id, $from_lang, $to_lang);
            $updated_fields[] = 'taxonomy_terms';

            // Copy featured image if not set
            $featured_image_id = get_post_thumbnail_id($post_id);
            if (!$featured_image_id) {
                $main_featured_image_id = get_post_thumbnail_id($main_post_id);
                if ($main_featured_image_id) {
                    set_post_thumbnail($post_id, $main_featured_image_id);
                    $updated_fields[] = 'featured_image';
                }
            }

            // Clear cache
            if (function_exists('clean_post_cache')) {
                clean_post_cache($post_id);
            }

            $this->send_success([
                'msg' => __('Translation sync completed successfully.', 'polylang-gpt-translate'),
                'updated_fields' => $updated_fields,
                'edit_url' => get_edit_post_link($post_id, 'raw')
            ]);
        }

        /**
         * Handle AJAX request to translate sync taxonomy term from main language
         */
        public function handle_translate_sync_taxonomy()
        {
            check_ajax_referer('plgt_translate_sync', 'nonce');

            $term_id = intval($_POST['term_id'] ?? 0);
            $main_term_id = intval($_POST['main_term_id'] ?? 0);
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? '');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? '');

            if (!$term_id || !$main_term_id) {
                $this->send_error(__('Missing term ID or main term ID.', 'polylang-gpt-translate'));
                return;
            }

            if (!$this->require_term_capability($term_id) || !$this->require_term_capability($main_term_id)) {
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            // Get terms
            $term = get_term($term_id);
            $main_term = get_term($main_term_id);

            if (!$term || !$main_term || is_wp_error($term) || is_wp_error($main_term)) {
                $this->send_error(__('Term not found.', 'polylang-gpt-translate'));
                return;
            }

            // Verify main term is in default language
            $main_term_lang = pll_get_term_language($main_term_id);
            $default_lang = pll_default_language();

            if ($main_term_lang !== $default_lang) {
                $this->send_error(__('Main term is not in default language.', 'polylang-gpt-translate'));
                return;
            }

            // Prepare update data - only update empty fields
            $update_data = [];
            $updated_fields = [];

            // Translate name if empty
            $current_name = trim($term->name ?? '');
            if (empty($current_name)) {
                $main_name = trim($main_term->name ?? '');
                if (!empty($main_name)) {
                    $translated_name = PLGT_GPT_API_Handler::gpt_translate($main_name, $from_lang, $to_lang);
                    if ($translated_name && $translated_name !== $main_name) {
                        $update_data['name'] = $translated_name;
                        $updated_fields[] = 'name';
                    }
                }
            }

            // Translate description if empty
            $current_description = trim($term->description ?? '');
            if (empty($current_description)) {
                $main_description = trim($main_term->description ?? '');
                if (!empty($main_description)) {
                    $translated_description = PLGT_GPT_API_Handler::gpt_translate($main_description, $from_lang, $to_lang);
                    if ($translated_description && $translated_description !== $main_description) {
                        $update_data['description'] = $translated_description;
                        $updated_fields[] = 'description';
                    }
                }
            }

            // Update term if there are changes
            if (!empty($update_data)) {
                $update_data['slug'] = isset($update_data['name']) ? sanitize_title($update_data['name']) : $term->slug;
                $update_result = wp_update_term($term_id, $term->taxonomy, $update_data);

                if (is_wp_error($update_result)) {
                    $this->send_error(__('Failed to update term: ', 'polylang-gpt-translate') . $update_result->get_error_message());
                    return;
                }
            }

            // Translate ACF fields - only update empty fields
            if ($this->is_acf_active()) {
                PLGT_ACF_Integration::translate_acf_fields_for_term($term_id, $main_term_id, $from_lang, $to_lang);
                $updated_fields[] = 'acf_fields';
            }

            // Translate RankMath SEO fields - only update empty fields
            if (PLGT_RankMath_Integration::is_rankmath_auto_translate_enabled()) {
                PLGT_RankMath_Integration::translate_rankmath_fields_for_term_only_empty($term_id, $main_term_id, $from_lang, $to_lang);
                $updated_fields[] = 'rankmath_seo';
            }

            // Translate Yoast SEO fields - always translate full
            if (PLGT_Yoast_Integration::is_yoast_active() && PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
                PLGT_Yoast_Integration::translate_yoast_fields_for_term($term_id, $main_term_id, $from_lang, $to_lang);
                $updated_fields[] = 'yoast_seo';
            }

            // Clear cache
            if (function_exists('clean_term_cache')) {
                clean_term_cache($term_id, $term->taxonomy);
            }

            // Log all ACF fields for all languages after translation
            if ($this->is_acf_active()) {
                PLGT_ACF_Integration::log_all_acf_fields_for_all_languages($term_id);
            }

            $this->send_success([
                'msg' => __('Translation sync completed successfully.', 'polylang-gpt-translate'),
                'updated_fields' => $updated_fields,
                'edit_url' => get_edit_term_link($term_id)
            ]);
        }
    }
}
