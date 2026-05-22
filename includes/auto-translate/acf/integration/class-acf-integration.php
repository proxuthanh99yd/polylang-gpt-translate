<?php

/**
 * ACF Integration for Polylang GPT Translate
 * Handles Advanced Custom Fields translation and linking
 * 
 * This class delegates to specialized handler classes:
 * - PLGT_ACF_Field_Helpers: Field translation and linking helpers
 * - PLGT_ACF_Post_Handler: Post field translation
 * - PLGT_ACF_Term_Handler: Term field translation
 */

class PLGT_ACF_Integration
{
    /**
     * Recursively translate ACF fields (basic and complex types).
     * Check translations setting for each sub-field in repeater and group.
     */
    public static function translate_acf_complex_field($value, $field, $from_lang, $to_lang)
    {
        return PLGT_ACF_Field_Helpers::translate_acf_complex_field($value, $field, $from_lang, $to_lang);
    }

    /**
     * Translate field based on its type and translations setting
     */
    private static function translate_field_by_type($value, $field, $from_lang, $to_lang)
    {
        return PLGT_ACF_Field_Helpers::translate_field_by_type($value, $field, $from_lang, $to_lang);
    }

    /**
     * Link relationship field (post_object, page_link, relationship) with translated posts
     */
    private static function link_relationship_field($value, $field, $target_lang)
    {
        return PLGT_ACF_Field_Helpers::link_relationship_field($value, $field, $target_lang);
    }

    /**
     * Link taxonomy field with translated terms
     */
    private static function link_taxonomy_field($value, $field, $target_lang)
    {
        return PLGT_ACF_Field_Helpers::link_taxonomy_field($value, $field, $target_lang);
    }

    /**
     * Translate ACF fields for post without triggering duplicate hooks
     */
    public static function translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_ACF_Post_Handler::translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
                }

    /**
     * Translate ACF fields for post - only update empty fields
     * Used for sync functionality
     */
    public static function translate_acf_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_ACF_Post_Handler::translate_acf_fields_for_post_only_empty($post_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Translate ACF fields for term without triggering duplicate hooks
     */
    public static function translate_acf_fields_for_term($term_id, $original_id, $original_lang, $new_lang)
    {
        return PLGT_ACF_Term_Handler::translate_acf_fields_for_term($term_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Translate ACF fields for term - only update empty fields
     * Used for sync functionality
     * @deprecated Use translate_acf_fields_for_term() instead
     */
    public static function translate_acf_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang)
    {
        // Redirect to translate_acf_fields_for_term (logic for only_empty is handled internally)
        return PLGT_ACF_Term_Handler::translate_acf_fields_for_term($term_id, $original_id, $original_lang, $new_lang);
    }

    /**
     * Callback for term save to auto-translate ACF fields when creating a Polylang translation
     */
    public static function acf_term_translate_on_save_callback($term_id, $tt_id, $taxonomy)
    {
        return PLGT_ACF_Term_Handler::acf_term_translate_on_save_callback($term_id, $tt_id, $taxonomy);
        }

    /**
     * Log all ACF fields for all term translations after translation
     */
    public static function log_all_acf_fields_for_all_languages($term_id)
    {
        return PLGT_ACF_Term_Handler::log_all_acf_fields_for_all_languages($term_id);
                            }

    /**
     * Log all ACF fields for all post translations after translation
     */
    public static function log_all_acf_fields_for_all_languages_post($post_id)
    {
        return PLGT_ACF_Post_Handler::log_all_acf_fields_for_all_languages($post_id);
    }
}
