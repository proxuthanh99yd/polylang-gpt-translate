<?php

/**
 * Translation Service
 * Translate synced post content and ACF fields
 */

namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;
use PLGT\AutoTranslate\ACF\Integration\ACF_Integration;
use WP_Error;

if (!defined('ABSPATH')) {
    exit;
}

class Translation_Service
{
    /**
     * Translate post
     * 
     * @param int $post_id Post ID
     * @param string $source_lang Source language code (e.g., 'ja')
     * @param string $target_lang Target language code (e.g., 'vi')
     * @return bool|WP_Error
     */
    public function translate_post($post_id, $source_lang, $target_lang)
    {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('post_not_found', 'Post not found');
        }

        PLGT_Logger::cross_site_sync('Starting translation', [
            'post_id' => $post_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ], 'info');

        // Ensure class is loaded (trigger autoload if needed)
        if (!class_exists('\PLGT_GPT_API_Handler')) {
            // Try to load via Composer autoloader
            if (file_exists(PLGT_PATH . 'vendor/autoload.php')) {
                require_once PLGT_PATH . 'vendor/autoload.php';
            }

            // If still not available, try direct require
            if (!class_exists('\PLGT_GPT_API_Handler')) {
                $gpt_handler_file = PLGT_PATH . 'includes/auto-translate/api/class-gpt-api-handler.php';
                if (file_exists($gpt_handler_file)) {
                    require_once $gpt_handler_file;
                }
            }
        }

        // Check if translation class exists
        if (!class_exists('\PLGT_GPT_API_Handler')) {
            PLGT_Logger::cross_site_sync('Translation class not available', [
                'class' => 'PLGT_GPT_API_Handler',
                'plgt_path' => defined('PLGT_PATH') ? PLGT_PATH : 'NOT_DEFINED'
            ], 'warning');
            return new WP_Error('translation_unavailable', 'Translation class not available');
        }

        // Check if required methods exist
        if (!method_exists('\PLGT_GPT_API_Handler', 'gpt_translate') || !method_exists('\PLGT_GPT_API_Handler', 'translate_editor')) {
            PLGT_Logger::cross_site_sync('Translation methods not available', [
                'has_gpt_translate' => method_exists('\PLGT_GPT_API_Handler', 'gpt_translate'),
                'has_translate_editor' => method_exists('\PLGT_GPT_API_Handler', 'translate_editor')
            ], 'warning');
            return new WP_Error('translation_unavailable', 'Translation methods not available');
        }

        // 1. Translate post title
        $translated_title = $this->translate_text($post->post_title, $source_lang, $target_lang);
        if (is_wp_error($translated_title)) {
            PLGT_Logger::cross_site_sync('Failed to translate title', [
                'post_id' => $post_id,
                'error' => $translated_title->get_error_message()
            ], 'warning');
            $translated_title = $post->post_title; // Fallback to original
        }

        // 2. Translate post content
        // Get source_site_url from post meta (set during import)
        $source_site_url = get_post_meta($post_id, '_plgt_sync_source_site', true);
        $translated_content = $this->translate_editor_content($post->post_content, $source_lang, $target_lang, $post_id, $source_site_url);
        if (is_wp_error($translated_content)) {
            PLGT_Logger::cross_site_sync('Failed to translate content', [
                'post_id' => $post_id,
                'error' => $translated_content->get_error_message()
            ], 'warning');
            $translated_content = $post->post_content; // Fallback to original
        }

        // 3. Translate post excerpt
        $translated_excerpt = '';
        if (!empty($post->post_excerpt)) {
            $translated_excerpt = $this->translate_text($post->post_excerpt, $source_lang, $target_lang);
            if (is_wp_error($translated_excerpt)) {
                PLGT_Logger::cross_site_sync('Failed to translate excerpt', [
                    'post_id' => $post_id,
                    'error' => $translated_excerpt->get_error_message()
                ], 'warning');
                $translated_excerpt = $post->post_excerpt; // Fallback to original
            }
        }

        // 4. Update post
        $update_result = wp_update_post([
            'ID' => $post_id,
            'post_title' => $translated_title,
            'post_content' => $translated_content,
            'post_excerpt' => $translated_excerpt
        ], true);

        if (is_wp_error($update_result)) {
            PLGT_Logger::cross_site_sync('Failed to update post', [
                'post_id' => $post_id,
                'error' => $update_result->get_error_message()
            ], 'error');
            return $update_result;
        }

        // 5. Translate ACF fields
        if (class_exists('\PLGT_ACF_Integration')) {
            $this->translate_acf_fields($post_id, $source_lang, $target_lang);
        }

        // 6. Translate Yoast SEO fields
        if (class_exists('\PLGT_Yoast_Integration')) {
            $this->translate_yoast_fields($post_id, $source_lang, $target_lang);
        }

        PLGT_Logger::cross_site_sync('Translation completed', [
            'post_id' => $post_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ], 'info');

        return true;
    }

    /**
     * Translate taxonomy term
     * 
     * @param int $term_id Term ID
     * @param string $source_lang Source language code (e.g., 'ja')
     * @param string $target_lang Target language code (e.g., 'vi')
     * @return bool|WP_Error
     */
    public function translate_taxonomy_term($term_id, $source_lang, $target_lang)
    {
        $term = get_term($term_id);
        if (!$term || is_wp_error($term)) {
            return new WP_Error('term_not_found', 'Term not found');
        }

        PLGT_Logger::cross_site_sync('Starting taxonomy term translation', [
            'term_id' => $term_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ], 'info');

        // Ensure class is loaded
        if (!class_exists('\PLGT_GPT_API_Handler')) {
            if (file_exists(PLGT_PATH . 'vendor/autoload.php')) {
                require_once PLGT_PATH . 'vendor/autoload.php';
            }
            if (!class_exists('\PLGT_GPT_API_Handler')) {
                $gpt_handler_file = PLGT_PATH . 'includes/auto-translate/api/class-gpt-api-handler.php';
                if (file_exists($gpt_handler_file)) {
                    require_once $gpt_handler_file;
                }
            }
        }

        if (!class_exists('\PLGT_GPT_API_Handler')) {
            return new WP_Error('gpt_handler_not_found', 'GPT API Handler class not found');
        }

        // 1. Translate term name
        $original_name = $term->name;
        $translated_name = \PLGT_GPT_API_Handler::gpt_translate($original_name, $source_lang, $target_lang);
        
        if (is_wp_error($translated_name)) {
            PLGT_Logger::cross_site_sync('Failed to translate term name', [
                'term_id' => $term_id,
                'error' => $translated_name->get_error_message()
            ], 'error');
            return $translated_name;
        }

        // 2. Translate term description
        $original_description = $term->description ?? '';
        $translated_description = '';
        
        if (!empty($original_description)) {
            $translated_description = \PLGT_GPT_API_Handler::gpt_translate($original_description, $source_lang, $target_lang);
            
            if (is_wp_error($translated_description)) {
                PLGT_Logger::cross_site_sync('Failed to translate term description', [
                    'term_id' => $term_id,
                    'error' => $translated_description->get_error_message()
                ], 'warning');
                // Continue even if description translation fails
                $translated_description = $original_description;
            }
        }

        // 3. Generate new slug from translated name
        $new_slug = sanitize_title($translated_name);

        // 4. Update term with translated content
        $update_args = [
            'name' => $translated_name,
            'description' => $translated_description,
            'slug' => $new_slug
        ];

        $update_result = wp_update_term($term_id, $term->taxonomy, $update_args);

        if (is_wp_error($update_result)) {
            PLGT_Logger::cross_site_sync('Failed to update term with translated content', [
                'term_id' => $term_id,
                'error' => $update_result->get_error_message()
            ], 'error');
            return new WP_Error('update_failed', 'Failed to update term: ' . $update_result->get_error_message());
        }

        PLGT_Logger::cross_site_sync('Term name and description translated', [
            'term_id' => $term_id,
            'original_name_length' => strlen((string) $original_name),
            'translated_name_length' => strlen((string) $translated_name)
        ], 'info');

        // 5. Translate ACF fields if available
        if (class_exists('\PLGT_ACF_Integration')) {
            try {
                \PLGT_ACF_Integration::translate_acf_fields_for_term(
                    $term_id,
                    $term_id, // Same term (content already imported and needs translation)
                    $source_lang,
                    $target_lang
                );

                PLGT_Logger::cross_site_sync('Term ACF fields translated', [
                    'term_id' => $term_id,
                    'source_lang' => $source_lang,
                    'target_lang' => $target_lang
                ], 'info');
            } catch (\Exception $e) {
                PLGT_Logger::cross_site_sync('Failed to translate term ACF fields', [
                    'term_id' => $term_id,
                    'error' => $e->getMessage()
                ], 'warning');
            }
        }

        // 6. Translate Yoast SEO fields if available
        if (class_exists('\PLGT_Yoast_Integration')) {
            try {
                if (\PLGT_Yoast_Integration::is_yoast_active() && \PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
                    \PLGT_Yoast_Integration::translate_yoast_fields_for_term(
                        $term_id,
                        $term_id, // Same term (content already imported and needs translation)
                        $source_lang,
                        $target_lang
                    );

                    PLGT_Logger::cross_site_sync('Term Yoast SEO fields translated', [
                        'term_id' => $term_id,
                        'source_lang' => $source_lang,
                        'target_lang' => $target_lang
                    ], 'info');
                } else {
                    PLGT_Logger::cross_site_sync('Yoast SEO not active or auto-translate not enabled, skipping term Yoast SEO translation', [
                        'term_id' => $term_id
                    ], 'debug');
                }
            } catch (\Exception $e) {
                PLGT_Logger::cross_site_sync('Failed to translate term Yoast SEO fields', [
                    'term_id' => $term_id,
                    'error' => $e->getMessage()
                ], 'warning');
            }
        }

        return true;
    }

    /**
     * Translate Yoast SEO fields
     * 
     * @param int $post_id Post ID
     * @param string $source_lang Source language
     * @param string $target_lang Target language
     */
    private function translate_yoast_fields($post_id, $source_lang, $target_lang)
    {
        if (!class_exists('\PLGT_Yoast_Integration')) {
            PLGT_Logger::cross_site_sync('PLGT_Yoast_Integration class not found, skipping Yoast SEO translation.', [], 'warning');
            return;
        }

        if (!\PLGT_Yoast_Integration::is_yoast_active()) {
            PLGT_Logger::cross_site_sync('Yoast SEO plugin not active, skipping translation.', [], 'debug');
            return;
        }

        if (!\PLGT_Yoast_Integration::is_yoast_auto_translate_enabled()) {
            PLGT_Logger::cross_site_sync('Yoast SEO auto-translate not enabled, skipping translation.', [], 'debug');
            return;
        }

        PLGT_Logger::cross_site_sync('Starting Yoast SEO fields translation', [
            'post_id' => $post_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ], 'info');

        try {
            // For cross-site sync, translate fields from the same post (content already imported)
            \PLGT_Yoast_Integration::translate_yoast_fields_for_post(
                $post_id,
                $post_id, // Same post (content already imported and needs translation)
                $source_lang,
                $target_lang
            );

            PLGT_Logger::cross_site_sync('Yoast SEO fields translated', [
                'post_id' => $post_id,
                'source_lang' => $source_lang,
                'target_lang' => $target_lang
            ], 'info');
        } catch (\Exception $e) {
            PLGT_Logger::cross_site_sync('Failed to translate Yoast SEO fields', [
                'post_id' => $post_id,
                'error' => $e->getMessage()
            ], 'warning');
        }
    }

    /**
     * Translate text using GPT API
     * 
     * @param string $text Text to translate
     * @param string $source_lang Source language
     * @param string $target_lang Target language
     * @return string|WP_Error Translated text or WP_Error
     */
    private function translate_text($text, $source_lang, $target_lang)
    {
        if (empty($text)) {
            return $text;
        }

        // Check if GPT API handler exists
        if (!class_exists('\PLGT_GPT_API_Handler')) {
            return new WP_Error('api_unavailable', 'GPT API handler not available');
        }

        return \PLGT_GPT_API_Handler::gpt_translate($text, $source_lang, $target_lang);
    }

    /**
     * Translate editor content (HTML)
     * 
     * @param string $content HTML content
     * @param string $source_lang Source language
     * @param string $target_lang Target language
     * @param int $post_id Post ID (for image processing)
     * @param string $source_site_url Source site URL (for image processing)
     * @return string|WP_Error Translated content or WP_Error
     */
    private function translate_editor_content($content, $source_lang, $target_lang, $post_id = 0, $source_site_url = '')
    {
        if (empty($content)) {
            return $content;
        }

        // Check if GPT API handler exists
        if (!class_exists('\PLGT_GPT_API_Handler') || !method_exists('\PLGT_GPT_API_Handler', 'translate_editor')) {
            return new WP_Error('api_unavailable', 'GPT API handler not available');
        }

        // Translate content using GPT API
        $translated_content = \PLGT_GPT_API_Handler::translate_editor($content, $source_lang, $target_lang);

        if (is_wp_error($translated_content)) {
            return $translated_content;
        }

        // Process images in HTML (download from Site A and replace URLs, keep relative if original was relative)
        if (!empty($source_site_url) && $post_id > 0) {
            $processed_content = $this->process_images_in_html($translated_content, $source_site_url, $post_id);
            if (!is_wp_error($processed_content)) {
                $translated_content = $processed_content;
            }
        }

        return $translated_content;
    }

    /**
     * Translate ACF fields
     * 
     * @param int $post_id Post ID
     * @param string $source_lang Source language
     * @param string $target_lang Target language
     */
    private function translate_acf_fields($post_id, $source_lang, $target_lang)
    {
        if (!class_exists('\PLGT_ACF_Integration')) {
            return;
        }

        // Verify post language is set correctly before translating ACF fields
        $post_lang = function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : null;
        if ($post_lang !== $target_lang) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Post language mismatch before ACF translation', [
                    'post_id' => $post_id,
                    'post_lang' => $post_lang,
                    'target_lang' => $target_lang
                ], 'warning');
            }

            // Try to set language again
            if (function_exists('pll_set_post_language')) {
                $lang_set = pll_set_post_language($post_id, $target_lang);
                if ($lang_set && Sync_Settings::is_logging_enabled()) {
                    PLGT_Logger::cross_site_sync('Post language corrected before ACF translation', [
                        'post_id' => $post_id,
                        'target_lang' => $target_lang
                    ], 'info');
                }
            }
        }

        // CRITICAL: For cross-site sync, we need to translate fields that were just imported
        // The imported fields are in source_lang, but we need to translate them to target_lang
        // Since original_id = post_id (same post), we need to ensure we're reading from the correct language context
        // and saving to the correct language context

        // Switch Polylang current language context if available
        $old_curlang = null;
        if (function_exists('PLL') && isset(PLL()->curlang)) {
            $old_curlang = PLL()->curlang;
            // Try to set current language to target language
            if (function_exists('pll_languages_list')) {
                $languages = pll_languages_list(['fields' => 'slug']);
                if (in_array($target_lang, $languages)) {
                    $target_lang_obj = PLL()->model->get_language($target_lang);
                    if ($target_lang_obj) {
                        PLL()->curlang = $target_lang_obj;
                        if (Sync_Settings::is_logging_enabled()) {
                            PLGT_Logger::cross_site_sync('Switched Polylang current language context', [
                                'post_id' => $post_id,
                                'old_lang' => $old_curlang ? $old_curlang->slug : 'null',
                                'new_lang' => $target_lang
                            ], 'debug');
                        }
                    }
                }
            }
        }

        // Use ACF Integration to translate fields
        // This will handle all field types according to pll_state settings
        try {
            \PLGT_ACF_Integration::translate_acf_fields_for_post(
                $post_id,
                $post_id, // Same post (content already imported and needs translation)
                $source_lang,
                $target_lang
            );

            PLGT_Logger::cross_site_sync('ACF fields translated', [
                'post_id' => $post_id,
                'post_lang' => function_exists('pll_get_post_language') ? pll_get_post_language($post_id) : 'unknown',
                'target_lang' => $target_lang
            ], 'info');
        } catch (\Exception $e) {
            PLGT_Logger::cross_site_sync('Failed to translate ACF fields', [
                'post_id' => $post_id,
                'error' => $e->getMessage()
            ], 'warning');
        } finally {
            delete_post_meta($post_id, '_plgt_acf_entity_sync_policy');

            // Restore original language context
            if ($old_curlang !== null && function_exists('PLL') && isset(PLL()->curlang)) {
                PLL()->curlang = $old_curlang;
                if (Sync_Settings::is_logging_enabled()) {
                    PLGT_Logger::cross_site_sync('Restored Polylang current language context', [
                        'post_id' => $post_id,
                        'restored_lang' => $old_curlang->slug ?? 'null'
                    ], 'debug');
                }
            }
        }
    }

    /**
     * Process images in HTML content (download from Site A and replace URLs)
     * Luôn dùng absolute URLs của Site B
     * 
     * @param string $html HTML content with <img> tags
     * @param string $source_site_url Source site URL (e.g., 'http://site-a.com')
     * @param int $post_id Post ID (for downloading images)
     * @return string|WP_Error Processed HTML with Site B image URLs or WP_Error
     */
    private function process_images_in_html($html, $source_site_url, $post_id)
    {
        if (empty($html) || empty($source_site_url) || $post_id <= 0) {
            return $html;
        }

        // Check if DOMDocument is available
        if (!class_exists('DOMDocument')) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('DOMDocument class not available, skipping image processing in HTML', [
                    'post_id' => $post_id
                ], 'warning');
            }
            return $html;
        }

        try {
            // Use DOMDocument to parse HTML
            $dom = new \DOMDocument();

            // Suppress errors for malformed HTML
            libxml_use_internal_errors(true);

            // Load HTML (use UTF-8 encoding)
            $html_encoded = mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8');
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html_encoded, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

            // Clear libxml errors
            libxml_clear_errors();

            // Find all <img> tags
            $images = $dom->getElementsByTagName('img');

            if ($images->length === 0) {
                return $html; // No images found
            }

            // Process each image
            foreach ($images as $img) {
                // Get src attribute
                $src = $img->getAttribute('src');
                if (empty($src)) {
                    continue;
                }

                // Process src URL (keep relative URLs as relative)
                $new_src = $this->process_image_url($src, $source_site_url, $post_id);
                if ($new_src && $new_src !== $src) {
                    $img->setAttribute('src', $new_src);
                }

                // Get srcset attribute
                $srcset = $img->getAttribute('srcset');
                if (!empty($srcset)) {
                    $new_srcset = $this->process_srcset($srcset, $source_site_url, $post_id);
                    if ($new_srcset && $new_srcset !== $srcset) {
                        $img->setAttribute('srcset', $new_srcset);
                    }
                }
            }

            // Get processed HTML
            $processed_html = $dom->saveHTML();

            // Remove XML encoding declaration if present
            $processed_html = preg_replace('/^<\?xml encoding="UTF-8"\?>/', '', $processed_html);

            return $processed_html;
        } catch (\Exception $e) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Error processing images in HTML', [
                    'post_id' => $post_id,
                    'error' => $e->getMessage()
                ], 'warning');
            }
            return $html; // Return original HTML on error
        }
    }

    /**
     * Process image URL (download if needed and return Site B URL)
     * Luôn dùng absolute URLs của Site B
     * 
     * @param string $url Image URL (can be relative or absolute)
     * @param string $source_site_url Source site URL
     * @param int $post_id Post ID
     * @return string New absolute URL from Site B or original URL on failure
     */
    private function process_image_url($url, $source_site_url, $post_id)
    {
        if (empty($url)) {
            return $url;
        }

        // Check if URL is relative
        $is_relative = !preg_match('/^https?:\/\//', $url);
        $original_url = $url;

        // Convert relative URL to absolute for downloading (if needed)
        if ($is_relative) {
            $url = rtrim($source_site_url, '/') . '/' . ltrim($url, '/');
        }

        // Parse URL to check if it's from source site
        $parsed_url = parse_url($url);
        $parsed_source = parse_url($source_site_url);

        // Check if URL is from source site
        $is_from_source = false;
        if (!empty($parsed_url['host']) && !empty($parsed_source['host'])) {
            $is_from_source = ($parsed_url['host'] === $parsed_source['host']);
        }

        // If not from source site, keep original URL (external images)
        if (!$is_from_source) {
            return $original_url;
        }

        // Download and import image (use absolute URL for download)
        $attachment_id = $this->download_and_import_image($url, $post_id);

        if (!$attachment_id) {
            // Download failed, keep original URL
            return $original_url;
        }

        // Get full size absolute URL from Site B
        $new_url = wp_get_attachment_image_url($attachment_id, 'full');

        if (!$new_url) {
            // Failed to get URL, keep original
            return $original_url;
        }

        // Always return absolute URL
        return $new_url;
    }

    /**
     * Process srcset attribute (download all images and rebuild srcset with Site B URLs)
     * Luôn dùng absolute URLs của Site B
     * 
     * @param string $srcset Srcset string (e.g., "image-1x.jpg 1x, image-2x.jpg 2x")
     * @param string $source_site_url Source site URL
     * @param int $post_id Post ID
     * @return string New srcset string or original on failure
     */
    private function process_srcset($srcset, $source_site_url, $post_id)
    {
        if (empty($srcset)) {
            return $srcset;
        }

        // Parse srcset - format: "url1 size1, url2 size2, ..."
        $srcset_parts = [];
        $items = explode(',', $srcset);

        // Map to store attachment IDs for each unique URL (to avoid duplicate downloads)
        $url_to_attachment = [];

        foreach ($items as $item) {
            $item = trim($item);
            if (empty($item)) {
                continue;
            }

            // Parse item - format: "url size" or "url width" (e.g., "image.jpg 1x" or "image.jpg 300w")
            preg_match('/^(.+?)\s+(\d+[xw])$/i', $item, $matches);

            if (empty($matches)) {
                // Invalid format, skip
                continue;
            }

            $url = trim($matches[1]);
            $size = trim($matches[2]);
            $original_url = $url;

            // Check if URL is relative
            $is_relative = !preg_match('/^https?:\/\//', $url);

            // Convert relative URL to absolute for downloading (if needed)
            if ($is_relative) {
                $url = rtrim($source_site_url, '/') . '/' . ltrim($url, '/');
            }

            // Parse URL to check if it's from source site
            $parsed_url = parse_url($url);
            $parsed_source = parse_url($source_site_url);

            $is_from_source = false;
            if (!empty($parsed_url['host']) && !empty($parsed_source['host'])) {
                $is_from_source = ($parsed_url['host'] === $parsed_source['host']);
            }

            // If not from source site, keep original (external images)
            if (!$is_from_source) {
                $srcset_parts[] = $original_url . ' ' . $size;
                continue;
            }

            // Check if we already processed this URL
            if (isset($url_to_attachment[$url])) {
                $attachment_id = $url_to_attachment[$url];
            } else {
                // Download and import image (use absolute URL for download)
                $attachment_id = $this->download_and_import_image($url, $post_id);

                if ($attachment_id) {
                    $url_to_attachment[$url] = $attachment_id;
                } else {
                    // Download failed, keep original URL
                    $srcset_parts[] = $original_url . ' ' . $size;
                    continue;
                }
            }

            // Get all WordPress image sizes for this attachment (always use absolute URLs)
            $size_urls = $this->get_attachment_srcset_urls($attachment_id, false);

            if (!empty($size_urls)) {
                // Add all sizes to srcset
                foreach ($size_urls as $size_url => $width) {
                    $srcset_parts[] = $size_url . ' ' . $width . 'w';
                }
            } else {
                // Fallback: use full size absolute URL with original size descriptor
                $full_url = wp_get_attachment_image_url($attachment_id, 'full');
                if ($full_url) {
                    $srcset_parts[] = $full_url . ' ' . $size;
                } else {
                    // Failed to get URL, keep original
                    $srcset_parts[] = $original_url . ' ' . $size;
                }
            }
        }

        if (empty($srcset_parts)) {
            return $srcset; // Return original if no valid parts
        }

        // Remove duplicates and return
        $new_srcset = implode(', ', array_unique($srcset_parts));
        return $new_srcset;
    }

    /**
     * Get all WordPress image size URLs for an attachment (for srcset)
     * 
     * @param int $attachment_id Attachment ID
     * @param bool $convert_to_relative Whether to convert URLs to relative
     * @return array Array of [url => width] pairs
     */
    private function get_attachment_srcset_urls($attachment_id, $convert_to_relative = false)
    {
        if (!$attachment_id) {
            return [];
        }

        $urls = [];

        // Get all available WordPress image sizes
        $sizes = ['thumbnail', 'medium', 'medium_large', 'large', 'full'];

        foreach ($sizes as $size) {
            $image_url = wp_get_attachment_image_url($attachment_id, $size);
            $image_meta = wp_get_attachment_image_src($attachment_id, $size);

            if ($image_url && $image_meta && !empty($image_meta[1])) {
                $width = $image_meta[1];

                // Convert to relative if needed
                if ($convert_to_relative) {
                    $image_url = $this->convert_absolute_to_relative_url($image_url);
                }

                $urls[$image_url] = $width;
            }
        }

        return $urls;
    }

    /**
     * Convert absolute URL to relative URL
     * 
     * @param string $absolute_url Absolute URL (e.g., 'http://site-b.com/wp-content/uploads/image.jpg')
     * @return string Relative URL (e.g., '/wp-content/uploads/image.jpg')
     */
    private function convert_absolute_to_relative_url($absolute_url)
    {
        if (empty($absolute_url)) {
            return $absolute_url;
        }

        $parsed = parse_url($absolute_url);

        if (empty($parsed['path'])) {
            return $absolute_url;
        }

        // Return path (including query string and fragment if present)
        $relative = $parsed['path'];
        if (!empty($parsed['query'])) {
            $relative .= '?' . $parsed['query'];
        }
        if (!empty($parsed['fragment'])) {
            $relative .= '#' . $parsed['fragment'];
        }

        return $relative;
    }

    /**
     * Download and import image from Site A (reuse logic from Data_Importer)
     * 
     * @param string $url Image URL from Site A (must be absolute)
     * @param int $post_id Post ID
     * @return int|false Attachment ID or false
     */
    private function download_and_import_image($url, $post_id)
    {
        if (empty($url)) {
            return false;
        }

        $allowed_host = \plgt_get_url_host(get_post_meta($post_id, '_plgt_sync_source_site', true));
        $url = \plgt_is_safe_remote_media_url($url, $allowed_host, true);
        if (!$url) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Blocked unsafe image URL', [
                    'post_id' => $post_id,
                    'allowed_host' => $allowed_host
                ], 'warning');
            }
            return false;
        }

        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        // Check if image already exists on Site B
        $existing_id = $this->find_existing_attachment($url);
        if ($existing_id) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Image already exists, using existing', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'existing_attachment_id' => $existing_id,
                    'post_id' => $post_id
                ], 'debug');
            }
            return $existing_id;
        }

        // Download and import from Site A
        if (Sync_Settings::is_logging_enabled()) {
            PLGT_Logger::cross_site_sync('Downloading image from Site A', [
                'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                'post_id' => $post_id
            ], 'debug');
        }

        // Extract filename from URL
        $url_path = parse_url($url, PHP_URL_PATH);
        $file_name = '';
        if (is_string($url_path) && '' !== $url_path) {
            $file_name = basename($url_path);
        }
        if (!$file_name) {
            $file_name = md5($url);
        }

        // Create temp file
        $tmp_file = wp_tempnam($file_name);
        if (!$tmp_file) {
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Could not create temporary file', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'post_id' => $post_id
                ], 'warning');
            }
            return false;
        }

        $response = wp_remote_get($url, [
            'timeout' => 300,
            'stream' => true,
            'filename' => $tmp_file,
            'headers' => [
                'Accept-Encoding' => 'identity',
            ],
        ]);

        if (is_wp_error($response)) {
            @unlink($tmp_file);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Failed to download image (wp_remote_get error)', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'post_id' => $post_id,
                    'error_code' => $response->get_error_code(),
                    'error_message' => $response->get_error_message()
                ], 'warning');
            }
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if (200 !== $response_code) {
            @unlink($tmp_file);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Failed to download image (HTTP error)', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'post_id' => $post_id,
                    'response_code' => $response_code
                ], 'warning');
            }
            return false;
        }

        // Check if file was downloaded
        if (!file_exists($tmp_file) || filesize($tmp_file) === 0) {
            @unlink($tmp_file);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Downloaded file is empty or does not exist', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'post_id' => $post_id,
                    'file_exists' => file_exists($tmp_file),
                    'file_size' => file_exists($tmp_file) ? filesize($tmp_file) : 0
                ], 'warning');
            }
            return false;
        }

        // Use media_handle_sideload for better control
        $file_array = [
            'name' => basename(parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmp_file
        ];

        // Validate file extension
        $allowed_extensions = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp'];
        $file_ext = strtolower(pathinfo($file_array['name'], PATHINFO_EXTENSION));

        if (!in_array($file_ext, $allowed_extensions)) {
            @unlink($tmp_file);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Invalid file extension', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'extension' => $file_ext,
                    'post_id' => $post_id
                ], 'warning');
            }
            return false;
        }

        $attachment_id = media_handle_sideload($file_array, $post_id);

        if (is_wp_error($attachment_id)) {
            @unlink($tmp_file);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Failed to import image (media_handle_sideload error)', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'post_id' => $post_id,
                    'error_code' => $attachment_id->get_error_code(),
                    'error_message' => $attachment_id->get_error_message()
                ], 'warning');
            }
            return false;
        }

        // Store source URL for future lookups (to avoid re-downloading)
        if ($attachment_id) {
            update_post_meta($attachment_id, '_plgt_sync_source_url', $url);
            if (Sync_Settings::is_logging_enabled()) {
                PLGT_Logger::cross_site_sync('Image downloaded and imported successfully', [
                    'url_host' => \plgt_get_url_host($url),
                        'url_length' => strlen((string) $url),
                    'attachment_id' => $attachment_id,
                    'post_id' => $post_id
                ], 'debug');
            }
        }

        return $attachment_id;
    }

    /**
     * Find existing attachment by URL (reuse logic from Data_Importer)
     * 
     * @param string $url Image URL from Site A (must be absolute)
     * @return int|false Attachment ID or false
     */
    private function find_existing_attachment($url)
    {
        if (empty($url)) {
            return false;
        }

        // Priority 1: Check by source URL meta (most reliable - tracks exact source URL)
        $args_by_source_url = [
            'post_type' => 'attachment',
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => '_plgt_sync_source_url',
                    'value' => $url,
                    'compare' => '='
                ]
            ]
        ];

        $attachments = get_posts($args_by_source_url);
        if (!empty($attachments)) {
            return $attachments[0];
        }

        // Priority 2: Check by filename (fallback for attachments imported before this meta was added)
        $parsed_url = parse_url($url);
        if (empty($parsed_url['path'])) {
            return false;
        }

        $filename = basename($parsed_url['path']);
        if (empty($filename)) {
            return false;
        }

        $args_by_filename = [
            'post_type' => 'attachment',
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => '_wp_attached_file',
                    'value' => $filename,
                    'compare' => 'LIKE'
                ]
            ]
        ];

        $attachments = get_posts($args_by_filename);
        if (!empty($attachments)) {
            // Store source URL for future lookups
            update_post_meta($attachments[0], '_plgt_sync_source_url', $url);
            return $attachments[0];
        }

        return false;
    }
}
