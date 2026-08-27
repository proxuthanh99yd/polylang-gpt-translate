<?php

namespace {
    class PLGT_Logger
    {
        public static function acf_post($message, $context = [], $level = 'info') {}
        public static function acf_term($message, $context = [], $level = 'info') {}
        public static function error($message, $context = []) {}
        public static function info($message, $context = []) {}
        public static function debug($message, $context = []) {}
    }

    class PLGT_GPT_API_Handler
    {
        public static function gpt_translate($text, $target_lang = '', $source_lang = '') {}
        public static function gpt_translate_batch(array $items, $target_lang = '', $source_lang = '', $max_tokens = null) {}
        public static function translate_editor($content, $target_lang = '', $source_lang = '') {}
        public static function process_wysiwyg_images($content, $post_id = 0) {}
    }

    class PLL_Model
    {
    }

    class PLL_Language
    {
        public string $slug;
        public string $name;
    }

    function pll_default_language($value = null) {}
    function pll_current_language($value = null) {}
    function pll_languages_list($args = []) {}
    function pll_get_post_language($post_id, $field = null) {}
    function pll_set_post_language($post_id, $lang) {}
    function pll_get_post($post_id, $slug = null) {}
    function pll_save_post_translations($translations) {}
    function pll_get_post_translations($post_id) {}
    function pll_get_term_language($term_id, $field = null) {}
    function pll_set_term_language($term_id, $lang) {}
    function pll_get_term($term_id, $slug = null) {}
    function pll_save_term_translations($translations) {}
    function pll_get_term_translations($term_id) {}
    function pll_translate_string($string, $lang) {}
    function pll_register_string($name, $string, $group = 'polylang') {}

    function acf_get_field($selector) {}
    function acf_get_fields($parent = false) {}
    function acf_get_field_groups($filter = []) {}
    function acf_maybe_get($array, $key, $default = null) {}
    function get_field($selector, $post_id = false, $format_value = true, $escape_html = false) {}
    function get_fields($post_id = false, $format_value = true) {}
    function get_field_object($selector, $post_id = false, $format_value = true, $load_value = true) {}
    function get_field_objects($post_id = false, $format_value = true, $load_value = true) {}
    function update_field($selector, $value, $post_id = false) {}
    function have_rows($selector, $post_id = false) {}
    function the_row() {}
    function get_sub_field($selector, $format_value = true, $escape_html = false) {}
    function update_sub_field($selector, $value, $post_id = false) {}
    function acf_update_value($value, $post_id, $field) {}
    function acf_get_attachment($attachment, $size = 'thumbnail') {}
}

namespace PLGT\AutoTranslate\ACF\Helpers {
    class PLGT_GPT_API_Handler extends \PLGT_GPT_API_Handler {}

    class PLGT_ACF_Field_Helpers
    {
        public static function translate_field_by_type($value, $field, $from_lang, $to_lang) {}
    }
}

namespace PLGT\AutoTranslate\ACF\Managers {
    class Acf_Post_Blocker_Manager
    {
        public static bool $is_translating;
    }
}
