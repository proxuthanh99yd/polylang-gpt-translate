<?php

/**
 * AJAX Settings Handler
 * Handles settings and utility AJAX requests
 */

if (!defined('ABSPATH')) exit;

if (!class_exists('PLGT_Ajax_Settings_Handler')) {
    class PLGT_Ajax_Settings_Handler extends PLGT_Ajax_Base
    {
        /**
         * Handle AJAX request to get available languages
         */
        public function handle_get_languages()
        {
            check_ajax_referer('plgt_get_languages', 'nonce');

            if (!function_exists('pll_the_languages')) {
                $this->send_error('Polylang is not active');
                return;
            }

            $languages = pll_the_languages(['raw' => 1, 'hide_if_empty' => 0]);

            if (empty($languages)) {
                $this->send_error('No languages found');
                return;
            }

            $this->send_success([
                'languages' => $languages
            ]);
        }

        /**
         * Handle AJAX request to check API status
         */
        public function handle_check_api_status()
        {
            check_ajax_referer('plgt_check_api_status', 'nonce');
            if (!$this->require_capability('manage_options')) {
                return;
            }

            $api_key = get_option('plgt_openai_api_key', '');

            if (empty($api_key)) {
                $this->send_error('API key not configured');
                return;
            }

            // Test API with a simple translation
            $test_result = PLGT_GPT_API_Handler::gpt_translate('Hello', 'en', 'vi');

            if ($test_result && $test_result !== 'Hello') {
                $this->send_success([
                    'msg' => 'API is working correctly',
                    'test_result' => $test_result
                ]);
            } else {
                $this->send_error('API test failed');
            }
        }
    }
}
