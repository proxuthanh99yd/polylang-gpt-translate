<?php

/**
 * Auto Translate Helper for Polylang GPT Translate
 * Handles helper functions and utilities
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

class PLGT_Auto_Translate_Helper
{
    /**
     * Check if auto-translate should be enabled for this post type
     */
    public static function should_auto_translate_post_type($post_type)
    {
        // Get auto-translate settings from plugin options
        $auto_translate_post_types = get_option('plgt_auto_translate_post_types', [
            'post',
            'page'
        ]);
        return in_array($post_type, $auto_translate_post_types);
    }

    /**
     * Check if auto-translate should be enabled for this taxonomy
     */
    public static function should_auto_translate_taxonomy($taxonomy)
    {
        // Get auto-translate settings from plugin options
        $auto_translate_taxonomies = get_option('plgt_auto_translate_taxonomies', [
            'category',
            'post_tag'
        ]);

        return in_array($taxonomy, $auto_translate_taxonomies);
    }

    /**
     * Check if the original post has existing translations (is not the source post)
     */
    public static function has_existing_translations($post_id)
    {
        if (!function_exists('pll_get_post_translations')) {
            return false;
        }

        $translations = pll_get_post_translations($post_id);
        return is_array($translations) && count($translations) > 1;
    }

    /**
     * Debug method to log translation information
     */
    public static function debug_translations($post_id, $original_id, $new_lang, $original_lang)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $existing_translations = pll_get_post_translations($original_id);
            PLGT_Logger::general('Debug translations for post', [
                'post_id' => $post_id,
                'original_id' => $original_id,
                'new_lang' => $new_lang,
                'original_lang' => $original_lang,
                'existing_translations' => $existing_translations
            ], 'debug');
        }
    }

    /**
     * Copy taxonomy terms from original post to translated post
     * Links terms with their translations in Polylang
     */
    public static function copy_taxonomy_terms($post_id, $original_id, $original_lang, $new_lang)
    {
        // Get all taxonomies for the post type using Collection
        $post_type = get_post_type($original_id);
        $taxonomies = get_object_taxonomies($post_type, 'names');

        Collection::collect($taxonomies)
            ->filter(function ($taxonomy) {
                // Skip if auto-translate is disabled for this taxonomy
                return self::should_auto_translate_taxonomy($taxonomy);
            })
            ->each(function ($taxonomy) use ($post_id, $original_id, $new_lang) {
                // Get terms from original post
                $original_terms = wp_get_object_terms($original_id, $taxonomy, ['fields' => 'ids']);

                if (empty($original_terms) || is_wp_error($original_terms)) {
                    return; // Use return instead of continue in closure
                }

                // Process terms using Collection
                $translated_term_ids = Collection::collect($original_terms)
                    ->map(function ($original_term_id) use ($new_lang) {
                        // Get translation of this term in target language
                        $translated_term_id = PLGT_Language_Utils::get_term_translation($original_term_id, $new_lang);

                        // If translation exists, use it; otherwise use original term (fallback)
                        return $translated_term_id ?: $original_term_id;
                    })
                    ->values()
                    ->all();

                // Set terms for translated post
                if (!empty($translated_term_ids)) {
                    wp_set_object_terms($post_id, $translated_term_ids, $taxonomy, false);
                }
            });
    }
}
