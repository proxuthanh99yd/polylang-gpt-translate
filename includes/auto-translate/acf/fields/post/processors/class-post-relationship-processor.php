<?php

/**
 * ACF Post Relationship Field Processor
 * Handles linking relationship/taxonomy fields (top-level and nested)
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Relationship_Processor')) {
    class PLGT_ACF_Post_Relationship_Processor
    {
        /**
         * Link relationship/taxonomy fields (top-level and nested)
         */
        public function process_relationship_tax_fields($post_id, $original_id, string $target_lang, string $mode = 'full')
        {
            if (!function_exists('get_field_objects')) {
                return;
            }
            $fields = get_field_objects($original_id);
            if (!$fields) {
                return;
            }
            Collection::collect($fields)
                ->each(function ($field, $field_key) use ($post_id, $original_id, $target_lang, $mode) {
                    $this->process_relationship_tax_recursive($post_id, $original_id, $field_key, $field, $target_lang, $mode, $field['name'] ?? $field_key);
                });
        }

        private function process_relationship_tax_recursive($post_id, $original_id, $field_key, array $field, string $target_lang, string $mode, string $meta_prefix)
        {
            $field_type = $field['type'] ?? '';

            // Structures: dive in
            if ($field_type === 'group' && isset($field['sub_fields'])) {
                $orig = get_field($field_key, $original_id);
                $dest = get_field($field_key, $post_id);
                Collection::get_processable_sub_fields($field['sub_fields'])
                    ->each(function ($sub_field) use ($orig, $dest, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                        $sub_key = $sub_field['key'] ?? '';
                        $sub_name = $sub_field['name'] ?? $sub_key;
                        $orig_val = is_array($orig) && array_key_exists($sub_name, $orig) ? $orig[$sub_name] : null;
                        $dest_val = is_array($dest) && array_key_exists($sub_name, $dest) ? $dest[$sub_name] : null;
                        $meta = "{$meta_prefix}_{$sub_name}";
                        $this->process_rel_tax_field($post_id, $original_id, $sub_key, $sub_field, $orig_val, $dest_val, $target_lang, $mode, $meta);
                        if (in_array($sub_field['type'] ?? '', ['group', 'repeater', 'flexible_content', 'clone'], true)) {
                            $this->process_relationship_tax_recursive($post_id, $original_id, $sub_key, $sub_field, $target_lang, $mode, $meta);
                        }
                    });
                return;
            }

            if ($field_type === 'repeater' && isset($field['sub_fields'])) {
                $orig_rows = get_field($field_key, $original_id);
                $dest_rows = get_field($field_key, $post_id);
                Collection::collect_repeater_rows($orig_rows)
                    ->each(function ($orig_row, $i) use ($dest_rows, $field, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                        $dest_row = is_array($dest_rows) && isset($dest_rows[$i]) ? $dest_rows[$i] : [];
                        Collection::get_processable_sub_fields($field['sub_fields'])
                            ->each(function ($sub_field) use ($orig_row, $dest_row, $i, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                                $sub_key = $sub_field['key'] ?? '';
                                $sub_name = $sub_field['name'] ?? $sub_key;
                                $orig_val = is_array($orig_row) && array_key_exists($sub_name, $orig_row) ? $orig_row[$sub_name] : null;
                                $dest_val = is_array($dest_row) && array_key_exists($sub_name, $dest_row) ? $dest_row[$sub_name] : null;
                                $meta = "{$meta_prefix}_{$i}_{$sub_name}";
                                $this->process_rel_tax_field($post_id, $original_id, $sub_key, $sub_field, $orig_val, $dest_val, $target_lang, $mode, $meta);
                                if (in_array($sub_field['type'] ?? '', ['group', 'repeater', 'flexible_content', 'clone'], true)) {
                                    $this->process_relationship_tax_recursive($post_id, $original_id, $sub_key, $sub_field, $target_lang, $mode, $meta);
                                }
                            });
                    });
                return;
            }

            if ($field_type === 'flexible_content' && isset($field['layouts'])) {
                $orig_rows = get_field($field_key, $original_id);
                $dest_rows = get_field($field_key, $post_id);
                $layouts = $field['layouts'];
                Collection::collect_repeater_rows($orig_rows)
                    ->each(function ($orig_row, $i) use ($dest_rows, $layouts, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                        $dest_row = is_array($dest_rows) && isset($dest_rows[$i]) ? $dest_rows[$i] : [];
                        $layout_name = isset($orig_row['acf_fc_layout']) ? $orig_row['acf_fc_layout'] : '';
                        if (!$layout_name || !isset($layouts[$layout_name])) {
                            return;
                        }
                        $layout_sub_fields = $layouts[$layout_name]['sub_fields'] ?? [];
                        Collection::get_processable_sub_fields($layout_sub_fields)
                            ->each(function ($sub_field) use ($orig_row, $dest_row, $i, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                                $sub_key = $sub_field['key'] ?? '';
                                $sub_name = $sub_field['name'] ?? $sub_key;
                                $orig_val = is_array($orig_row) && array_key_exists($sub_name, $orig_row) ? $orig_row[$sub_name] : null;
                                $dest_val = is_array($dest_row) && array_key_exists($sub_name, $dest_row) ? $dest_row[$sub_name] : null;
                                $meta = "{$meta_prefix}_{$i}_{$sub_name}";
                                $this->process_rel_tax_field($post_id, $original_id, $sub_key, $sub_field, $orig_val, $dest_val, $target_lang, $mode, $meta);
                                if (in_array($sub_field['type'] ?? '', ['group', 'repeater', 'flexible_content', 'clone'], true)) {
                                    $this->process_relationship_tax_recursive($post_id, $original_id, $sub_key, $sub_field, $target_lang, $mode, $meta);
                                }
                            });
                    });
                return;
            }

            if ($field_type === 'clone') {
                // RULE 6: Use Clone_Storage_Strategy instead of is_seamless check
                $clone_sub_fields = $field['sub_fields'] ?? ($field['clone_fields'] ?? []);
                $orig = get_field($field_key, $original_id);
                $dest = get_field($field_key, $post_id);

                Collection::get_processable_sub_fields($clone_sub_fields)
                    ->each(function ($sub_field) use ($orig, $dest, $field, $meta_prefix, $post_id, $original_id, $target_lang, $mode) {
                        $sub_key = $sub_field['key'] ?? '';
                        $sub_name = $sub_field['name'] ?? $sub_key;
                        $orig_val = is_array($orig) && array_key_exists($sub_name, $orig) ? $orig[$sub_name] : null;
                        $dest_val = is_array($dest) && array_key_exists($sub_name, $dest) ? $dest[$sub_name] : null;

                        // Use strategy to resolve meta key (use meta_prefix as parent field name)
                        $meta = \PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy::resolve_meta_key($field, $sub_name, $meta_prefix);

                        $this->process_rel_tax_field($post_id, $original_id, $sub_key, $sub_field, $orig_val, $dest_val, $target_lang, $mode, $meta);

                        if (in_array($sub_field['type'] ?? '', ['group', 'repeater', 'flexible_content', 'clone'], true)) {
                            $this->process_relationship_tax_recursive($post_id, $original_id, $sub_key, $sub_field, $target_lang, $mode, $meta);
                        }
                    });
                return;
            }

            // Top-level relationship/taxonomy
            $orig_val = get_field($field_key, $original_id);
            $dest_val = get_field($field_key, $post_id);
            $this->process_rel_tax_field($post_id, $original_id, $field_key, $field, $orig_val, $dest_val, $target_lang, $mode, $meta_prefix);
        }

        private function process_rel_tax_field($post_id, $original_id, $field_key, array $field, $orig_val, $dest_val, string $target_lang, string $mode, string $meta_name)
        {
            $field_type = $field['type'] ?? '';
            $pll_state = $field['translations'] ?? '';
            $is_rel = in_array($field_type, ['post_object', 'page_link', 'relationship'], true);
            $is_tax = ($field_type === 'taxonomy');
            if (!$is_rel && !$is_tax) {
                return;
            }

            $is_copy_state = in_array($pll_state, ['copy', 'copy_once', 'sync', ''], true);
            if (!$is_copy_state) {
                return;
            }

            if ($mode === 'only_empty' && !$this->is_rel_empty($dest_val)) {
                return;
            }

            if ($orig_val === null || $orig_val === '' || $orig_val === false) {
                return;
            }

            if ($is_rel) {
                $linked = PLGT_ACF_Field_Helpers::link_relationship_field($orig_val, $field, $target_lang);
            } else { // taxonomy
                $linked = PLGT_ACF_Field_Helpers::link_taxonomy_field($orig_val, $field, $target_lang);
            }

            if ($linked === null) {
                return;
            }

            update_post_meta($post_id, $meta_name, $linked);
            if (!empty($field['key'])) {
                update_post_meta($post_id, '_' . $meta_name, $field['key']);
            }

            wp_cache_delete($post_id, 'post_meta');
            clean_post_cache($post_id);
            if (function_exists('acf_get_store')) {
                $store = acf_get_store('values');
                if ($store && method_exists($store, 'remove')) {
                    $store->remove($post_id);
                }
            }

            $summary = is_array($linked) ? 'array(' . count($linked) . ')' : gettype($linked) . '(' . strlen((string)$linked) . ')';
            PLGT_Logger::acf_post('Linked relationship/taxonomy field', [
                'field_type' => $field_type,
                'meta_name' => $meta_name,
                'post_id' => $post_id,
                'linked_value_summary' => $summary
            ], 'debug');
        }

        private function is_rel_empty($value): bool
        {
            if ($value === null || $value === false || $value === '') {
                return true;
            }
            if (is_array($value)) {
                return Collection::collect($value)
                    ->every(function ($v) {
                        return !(is_numeric($v) && $v > 0) && !(is_object($v) && isset($v->ID));
                    });
            }
            if (is_object($value) && isset($value->ID)) {
                return false;
            }
            if (is_numeric($value) && $value > 0) {
                return false;
            }
            return empty($value);
        }
    }
}
