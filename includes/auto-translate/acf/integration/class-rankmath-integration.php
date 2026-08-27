<?php

/**
 * RankMath SEO Integration for Polylang GPT Translate
 * Handles translation of RankMath SEO metadata
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

class PLGT_RankMath_Integration
{
    /**
     * Check if RankMath plugin is active
     */
    public static function is_rankmath_active()
    {
        return class_exists('RankMath') || function_exists('rank_math');
    }

    /**
     * Get RankMath SEO fields for a post
     */
    public static function get_rankmath_post_fields($post_id)
    {
        if (!self::is_rankmath_active()) {
            return [];
        }

        $fields = [];

        // Get RankMath meta keys
        $meta_keys = [
            'rank_math_title',
            'rank_math_description',
            'rank_math_focus_keyword',
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_facebook_title',
            'rank_math_facebook_description',
            'rank_math_twitter_title',
            'rank_math_twitter_description',
            'rank_math_advanced_robots',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to collect fields
        return Collection::collect($meta_keys)
            ->filter(function ($meta_key) use ($post_id) {
                $value = get_post_meta($post_id, $meta_key, true);
                return !empty($value);
            })
            ->mapWithKeys(function ($meta_key) use ($post_id) {
                $value = get_post_meta($post_id, $meta_key, true);
                return [$meta_key => $value];
            })
            ->all();
    }

    /**
     * Get RankMath SEO fields for a term
     */
    public static function get_rankmath_term_fields($term_id)
    {
        if (!self::is_rankmath_active()) {
            return [];
        }

        $fields = [];

        // Get RankMath meta keys for terms
        $meta_keys = [
            'rank_math_title',
            'rank_math_description',
            'rank_math_focus_keyword',
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_facebook_title',
            'rank_math_facebook_description',
            'rank_math_twitter_title',
            'rank_math_twitter_description',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to collect fields
        return Collection::collect($meta_keys)
            ->filter(function ($meta_key) use ($term_id) {
                $value = get_term_meta($term_id, $meta_key, true);
                return !empty($value);
            })
            ->mapWithKeys(function ($meta_key) use ($term_id) {
                $value = get_term_meta($term_id, $meta_key, true);
                return [$meta_key => $value];
            })
            ->all();
    }

    /**
     * Translate RankMath SEO fields for a post
     */
    public static function translate_rankmath_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
    {
        if (!self::is_rankmath_active()) {
            return;
        }

        $original_fields = self::get_rankmath_post_fields($original_id);
        if (empty($original_fields)) {
            return;
        }

        // Get translation settings
        $settings = self::get_rankmath_translation_settings();

        // Fields that should be translated based on settings
        $translatable_fields = [];

        if ($settings['translate_title']) {
            $translatable_fields[] = 'rank_math_title';
        }
        if ($settings['translate_description']) {
            $translatable_fields[] = 'rank_math_description';
        }
        if ($settings['translate_focus_keyword']) {
            $translatable_fields[] = 'rank_math_focus_keyword';
        }
        if ($settings['translate_social_media']) {
            $translatable_fields[] = 'rank_math_facebook_title';
            $translatable_fields[] = 'rank_math_facebook_description';
            $translatable_fields[] = 'rank_math_twitter_title';
            $translatable_fields[] = 'rank_math_twitter_description';
        }

        // Fields that should be copied as-is (not translated)
        $copy_fields = [
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_advanced_robots',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to process fields - only update empty fields
        // Process translatable fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($post_id, $translatable_fields) {
                // Check if current field is empty (only update empty fields)
                $current_value = get_post_meta($post_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $translatable_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($post_id, $original_lang, $new_lang) {
                // Translate the field
                $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                update_post_meta($post_id, $meta_key, $translated_value);
                PLGT_Logger::general('RankMath: Translated field for post', [
                    'meta_key' => $meta_key,
                    'post_id' => $post_id,
                    'original_value_type' => gettype($value),
                    'original_value_length' => is_string($value) ? strlen($value) : null,
                    'translated_value_type' => gettype($translated_value),
                    'translated_value_length' => is_string($translated_value) ? strlen($translated_value) : null,
                    'original_lang' => $original_lang,
                    'new_lang' => $new_lang
                ], 'info');
            });

        // Process copy fields - only update empty fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($post_id, $copy_fields) {
                $current_value = get_post_meta($post_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $copy_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($post_id) {
                // Copy the field as-is
                update_post_meta($post_id, $meta_key, $value);
                PLGT_Logger::general('RankMath: Copied field for post', [
                    'meta_key' => $meta_key,
                    'post_id' => $post_id,
                    'value_type' => gettype($value),
                    'value_length' => is_string($value) ? strlen($value) : null
                ], 'info');
            });
    }

    /**
     * Translate RankMath SEO fields for a post - only update empty fields
     * Used for sync functionality
     */
    public static function translate_rankmath_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang)
    {
        if (!self::is_rankmath_active()) {
            return;
        }

        $original_fields = self::get_rankmath_post_fields($original_id);
        if (empty($original_fields)) {
            return;
        }

        // Get translation settings
        $settings = self::get_rankmath_translation_settings();

        // Fields that should be translated based on settings
        $translatable_fields = [];

        if ($settings['translate_title']) {
            $translatable_fields[] = 'rank_math_title';
        }
        if ($settings['translate_description']) {
            $translatable_fields[] = 'rank_math_description';
        }
        if ($settings['translate_focus_keyword']) {
            $translatable_fields[] = 'rank_math_focus_keyword';
        }
        if ($settings['translate_social_media']) {
            $translatable_fields[] = 'rank_math_facebook_title';
            $translatable_fields[] = 'rank_math_facebook_description';
            $translatable_fields[] = 'rank_math_twitter_title';
            $translatable_fields[] = 'rank_math_twitter_description';
        }

        // Fields that should be copied as-is (not translated)
        $copy_fields = [
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_advanced_robots',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to process fields - only update empty fields
        // Process translatable fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($post_id, $translatable_fields) {
                // Check if current field is empty (only update empty fields)
                $current_value = get_post_meta($post_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $translatable_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($post_id, $original_lang, $new_lang) {
                // Translate the field
                $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                update_post_meta($post_id, $meta_key, $translated_value);
                PLGT_Logger::general('RankMath: Translated field for post', [
                    'meta_key' => $meta_key,
                    'post_id' => $post_id,
                    'original_value_type' => gettype($value),
                    'original_value_length' => is_string($value) ? strlen($value) : null,
                    'translated_value_type' => gettype($translated_value),
                    'translated_value_length' => is_string($translated_value) ? strlen($translated_value) : null,
                    'original_lang' => $original_lang,
                    'new_lang' => $new_lang
                ], 'info');
            });

        // Process copy fields - only update empty fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($post_id, $copy_fields) {
                $current_value = get_post_meta($post_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $copy_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($post_id) {
                // Copy the field as-is
                update_post_meta($post_id, $meta_key, $value);
                PLGT_Logger::general('RankMath: Copied field for post', [
                    'meta_key' => $meta_key,
                    'post_id' => $post_id,
                    'value_type' => gettype($value),
                    'value_length' => is_string($value) ? strlen($value) : null
                ], 'info');
            });
    }

    /**
     * Translate RankMath SEO fields for a term
     */
    public static function translate_rankmath_fields_for_term($term_id, $original_id, $original_lang, $new_lang)
    {
        if (!self::is_rankmath_active()) {
            return;
        }

        $original_fields = self::get_rankmath_term_fields($original_id);
        if (empty($original_fields)) {
            return;
        }

        // Get translation settings
        $settings = self::get_rankmath_translation_settings();

        // Fields that should be translated based on settings
        $translatable_fields = [];

        if ($settings['translate_title']) {
            $translatable_fields[] = 'rank_math_title';
        }
        if ($settings['translate_description']) {
            $translatable_fields[] = 'rank_math_description';
        }
        if ($settings['translate_focus_keyword']) {
            $translatable_fields[] = 'rank_math_focus_keyword';
        }
        if ($settings['translate_social_media']) {
            $translatable_fields[] = 'rank_math_facebook_title';
            $translatable_fields[] = 'rank_math_facebook_description';
            $translatable_fields[] = 'rank_math_twitter_title';
            $translatable_fields[] = 'rank_math_twitter_description';
        }

        // Fields that should be copied as-is (not translated)
        $copy_fields = [
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to process fields
        // Process translatable fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($translatable_fields) {
                return in_array($meta_key, $translatable_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($term_id, $original_lang, $new_lang) {
                // Translate the field
                $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                update_term_meta($term_id, $meta_key, $translated_value);
                PLGT_Logger::general('RankMath: Translated field for term', [
                    'meta_key' => $meta_key,
                    'term_id' => $term_id,
                    'original_value_type' => gettype($value),
                    'original_value_length' => is_string($value) ? strlen($value) : null,
                    'translated_value_type' => gettype($translated_value),
                    'translated_value_length' => is_string($translated_value) ? strlen($translated_value) : null,
                    'original_lang' => $original_lang,
                    'new_lang' => $new_lang
                ], 'info');
            });

        // Process copy fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($copy_fields) {
                return in_array($meta_key, $copy_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($term_id) {
                // Copy the field as-is
                update_term_meta($term_id, $meta_key, $value);
                PLGT_Logger::general('RankMath: Copied field for term', [
                    'meta_key' => $meta_key,
                    'term_id' => $term_id,
                    'value_type' => gettype($value),
                    'value_length' => is_string($value) ? strlen($value) : null
                ], 'info');
            });
    }

    /**
     * Translate RankMath SEO fields for a term - only update empty fields
     * Used for sync functionality
     */
    public static function translate_rankmath_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang)
    {
        if (!self::is_rankmath_active()) {
            return;
        }

        $original_fields = self::get_rankmath_term_fields($original_id);
        if (empty($original_fields)) {
            return;
        }

        // Get translation settings
        $settings = self::get_rankmath_translation_settings();

        // Fields that should be translated based on settings
        $translatable_fields = [];

        if ($settings['translate_title']) {
            $translatable_fields[] = 'rank_math_title';
        }
        if ($settings['translate_description']) {
            $translatable_fields[] = 'rank_math_description';
        }
        if ($settings['translate_focus_keyword']) {
            $translatable_fields[] = 'rank_math_focus_keyword';
        }
        if ($settings['translate_social_media']) {
            $translatable_fields[] = 'rank_math_facebook_title';
            $translatable_fields[] = 'rank_math_facebook_description';
            $translatable_fields[] = 'rank_math_twitter_title';
            $translatable_fields[] = 'rank_math_twitter_description';
        }

        // Fields that should be copied as-is (not translated)
        $copy_fields = [
            'rank_math_robots',
            'rank_math_canonical_url',
            'rank_math_facebook_image',
            'rank_math_twitter_image'
        ];

        // Use Collection to process fields - only update empty fields
        // Process translatable fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($term_id, $translatable_fields) {
                // Check if current field is empty (only update empty fields)
                $current_value = get_term_meta($term_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $translatable_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($term_id, $original_lang, $new_lang) {
                // Translate the field
                $translated_value = PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
                update_term_meta($term_id, $meta_key, $translated_value);
                PLGT_Logger::general('RankMath: Translated field for term', [
                    'meta_key' => $meta_key,
                    'term_id' => $term_id,
                    'original_value_type' => gettype($value),
                    'original_value_length' => is_string($value) ? strlen($value) : null,
                    'translated_value_type' => gettype($translated_value),
                    'translated_value_length' => is_string($translated_value) ? strlen($translated_value) : null,
                    'original_lang' => $original_lang,
                    'new_lang' => $new_lang
                ], 'info');
            });

        // Process copy fields - only update empty fields
        Collection::collect($original_fields)
            ->filter(function ($value, $meta_key) use ($term_id, $copy_fields) {
                $current_value = get_term_meta($term_id, $meta_key, true);
                return empty($current_value) && in_array($meta_key, $copy_fields) && !empty($value);
            })
            ->each(function ($value, $meta_key) use ($term_id) {
                // Copy the field as-is
                update_term_meta($term_id, $meta_key, $value);
                PLGT_Logger::general('RankMath: Copied field for term', [
                    'meta_key' => $meta_key,
                    'term_id' => $term_id,
                    'value_type' => gettype($value),
                    'value_length' => is_string($value) ? strlen($value) : null
                ], 'info');
            });
    }

    /**
     * Check if RankMath auto-translate is enabled in settings
     */
    public static function is_rankmath_auto_translate_enabled()
    {
        return get_option('plgt_enable_rankmath_translation', 0);
    }

    /**
     * Get RankMath translation settings
     */
    public static function get_rankmath_translation_settings()
    {
        return [
            'enable_rankmath_translation' => get_option('plgt_enable_rankmath_translation', 0),
            'translate_title' => get_option('plgt_rankmath_translate_title', 1),
            'translate_description' => get_option('plgt_rankmath_translate_description', 1),
            'translate_focus_keyword' => get_option('plgt_rankmath_translate_focus_keyword', 1),
            'translate_social_media' => get_option('plgt_rankmath_translate_social_media', 1)
        ];
    }
}
