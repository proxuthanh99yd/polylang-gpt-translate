<?php

/**
 * AJAX Option Page Handler
 * Handles ACF Option Page translation AJAX requests
 */

if (!defined('ABSPATH')) exit;

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_Ajax_Option_Page_Handler')) {
    class PLGT_Ajax_Option_Page_Handler extends PLGT_Ajax_Base
    {
        /**
         * Handle AJAX request to translate ACF Option Pages
         */
        public function handle_translate_option_pages()
        {
            check_ajax_referer('plgt_translate', 'nonce');

            if (!current_user_can('manage_options')) {
                $this->send_error('Permission denied');
                return;
            }

            PLGT_Logger::general('translate_option_pages called', [], 'debug');

            // Translate all option pages based on configured mappings
            try {
                PLGT_ACF_Option_Page_Integration::translate_all_option_pages();
                $this->send_success(['msg' => 'Option pages translated successfully']);
            } catch (Exception $e) {
                PLGT_Logger::general('Error translating option pages', [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ], 'error');
                $this->send_error('Error: ' . $e->getMessage());
            }
        }
    }
}
