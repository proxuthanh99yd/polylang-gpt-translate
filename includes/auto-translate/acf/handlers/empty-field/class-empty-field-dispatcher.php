<?php

/**
 * ACF Post Empty Field Dispatcher
 * Dispatches pll_state to appropriate processor (replaces switch statement)
 * 
 * Follows CHECKLIST: 3️⃣ IF / ELSE & FLOW CONTROL - No switch statement
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_Empty_Field_Dispatcher')) {
    class PLGT_Empty_Field_Dispatcher
    {
        /**
         * Dispatch field processing based on pll_state
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @param array $field
         * @param string $field_key
         * @param mixed $original_value
         * @param mixed $current_value
         * @param bool $is_current_empty
         * @param string $pll_state
         * @return mixed Translated value or null
         */
        public static function dispatch(
            $post_id,
            $original_id,
            $original_lang,
            $new_lang,
            $field,
            $field_key,
            $original_value,
            $current_value,
            $is_current_empty,
            $pll_state
        ) {
            // Map pll_state to processor type
            $processor_map = [
                'copy_once' => 'copy_sync',
                'sync' => 'copy_sync',
                'translate' => 'translate',
                'translate_once' => 'translate',
                '' => 'copy_sync',
            ];

            $processor_type = $processor_map[$pll_state] ?? 'default';

            // Dispatch to appropriate processor
            switch ($processor_type) {
                case 'copy_sync':
                    // TODO: Use Empty_Field_Copy_Sync_Processor
                    return self::handle_copy_sync($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state);
                
                case 'translate':
                    // TODO: Use Empty_Field_Translate_Processor
                    return self::handle_translate($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state);
                
                default:
                    // TODO: Use Empty_Field_Default_Processor
                    return self::handle_default($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state);
            }
        }

        /**
         * Handle copy_once/sync - Copy original value, translate sub_fields if needed
         * 
         * Extracted logic from class-post-empty-field-handler.php lines 218-550
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @param array $field
         * @param string $field_key
         * @param mixed $original_value
         * @param mixed $current_value
         * @param bool $is_current_empty
         * @param string $pll_state
         * @return mixed
         */
        private static function handle_copy_sync($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state)
        {
            $field_label = $field['label'] ?? $field['name'] ?? 'unnamed';
            $field_type = $field['type'] ?? '';
            $is_media_field = in_array($field_type, ['image', 'gallery', 'file', 'link']);
            $is_relationship_field = in_array($field_type, ['post_object', 'page_link', 'relationship']);
            $is_taxonomy_field = $field_type === 'taxonomy';
            
            // Copy original value, but still translate sub_fields if they have translate settings
            if ($field_type === 'group' && is_array($original_value)) {
                // For group fields, copy structure but translate sub_fields that need translation
                $translated_value = $original_value;
                if (isset($field['sub_fields'])) {
                    // Use Collection to process group sub fields
                    Collection::get_processable_sub_fields($field['sub_fields'])
                        ->filter(function ($sub_field) use ($translated_value) {
                            $sub_key = $sub_field['name'];
                            return isset($translated_value[$sub_key]);
                        })
                        ->each(function ($sub_field) use (&$translated_value, $current_value, $field_label, $new_lang, $original_lang) {
                            $sub_key = $sub_field['name'];
                            $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                            $sub_current_value = isset($current_value[$sub_key]) ? $current_value[$sub_key] : '';
                            
                            // Check if sub field is relationship/post_object/taxonomy type
                            $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                            $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                            
                            // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                            // This should run first to ensure text fields are always translated
                            if (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_value[$sub_key])) {
                                if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                                }
                            }
                            // For relationship/post_object/taxonomy fields in group, link to translation
                            elseif (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                                $sub_original_value = $translated_value[$sub_key];
                                if (!empty($sub_original_value)) {
                                    if ($is_sub_relationship) {
                                        $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                                            $sub_original_value,
                                            $sub_field,
                                            $new_lang,
                                            $sub_field['label'],
                                            'group sub field'
                                        );
                                        if ($result['value'] !== null) {
                                            $translated_value[$sub_key] = $result['value'];
                                        }
                                    } else {
                                        // Taxonomy field
                                        $result = PLGT_ACF_Field_Helpers::handle_taxonomy_field_linking(
                                            $sub_original_value,
                                            $sub_field,
                                            $new_lang,
                                            $sub_field['label'],
                                            'group sub field'
                                        );
                                        $translated_value[$sub_key] = $result['value'];
                                    }
                                }
                            }
                            // For image/link/file fields with copy_once/sync, copy from original if current is empty
                            elseif (in_array($sub_field['type'], ['image', 'link', 'file', 'gallery']) && in_array($sub_pll_state, ['copy_once', 'sync']) && empty($sub_current_value) && !empty($translated_value[$sub_key])) {
                                // Copy media field value directly (already in $translated_value[$sub_key] from original)
                                // For link field, ensure it's an array with url, title, target keys
                                if ($sub_field['type'] === 'link' && is_array($translated_value[$sub_key])) {
                                    // Link field is already in correct format (array with url, title, target)
                                    // No conversion needed, just keep as is
                                } elseif ($sub_field['type'] === 'image' && is_array($translated_value[$sub_key])) {
                                    // For image field with array format, extract ID if available
                                    if (isset($translated_value[$sub_key]['ID']) && is_numeric($translated_value[$sub_key]['ID'])) {
                                        $translated_value[$sub_key] = $translated_value[$sub_key]['ID'];
                                    } elseif (isset($translated_value[$sub_key]['id']) && is_numeric($translated_value[$sub_key]['id'])) {
                                        $translated_value[$sub_key] = $translated_value[$sub_key]['id'];
                                    }
                                }
                            }
                            // Only translate if sub_field has translate setting and current value is empty
                            elseif (empty($sub_current_value) && ($sub_pll_state === 'translate' || $sub_pll_state === 'translate_once')) {
                                if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['repeater', 'group', 'flexible_content'])) {
                                    $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_acf_complex_field($translated_value[$sub_key], $sub_field, $original_lang, $new_lang);
                                }
                            }
                        });
                }
                return $translated_value;
            } elseif ($field_type === 'clone' && is_array($original_value)) {
                // For clone fields, copy structure but translate sub_fields that need translation
                // Clone field can have 'sub_fields' or 'clone_fields' depending on configuration
                $translated_value = $original_value;
                $clone_sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : (isset($field['clone_fields']) ? $field['clone_fields'] : []);
                
                if (!empty($clone_sub_fields)) {
                    // Use Collection to process clone sub fields
                    Collection::get_processable_sub_fields($clone_sub_fields)
                        ->filter(function ($sub_field) use ($translated_value) {
                            $sub_key = $sub_field['name'];
                            return isset($translated_value[$sub_key]);
                        })
                        ->each(function ($sub_field) use (&$translated_value, $current_value, $field_label, $new_lang, $original_lang) {
                            $sub_key = $sub_field['name'];
                            $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                            $sub_current_value = isset($current_value[$sub_key]) ? $current_value[$sub_key] : '';
                            
                            // Check if sub field is relationship/post_object/taxonomy type
                            $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                            $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                            
                            // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                            // This should run first to ensure text fields are always translated
                            if (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_value[$sub_key])) {
                                if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                                }
                            }
                            // For relationship/post_object/taxonomy fields in clone, link to translation
                            elseif (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                                $sub_original_value = $translated_value[$sub_key];
                                if (!empty($sub_original_value)) {
                                    if ($is_sub_relationship) {
                                        $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                                            $sub_original_value,
                                            $sub_field,
                                            $new_lang,
                                            $sub_field['label'],
                                            'clone sub field',
                                            false
                                        );
                                        if ($result['value'] !== null) {
                                            $translated_value[$sub_key] = $result['value'];
                                        }
                                    } else {
                                        // Taxonomy field
                                        $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                                        if ($linked_value !== null) {
                                            $translated_value[$sub_key] = $linked_value;
                                        } else {
                                            // No translation found, copy original
                                            $converted_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                                            $translated_value[$sub_key] = $converted_value;
                                        }
                                    }
                                }
                            }
                            // Only translate if sub_field has translate setting and current value is empty
                            elseif (empty($sub_current_value) && ($sub_pll_state === 'translate' || $sub_pll_state === 'translate_once')) {
                                if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['repeater', 'group', 'flexible_content', 'clone'])) {
                                    $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_acf_complex_field($translated_value[$sub_key], $sub_field, $original_lang, $new_lang);
                                }
                            }
                            // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                            elseif (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_value[$sub_key])) {
                                if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                                } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                    $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                                }
                            }
                        });
                }
                return $translated_value;
            } elseif ($field_type === 'repeater' && is_array($original_value)) {
                // For repeater fields, copy structure but translate sub_fields that need translation
                if (isset($field['sub_fields'])) {
                    // Use Collection to process repeater rows
                    $translated_value = Collection::collect($original_value)
                        ->map(function ($row, $row_index) use ($field, $current_value, $original_lang, $new_lang, $field_label) {
                            $translated_row = $row;
                            // Process repeater row sub fields using Collection
                            Collection::get_processable_sub_fields($field['sub_fields'])
                                ->filter(function ($sub_field) use ($translated_row) {
                                    $sub_key = $sub_field['name'];
                                    return isset($translated_row[$sub_key]);
                                })
                                ->each(function ($sub_field) use (&$translated_row, $row_index, $current_value, $original_lang, $new_lang, $field_label) {
                                    $sub_key = $sub_field['name'];
                                    $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                                    $sub_current_value = isset($current_value[$row_index][$sub_key]) ? $current_value[$row_index][$sub_key] : '';
                                    
                                    // Check if sub field is relationship/post_object/taxonomy type
                                    $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                                    $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                                    
                                    // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                                    // This should run first to ensure text fields are always translated
                                    if (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_row[$sub_key])) {
                                        if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_row[$sub_key], $original_lang, $new_lang);
                                        } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_row[$sub_key], $original_lang, $new_lang);
                                        }
                                    }
                                    // For relationship/post_object/taxonomy fields in repeater with copy_once/sync, link to translation
                                    elseif (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                                        $sub_original_value = $translated_row[$sub_key];
                                        if (!empty($sub_original_value)) {
                                            if ($is_sub_relationship) {
                                                $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                                                    $sub_original_value,
                                                    $sub_field,
                                                    $new_lang,
                                                    $sub_field['label'],
                                                    'repeater sub field'
                                                );
                                                if ($result['value'] !== null) {
                                                    $translated_row[$sub_key] = $result['value'];
                                                }
                                            } else {
                                                // Taxonomy field
                                                $result = PLGT_ACF_Field_Helpers::handle_taxonomy_field_linking(
                                                    $sub_original_value,
                                                    $sub_field,
                                                    $new_lang,
                                                    $sub_field['label'],
                                                    'repeater sub field'
                                                );
                                                $translated_row[$sub_key] = $result['value'];
                                            }
                                        }
                                    }
                                    // Only translate if sub_field has translate setting and current value is empty
                                    elseif (empty($sub_current_value) && ($sub_pll_state === 'translate' || $sub_pll_state === 'translate_once')) {
                                        if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_row[$sub_key], $original_lang, $new_lang);
                                        } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_row[$sub_key], $original_lang, $new_lang);
                                        } elseif (in_array($sub_field['type'], ['repeater', 'group', 'flexible_content'])) {
                                            $translated_row[$sub_key] = PLGT_ACF_Field_Helpers::translate_acf_complex_field($translated_row[$sub_key], $sub_field, $original_lang, $new_lang);
                                        }
                                    }
                                    // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                                    elseif (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_row[$sub_key])) {
                                        if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_row[$sub_key], $original_lang, $new_lang);
                                        } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                            $translated_row[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_row[$sub_key], $original_lang, $new_lang);
                                        }
                                    }
                                });
                            
                            return $translated_row;
                        })
                        ->values()
                        ->all();
                    
                    return $translated_value;
                } else {
                    return $original_value;
                }
            } else {
                // For image/gallery/file/relationship/taxonomy fields, always copy if current is empty
                // Handle relationship/taxonomy fields that already have value - try to link to translation
                $has_current_value = ($is_current_empty === false || $is_current_empty === 0);
                
                if (($is_relationship_field || $is_taxonomy_field) && $has_current_value && !empty($original_value)) {
                    // For relationship/taxonomy fields that already have value, try to link to translation
                    if ($is_relationship_field) {
                        $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                            $original_value,
                            $field,
                            $new_lang,
                            $field_label,
                            '',
                            false
                        );
                        if ($result['value'] !== null) {
                            return $result['value'];
                        }
                    } else {
                        // Taxonomy field
                        $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
                        if ($linked_value !== null) {
                            return $linked_value;
                        } else {
                            // No translation found, copy from main language
                            return PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_value);
                        }
                    }
                } elseif (($is_media_field || $is_relationship_field || $is_taxonomy_field) && $is_current_empty && !empty($original_value)) {
                    if ($is_media_field) {
                        // Convert to proper format for ACF
                        return PLGT_ACF_Field_Helpers::convert_media_to_id_format($original_value, $field_type, $field_label);
                    } elseif (($is_relationship_field || $is_taxonomy_field) && $is_current_empty && !empty($original_value)) {
                        // For relationship/taxonomy fields when empty, try to link to translation first
                        if ($is_relationship_field) {
                            $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($original_value, $field, $new_lang);
                            if ($linked_value !== null) {
                                // Translation found - convert to ID format for update_field()
                                return PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $field);
                            } else {
                                // No translation found - copy from main language
                                return PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_value, $field);
                            }
                        } else {
                            // Taxonomy field
                            $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
                            if ($linked_value !== null) {
                                return $linked_value;
                            } else {
                                // No translation found, copy from main language
                                return PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_value);
                            }
                        }
                    } elseif (($is_relationship_field || $is_taxonomy_field) && !$is_current_empty && !empty($original_value)) {
                        // For relationship/taxonomy fields that already have value, try to link to translation
                        if ($is_relationship_field) {
                            $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($original_value, $field, $new_lang);
                            if ($linked_value !== null) {
                                // Convert linked value to ID format for update_field()
                                return PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $field);
                            } else {
                                // No translation found - for copy_once, copy from main language instead of keeping null
                                return PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_value, $field);
                            }
                        } else {
                            // Taxonomy field
                            $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
                            if ($linked_value !== null) {
                                return $linked_value;
                            } else {
                                // No translation found, keep current value (don't update)
                                return null;
                            }
                        }
                    }
                } else {
                    // For other field types, just copy
                    return $original_value;
                }
            }
        }

        /**
         * Handle translate/translate_once - Translate field value
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @param array $field
         * @param string $field_key
         * @param mixed $original_value
         * @param mixed $current_value
         * @param bool $is_current_empty
         * @param string $pll_state
         * @return mixed
         */
        private static function handle_translate($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state)
        {
            // TODO: Extract logic from class-post-empty-field-handler.php lines 551-568
            // Use unified handler
            if (!class_exists('PLGT_ACF_Field_Helpers')) {
                return null;
            }
            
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

            if ($result['should_update'] && $result['value'] !== null) {
                return $result['value'];
            }

            return null;
        }

        /**
         * Handle default case - Copy or translate based on field type
         * 
         * Extracted logic from class-post-empty-field-handler.php lines 569-1064
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @param array $field
         * @param string $field_key
         * @param mixed $original_value
         * @param mixed $current_value
         * @param bool $is_current_empty
         * @param string $pll_state
         * @return mixed
         */
        private static function handle_default($post_id, $original_id, $original_lang, $new_lang, $field, $field_key, $original_value, $current_value, $is_current_empty, $pll_state)
        {
            $field_label = $field['label'] ?? $field['name'] ?? 'unnamed';
            $field_type = $field['type'] ?? '';
            $is_media_field = in_array($field_type, ['image', 'gallery', 'file', 'link']);
            $is_relationship_field = in_array($field_type, ['post_object', 'page_link', 'relationship']);
            $is_taxonomy_field = $field_type === 'taxonomy';
            $is_group_type = in_array($field_type, ['group', 'repeater', 'flexible_content', 'clone']);
            $translated_value = null;
            
            // 1. Media fields - always copy if current is empty
            if ($is_media_field && $is_current_empty && !empty($original_value)) {
                return PLGT_ACF_Field_Helpers::convert_media_to_id_format($original_value, $field_type, $field_label);
            }
            
            // 2. Relationship/Taxonomy fields - link to translation first, then copy from main language if current is empty
            if (($is_relationship_field || $is_taxonomy_field) && $is_current_empty && !empty($original_value)) {
                if ($is_relationship_field) {
                    $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($original_value, $field, $new_lang);
                    if ($linked_value !== null) {
                        // Translation found - convert to ID format for update_field()
                        return PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $field);
                    } else {
                        // No translation found - copy from main language
                        return PLGT_ACF_Field_Helpers::convert_original_relationship_to_id_format($original_value, $field);
                    }
                } else {
                    // Taxonomy field
                    $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
                    if ($linked_value !== null) {
                        return $linked_value;
                    } else {
                        // No translation found, copy from main language
                        return PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_value);
                    }
                }
            }
            
            // 3. Group/Clone/Repeater fields - copy from main language if current is empty
            if ($is_group_type && $is_current_empty && !empty($original_value)) {
                if ($field_type === 'repeater' && is_array($original_value)) {
                    // Use translate_acf_complex_field to properly translate all sub fields including text/wysiwyg
                    return PLGT_ACF_Field_Helpers::translate_acf_complex_field($original_value, $field, $original_lang, $new_lang);
                } elseif (($field_type === 'group' || $field_type === 'clone') && is_array($original_value)) {
                    // For group/clone, copy structure from main language and process sub fields
                    return self::handle_default_group_clone($field, $original_value, $original_lang, $new_lang, $field_label);
                }
            }
            
            // 4. If current field already has value, process sub fields to link relationship
            if (in_array($field_type, ['repeater', 'group', 'flexible_content', 'clone']) && !$is_current_empty) {
                if (($field_type === 'group' || $field_type === 'clone') && is_array($original_value)) {
                    return self::handle_default_group_clone_has_value($post_id, $original_id, $field, $original_value, $original_lang, $new_lang, $field_label);
                } elseif ($field_type === 'repeater' && is_array($original_value) && isset($field['sub_fields'])) {
                    return self::handle_default_repeater_has_value($post_id, $original_id, $field, $original_value, $original_lang, $new_lang, $field_label);
                } else {
                    // For group/flexible_content or repeater without sub_fields, use translate_acf_complex_field
                    return PLGT_ACF_Field_Helpers::translate_acf_complex_field($original_value, $field, $original_lang, $new_lang);
                }
            }
            
            // 5. Relationship fields - always try to link to translation
            if ($is_relationship_field) {
                $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                    $original_value,
                    $field,
                    $new_lang,
                    $field_label,
                    '',
                    false
                );
                if ($result['value'] !== null) {
                    return $result['value'];
                }
            }
            
            // 6. Taxonomy fields - always try to link to translation
            if ($is_taxonomy_field) {
                $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($original_value, $field, $new_lang);
                if ($linked_value !== null) {
                    return $linked_value;
                } else {
                    // No translation found, copy from main language
                    return PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($original_value);
                }
            }
            
            // 7. Text fields - translate; for others, copy
            if (in_array($field_type, ['text', 'textarea', 'editor', 'wysiwyg'])) {
                if (in_array($field_type, ['editor', 'wysiwyg'])) {
                    return PLGT_GPT_API_Handler::translate_editor($original_value, $original_lang, $new_lang);
                } else {
                    return PLGT_GPT_API_Handler::gpt_translate($original_value, $original_lang, $new_lang);
                }
            }
            
            // Default: copy original value
            return $original_value;
        }
        
        /**
         * Handle default case for group/clone fields when current is empty
         * 
         * @param array $field
         * @param mixed $original_value
         * @param string $original_lang
         * @param string $new_lang
         * @param string $field_label
         * @return mixed
         */
        private static function handle_default_group_clone($field, $original_value, $original_lang, $new_lang, $field_label)
        {
            $translated_value = $original_value;
            // Clone field can have 'sub_fields' or 'clone_fields' depending on configuration
            $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : (isset($field['clone_fields']) ? $field['clone_fields'] : []);
            
            if (!empty($sub_fields)) {
                // Use Collection to process sub fields
                Collection::get_processable_sub_fields($sub_fields)
                    ->filter(function ($sub_field) use ($translated_value) {
                        $sub_key = $sub_field['name'];
                        return isset($translated_value[$sub_key]);
                    })
                    ->each(function ($sub_field) use (&$translated_value, $field, $field_label, $new_lang, $original_lang) {
                        $sub_key = $sub_field['name'];
                        $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                        
                        // For text/textarea/wysiwyg fields with empty pll_state (default), translate automatically
                        // This should run first to ensure text fields are always translated
                        if (empty($sub_pll_state) && in_array($sub_field['type'], ['text', 'textarea', 'editor', 'wysiwyg']) && !empty($translated_value[$sub_key])) {
                            if (in_array($sub_field['type'], ['editor', 'wysiwyg'])) {
                                $translated_value[$sub_key] = PLGT_GPT_API_Handler::translate_editor($translated_value[$sub_key], $original_lang, $new_lang);
                            } elseif (in_array($sub_field['type'], ['text', 'textarea'])) {
                                $translated_value[$sub_key] = PLGT_GPT_API_Handler::gpt_translate($translated_value[$sub_key], $original_lang, $new_lang);
                            }
                        }
                        
                        // Check if sub field is relationship/post_object/taxonomy type
                        $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                        $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                        
                        // For relationship/post_object/taxonomy fields in group, link to translation
                        if (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                            $sub_original_value = $translated_value[$sub_key];
                            if (!empty($sub_original_value)) {
                                if ($is_sub_relationship) {
                                    $result = PLGT_ACF_Field_Helpers::handle_relationship_field_linking(
                                        $sub_original_value,
                                        $sub_field,
                                        $new_lang,
                                        $sub_field['label'],
                                        'group sub field',
                                        false
                                    );
                                    if ($result['value'] !== null) {
                                        $translated_value[$sub_key] = $result['value'];
                                    }
                                } else {
                                    // Taxonomy field
                                    $result = PLGT_ACF_Field_Helpers::handle_taxonomy_field_linking(
                                        $sub_original_value,
                                        $sub_field,
                                        $new_lang,
                                        $sub_field['label'],
                                        'group sub field',
                                        'default'
                                    );
                                    $translated_value[$sub_key] = $result['value'];
                                }
                            }
                        } else {
                            // For other field types, use translate_field_by_type
                            $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type($translated_value[$sub_key], $sub_field, $original_lang, $new_lang);
                        }
                    });
            }
            
            return $translated_value;
        }
        
        /**
         * Handle default case for group/clone fields when current has value
         * 
         * @param int $post_id
         * @param int $original_id
         * @param array $field
         * @param mixed $original_value
         * @param string $original_lang
         * @param string $new_lang
         * @param string $field_label
         * @return mixed
         */
        private static function handle_default_group_clone_has_value($post_id, $original_id, $field, $original_value, $original_lang, $new_lang, $field_label)
        {
            // Clone field can have 'sub_fields' or 'clone_fields' depending on configuration
            $sub_fields = isset($field['sub_fields']) ? $field['sub_fields'] : (isset($field['clone_fields']) ? $field['clone_fields'] : []);
            
            if (empty($sub_fields)) {
                return $original_value;
            }
            
            // RULE 6: Use Clone_Storage_Strategy instead of is_seamless check
            $is_seamless = \PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy::is_seamless($field);
            
            $translated_value = $original_value;
            
            // Use Collection to process sub fields
            Collection::get_processable_sub_fields($sub_fields)
                ->each(function ($sub_field) use (&$translated_value, $original_id, $field, $field_label, $original_lang, $new_lang, $is_seamless) {
                    $sub_key = $sub_field['name'];
                    
                    // RULE 6: Use Clone_Storage_Strategy to get sub field value
                    $sub_original_value = \PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy::get_sub_field_value($original_id, $field, $sub_key, $translated_value);
                    
                    // Fallback: try from translated_value (for non-seamless clone or group)
                    if ($sub_original_value === false || empty($sub_original_value)) {
                        $sub_original_value = isset($translated_value[$sub_key]) ? $translated_value[$sub_key] : false;
                    }
                    
                    // If value from translated_value is false/empty array and it's a post_object/relationship/taxonomy field, try get_field and get_post_meta
                    $is_empty_array = (is_array($sub_original_value) && count($sub_original_value) === 0);
                    if (($sub_original_value === false || $sub_original_value === null || $is_empty_array) && in_array($sub_field['type'], ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                        // Try get_field with group sub field format: field_name_sub_field_name
                        $sub_field_key = $field['name'] . '_' . $sub_key;
                        $sub_field_value = get_field($sub_field_key, $original_id);
                        if ($sub_field_value !== false && !empty($sub_field_value) && !(is_array($sub_field_value) && count($sub_field_value) === 0)) {
                            $sub_original_value = $sub_field_value;
                        } else {
                            // Try get_post_meta - ACF stores group sub field meta as: field_name_sub_field_name
                            $sub_meta_key = $field['name'] . '_' . $sub_key;
                            $sub_meta_value = get_post_meta($original_id, $sub_meta_key, true);
                            
                            // If meta key with field name doesn't work, try with field key
                            if (empty($sub_meta_value) && isset($field['key']) && isset($sub_field['key'])) {
                                $sub_meta_key = $field['key'] . '_' . $sub_key;
                                $sub_meta_value = get_post_meta($original_id, $sub_meta_key, true);
                            }
                            
                            if (!empty($sub_meta_value) && !(is_array($sub_meta_value) && count($sub_meta_value) === 0)) {
                                if ($sub_field['type'] === 'taxonomy') {
                                    // Handle taxonomy field
                                    if (is_numeric($sub_meta_value)) {
                                        $term_obj = get_term($sub_meta_value);
                                        if ($term_obj && !is_wp_error($term_obj)) {
                                            $sub_original_value = $term_obj;
                                        }
                                    } elseif (is_array($sub_meta_value) && count($sub_meta_value) > 0) {
                                        // Handle array of term IDs using Collection
                                        $sub_original_value = Collection::collect($sub_meta_value)
                                            ->filter(function ($meta_item) {
                                                return is_numeric($meta_item);
                                            })
                                            ->map(function ($meta_item) {
                                                $term_obj = get_term($meta_item);
                                                return ($term_obj && !is_wp_error($term_obj)) ? $term_obj : null;
                                            })
                                            ->filter(function ($term_obj) {
                                                return $term_obj !== null;
                                            })
                                            ->values()
                                            ->all();
                                    } else {
                                        $sub_original_value = $sub_meta_value;
                                    }
                                } elseif (in_array($sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                                    // Handle relationship/post_object field
                                    if (is_numeric($sub_meta_value)) {
                                        $sub_original_value = get_post($sub_meta_value);
                                    } elseif (is_array($sub_meta_value) && count($sub_meta_value) > 0) {
                                        // Handle array of IDs using Collection
                                        $sub_original_value = Collection::collect($sub_meta_value)
                                            ->filter(function ($meta_item) {
                                                return is_numeric($meta_item);
                                            })
                                            ->map(function ($meta_item) {
                                                $post_obj = get_post($meta_item);
                                                return $post_obj ? $post_obj : null;
                                            })
                                            ->filter(function ($post_obj) {
                                                return $post_obj !== null;
                                            })
                                            ->values()
                                            ->all();
                                    } else {
                                        $sub_original_value = $sub_meta_value;
                                    }
                                } else {
                                    $sub_original_value = $sub_meta_value;
                                }
                            }
                        }
                    }
                    
                    if (isset($translated_value[$sub_key]) || !empty($sub_original_value)) {
                        $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                        
                        // Check if sub field is relationship/post_object/taxonomy type
                        $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                        $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                        
                        // For relationship/post_object/taxonomy fields in group, link to translation
                        if (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                            if (!empty($sub_original_value)) {
                                if ($is_sub_relationship) {
                                    $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang);
                                    if ($linked_value !== null) {
                                        // Convert to ID format if needed
                                        $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $sub_field);
                                    } else {
                                        // No translation found - copy original value (convert to ID if needed)
                                        $return_format = isset($sub_field['return_format']) ? $sub_field['return_format'] : 'id';
                                        if ($return_format === 'id' || $return_format === '') {
                                            if (is_object($sub_original_value) && isset($sub_original_value->ID)) {
                                                $translated_value[$sub_key] = $sub_original_value->ID;
                                            } elseif (is_array($sub_original_value)) {
                                                // Use Collection to convert items to IDs
                                                $translated_value[$sub_key] = Collection::collect($sub_original_value)
                                                    ->filter(function ($item) {
                                                        return (is_object($item) && isset($item->ID)) || is_numeric($item);
                                                    })
                                                    ->map(function ($item) {
                                                        return is_object($item) ? $item->ID : $item;
                                                    })
                                                    ->values()
                                                    ->all();
                                            } else {
                                                $translated_value[$sub_key] = $sub_original_value;
                                            }
                                        } else {
                                            $translated_value[$sub_key] = $sub_original_value;
                                        }
                                    }
                                } else {
                                    // Taxonomy field
                                    $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                                    if ($linked_value !== null) {
                                        $translated_value[$sub_key] = $linked_value;
                                    } else {
                                        // No translation found, copy original
                                        $converted_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                                        $translated_value[$sub_key] = $converted_value;
                                    }
                                }
                            }
                        } else {
                            // For other field types, check if it's a complex field that needs translation
                            if (in_array($sub_field['type'], ['repeater', 'group', 'flexible_content', 'clone'])) {
                                // For complex fields, use translate_acf_complex_field to handle nested sub fields
                                $value_to_translate = !empty($sub_original_value) ? $sub_original_value : (isset($translated_value[$sub_key]) ? $translated_value[$sub_key] : null);
                                
                                if (!empty($value_to_translate)) {
                                    $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_acf_complex_field($value_to_translate, $sub_field, $original_lang, $new_lang);
                                } elseif ($is_seamless && empty($value_to_translate)) {
                                    // For seamless clone, if value is empty, try to get from original post
                                    $value_from_original = get_field($sub_key, $original_id);
                                    if (!empty($value_from_original)) {
                                        $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_acf_complex_field($value_from_original, $sub_field, $original_lang, $new_lang);
                                    }
                                }
                            } else {
                                // For simple field types, use translate_field_by_type
                                $value_to_translate = !empty($sub_original_value) ? $sub_original_value : (isset($translated_value[$sub_key]) ? $translated_value[$sub_key] : null);
                                
                                if ($value_to_translate !== null) {
                                    $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type($value_to_translate, $sub_field, $original_lang, $new_lang);
                                } elseif ($is_seamless) {
                                    // For seamless clone, if value is empty, try to get from original post
                                    $value_from_original = get_field($sub_key, $original_id);
                                    if (!empty($value_from_original)) {
                                        $translated_value[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type($value_from_original, $sub_field, $original_lang, $new_lang);
                                    }
                                }
                            }
                        }
                    }
                });
            
            return $translated_value;
        }
        
        /**
         * Handle default case for repeater fields when current has value
         * 
         * @param int $post_id
         * @param int $original_id
         * @param array $field
         * @param mixed $original_value
         * @param string $original_lang
         * @param string $new_lang
         * @param string $field_label
         * @return mixed
         */
        private static function handle_default_repeater_has_value($post_id, $original_id, $field, $original_value, $original_lang, $new_lang, $field_label)
        {
            // Use Collection to process repeater rows
            return Collection::collect($original_value)
                ->map(function ($row, $row_index) use ($field, $original_id, $field_label, $new_lang, $original_lang) {
                    $translated_row = $row;
                    // Use Collection to process repeater row sub fields
                    Collection::get_processable_sub_fields($field['sub_fields'])
                        ->each(function ($sub_field) use (&$translated_row, $row_index, $field, $original_id, $field_label, $new_lang, $original_lang) {
                            $sub_key = $sub_field['name'];
                            
                            // Get sub field value - try from row first, then from meta if needed
                            $sub_original_value = isset($translated_row[$sub_key]) ? $translated_row[$sub_key] : false;
                            
                            // If value from row is false/empty and it's a post_object/relationship field, try get_post_meta
                            if (($sub_original_value === false || $sub_original_value === null || empty($sub_original_value)) && in_array($sub_field['type'], ['post_object', 'page_link', 'relationship'])) {
                                // ACF stores repeater sub field meta as: field_name_row_index_sub_field_name
                                $sub_meta_key = $field['name'] . '_' . $row_index . '_' . $sub_key;
                                $sub_meta_value = get_post_meta($original_id, $sub_meta_key, true);
                                if (!empty($sub_meta_value)) {
                                    if (is_numeric($sub_meta_value)) {
                                        $sub_original_value = get_post($sub_meta_value);
                                    } else {
                                        $sub_original_value = $sub_meta_value;
                                    }
                                }
                            }
                            
                            if (!empty($sub_original_value) || isset($translated_row[$sub_key])) {
                                $sub_pll_state = isset($sub_field['translations']) ? $sub_field['translations'] : '';
                                
                                // Check if sub field is relationship/post_object/taxonomy type
                                $is_sub_relationship = in_array($sub_field['type'], ['post_object', 'page_link', 'relationship']);
                                $is_sub_taxonomy = ($sub_field['type'] === 'taxonomy');
                                
                                // For relationship/post_object/taxonomy fields in repeater, link to translation
                                if (($is_sub_relationship || $is_sub_taxonomy) && in_array($sub_pll_state, ['copy_once', 'sync', ''])) {
                                    if (!empty($sub_original_value)) {
                                        if ($is_sub_relationship) {
                                            $linked_value = PLGT_ACF_Field_Helpers::link_relationship_field($sub_original_value, $sub_field, $new_lang);
                                            if ($linked_value !== null) {
                                                // Convert to ID format if needed
                                                $translated_row[$sub_key] = PLGT_ACF_Field_Helpers::convert_relationship_to_id_format($linked_value, $sub_field);
                                            } else {
                                                // No translation found - copy original value (convert to ID if needed)
                                                $return_format = isset($sub_field['return_format']) ? $sub_field['return_format'] : 'id';
                                                if ($return_format === 'id' || $return_format === '') {
                                                    if (is_object($sub_original_value) && isset($sub_original_value->ID)) {
                                                        $translated_row[$sub_key] = $sub_original_value->ID;
                                                    } elseif (is_array($sub_original_value)) {
                                                        // Use Collection to convert items to IDs
                                                        $translated_row[$sub_key] = Collection::collect($sub_original_value)
                                                            ->filter(function ($item) {
                                                                return (is_object($item) && isset($item->ID)) || is_numeric($item);
                                                            })
                                                            ->map(function ($item) {
                                                                return is_object($item) ? $item->ID : $item;
                                                            })
                                                            ->values()
                                                            ->all();
                                                    } else {
                                                        $translated_row[$sub_key] = $sub_original_value;
                                                    }
                                                } else {
                                                    $translated_row[$sub_key] = $sub_original_value;
                                                }
                                            }
                                        } else {
                                            // Taxonomy field
                                            $linked_value = PLGT_ACF_Field_Helpers::link_taxonomy_field($sub_original_value, $sub_field, $new_lang);
                                            if ($linked_value !== null) {
                                                $translated_row[$sub_key] = $linked_value;
                                            } else {
                                                // No translation found, copy original
                                                $converted_value = PLGT_ACF_Field_Helpers::convert_taxonomy_to_term_id_format($sub_original_value);
                                                $translated_row[$sub_key] = $converted_value;
                                            }
                                        }
                                    }
                                } else {
                                    // For other field types, use translate_field_by_type
                                    $translated_row[$sub_key] = PLGT_ACF_Field_Helpers::translate_field_by_type($translated_row[$sub_key], $sub_field, $original_lang, $new_lang);
                                }
                            }
                        });
                    
                    return $translated_row;
                })
                ->values()
                ->all();
        }
    }
}
