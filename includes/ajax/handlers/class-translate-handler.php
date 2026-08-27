<?php

/**
 * AJAX Translate Handler
 * Handles translation-related AJAX requests
 */

if (!defined('ABSPATH')) exit;

if (!class_exists('PLGT_Ajax_Translate_Handler')) {
    class PLGT_Ajax_Translate_Handler extends PLGT_Ajax_Base
    {
        /**
         * Handle AJAX request to translate text
         */
        public function handle_translate()
        {
            check_ajax_referer('plgt_translate', 'nonce');
            if (!$this->require_capability('manage_options')) {
                return;
            }

            $text = sanitize_text_field($_POST['text'] ?? '');
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? 'vi');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? 'en');

            if (empty($text) || empty($to_lang)) {
                $this->send_error('Missing text or target language');
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            // Call GPT API to translate
            $result = PLGT_GPT_API_Handler::gpt_translate($text, $from_lang, $to_lang);

            if ($result && $result !== $text) {
                $this->send_success([
                    'translated' => $result,
                    'from_lang' => $from_lang,
                    'to_lang' => $to_lang
                ]);
            } else {
                $this->send_error('Translation failed or returned same text');
            }
        }

        /**
         * Handle AJAX request to translate HTML content
         */
        public function handle_translate_html()
        {
            check_ajax_referer('plgt_translate_html', 'nonce');
            if (!$this->require_capability('manage_options')) {
                return;
            }

            $html_content = wp_kses_post($_POST['html_content'] ?? '');
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? 'vi');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? 'en');

            if (empty($html_content) || empty($to_lang)) {
                $this->send_error('Missing HTML content or target language');
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            // Call GPT API to translate HTML content
            $result = PLGT_GPT_API_Handler::translate_editor($html_content, $from_lang, $to_lang);

            if ($result && $result !== $html_content) {
                $this->send_success([
                    'translated_html' => $result,
                    'from_lang' => $from_lang,
                    'to_lang' => $to_lang
                ]);
            } else {
                $this->send_error('HTML translation failed or returned same content');
            }
        }

        /**
         * Handle AJAX request to translate ACF field
         */
        public function handle_translate_acf_field()
        {
            check_ajax_referer('plgt_translate_acf_field', 'nonce');
            if (!$this->require_capability('manage_options')) {
                return;
            }

            $field_value = wp_kses_post($_POST['field_value'] ?? '');
            $field_type = sanitize_text_field($_POST['field_type'] ?? 'text');
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? 'vi');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? 'en');

            if (empty($field_value) || empty($to_lang)) {
                $this->send_error('Missing field value or target language');
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            // Create a mock field object for translation
            $field = [
                'type' => $field_type,
                'name' => 'temp_field'
            ];

            // Translate the field value
            $translated_value = PLGT_ACF_Integration::translate_acf_complex_field(
                $field_value,
                $field,
                $from_lang,
                $to_lang
            );

            if ($translated_value && $translated_value !== $field_value) {
                $this->send_success([
                    'translated_value' => $translated_value,
                    'from_lang' => $from_lang,
                    'to_lang' => $to_lang,
                    'field_type' => $field_type
                ]);
            } else {
                $this->send_error('Translation failed or returned same value');
            }
        }

        /**
         * Handle AJAX request to translate ACF fields for post
         */
        public function handle_translate_post_acf()
        {
            check_ajax_referer('plgt_translate_post_acf', 'nonce');

            $post_id = intval($_POST['post_id'] ?? 0);
            $original_id = intval($_POST['original_id'] ?? 0);
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? 'vi');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? 'en');

            if (!$post_id || !$original_id) {
                $this->send_error('Missing post ID or original ID');
                return;
            }

            if (!$this->require_capability('edit_post', $post_id) || !$this->require_capability('edit_post', $original_id)) {
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            if (!$this->is_acf_active()) {
                $this->send_error('ACF plugin not active');
                return;
            }

            // Translate ACF fields for post
            PLGT_ACF_Integration::translate_acf_fields_for_post($post_id, $original_id, $from_lang, $to_lang);

            $this->send_success([
                'msg' => 'ACF fields translated successfully',
                'post_id' => $post_id,
                'from_lang' => $from_lang,
                'to_lang' => $to_lang
            ]);
        }

        /**
         * Handle AJAX request to translate ACF fields for term
         */
        public function handle_translate_term_acf()
        {
            check_ajax_referer('plgt_translate_term_acf', 'nonce');

            $term_id = intval($_POST['term_id'] ?? 0);
            $original_id = intval($_POST['original_id'] ?? 0);
            $from_lang = sanitize_text_field($_POST['from_lang'] ?? 'vi');
            $to_lang = sanitize_text_field($_POST['to_lang'] ?? 'en');

            if (!$term_id || !$original_id) {
                $this->send_error('Missing term ID or original ID');
                return;
            }

            if (!$this->require_term_capability($term_id) || !$this->require_term_capability($original_id)) {
                return;
            }

            if (!$this->validate_languages($from_lang, $to_lang)) {
                return;
            }

            if (!$this->is_acf_active()) {
                $this->send_error('ACF plugin not active');
                return;
            }

            // Translate ACF fields for term
            PLGT_ACF_Integration::translate_acf_fields_for_term($term_id, $original_id, $from_lang, $to_lang);

            $this->send_success([
                'msg' => 'ACF fields translated successfully',
                'term_id' => $term_id,
                'from_lang' => $from_lang,
                'to_lang' => $to_lang
            ]);
        }

        /**
         * Handle AJAX request to translate taxonomy term
         */
        public function handle_translate_taxonomy()
        {
            check_ajax_referer('plgt_translate_taxonomy', 'nonce');

            $term_id = intval($_POST['term_id'] ?? 0);
            $target_lang = sanitize_text_field($_POST['target_lang'] ?? '');

            if (!$term_id || empty($target_lang)) {
                $this->send_error('Missing term ID or target language');
                return;
            }

            if (!$this->require_term_capability($term_id)) {
                return;
            }

            // Get the original term
            $original_term = get_term($term_id);
            if (!$original_term || is_wp_error($original_term)) {
                $this->send_error('Invalid term');
                return;
            }

            // Get original language
            $original_lang = pll_get_term_language($term_id);
            if (!$original_lang) {
                $this->send_error('Could not determine original language');
                return;
            }

            // Validate language codes
            if (!$this->is_valid_language($target_lang)) {
                $this->send_error('Invalid target language: ' . $target_lang);
                return;
            }

            // Check if translation already exists
            $translations = pll_get_term_translations($term_id);
            if (isset($translations[$target_lang])) {
                $this->send_error('Translation already exists');
                return;
            }

            // Check if auto-translate is enabled for this taxonomy
            if (!PLGT_Auto_Translate_Helper::should_auto_translate_taxonomy($original_term->taxonomy)) {
                $this->send_error('Auto-translate is not enabled for this taxonomy');
                return;
            }

            // Skip if same language
            if ($original_lang == $target_lang) {
                $this->send_error('Source and target languages are the same');
                return;
            }

            // Create new term with translated name and description
            $translated_name = PLGT_GPT_API_Handler::gpt_translate($original_term->name, $original_lang, $target_lang);
            $translated_description = PLGT_GPT_API_Handler::gpt_translate($original_term->description, $original_lang, $target_lang);

            $new_term = wp_insert_term($translated_name, $original_term->taxonomy, [
                'description' => $translated_description,
                'slug' => sanitize_title($translated_name)
            ]);

            if (is_wp_error($new_term)) {
                $this->send_error('Failed to create translated term: ' . $new_term->get_error_message());
                return;
            }

            $new_term_id = $new_term['term_id'];

            // Set language for new term
            pll_set_term_language($new_term_id, $target_lang);

            // Link translations using Polylang API
            $translations[$target_lang] = $new_term_id;
            pll_save_term_translations($translations);

            // Handle ACF fields translation if available
            if ($this->is_acf_active()) {
                PLGT_ACF_Integration::translate_acf_fields_for_term($new_term_id, $term_id, $original_lang, $target_lang);
            }

            // Clear cache
            if (function_exists('clean_term_cache')) {
                clean_term_cache($new_term_id, $original_term->taxonomy);
            }

            // Get edit link for new term
            $edit_link = get_edit_term_link($new_term_id);

            $this->send_success([
                'msg' => 'Translation created successfully',
                'term_id' => $new_term_id,
                'edit_link' => $edit_link,
                'translated_name' => $translated_name
            ]);
        }
    }
}
