<?php
if (!defined('ABSPATH')) exit;

/**
 * Legacy function for backward compatibility
 * Now uses the new GPT API Handler module
 */
function plgt_gpt_translate($text, $original_lang, $new_lang)
{
    // Use the new module if available
    if (class_exists('PLGT_GPT_API_Handler')) {
        return PLGT_GPT_API_Handler::gpt_translate($text, $original_lang, $new_lang);
    }

    // Fallback to old implementation if module not available
    $api_key = get_option('plgt_openai_api_key', 'YOUR_OPENAI_API_KEY');
    $model = get_option('plgt_openai_model', 'gpt-3.5-turbo');

    // Get all languages from Polylang dynamically
    $lang_map = [];
    if (function_exists('pll_languages_list')) {
        // Get language slugs and names from Polylang
        $language_slugs = pll_languages_list(['fields' => 'slug']);
        $language_names = pll_languages_list(['fields' => 'name']);

        // Create mapping from slug to name
        $lang_map = array_combine($language_slugs, $language_names);
    } else {
        // Fallback to hardcoded languages if Polylang is not available
        $lang_map = [
            'vi' => 'Vietnamese',
            'en' => 'English',
            'ja' => 'Japanese',
            'zh' => 'Chinese',
        ];
    }

    $to_language = $lang_map[$new_lang] ?? $new_lang;
    $original_language = $lang_map[$original_lang] ?? $original_lang;
    $prompt = "Bạn là một trình dịch. Hãy dịch câu sau từ {$original_language} sang {$to_language} một cách tự nhiên và chính xác. Chỉ trả về phần dịch, không thêm gì khác:\n\"{$text}\"";

    $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json'
        ],
        'body' => json_encode([
            'model' => $model,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'max_tokens' => 60,
            'temperature' => 0.3
        ]),
        'timeout' => 15
    ]);
    if (is_wp_error($response)) return '';
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return trim($body['choices'][0]['message']['content'] ?? '');
}
