<?php
if (!defined('ABSPATH')) exit;

class PLGT_Taxonomy_Columns
{
    public function init_hooks()
    {
        // Add translation columns only for taxonomies checked in settings
        add_action('init', [$this, 'add_taxonomy_columns_based_on_settings']);
    }

    /**
     * Add translation column to taxonomy list table
     */
    public function add_translation_column($columns)
    {
        $new_columns = [];
        foreach ($columns as $key => $value) {
            if ($key === 'posts' || $key === 'count') {
                $new_columns['plgt_translation'] = __('Translation', 'polylang-gpt-translate');
            }
            $new_columns[$key] = $value;
        }
        return $new_columns;
    }

    /**
     * Render translation dropdown in taxonomy column
     */
    public function render_translation_column($content, $column_name, $term_id)
    {
        if ($column_name !== 'plgt_translation') {
            return $content;
        }

        return plgt_render_language_dropdown_for_term($term_id);
    }

    /**
     * Add translation columns only for taxonomies checked in settings
     */
    public function add_taxonomy_columns_based_on_settings()
    {
        // Get auto-translate taxonomies from settings
        $auto_translate_taxonomies = get_option('plgt_auto_translate_taxonomies', []);

        // If no taxonomies are selected, don't add any columns
        if (empty($auto_translate_taxonomies)) {
            return;
        }

        // Get all public taxonomies
        $all_taxonomies = get_taxonomies(['public' => true], 'names');

        foreach ($all_taxonomies as $taxonomy) {
            if (in_array($taxonomy, $auto_translate_taxonomies)) {
                add_filter("manage_edit-{$taxonomy}_columns", [$this, 'add_translation_column']);
                add_action("manage_{$taxonomy}_custom_column", [$this, 'render_translation_column'], 10, 3);
            }
        }
    }
}

/**
 * Render language dropdown for term translation
 * 
 * @param int $term_id Term ID
 * @return string HTML output
 */
function plgt_render_language_dropdown_for_term($term_id)
{
    if (!function_exists('pll_the_languages')) {
        return '<span style="color: #999;">Polylang not active</span>';
    }

    $languages = pll_the_languages(['raw' => true, 'hide_if_empty' => false]);
    $current_lang = pll_get_term_language($term_id);
    $translations = pll_get_term_translations($term_id);

    $term = get_term($term_id);
    if (!$term || is_wp_error($term)) {
        return '<span style="color: #999;">Invalid term</span>';
    }

    $taxonomy = $term->taxonomy;
    $taxonomy_obj = get_taxonomy($taxonomy);
    $post_type = !empty($taxonomy_obj->object_type) ? $taxonomy_obj->object_type[0] : 'post';

    $output = '<select class="plgt-translation-select" data-term-id="' . $term_id . '" style="min-width:160px;">';
    $output .= '<option value="">-- ' . __('Select Language', 'polylang-gpt-translate') . ' --</option>';

    foreach ($languages as $slug => $language) {
        if (isset($translations[$slug])) {
            $translation_term_id = $translations[$slug];
            $link = esc_url(get_edit_term_link($translation_term_id));
            $selected = ($slug === $current_lang) ? 'selected' : '';
            $output .= '<option value="' . $link . '" data-lang="' . $slug . '" data-translated="true" ' . $selected . '>';
            $output .= $language['name'] . ' (' . __('Translated', 'polylang-gpt-translate') . ')';
            $output .= '</option>';
        } else {
            $selected = ($slug === $current_lang) ? 'selected' : '';
            $output .= '<option value="" data-lang="' . $slug . '" data-translated="false" ' . $selected . '>';
            $output .= $language['name'] . ' (' . __('Translate with GPT', 'polylang-gpt-translate') . ')';
            $output .= '</option>';
        }
    }

    $output .= '</select>';
    $output .= '<div class="plgt-translation-status" style="display:none; margin-top:5px; font-size:12px;"></div>';

    return $output;
}
