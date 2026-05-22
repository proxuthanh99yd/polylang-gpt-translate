<?php

/**
 * ACF Field Helpers
 * Helper methods for translating and linking ACF fields
 * 
 * This class acts as a facade, delegating to specialized helper modules:
 * - PLGT\AutoTranslate\ACF\Helpers\Field_Helpers_Base - Base utilities
 * - PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers - Relationship field helpers
 * - PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers - Taxonomy field helpers
 * - PLGT\AutoTranslate\ACF\Helpers\Media_Helpers - Media field helpers
 * - PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers - Complex field helpers
 * - PLGT\AutoTranslate\ACF\Helpers\Field_Value_Helpers - Value helpers
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;
use PLGT\AutoTranslate\ACF\Helpers\Field_Helpers_Base;
use PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers;
use PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers;
use PLGT\AutoTranslate\ACF\Helpers\Media_Helpers;
use PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers;
use PLGT\AutoTranslate\ACF\Helpers\Field_Value_Helpers;

if (!class_exists('PLGT_ACF_Field_Helpers')) {
    class PLGT_ACF_Field_Helpers
    {
        /**
         * Recursively translate ACF fields (basic and complex types).
         * Check translations setting for each sub-field in repeater and group.
         * Delegates to Complex_Field_Helpers module.
         */
        public static function translate_acf_complex_field($value, $field, $from_lang, $to_lang, $depth = 0)
        {
            return Complex_Field_Helpers::translate_acf_complex_field(
                $value,
                $field,
                $from_lang,
                $to_lang,
                $depth,
                [self::class, 'translate_field_by_type'],
                [self::class, 'get_value_summary_for_log']
            );
        }

        /**
         * Translate field based on its type and translations setting
         */
        public static function translate_field_by_type($value, $field, $from_lang, $to_lang, $depth = 0)
        {
            // Ignore oEmbed and Icon Picker field
            if (in_array($field['type'], ['oembed', 'icon_picker'])) {
                return $value;
            }

            $pll_state = isset($field['translations']) ? $field['translations'] : '';

            switch ($pll_state) {
                case 'copy_once':
                    // Only copy if target is empty
                    if (empty($value)) {
                        return $value; // Keep empty
                    }
                    return $value; // Copy original value
                    break;

                case 'sync':
                    // Always copy from original
                    return $value;
                    break;

                case 'translate':
                    // Always translate
                    if (empty($value)) {
                        PLGT_Logger::acf_field_helpers('Field has pll_state=translate but value is empty, skipping translation', [
                            'field_name' => $field['name'],
                            'field_type' => $field['type'] ?? ''
                        ], 'debug');
                        return $value;
                    }
                    if (in_array($field['type'], ['editor', 'wysiwyg'])) {
                        return PLGT_GPT_API_Handler::translate_editor($value, $from_lang, $to_lang);
                    } elseif (in_array($field['type'], ['text', 'textarea'])) {
                        return PLGT_GPT_API_Handler::gpt_translate($value, $from_lang, $to_lang);
                    } elseif (in_array($field['type'], ['repeater', 'group', 'flexible_content'])) {
                        return self::translate_acf_complex_field($value, $field, $from_lang, $to_lang, $depth);
                    } else {
                        return $value; // Copy for other types
                    }
                    break;

                case 'translate_once':
                    // Only translate if target is empty
                    if (empty($value)) {
                        return $value; // Keep empty
                    }
                    if (in_array($field['type'], ['editor', 'wysiwyg'])) {
                        return PLGT_GPT_API_Handler::translate_editor($value, $from_lang, $to_lang);
                    } elseif (in_array($field['type'], ['text', 'textarea'])) {
                        return PLGT_GPT_API_Handler::gpt_translate($value, $from_lang, $to_lang);
                    } elseif (in_array($field['type'], ['repeater', 'group', 'flexible_content'])) {
                        return self::translate_acf_complex_field($value, $field, $from_lang, $to_lang, $depth);
                    } else {
                        return $value; // Copy for other types
                    }
                    break;

                default:
                    // Default: translate for repeater, group, flexible_content; link for relationship fields; copy for others
                    if (in_array($field['type'], ['repeater', 'group', 'flexible_content'])) {
                        return self::translate_acf_complex_field($value, $field, $from_lang, $to_lang, $depth);
                    } elseif (in_array($field['type'], ['post_object', 'page_link', 'relationship'])) {
                        return self::link_relationship_field($value, $field, $to_lang);
                    } elseif ($field['type'] === 'taxonomy') {
                        return self::link_taxonomy_field($value, $field, $to_lang);
                    } else {
                        return $value; // Copy for other types
                    }
                    break;
            }
        }

        /**
         * Link relationship field (post_object, page_link, relationship) with translated posts
         * Delegates to Relationship_Helpers module.
         */
        public static function link_relationship_field($value, $field, $target_lang)
        {
            // Check if we're blocked by cross-site sync
            $is_blocked = class_exists('PLGT_ACF_Post_Blocker_Manager') && PLGT_ACF_Post_Blocker_Manager::is_translating();

            if ($is_blocked) {
                // ALLOW: Temporarily unblock for relationship linking during sync button operation
                // This allows sync button to properly link relationship fields from main language
                PLGT_Logger::acf_field_helpers('Temporarily unblocking relationship field linking for sync operation', [
                    'field_type' => $field['type'] ?? 'unknown',
                    'field_name' => $field['name'] ?? 'unnamed',
                    'target_lang' => $target_lang,
                    'original_blocked' => true
                ], 'info');

                // Temporarily disable blocking to allow relationship linking
                remove_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);
                remove_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1);

                try {
                    $result = Relationship_Helpers::link_relationship_field($value, $field, $target_lang);

                    PLGT_Logger::acf_field_helpers('Successfully linked relationship field during sync', [
                        'field_type' => $field['type'] ?? 'unknown',
                        'field_name' => $field['name'] ?? 'unnamed',
                        'target_lang' => $target_lang,
                        'result_count' => is_array($result) ? count($result) : 'not_array'
                    ], 'info');

                    return $result;
                } finally {
                    // Always restore blocking
                    add_filter('update_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);
                    add_filter('add_post_metadata', [PLGT_ACF_Post_Blocker_Manager::class, 'block_post_meta_updates'], 1, 5);

                    PLGT_Logger::acf_field_helpers('Restored blocking after relationship linking', [
                        'field_type' => $field['type'] ?? 'unknown',
                        'field_name' => $field['name'] ?? 'unnamed'
                    ], 'debug');
                }
            }

            return Relationship_Helpers::link_relationship_field($value, $field, $target_lang);
        }

        /**
         * Link taxonomy field with translated terms
         * Delegates to Taxonomy_Helpers module.
         */
        public static function link_taxonomy_field($value, $field, $target_lang)
        {
            // BLOCK: Don't link taxonomies during cross-site sync
            if (class_exists('PLGT_ACF_Post_Blocker_Manager') && PLGT_ACF_Post_Blocker_Manager::is_translating()) {
                PLGT_Logger::acf_field_helpers('BLOCKED taxonomy field linking during cross-site sync', [
                    'field_type' => $field['type'] ?? 'unknown',
                    'field_name' => $field['name'] ?? 'unnamed',
                    'target_lang' => $target_lang
                ], 'warning');
                return $value; // Return original value without linking
            }

            return Taxonomy_Helpers::link_taxonomy_field($value, $field, $target_lang);
        }

        /**
         * Unified handler for pll_state logic
         * This method centralizes the logic for handling copy_once, sync, translate, translate_once, ignore, and default cases
         * Used by post, term, and option page handlers to ensure consistency
         * 
         * @param array $field Field object from ACF
         * @param mixed $original_value Original field value
         * @param mixed $current_value Current field value in target
         * @param string $pll_state Polylang translation state (copy_once, sync, translate, translate_once, ignore, or '')
         * @param string $original_lang Original language code
         * @param string $new_lang Target language code
         * @param string $mode Translation mode ('full' or 'only_empty')
         * @param bool $is_current_empty Whether current value is empty (for only_empty mode)
         * @return array Result array with keys: 'value' (translated/copied value or null), 'action' (translate/copy/skip), 'should_update' (bool)
         */
        public static function handle_pll_state($field, $original_value, $current_value, $pll_state, $original_lang, $new_lang, $mode = 'full', $is_current_empty = false)
        {
            $field_type = $field['type'] ?? '';
            $field_name = $field['name'] ?? '';
            $field_label = $field['label'] ?? $field_name;

            // Handle ignore
            if ($pll_state === 'ignore') {
                return [
                    'value' => null,
                    'action' => 'skip',
                    'should_update' => false
                ];
            }

            // Handle copy_once
            if ($pll_state === 'copy_once') {
                // For full mode: copy if target is empty
                // For only_empty mode: let Polylang manage (return null)
                if ($mode === 'full' && $is_current_empty && !empty($original_value)) {
                    return [
                        'value' => $original_value,
                        'action' => 'copy',
                        'should_update' => true
                    ];
                }
                // For only_empty mode or if target not empty: let Polylang manage
                return [
                    'value' => null,
                    'action' => 'skip',
                    'should_update' => false
                ];
            }

            // Handle sync
            if ($pll_state === 'sync') {
                // For full mode: always copy
                // For only_empty mode: let Polylang manage (return null)
                if ($mode === 'full' && !empty($original_value)) {
                    return [
                        'value' => $original_value,
                        'action' => 'copy',
                        'should_update' => true
                    ];
                }
                // For only_empty mode: let Polylang manage
                return [
                    'value' => null,
                    'action' => 'skip',
                    'should_update' => false
                ];
            }

            // Handle translate
            if ($pll_state === 'translate') {
                if (empty($original_value)) {
                    return [
                        'value' => null,
                        'action' => 'skip',
                        'should_update' => false
                    ];
                }

                // Translate based on field type
                $translated_value = self::translate_field_by_type($original_value, $field, $original_lang, $new_lang);
                return [
                    'value' => $translated_value,
                    'action' => 'translate',
                    'should_update' => true
                ];
            }

            // Handle translate_once
            if ($pll_state === 'translate_once') {
                // For full mode: always translate
                // For only_empty mode: translate only if target is empty
                if ($mode === 'only_empty' && !$is_current_empty) {
                    return [
                        'value' => null,
                        'action' => 'skip',
                        'should_update' => false
                    ];
                }

                if (empty($original_value)) {
                    return [
                        'value' => null,
                        'action' => 'skip',
                        'should_update' => false
                    ];
                }

                // Translate based on field type
                $translated_value = self::translate_field_by_type($original_value, $field, $original_lang, $new_lang);
                return [
                    'value' => $translated_value,
                    'action' => 'translate',
                    'should_update' => true
                ];
            }

            // Handle default case (empty pll_state)
            if (empty($pll_state) || $pll_state === '') {
                if (empty($original_value)) {
                    return [
                        'value' => null,
                        'action' => 'skip',
                        'should_update' => false
                    ];
                }

                // For group/repeater/flexible_content: translate recursively
                if (in_array($field_type, ['repeater', 'group', 'flexible_content', 'clone'])) {
                    $translated_value = self::translate_acf_complex_field($original_value, $field, $original_lang, $new_lang);
                    return [
                        'value' => $translated_value,
                        'action' => 'translate',
                        'should_update' => true
                    ];
                }

                // For relationship fields: link to translation
                if (in_array($field_type, ['post_object', 'page_link', 'relationship'])) {
                    $linked_value = self::link_relationship_field($original_value, $field, $new_lang);
                    return [
                        'value' => $linked_value !== null ? $linked_value : $original_value,
                        'action' => $linked_value !== null ? 'link' : 'copy',
                        'should_update' => true
                    ];
                }

                // For taxonomy fields: link to translation
                if ($field_type === 'taxonomy') {
                    $linked_value = self::link_taxonomy_field($original_value, $field, $new_lang);
                    return [
                        'value' => $linked_value !== null ? $linked_value : $original_value,
                        'action' => $linked_value !== null ? 'link' : 'copy',
                        'should_update' => true
                    ];
                }

                // For text/textarea/wysiwyg/editor: always translate (removed Vietnamese regex check)
                if (in_array($field_type, ['text', 'textarea', 'editor', 'wysiwyg'])) {
                    if ($field_type === 'editor' || $field_type === 'wysiwyg') {
                        $translated_value = PLGT_GPT_API_Handler::translate_editor($original_value, $original_lang, $new_lang);
                    } else {
                        $translated_value = PLGT_GPT_API_Handler::gpt_translate($original_value, $original_lang, $new_lang);
                    }
                    return [
                        'value' => $translated_value,
                        'action' => 'translate',
                        'should_update' => true
                    ];
                }

                // For other types: copy as-is
                return [
                    'value' => $original_value,
                    'action' => 'copy',
                    'should_update' => true
                ];
            }

            // Unknown pll_state: copy as-is
            return [
                'value' => $original_value,
                'action' => 'copy',
                'should_update' => !empty($original_value)
            ];
        }

        /**
         * Convert relationship field value to ID format based on return_format
         * Delegates to Relationship_Helpers module.
         */
        public static function convert_relationship_to_id_format($linked_value, $field)
        {
            return Relationship_Helpers::convert_relationship_to_id_format($linked_value, $field);
        }

        /**
         * Convert original relationship value to ID format
         * Delegates to Relationship_Helpers module.
         */
        public static function convert_original_relationship_to_id_format($original_value, $field)
        {
            return Relationship_Helpers::convert_original_relationship_to_id_format($original_value, $field);
        }

        /**
         * Convert media field value (image/gallery/file) to ID format
         * Delegates to Media_Helpers module.
         */
        public static function convert_media_to_id_format($value, $field_type, $field_label = '')
        {
            return Media_Helpers::convert_media_to_id_format($value, $field_type, $field_label);
        }

        /**
         * Handle taxonomy field linking and fallback to original value
         * Delegates to Taxonomy_Helpers module.
         */
        public static function handle_taxonomy_field_linking($original_value, $field, $target_lang, $field_label = '', $context = '')
        {
            return Taxonomy_Helpers::handle_taxonomy_field_linking($original_value, $field, $target_lang, $field_label, $context);
        }

        /**
         * Convert taxonomy value to term_id format
         * Delegates to Taxonomy_Helpers module.
         */
        public static function convert_taxonomy_to_term_id_format($value)
        {
            return Taxonomy_Helpers::convert_taxonomy_to_term_id_format($value);
        }

        /**
         * Handle relationship field linking with fallback
         * Delegates to Relationship_Helpers module.
         */
        public static function handle_relationship_field_linking($original_value, $field, $target_lang, $field_label = '', $context = '', $keep_current_on_fail = false)
        {
            return Relationship_Helpers::handle_relationship_field_linking($original_value, $field, $target_lang, $field_label, $context, $keep_current_on_fail);
        }

        /**
         * Format value for logging (short format)
         * Delegates to Field_Helpers_Base module.
         */
        public static function format_value_for_log($value)
        {
            return Field_Helpers_Base::format_value_for_log($value);
        }

        /**
         * Format relationship field value for detailed logging
         * Delegates to Field_Helpers_Base module.
         */
        public static function format_relationship_value_for_log($value)
        {
            return Field_Helpers_Base::format_relationship_value_for_log($value);
        }

        /**
         * Check if a field value is empty based on field type
         * Unified logic for post, term, and option page handlers
         * 
         * @param mixed $value The field value to check
         * @param string $field_type Field type (image, gallery, file, relationship, taxonomy, etc.)
         * @param array $field_config Optional field configuration for complex checks
         * @return bool True if value is empty, false otherwise
         */
        /**
         * Get value summary for logging
         * Delegates to Field_Helpers_Base module.
         */
        public static function get_value_summary_for_log($val)
        {
            return Field_Helpers_Base::get_value_summary_for_log($val);
        }

        /**
         * Check if a field value is empty based on field type
         * Delegates to Field_Value_Helpers module.
         */
        public static function is_empty_value($value, $field_type, $field_config = [])
        {
            return Field_Value_Helpers::is_empty_value($value, $field_type, $field_config);
        }
    }
}
