<?php
if (!defined('ABSPATH')) exit;

/**
 * AJAX Handler Facade
 * Main AJAX class that delegates to specialized handlers
 * 
 * This class acts as a facade, delegating to:
 * - PLGT_Ajax_Translate_Handler - Translation handlers
 * - PLGT_Ajax_Sync_Handler - Sync handlers
 * - PLGT_Ajax_Option_Page_Handler - Option page handlers
 * - PLGT_Ajax_Settings_Handler - Settings/utility handlers
 */

class PLGT_Ajax
{
    private $translate_handler;
    private $sync_handler;
    private $option_page_handler;
    private $settings_handler;

    public function __construct()
    {
        // Initialize handlers
        $this->translate_handler = new PLGT_Ajax_Translate_Handler();
        $this->sync_handler = new PLGT_Ajax_Sync_Handler();
        $this->option_page_handler = new PLGT_Ajax_Option_Page_Handler();
        $this->settings_handler = new PLGT_Ajax_Settings_Handler();

        // Register AJAX actions
        add_action('wp_ajax_plgt_translate', [$this->translate_handler, 'handle_translate']);
        add_action('wp_ajax_plgt_translate_html', [$this->translate_handler, 'handle_translate_html']);
        add_action('wp_ajax_plgt_translate_taxonomy', [$this->translate_handler, 'handle_translate_taxonomy']);
        add_action('wp_ajax_plgt_get_languages', [$this->settings_handler, 'handle_get_languages']);
        add_action('wp_ajax_plgt_check_api_status', [$this->settings_handler, 'handle_check_api_status']);
        add_action('wp_ajax_plgt_translate_acf_field', [$this->translate_handler, 'handle_translate_acf_field']);
        add_action('wp_ajax_plgt_translate_post_acf', [$this->translate_handler, 'handle_translate_post_acf']);
        add_action('wp_ajax_plgt_translate_term_acf', [$this->translate_handler, 'handle_translate_term_acf']);
        add_action('wp_ajax_plgt_translate_sync', [$this->sync_handler, 'handle_translate_sync']);
        add_action('wp_ajax_plgt_translate_sync_taxonomy', [$this->sync_handler, 'handle_translate_sync_taxonomy']);
        add_action('wp_ajax_plgt_translate_option_pages', [$this->option_page_handler, 'handle_translate_option_pages']);
    }

    // Backward compatibility: Keep old method signatures as delegates
    // These methods are kept for any code that might call them directly

    public function handle_translate()
    {
        return $this->translate_handler->handle_translate();
    }

    public function handle_translate_html()
    {
        return $this->translate_handler->handle_translate_html();
    }

    public function handle_translate_taxonomy()
    {
        return $this->translate_handler->handle_translate_taxonomy();
    }

    public function handle_get_languages()
    {
        return $this->settings_handler->handle_get_languages();
    }

    public function handle_check_api_status()
    {
        return $this->settings_handler->handle_check_api_status();
    }

    public function handle_translate_acf_field()
    {
        return $this->translate_handler->handle_translate_acf_field();
    }

    public function handle_translate_post_acf()
    {
        return $this->translate_handler->handle_translate_post_acf();
    }

    public function handle_translate_term_acf()
    {
        return $this->translate_handler->handle_translate_term_acf();
    }

    public function handle_translate_sync()
    {
        return $this->sync_handler->handle_translate_sync();
    }

    public function handle_translate_sync_taxonomy()
    {
        return $this->sync_handler->handle_translate_sync_taxonomy();
    }

    public function handle_translate_option_pages()
    {
        return $this->option_page_handler->handle_translate_option_pages();
    }

    /**
     * Validate if language code is supported by Polylang
     * Kept for backward compatibility
     */
    private function is_valid_language($lang_code)
    {
        return PLGT_Language_Utils::is_valid_language($lang_code);
    }
}
