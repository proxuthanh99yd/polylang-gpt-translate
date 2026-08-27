<?php

/**
 * AJAX Base Class
 * Base class for AJAX handlers with common functionality
 */

if (!defined('ABSPATH')) exit;

if (!class_exists('PLGT_Ajax_Base')) {
    abstract class PLGT_Ajax_Base
    {
        /**
         * Validate language codes
         * 
         * @param string $lang_code Language code
         * @return bool True if valid
         */
        protected function is_valid_language($lang_code)
        {
            return PLGT_Language_Utils::is_valid_language($lang_code);
        }

        /**
         * Validate multiple language codes
         * 
         * @param string $from_lang Source language code
         * @param string $to_lang Target language code
         * @return bool True if both are valid
         */
        protected function validate_languages($from_lang, $to_lang)
        {
            if (!$this->is_valid_language($from_lang) || !$this->is_valid_language($to_lang)) {
                wp_send_json_error(['msg' => __('Invalid language codes.', 'polylang-gpt-translate')]);
                return false;
            }
            return true;
        }

        /**
         * Check if ACF is active
         * 
         * @return bool True if ACF is active
         */
        protected function is_acf_active()
        {
            return class_exists('ACF') && function_exists('get_field_objects');
        }

        protected function require_capability($capability, ...$args)
        {
            if (!current_user_can($capability, ...$args)) {
                wp_send_json_error(['msg' => __('Permission denied.', 'polylang-gpt-translate')]);
                return false;
            }
            return true;
        }

        protected function require_term_capability($term_id)
        {
            $term = get_term($term_id);
            if (!$term || is_wp_error($term)) {
                wp_send_json_error(['msg' => __('Invalid term.', 'polylang-gpt-translate')]);
                return false;
            }

            $taxonomy = get_taxonomy($term->taxonomy);
            $capability = $taxonomy && isset($taxonomy->cap->edit_terms) ? $taxonomy->cap->edit_terms : 'manage_categories';

            return $this->require_capability($capability);
        }

        /**
         * Send error response
         * 
         * @param string $message Error message
         */
        protected function send_error($message)
        {
            wp_send_json_error(['msg' => $message]);
        }

        /**
         * Send success response
         * 
         * @param array $data Response data
         */
        protected function send_success($data = [])
        {
            wp_send_json_success($data);
        }
    }
}
