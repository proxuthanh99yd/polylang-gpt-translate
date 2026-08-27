<?php

/**
 * GPT API Handler for Polylang GPT Translate
 * Handles all OpenAI API interactions
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

class PLGT_GPT_API_Handler
{
    const MAX_TOKENS_PER_REQUEST = 1500;
    const DEFAULT_BATCH_TOKEN_LIMIT = 8000;
    const DEFAULT_MAX_TOKENS = 8192;
    const TOKEN_ESTIMATE_RATIO = 4; // Rough estimate: 1 token ≈ 4 characters

    /**
     * Estimate token count for text
     *
     * @param string $text Text to estimate tokens
     * @return int Estimated token count
     */
    private static function estimate_tokens($text)
    {
        return ceil(strlen($text) / self::TOKEN_ESTIMATE_RATIO);
    }

    private static function get_batch_token_limit()
    {
        return max(1000, min(32000, (int) get_option('plgt_ai_batch_token_limit', self::DEFAULT_BATCH_TOKEN_LIMIT)));
    }

    private static function get_max_tokens()
    {
        return max(256, min(32000, (int) get_option('plgt_ai_max_tokens', self::DEFAULT_MAX_TOKENS)));
    }

    private static function get_translation_system_message($from_lang, $to_lang)
    {
        $from_name = PLGT_Language_Utils::get_language_name($from_lang);
        $to_name = PLGT_Language_Utils::get_language_name($to_lang);

        if ($from_name === $to_name || (strpos($from_name, '中文') !== false && strpos($to_name, '中文') !== false)) {
            return "You are a professional translator specializing in {$from_name} and {$to_name}. Convert the given {$from_name} text to {$to_name} while maintaining the exact meaning. Only change the writing system/variant if necessary (e.g., Traditional to Simplified Chinese). Return only the converted text without any additional formatting or explanations.";
        }

        return "You are a professional translator. Translate the given text from {$from_name} to {$to_name}. The source text is in {$from_name}. Maintain the original meaning and tone. Return only the translated text without any additional formatting or explanations.";
    }

    /**
     * Split content into chunks that fit within token limit
     *
     * @param string $content Content to split
     * @param int $max_tokens_per_chunk Maximum tokens per chunk
     * @return array Array of content chunks
     */
    private static function split_content_into_chunks($content, $max_tokens_per_chunk = null)
    {
        if ($max_tokens_per_chunk === null) {
            $max_tokens_per_chunk = self::MAX_TOKENS_PER_REQUEST;
        }

        $chunks = [];
        $current_chunk = '';
        $current_tokens = 0;

        // Split by sentences or paragraphs to maintain context
        $sentences = preg_split('/(?<=[.!?])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($sentences as $sentence) {
            $sentence_tokens = self::estimate_tokens($sentence);

            // If adding this sentence would exceed limit, start new chunk
            if ($current_tokens + $sentence_tokens > $max_tokens_per_chunk && !empty($current_chunk)) {
                $chunks[] = trim($current_chunk);
                $current_chunk = $sentence;
                $current_tokens = $sentence_tokens;
            } else {
                $current_chunk .= ($current_chunk ? ' ' : '') . $sentence;
                $current_tokens += $sentence_tokens;
            }
        }

        // Add remaining content
        if (!empty($current_chunk)) {
            $chunks[] = trim($current_chunk);
        }

        return $chunks;
    }

    /**
     * Split HTML content while preserving structure
     *
     * @param string $html_content HTML content to split
     * @param int $max_tokens_per_chunk Maximum tokens per chunk
     * @return array Array of HTML chunks
     */
    private static function split_html_content($html_content, $max_tokens_per_chunk = null)
    {
        if ($max_tokens_per_chunk === null) {
            $max_tokens_per_chunk = self::MAX_TOKENS_PER_REQUEST;
        }

        // For HTML, we'll split by paragraphs or divs to maintain structure
        $chunks = [];
        $current_chunk = '';
        $current_tokens = 0;

        // Split by paragraph tags or div tags
        $parts = preg_split('/(<\/?(?:p|div)[^>]*>)/i', $html_content, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $part) {
            $part_tokens = self::estimate_tokens($part);

            // If adding this part would exceed limit, start new chunk
            if ($current_tokens + $part_tokens > $max_tokens_per_chunk && !empty($current_chunk)) {
                $chunks[] = trim($current_chunk);
                $current_chunk = $part;
                $current_tokens = $part_tokens;
            } else {
                $current_chunk .= $part;
                $current_tokens += $part_tokens;
            }
        }

        // Add remaining content
        if (!empty($current_chunk)) {
            $chunks[] = trim($current_chunk);
        }

        return $chunks;
    }

    /**
     * Clean GPT response by removing markdown formatting
     *
     * @param string $response Raw response from GPT API
     * @return string Cleaned response
     */
    private static function clean_gpt_response($response)
    {
        if (empty($response)) {
            return $response;
        }

        // Remove markdown code blocks
        $response = preg_replace('/```html\s*/i', '', $response);
        $response = preg_replace('/```\s*$/i', '', $response);

        // Remove any leading/trailing whitespace
        $response = trim($response);

        return $response;
    }

    /**
     * Call GPT API to translate content
     *
     * @param array $messages Array of messages for GPT API
     * @return string|false Translated content or false on failure
     */
    public static function call_gpt_api($messages)
    {
        $api_key = get_option('plgt_openai_api_key', '');
        $model = get_option('plgt_openai_model', 'gpt-5.5');
        $base_url = get_option('plgt_openai_base_url', 'https://api.openai.com/v1/chat/completions');

        if (empty($api_key)) {
            return false;
        }

        $base_url = esc_url_raw($base_url);
        if (empty($base_url)) {
            $base_url = 'https://api.openai.com/v1/chat/completions';
        }

        $data = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false,
            'max_tokens' => self::get_max_tokens(),
            'temperature' => 0.2,
        ];

        $body = wp_json_encode($data);
        if ($body === false) {
            return false;
        }

        $response = wp_remote_post($base_url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'body' => $body,
            'timeout' => 180,
        ]);

        // Check for errors
        if (is_wp_error($response)) {
            return false;
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        if ($status_code < 200 || $status_code >= 300) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        if ($body === '') {
            return false;
        }

        // Handle SSE streaming response
        if (!empty($data['stream']) && strpos($body, 'data:') !== false) {
            $content = '';
            $finish_reason = null;
            $lines = preg_split('/\r?\n/', $body);

            foreach ($lines as $line) {
                if (strpos($line, 'data:') !== 0) {
                    continue;
                }

                $payload = trim(substr($line, 5));
                if ($payload === '' || $payload === '[DONE]') {
                    continue;
                }

                $chunk = json_decode($payload, true);
                if (!is_array($chunk) || isset($chunk['error'])) {
                    return false;
                }

                if (isset($chunk['choices'][0]['delta']['content'])) {
                    $content .= $chunk['choices'][0]['delta']['content'];
                } elseif (isset($chunk['choices'][0]['message']['content'])) {
                    $content .= $chunk['choices'][0]['message']['content'];
                }

                if (!empty($chunk['choices'][0]['finish_reason'])) {
                    $finish_reason = $chunk['choices'][0]['finish_reason'];
                }
            }

            // 'length' = output bị cắt vì chạm max_tokens
            if ($finish_reason === 'length') {
                error_log('[PLGT] GPT output truncated (finish_reason=length). Content len=' . strlen($content));
            }

            return $content !== '' ? trim($content) : false;
        }

        // Non-stream JSON response
        $result = json_decode($body, true);
        if (!is_array($result) || json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        if (isset($result['error'])) {
            return false;
        }

        if (isset($result['choices'][0]['message']['content'])) {
            return trim($result['choices'][0]['message']['content']);
        }

        return false;
    }

    public static function gpt_translate_batch(array $items, $from_lang, $to_lang, $max_tokens = null)
    {
        $items = self::normalize_batch_items($items);
        if (empty($items)) {
            return [];
        }

        $limit = $max_tokens === null ? self::get_batch_token_limit() : max(1000, min(32000, (int) $max_tokens));
        $system_message = self::get_batch_translation_system_message($from_lang, $to_lang);
        $budget = max(1, (int) floor($limit * 0.85) - self::estimate_tokens($system_message));
        $translations = [];
        $current_batch = [];
        $current_tokens = 0;
        $batch_count = 0;
        $fallback_count = 0;

        foreach ($items as $item) {
            $encoded_item = wp_json_encode($item);
            $item_tokens = self::estimate_tokens($encoded_item === false ? $item['text'] : $encoded_item);

            if ($item_tokens > $budget) {
                $translations[$item['id']] = self::gpt_translate($item['text'], $from_lang, $to_lang);
                $fallback_count++;
                continue;
            }

            if (!empty($current_batch) && $current_tokens + $item_tokens > $budget) {
                $batch_translations = self::translate_batch_chunk($current_batch, $system_message, $from_lang, $to_lang, $fallback_count);
                $translations = $translations + $batch_translations;
                $batch_count++;
                $current_batch = [];
                $current_tokens = 0;
            }

            $current_batch[] = $item;
            $current_tokens += $item_tokens;
        }

        if (!empty($current_batch)) {
            $batch_translations = self::translate_batch_chunk($current_batch, $system_message, $from_lang, $to_lang, $fallback_count);
            $translations = $translations + $batch_translations;
            $batch_count++;
        }

        PLGT_Logger::gpt_api('gpt_translate_batch - Translation completed', [
            'items_count' => count($items),
            'batch_count' => $batch_count,
            'fallback_count' => $fallback_count,
            'batch_token_limit' => $limit,
            'success_count' => count($translations),
        ], 'info');

        return $translations;
    }

    private static function normalize_batch_items(array $items)
    {
        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['id']) || !isset($item['text']) || !is_string($item['text'])) {
                continue;
            }

            if (trim($item['text']) === '') {
                continue;
            }

            $normalized[] = [
                'id' => (string) $item['id'],
                'text' => $item['text'],
            ];
        }

        return $normalized;
    }

    private static function get_batch_translation_system_message($from_lang, $to_lang)
    {
        $from_name = PLGT_Language_Utils::get_language_name($from_lang);
        $to_name = PLGT_Language_Utils::get_language_name($to_lang);

        return "You are a professional translator. Translate each item's text from {$from_name} to {$to_name}. Keep every id unchanged. Return valid JSON only with this shape: {\"translations\":[{\"id\":\"same-id\",\"text\":\"translated text\"}]}. Do not add markdown, comments, or explanations.";
    }

    private static function translate_batch_chunk(array $items, $system_message, $from_lang, $to_lang, &$fallback_count)
    {
        $payload = wp_json_encode(['items' => $items]);
        if ($payload === false) {
            return self::fallback_batch_items($items, $from_lang, $to_lang, $fallback_count);
        }

        $translated = self::call_gpt_api([
            ['role' => 'system', 'content' => $system_message],
            ['role' => 'user', 'content' => $payload],
        ]);

        if ($translated === false) {
            return self::fallback_batch_items($items, $from_lang, $to_lang, $fallback_count);
        }

        $parsed = self::parse_batch_response(self::clean_gpt_response($translated), $items);
        if ($parsed === false) {
            return self::fallback_batch_items($items, $from_lang, $to_lang, $fallback_count);
        }

        return $parsed;
    }

    private static function parse_batch_response($response, array $items)
    {
        $data = json_decode($response, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE || empty($data['translations']) || !is_array($data['translations'])) {
            return false;
        }

        $expected_ids = array_fill_keys(array_column($items, 'id'), true);
        $translations = [];

        foreach ($data['translations'] as $translation) {
            if (!is_array($translation) || !isset($translation['id'], $translation['text']) || !is_string($translation['text'])) {
                return false;
            }

            $id = (string) $translation['id'];
            if (!isset($expected_ids[$id]) || isset($translations[$id])) {
                return false;
            }

            $translations[$id] = $translation['text'];
        }

        foreach ($expected_ids as $id => $_) {
            if (!array_key_exists($id, $translations)) {
                return false;
            }
        }

        return $translations;
    }

    private static function fallback_batch_items(array $items, $from_lang, $to_lang, &$fallback_count)
    {
        $translations = [];
        foreach ($items as $item) {
            $translations[$item['id']] = self::gpt_translate($item['text'], $from_lang, $to_lang);
            $fallback_count++;
        }

        return $translations;
    }

    /**
     * Translate text using GPT API with chunking support
     * Provides natural, context-aware translation
     *
     * @param string $text Text to translate
     * @param string $from_lang Source language code
     * @param string $to_lang Target language code
     * @return string Translated text
     */
    public static function gpt_translate($text, $from_lang, $to_lang)
    {
        // Skip empty or whitespace-only text
        if (empty(trim($text))) {
            return $text;
        }

        // Get language names
        $from_name = PLGT_Language_Utils::get_language_name($from_lang);
        $to_name = PLGT_Language_Utils::get_language_name($to_lang);

        // Check if content exceeds token limit
        $total_tokens = self::estimate_tokens($text);
        // Create specific prompt based on language relationship
        if ($from_name === $to_name || (strpos($from_name, '中文') !== false && strpos($to_name, '中文') !== false)) {
            // Same language family (e.g., Chinese variants)
            $system_message = "You are a professional translator specializing in {$from_name} and {$to_name}. Convert the given {$from_name} text to {$to_name} while maintaining the exact meaning. Only change the writing system/variant if necessary (e.g., Traditional to Simplified Chinese). Return only the converted text without any additional formatting or explanations.";
        } else {
            // Different languages
            $system_message = "You are a professional translator. Translate the given text from {$from_name} to {$to_name}. The source text is in {$from_name}. Maintain the original meaning and tone. Return only the translated text without any additional formatting or explanations.";
        }
        $system_tokens = self::estimate_tokens($system_message);

        $available_tokens = self::MAX_TOKENS_PER_REQUEST - $system_tokens;

        if ($total_tokens <= $available_tokens) {
            // Content fits in single request
            $messages = [
                [
                    'role' => 'system',
                    'content' => $system_message
                ],
                [
                    'role' => 'user',
                    'content' => $text
                ]
            ];

            $translated = self::call_gpt_api($messages);

            PLGT_Logger::gpt_api('gpt_translate - Translation completed', [
                'from_name' => $from_name,
                'to_name' => $to_name,
                'from_lang' => $from_lang,
                'to_lang' => $to_lang,
                'original_length' => strlen($text),
                'translated_length' => is_string($translated) ? strlen($translated) : null,
                'success' => $translated !== false
            ], 'info');

            if ($translated === false) {
                return $text;
            }

            // Clean up response - remove markdown code blocks if present
            $translated = self::clean_gpt_response($translated);

            return $translated;
        } else {
            // Content needs to be split into chunks using Collection
            $chunks = self::split_content_into_chunks($text, $available_tokens);

            $translated_chunks = Collection::collect($chunks)
                ->map(function ($chunk) use ($system_message, $from_name, $to_name) {
                    $messages = [
                        [
                            'role' => 'system',
                            'content' => $system_message
                        ],
                        [
                            'role' => 'user',
                            'content' => $chunk
                        ]
                    ];

                    $translated_chunk = self::call_gpt_api($messages);

                    if ($translated_chunk === false) {
                        return false;
                    }

                    // Clean up response - remove markdown code blocks if present
                    $translated_chunk = self::clean_gpt_response($translated_chunk);

                    // Add small delay between API calls to avoid rate limiting
                    usleep(500000); // 0.5 seconds

                    return $translated_chunk;
                })
                ->all();

            if (in_array(false, $translated_chunks, true)) {
                return $text;
            }

            return implode(' ', $translated_chunks);
        }
    }

    /**
     * Translate content while preserving HTML structure and tags using GPT API
     * - Sends entire HTML content to GPT with specific prompt
     * - Preserves all HTML tags and attributes
     * - Returns translated HTML with same structure
     * - Supports chunking for large content
     */
    /**
     * Process images in WYSIWYG content for cross-site sync
     */
    public static function process_wysiwyg_images($content, $post_id)
    {
        if (empty($content) || !is_string($content)) {
            return $content;
        }

        // Parse HTML to find img tags
        $dom = new DOMDocument();
        libxml_use_internal_errors(true); // Suppress HTML parsing errors

        // Load HTML with UTF-8 encoding
        $dom->loadHTML('<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        $images = $dom->getElementsByTagName('img');
        $url_mappings = [];

        foreach ($images as $img) {
            $src = $img->getAttribute('src');
            if (!empty($src) && self::is_external_image_url($src)) {
                // Download image and get new URL
                $new_attachment_id = self::download_and_attach_image($src, $post_id);
                if ($new_attachment_id) {
                    $new_url = wp_get_attachment_url($new_attachment_id);
                    if ($new_url) {
                        $url_mappings[$src] = $new_url;
                        PLGT_Logger::acf_post('Processed WYSIWYG image', [
                            'original_host' => wp_parse_url($src, PHP_URL_HOST),
                            'new_host' => wp_parse_url($new_url, PHP_URL_HOST),
                            'attachment_id' => $new_attachment_id,
                            'post_id' => $post_id
                        ], 'debug');
                    }
                }
            }
        }

        // Replace URLs in content
        if (!empty($url_mappings)) {
            $processed_content = str_replace(array_keys($url_mappings), array_values($url_mappings), $content);
            PLGT_Logger::acf_post('Processed WYSIWYG content images', [
                'original_images_count' => count($url_mappings),
                'post_id' => $post_id
            ], 'info');
            return $processed_content;
        }

        return $content;
    }

    /**
     * Check if URL is external image that needs processing
     */
    private static function is_external_image_url($url)
    {
        // Skip if already local WordPress upload
        if (strpos($url, content_url()) === 0) {
            return false;
        }

        // Check if it's an image URL (basic check)
        $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
        $path_info = pathinfo(parse_url($url, PHP_URL_PATH));
        $extension = strtolower($path_info['extension'] ?? '');

        return in_array($extension, $image_extensions);
    }

    /**
     * Download image and create attachment
     */
    private static function download_and_attach_image($url, $post_id)
    {
        // Check if already exists
        $existing_id = self::find_existing_attachment($url);
        if ($existing_id) {
            return $existing_id;
        }

        $url = plgt_is_safe_remote_media_url($url);
        if (!$url) {
            PLGT_Logger::acf_post('Blocked unsafe WYSIWYG image URL', [
                'post_id' => $post_id
            ], 'warning');
            return false;
        }

        $response = wp_remote_get($url, [
            'timeout' => 60,
            'redirection' => 5,
            'httpversion' => '1.1',
            'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . get_bloginfo('url'),
            'headers' => ['Accept' => 'image/*,*/*'],
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            PLGT_Logger::acf_post('Failed to download WYSIWYG image', [
                'url_host' => wp_parse_url($url, PHP_URL_HOST),
                'error' => is_wp_error($response) ? $response->get_error_message() : 'HTTP error',
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        $image_data = wp_remote_retrieve_body($response);
        if (empty($image_data)) {
            PLGT_Logger::acf_post('Downloaded WYSIWYG image is empty', [
                'url_host' => wp_parse_url($url, PHP_URL_HOST),
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        // Create temporary file
        $temp_file = wp_tempnam();
        if (!$temp_file || file_put_contents($temp_file, $image_data) === false) {
            PLGT_Logger::acf_post('Failed to create temp file for WYSIWYG image', [
                'url_host' => wp_parse_url($url, PHP_URL_HOST),
                'post_id' => $post_id
            ], 'error');
            @unlink($temp_file);
            return false;
        }

        // Extract filename
        $url_path = parse_url($url, PHP_URL_PATH);
        $filename = basename($url_path);
        if (!$filename) {
            $filename = md5($url) . '.jpg'; // fallback
        }

        // Prepare file array
        $file_array = [
            'name' => $filename,
            'type' => wp_get_image_mime($temp_file),
            'tmp_name' => $temp_file,
            'error' => 0,
            'size' => strlen($image_data)
        ];

        // Temporarily disable post meta blocker for attachment creation
        $was_translating = \PLGT_ACF_Post_Blocker_Manager::is_translating();
        $original_lang = \PLGT_ACF_Post_Blocker_Manager::get_current_original_lang();
        $target_post_id = \PLGT_ACF_Post_Blocker_Manager::get_current_target_post_id();
        if ($was_translating) {
            \PLGT_ACF_Post_Blocker_Manager::end_translation('translation_started');
        }

        try {
            $attachment_id = media_handle_sideload($file_array, $post_id);
        } finally {
            if ($was_translating && $original_lang && $target_post_id) {
                \PLGT_ACF_Post_Blocker_Manager::start_translation($original_lang, $target_post_id);
            }

            @unlink($temp_file);
        }

        if (is_wp_error($attachment_id)) {
            PLGT_Logger::acf_post('Failed to create WYSIWYG image attachment', [
                'url_host' => wp_parse_url($url, PHP_URL_HOST),
                'error' => $attachment_id->get_error_message(),
                'post_id' => $post_id
            ], 'error');
            return false;
        }

        return $attachment_id;
    }

    /**
     * Find existing attachment by source URL
     */
    private static function find_existing_attachment($url)
    {
        global $wpdb;

        // Check by _source_url meta
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_source_url' AND meta_value = %s LIMIT 1",
            $url
        ));

        if ($attachment_id) {
            return $attachment_id;
        }

        // Check by attachment URL
        $attachments = get_posts([
            'post_type' => 'attachment',
            'meta_query' => [
                [
                    'key' => '_wp_attached_file',
                    'value' => basename(parse_url($url, PHP_URL_PATH)),
                    'compare' => 'LIKE'
                ]
            ],
            'posts_per_page' => 1
        ]);

        return !empty($attachments) ? $attachments[0]->ID : false;
    }

    public static function translate_editor($content, $from_lang = 'vi', $to_lang = 'en', $post_id = null)
    {
        if (empty($content)) return $content;

        // Process images in WYSIWYG content for cross-site sync
        if ($post_id && is_numeric($post_id)) {
            $content = self::process_wysiwyg_images($content, $post_id);
        }

        try {
            // Get target language name
            $from_lang_name = PLGT_Language_Utils::get_language_name($from_lang);
            $to_lang_name = PLGT_Language_Utils::get_language_name($to_lang);

            $system_message = "You are an HTML translation engine.

                Your task is to translate ONLY the visible, human-readable text inside the provided HTML content into {$to_lang_name}.

                STRICT RULES:
                - Preserve the HTML structure EXACTLY.
                - DO NOT add, remove, reorder, or modify any HTML tags.
                - DO NOT change any tag names, attributes, attribute values, IDs, classes, inline styles, or data-* attributes.
                - DO NOT translate or alter:
                - HTML tags
                - Attribute names or values
                - URLs, file paths, anchors, IDs, class names
                - Script, style, code, pre, textarea contents
                - Translate text nodes ONLY.

                INPUT:
                - The source language is primarily {$from_lang_name}, but may contain mixed languages.

                OUTPUT:
                - Return ONLY the translated HTML.
                - Do NOT wrap the output in code blocks, quotes, or explanations.
                - Keep all whitespace, line breaks, and indentation unchanged unless required by the translation itself.

                If a text segment should not be translated, leave it exactly as-is.
                ";
            $system_tokens = self::estimate_tokens($system_message);
            $content_tokens = self::estimate_tokens($content);

            $available_tokens = self::MAX_TOKENS_PER_REQUEST - $system_tokens;

            if ($content_tokens <= $available_tokens) {
                // Content fits in single request
                $messages = [
                    [
                        'role' => 'system',
                        'content' => $system_message
                    ],
                    [
                        'role' => 'user',
                        'content' => "Translate the following HTML content from {$from_lang_name} to {$to_lang_name}. IMPORTANT: Preserve ALL HTML tags exactly as they are, including opening tags, closing tags, and attributes. Only translate the text content, not the HTML structure.\n\n{$content}"
                    ]
                ];

                $translated_content = self::call_gpt_api($messages);

                if ($translated_content === false) {
                    return $content;
                }

                // Clean up response - remove markdown code blocks if present
                $translated_content = self::clean_gpt_response($translated_content);

                return $translated_content;
            } else {
                // Content needs to be split into chunks using Collection
                $chunks = self::split_html_content($content, $available_tokens);

                $translated_chunks = Collection::collect($chunks)
                    ->map(function ($chunk) use ($system_message, $from_lang_name, $to_lang_name) {
                        $messages = [
                            [
                                'role' => 'system',
                                'content' => $system_message
                            ],
                            [
                                'role' => 'user',
                                'content' => "Translate the following HTML content from {$from_lang_name} to {$to_lang_name}. IMPORTANT: Preserve ALL HTML tags exactly as they are, including opening tags, closing tags, and attributes. Only translate the text content, not the HTML structure.\n\n{$chunk}"
                            ]
                        ];

                        $translated_chunk = self::call_gpt_api($messages);

                        if ($translated_chunk === false) {
                            return false;
                        }

                        // Clean up response - remove markdown code blocks if present
                        $translated_chunk = self::clean_gpt_response($translated_chunk);

                        // Add small delay between API calls to avoid rate limiting
                        usleep(500000); // 0.5 seconds

                        return $translated_chunk;
                    })
                    ->all();

                if (in_array(false, $translated_chunks, true)) {
                    return $content;
                }

                return implode('', $translated_chunks);
            }
        } catch (Exception $e) {
            return $content; // Return original content on error
        }
    }
}
