<?php

/**
 * Language Utils for Polylang GPT Translate
 * Handles language-related utilities and validations
 */

use PLGT\PLGT_Logger;

class PLGT_Language_Utils
{
    /**
     * Get language name from Polylang
     *
     * @param string $lang_code Language code
     * @return string Language name
     */
    public static function get_language_name($lang_code)
    {
        // Check if Polylang is active
        if (!function_exists('pll_the_languages')) {
            return $lang_code;
        }

        // Get languages from Polylang
        $languages = pll_the_languages(['raw' => 1, 'hide_if_empty' => 0]);

        if (isset($languages[$lang_code])) {
            return $languages[$lang_code]['name'];
        }

        // Fallback to common language names if not found in Polylang
        $fallback_names = [
            'vi' => 'Vietnamese',
            'en' => 'English',
            'ja' => 'Japanese',
            'ko' => 'Korean',
            'zh' => 'Chinese (Traditional)',
            'fr' => 'French',
            'de' => 'German',
            'es' => 'Spanish',
            'it' => 'Italian',
            'pt' => 'Portuguese',
            'ru' => 'Russian',
            'ar' => 'Arabic',
            'hi' => 'Hindi',
            'th' => 'Thai',
            'zh-cn' => 'Chinese (Simplified)',
        ];

        return $fallback_names[$lang_code] ?? $lang_code;
    }

    /**
     * Validate if language code is supported by Polylang
     */
    public static function is_valid_language($lang_code)
    {
        // Check if Polylang is active and get available languages
        if (!function_exists('pll_the_languages')) {
            return false;
        }

        $languages = pll_the_languages(['raw' => 1, 'hide_if_empty' => 0]);
        return isset($languages[$lang_code]);
    }

    /**
     * Get translation of a post in specific language (static method)
     */
    public static function get_post_translation($post_id, $target_lang)
    {
        // Debug: Check if post exists
        $post = get_post($post_id);
        PLGT_Logger::acf_post("get_post_translation - post existence check", [
            'post_id' => $post_id,
            'target_lang' => $target_lang,
            'post_exists' => $post ? true : false,
            'post_title' => $post ? $post->post_title : 'N/A',
            'post_status' => $post ? $post->post_status : 'N/A'
        ], 'debug');

        if (!function_exists('pll_get_post')) {
            PLGT_Logger::acf_post("pll_get_post function does not exist!", [], 'error');
            return false;
        }

        // Check current post language
        if (function_exists('pll_get_post_language')) {
            $current_lang = pll_get_post_language($post_id);
            PLGT_Logger::acf_post("get_post_translation - current post language", [
                'post_id' => $post_id,
                'current_lang' => $current_lang,
                'target_lang' => $target_lang
            ], 'debug');
        }

        // Check all translations using pll_get_post_translations
        if (function_exists('pll_get_post_translations')) {
            $all_translations = pll_get_post_translations($post_id);
            PLGT_Logger::acf_post("get_post_translation - all translations", [
                'post_id' => $post_id,
                'all_translations' => $all_translations,
                'target_lang_exists' => isset($all_translations[$target_lang]) ? $all_translations[$target_lang] : 'NO'
            ], 'debug');
        }

        // Use pll_get_post to get translation directly
        $translated_post_id = pll_get_post($post_id, $target_lang);

        PLGT_Logger::acf_post("pll_get_post result", [
            'post_id' => $post_id,
            'target_lang' => $target_lang,
            'translated_post_id' => $translated_post_id,
            'translated_post_id_type' => gettype($translated_post_id),
            'is_same' => $translated_post_id == $post_id,
            'is_false' => $translated_post_id === false,
            'is_null' => $translated_post_id === null
        ], 'debug');

        // Additional check: verify translated post exists if found
        if ($translated_post_id && $translated_post_id != $post_id) {
            $translated_post = get_post($translated_post_id);
            PLGT_Logger::acf_post("Translated post verification", [
                'translated_post_id' => $translated_post_id,
                'translated_post_exists' => $translated_post ? true : false,
                'translated_post_title' => $translated_post ? $translated_post->post_title : 'N/A',
                'translated_post_status' => $translated_post ? $translated_post->post_status : 'N/A'
            ], 'debug');
        }

        if ($translated_post_id && $translated_post_id != $post_id) {
            PLGT_Logger::acf_post("Found post translation", [
                'original_post_id' => $post_id,
                'translated_post_id' => $translated_post_id,
                'target_lang' => $target_lang
            ], 'info');
            return $translated_post_id;
        }

        PLGT_Logger::acf_post("No post translation found", [
            'post_id' => $post_id,
            'target_lang' => $target_lang,
            'translated_post_id' => $translated_post_id,
            'reason' => $translated_post_id === false ? 'pll_get_post returned false' : ($translated_post_id === $post_id ? 'same post returned' : ($translated_post_id === null ? 'pll_get_post returned null' : 'unknown'))
        ], 'debug');
        return false;
    }

    /**
     * Get translation of a term in specific language (static method)
     */
    public static function get_term_translation($term_id, $target_lang)
    {
        if (!function_exists('pll_get_term')) {
            PLGT_Logger::acf_post("pll_get_term function does not exist!", [], 'error');
            return false;
        }

        // Use pll_get_term to get translation directly - more efficient than pll_get_term_translations
        $translated_term_id = pll_get_term($term_id, $target_lang);

        PLGT_Logger::acf_post("pll_get_term result", [
            'term_id' => $term_id,
            'target_lang' => $target_lang,
            'translated_term_id' => $translated_term_id,
            'translated_term_id_type' => gettype($translated_term_id),
            'has_translation' => $translated_term_id && $translated_term_id !== $term_id
        ], 'debug');

        if ($translated_term_id && $translated_term_id != $term_id) {
            PLGT_Logger::acf_post("Found term translation", [
                'original_term_id' => $term_id,
                'translated_term_id' => $translated_term_id,
                'target_lang' => $target_lang
            ], 'info');
            return $translated_term_id;
        }

        PLGT_Logger::acf_post("No term translation found", [
            'term_id' => $term_id,
            'target_lang' => $target_lang,
            'translated_term_id' => $translated_term_id
        ], 'debug');
        return false;
    }
}
