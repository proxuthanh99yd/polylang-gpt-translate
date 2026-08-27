<?php

/**
 * ACF Option Page Metabox
 * Main class that orchestrates the option page metabox functionality
 */

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_ACF_Option_Page_Metabox')) {
    class PLGT_ACF_Option_Page_Metabox extends PLGT_Metabox_Base
    {
        private $current_option_slug = '';
        private static $metabox_rendered = false;
        private $renderer;
        private $js_handler;

        public function __construct()
        {
            $this->renderer = new PLGT_ACF_Option_Page_Metabox_Renderer();
            $this->js_handler = new PLGT_ACF_Option_Page_Metabox_JS();
            
            // Hook into ACF options page rendering
            add_action('acf/input/admin_head', [$this, 'add_option_page_metabox']);
            add_action('wp_ajax_plgt_translate_option_page', [$this, 'handle_translate_option_page_ajax']);
        }

        /**
         * Add metabox to ACF Option Pages
         */
        public function add_option_page_metabox()
        {
            // Check if we're on an ACF options page
            if (!function_exists('acf_get_options_pages')) {
                return;
            }

            // Get current options page slug from URL or ACF context
            $option_slug = $this->get_current_option_slug();
            
            if (empty($option_slug)) {
                return;
            }

            // Check if this option page is configured for translation
            $mappings = PLGT_ACF_Option_Page_Integration::get_option_translates();
            $is_configured = false;
            $source_option = '';
            $targets = [];

            foreach ($mappings as $mapping) {
                if ($mapping['source_option'] === $option_slug) {
                    $is_configured = true;
                    $source_option = $option_slug;
                    $targets = $mapping['targets'];
                    break;
                }
                // Also check if current option is a target
                foreach ($mapping['targets'] as $target) {
                    if ($target['target_option'] === $option_slug) {
                        $is_configured = true;
                        $source_option = $mapping['source_option'];
                        $targets = $mapping['targets'];
                        break 2;
                    }
                }
            }

            if (!$is_configured) {
                return;
            }

            // Prevent duplicate rendering
            if (self::$metabox_rendered) {
                return;
            }

            $this->current_option_slug = $option_slug;

            // Add metabox using JavaScript injection (only once)
            add_action('admin_footer', [$this, 'render_option_page_metabox'], 999);
            self::$metabox_rendered = true;
        }

        /**
         * Render metabox HTML
         */
        public function render_option_page_metabox()
        {
            $option_slug = $this->current_option_slug;
            if (empty($option_slug)) {
                return;
            }

            // Get mappings again
            $mappings = PLGT_ACF_Option_Page_Integration::get_option_translates();
            $source_option = '';
            $targets = [];
            $current_is_source = false;

            foreach ($mappings as $mapping) {
                if ($mapping['source_option'] === $option_slug) {
                    $current_is_source = true;
                    $source_option = $option_slug;
                    $targets = $mapping['targets'];
                    break;
                }
                foreach ($mapping['targets'] as $target) {
                    if ($target['target_option'] === $option_slug) {
                        $source_option = $mapping['source_option'];
                        $targets = $mapping['targets'];
                        break 2;
                    }
                }
            }

            if (empty($source_option)) {
                return;
            }

            // Get Polylang languages
            $languages = $this->get_polylang_languages();

            // Detect current language from option slug
            $current_lang = $this->detect_language_from_option_slug($option_slug);
            if (empty($current_lang) && function_exists('pll_default_language')) {
                $current_lang = pll_default_language();
            }

            // Get menu slugs for all option pages
            $current_page_url = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';
            $all_option_slugs = array_unique(array_merge([$source_option, $option_slug], array_column($targets, 'target_option')));
            $option_menu_slugs = $this->get_option_page_menu_slugs($all_option_slugs, $current_page_url);
            
            // Get option page titles
            $option_titles = $this->get_option_page_titles($all_option_slugs);

            // Get metabox HTML from renderer
            $metabox_html = $this->renderer->get_metabox_html(
                $option_slug,
                $source_option,
                $targets,
                $languages,
                $current_lang,
                $current_is_source,
                $option_menu_slugs,
                $option_titles
            );

            // Render JavaScript
            $this->js_handler->render_metabox_js($metabox_html);
        }

        /**
         * Get Polylang languages
         */
        private function get_polylang_languages()
        {
            $languages = [];
            
            if (function_exists('pll_languages_list')) {
                $lang_slugs = pll_languages_list();
                foreach ($lang_slugs as $slug) {
                    if (function_exists('PLL')) {
                        $lang_obj = PLL()->model->get_language($slug);
                        if ($lang_obj) {
                            $languages[$slug] = [
                                'name' => $lang_obj->name,
                                'flag' => $lang_obj->flag_url ?? '',
                                'slug' => $slug
                            ];
                        }
                    }
                }
            }
            
            return $languages;
        }

        /**
         * Handle AJAX request to translate option page
         */
        public function handle_translate_option_page_ajax()
        {
            check_ajax_referer('plgt_option_page', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['msg' => 'Permission denied']);
            }

            $source_option = isset($_POST['source_option']) ? sanitize_text_field($_POST['source_option']) : '';
            $target_option = isset($_POST['target_option']) ? sanitize_text_field($_POST['target_option']) : '';
            $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
            $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

            if (empty($source_option) || empty($target_option) || empty($source_lang) || empty($target_lang)) {
                wp_send_json_error(['msg' => 'Missing required parameters']);
            }

            $mappings = PLGT_ACF_Option_Page_Integration::get_option_translates();
            $is_allowed_target = false;
            foreach ($mappings as $mapping) {
                if (($mapping['source_option'] ?? '') !== $source_option) {
                    continue;
                }

                $targets = is_array($mapping['targets'] ?? null) ? $mapping['targets'] : [];
                foreach ($targets as $target) {
                    if (($target['target_option'] ?? '') === $target_option && ($target['lang'] ?? '') === $target_lang) {
                        $is_allowed_target = true;
                        break 2;
                    }
                }
            }

            if (!$is_allowed_target) {
                wp_send_json_error(['msg' => 'Invalid option page translation target']);
            }

            PLGT_Logger::option_page('translate_option_page called', [
                'source_option' => $source_option,
                'target_option' => $target_option,
                'source_lang' => $source_lang,
                'target_lang' => $target_lang
            ], 'debug');

            try {
                PLGT_ACF_Option_Page_Integration::translate_acf_fields_for_option_page($target_option, $source_option, $source_lang, $target_lang);
                wp_send_json_success(['msg' => sprintf(__('Option page %s translated successfully', 'polylang-gpt-translate'), $target_option)]);
            } catch (Exception $e) {
                PLGT_Logger::option_page('Error translating option page', [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ], 'error');
                wp_send_json_error(['msg' => 'Error: ' . $e->getMessage()]);
            }
        }
    }
}
