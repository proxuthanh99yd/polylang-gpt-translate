<?php

/**
 * Translator helper for ACF term fields
 * Centralizes complex translate/copy logic for group/repeater/relationship/taxonomy
 */

use PLGT\PLGT_Collection_Helper as Collection;

class PLGT_ACF_Term_Translator
{
    /**
     * Entry point for translating a field (full or only_empty)
     */
    public static function translate_field($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang, $mode = 'full')
    {
        $is_current_empty = self::is_current_empty($field, $current_value);

        if ($mode === 'full') {
            // For full mode, skip only if source is empty
            // Don't skip if target has value - allow re-translation/sync
            if (empty($original_value)) {
                return null;
            }

            return self::translate_full(
                $field,
                $original_value,
                $current_value,
                $pll_state,
                $original_lang,
                $new_lang,
                $is_current_empty
            );
        }

        return self::translate_only_empty(
            $field,
            $original_value,
            $current_value,
            $pll_state,
            $original_lang,
            $new_lang,
            $is_current_empty
        );
    }

    /**
     * Translate/copy field for full translation mode
     */
    public static function translate_full($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang, $is_current_empty)
    {
        // Use unified handler for pll_state logic
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            $pll_state,
            $original_lang,
            $new_lang,
            'full',
            $is_current_empty
        );

        return $result['should_update'] ? $result['value'] : null;
    }

    /**
     * Translate/copy field for "only empty" sync mode (heavier logic for group/repeater)
     */
    public static function translate_only_empty($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang, $is_current_empty)
    {
        // Allow group/repeater processing when copy/sync even if current has data (sub fields may need link)
        $is_group_type = in_array($field['type'], ['group', 'repeater', 'flexible_content']);
        $should_process_sub_fields = $is_group_type && in_array($pll_state, ['copy_once', 'sync', '']);

        // Relationships/taxonomies linking flag (reuse current emptiness check)
        $is_media_field = in_array($field['type'], ['image', 'gallery', 'file']);
        $is_relationship_field = in_array($field['type'], ['post_object', 'page_link', 'relationship']);
        $is_taxonomy_field = $field['type'] === 'taxonomy';

        $should_link_relationship = ($is_relationship_field || $is_taxonomy_field) && (
            empty($pll_state) ||
            $pll_state === '' ||
            (in_array($pll_state, ['copy_once', 'sync']) && !$is_current_empty)
        );

        // Skip if already has value and we don't need to link/process
        if (!$is_current_empty && !$should_process_sub_fields && !$should_link_relationship) {
            return null;
        }

        if (empty($original_value)) {
            return null;
        }

        // Use unified handler for pll_state logic
        $result = PLGT_ACF_Field_Helpers::handle_pll_state(
            $field,
            $original_value,
            $current_value,
            $pll_state,
            $original_lang,
            $new_lang,
            'only_empty',
            $is_current_empty
        );

        return $result['should_update'] ? $result['value'] : null;
    }

    private static function link_or_copy_relationship($field, $original_value, $new_lang)
    {
        $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($original_value, $field, $new_lang);

        if ($linked_value !== null) {
            return PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $field);
        }

        // Fallback: copy original
        $return_format = isset($field['return_format']) ? $field['return_format'] : 'id';
        if ($return_format === 'id' || $return_format === '') {
            if (is_numeric($original_value)) {
                return $original_value;
            }
            if (is_array($original_value)) {
                // Use Collection to extract IDs
                return Collection::collect($original_value)
                    ->filter(function ($item) {
                        return is_numeric($item) || (is_object($item) && isset($item->ID));
                    })
                    ->map(function ($item) {
                        return is_numeric($item) ? $item : $item->ID;
                    })
                    ->values()
                    ->all();
            }
            if (is_object($original_value) && isset($original_value->ID)) {
                return $original_value->ID;
            }
        }

        return $original_value;
    }

    /**
     * Handle copy/sync logic for only_empty mode (group/repeater/linking)
     */
    private static function translate_only_empty_copy_sync($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang)
    {
        if ($field['type'] === 'group' && is_array($original_value)) {
            return self::handle_group_copy_sync($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang);
        }

        if ($field['type'] === 'repeater' && is_array($original_value) && isset($field['sub_fields'])) {
            return self::handle_repeater_copy_sync($field, $original_value, $pll_state, $original_lang, $new_lang);
        }

        $type_handlers = self::get_type_handlers($original_lang, $new_lang);
        $type = $field['type'] ?? '';
        $handler = $type_handlers[$type] ?? $type_handlers['__default'];
        return $handler($original_value, $field);
    }

    private static function link_or_copy_taxonomy($field, $original_value, $new_lang)
    {
        $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
        if ($linked_value !== null) {
            return $linked_value;
        }

        if (is_numeric($original_value)) {
            return $original_value;
        }
        if (is_array($original_value)) {
            // Use Collection to extract term IDs
            return Collection::collect($original_value)
                ->filter(function ($item) {
                    return is_numeric($item) || (is_object($item) && isset($item->term_id));
                })
                ->map(function ($item) {
                    return is_numeric($item) ? $item : $item->term_id;
                })
                ->values()
                ->all();
        }
        if (is_object($original_value) && isset($original_value->term_id)) {
            return $original_value->term_id;
        }
        return $original_value;
    }

    /**
     * Shared type handlers to reduce if/else chains
     */
    private static function get_type_handlers($original_lang, $new_lang)
    {
        return [
            'repeater' => function ($value, $field) use ($original_lang, $new_lang) {
                return PLGT_ACF_Field_Helpers::translate_acf_complex_field($value, $field, $original_lang, $new_lang);
            },
            'group' => function ($value, $field) use ($original_lang, $new_lang) {
                return PLGT_ACF_Field_Helpers::translate_acf_complex_field($value, $field, $original_lang, $new_lang);
            },
            'flexible_content' => function ($value, $field) use ($original_lang, $new_lang) {
                return PLGT_ACF_Field_Helpers::translate_acf_complex_field($value, $field, $original_lang, $new_lang);
            },
            'post_object' => function ($value, $field) use ($new_lang) {
                return PLGT_ACF_Field_Helpers::link_relationship_field($value, $field, $new_lang);
            },
            'page_link' => function ($value, $field) use ($new_lang) {
                return PLGT_ACF_Field_Helpers::link_relationship_field($value, $field, $new_lang);
            },
            'relationship' => function ($value, $field) use ($new_lang) {
                return PLGT_ACF_Field_Helpers::link_relationship_field($value, $field, $new_lang);
            },
            'taxonomy' => function ($value, $field) use ($new_lang) {
                return PLGT_ACF_Field_Helpers::link_taxonomy_field($value, $field, $new_lang);
            },
            'editor' => function ($value) use ($original_lang, $new_lang) {
                return PLGT_GPT_API_Handler::translate_editor($value, $original_lang, $new_lang);
            },
            'wysiwyg' => function ($value) use ($original_lang, $new_lang) {
                return PLGT_GPT_API_Handler::translate_editor($value, $original_lang, $new_lang);
            },
            'text' => function ($value) use ($original_lang, $new_lang) {
                return PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
            },
            'textarea' => function ($value) use ($original_lang, $new_lang) {
                return PLGT_GPT_API_Handler::gpt_translate($value, $original_lang, $new_lang);
            },
            '__default' => function ($value) {
                return $value;
            },
        ];
    }

    /**
     * Handle group copy/sync with sub-fields
     */
    private static function handle_group_copy_sync($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang)
    {
        $translated_value = PLGT_ACF_Term_Utils::deep_copy_array($original_value);
        if (!isset($field['sub_fields'])) {
            return PLGT_ACF_Field_Helpers::translate_acf_complex_field($original_value, $field, $original_lang, $new_lang);
        }

        // Use Collection to process group sub fields
        Collection::get_processable_sub_fields($field['sub_fields'])
            ->filter(function ($sub_field) use ($translated_value) {
                $sub_key = $sub_field['name'];
                return isset($translated_value[$sub_key]);
            })
            ->each(function ($sub_field) use (&$translated_value, $original_lang, $new_lang) {
                $sub_key = $sub_field['name'];
                $sub_pll_state = $sub_field['translations'] ?? '';
                $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');

                if (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                    $sub_original_value = $translated_value[$sub_key];
                    if (!empty($sub_original_value)) {
                        $linked_value = $is_sub_relationship
                            ? PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang)
                            : PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                        $translated_value[$sub_key] = $linked_value !== null ? $linked_value : $sub_original_value;
                    }
                } else {
                    $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type(
                        $translated_value[$sub_key],
                        $sub_field,
                        $original_lang,
                        $new_lang
                    );
                }
            });

        return $translated_value;
    }

    /**
     * Handle repeater copy/sync with sub-fields
     */
    private static function handle_repeater_copy_sync($field, $original_value, $pll_state, $original_lang, $new_lang)
    {
        // Use Collection to process repeater rows
        $translated_value = Collection::collect_repeater_rows($original_value)
            ->map(function ($row) use ($field, $original_lang, $new_lang) {
                $translated_row = PLGT_ACF_Term_Utils::deep_copy_array($row);
                // Process repeater row sub fields using Collection
                Collection::get_processable_sub_fields($field['sub_fields'])
                    ->filter(function ($sub_field) use ($translated_row) {
                        $sub_key = $sub_field['name'];
                        return isset($translated_row[$sub_key]);
                    })
                    ->each(function ($sub_field) use (&$translated_row, $original_lang, $new_lang) {
                        $sub_key = $sub_field['name'];
                        $sub_pll_state = $sub_field['translations'] ?? '';
                        $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                        $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');

                        if (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                            $sub_original_value = $translated_row[$sub_key];
                            if (!empty($sub_original_value)) {
                                $linked_value = $is_sub_relationship
                                    ? PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang)
                                    : PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                                $translated_row[$sub_key] = $linked_value !== null ? $linked_value : $sub_original_value;
                            }
                        } else {
                            $translated_row[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type(
                                $translated_row[$sub_key],
                                $sub_field,
                                $original_lang,
                                $new_lang
                            );
                        }
                    });
                return $translated_row;
            })
            ->values()
            ->all();
        return $translated_value;
    }

    /**
     * Determine if current value is effectively empty for its field type
     */
    private static function is_current_empty($field, $current_value)
    {
        $is_media_field = in_array($field['type'], ['image', 'gallery', 'file']);
        $is_relationship_field = in_array($field['type'], ['post_object', 'page_link', 'relationship']);
        $is_taxonomy_field = $field['type'] === 'taxonomy';

        if ($is_media_field) {
            return PLGT_ACF_Term_Utils::is_media_empty($field['type'], $current_value);
        }

        if ($is_relationship_field || $is_taxonomy_field) {
            return PLGT_ACF_Term_Utils::is_relation_empty($current_value);
        }

        return empty($current_value);
    }
}
