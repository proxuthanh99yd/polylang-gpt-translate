<?php

/**
 * ACF Post Structure Field Copier
 * Handles copying non-media fields in group/repeater/flexible/clone structures
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Structure_Copier')) {
    class PLGT_ACF_Post_Structure_Copier
    {
        /**
         * Copy non-media fields in structures when pll_state is copy/copy_once/sync/''.
         */
        public function process_non_media_copy_structures($post_id, $original_id, string $mode = 'full')
        {
            if (!function_exists('get_field_objects')) {
                return;
            }
            $fields = get_field_objects($original_id);
            if (!$fields) {
                return;
            }

            Collection::collect($fields)
                ->each(function ($field, $field_key) use ($post_id, $original_id, $mode) {
                    $this->copy_structured_field($post_id, $original_id, $field_key, $field, $mode);
                });
        }

        private function copy_structured_field($post_id, $original_id, $field_key, array $field, string $mode)
        {
            $field_type = $field['type'] ?? '';
            $field_name = $field['name'] ?? $field_key;
            $pll_state = $field['translations'] ?? '';

            // Only act on structures
            if (!in_array($field_type, ['group', 'repeater', 'flexible_content', 'clone'], true)) {
                return;
            }

            // For copy/copy_once/sync/'' we copy; translate handled by legacy
            $is_copy_state = in_array($pll_state, ['copy', 'copy_once', 'sync', ''], true);
            if (!$is_copy_state) {
                return;
            }

            if ($field_type === 'group') {
                $orig = get_field($field_key, $original_id);
                $dest = get_field($field_key, $post_id);
                $sub_fields = $field['sub_fields'] ?? [];
                Collection::get_processable_sub_fields($sub_fields)
                    ->each(function ($sub_field) use ($post_id, $orig, $dest, $field_name, $mode) {
                        $sub_name = $sub_field['name'] ?? ($sub_field['key'] ?? '');
                        $orig_val = is_array($orig) && array_key_exists($sub_name, $orig) ? $orig[$sub_name] : null;
                        $dest_val = is_array($dest) && array_key_exists($sub_name, $dest) ? $dest[$sub_name] : null;
                        $this->maybe_copy_simple_value($post_id, "{$field_name}_{$sub_name}", $sub_field, $orig_val, $dest_val, $mode);
                    });
                return;
            }

            if ($field_type === 'repeater') {
                $orig_rows = get_field($field_key, $original_id);
                $dest_rows = get_field($field_key, $post_id);
                $sub_fields = $field['sub_fields'] ?? [];
                Collection::collect_repeater_rows($orig_rows)
                    ->each(function ($orig_row, $i) use ($dest_rows, $sub_fields, $field_name, $post_id, $mode) {
                        $dest_row = is_array($dest_rows) && isset($dest_rows[$i]) ? $dest_rows[$i] : [];
                        Collection::get_processable_sub_fields($sub_fields)
                            ->each(function ($sub_field) use ($orig_row, $dest_row, $i, $field_name, $post_id, $mode) {
                                $sub_name = $sub_field['name'] ?? ($sub_field['key'] ?? '');
                                $orig_val = is_array($orig_row) && array_key_exists($sub_name, $orig_row) ? $orig_row[$sub_name] : null;
                                $dest_val = is_array($dest_row) && array_key_exists($sub_name, $dest_row) ? $dest_row[$sub_name] : null;
                                $meta = "{$field_name}_{$i}_{$sub_name}";
                                $this->maybe_copy_simple_value($post_id, $meta, $sub_field, $orig_val, $dest_val, $mode);
                            });
                    });
                return;
            }

            if ($field_type === 'flexible_content') {
                $orig_rows = get_field($field_key, $original_id);
                $dest_rows = get_field($field_key, $post_id);
                $layouts = $field['layouts'] ?? [];
                Collection::collect_repeater_rows($orig_rows)
                    ->each(function ($orig_row, $i) use ($dest_rows, $layouts, $field_name, $post_id, $mode) {
                        $dest_row = is_array($dest_rows) && isset($dest_rows[$i]) ? $dest_rows[$i] : [];
                        $layout_name = isset($orig_row['acf_fc_layout']) ? $orig_row['acf_fc_layout'] : '';
                        if (!$layout_name || !isset($layouts[$layout_name])) {
                            return;
                        }
                        $layout_sub_fields = $layouts[$layout_name]['sub_fields'] ?? [];
                        Collection::get_processable_sub_fields($layout_sub_fields)
                            ->each(function ($sub_field) use ($orig_row, $dest_row, $i, $field_name, $post_id, $mode) {
                                $sub_name = $sub_field['name'] ?? ($sub_field['key'] ?? '');
                                $orig_val = is_array($orig_row) && array_key_exists($sub_name, $orig_row) ? $orig_row[$sub_name] : null;
                                $dest_val = is_array($dest_row) && array_key_exists($sub_name, $dest_row) ? $dest_row[$sub_name] : null;
                                $meta = "{$field_name}_{$i}_{$sub_name}";
                                $this->maybe_copy_simple_value($post_id, $meta, $sub_field, $orig_val, $dest_val, $mode);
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
                    ->each(function ($sub_field) use ($orig, $dest, $field, $field_name, $post_id, $mode) {
                        $sub_name = $sub_field['name'] ?? ($sub_field['key'] ?? '');
                        $orig_val = is_array($orig) && array_key_exists($sub_name, $orig) ? $orig[$sub_name] : null;
                        $dest_val = is_array($dest) && array_key_exists($sub_name, $dest) ? $dest[$sub_name] : null;

                        // RULE 6: Use strategy to resolve meta key
                        $meta = Clone_Storage_Strategy::resolve_meta_key($field, $sub_name, $field_name);

                        $this->maybe_copy_simple_value($post_id, $meta, $sub_field, $orig_val, $dest_val, $mode);
                    });
                return;
            }
        }

        /**
         * Copy simple (non-media, non-relationship/taxonomy) values respecting mode and pll_state of sub field.
         */
        private function maybe_copy_simple_value($post_id, string $meta_name, array $field, $orig_val, $dest_val, string $mode)
        {
            $field_type = $field['type'] ?? '';
            $pll_state = $field['translations'] ?? '';

            // Skip media/relationship/taxonomy/structures
            if (in_array($field_type, ['image', 'gallery', 'file', 'link', 'post_object', 'page_link', 'relationship', 'taxonomy', 'group', 'repeater', 'flexible_content', 'clone'], true)) {
                return;
            }

            $is_copy_state = in_array($pll_state, ['copy', 'copy_once', 'sync', ''], true);
            if (!$is_copy_state) {
                return;
            }

            if ($mode === 'only_empty' && !PLGT_ACF_Field_Helpers::is_empty_value($dest_val, 'text')) {
                return;
            }

            // RULE 11: update_post_meta required for structure field copying (performance-critical path)
            update_post_meta($post_id, $meta_name, $orig_val);
            if (!empty($field['key'])) {
                update_post_meta($post_id, '_' . $meta_name, $field['key']);
            }

            // Clear caches
            wp_cache_delete($post_id, 'post_meta');
            clean_post_cache($post_id);
            if (function_exists('acf_get_store')) {
                $store = acf_get_store('values');
                if ($store && method_exists($store, 'remove')) {
                    $store->remove($post_id);
                }
            }

            $summary = is_array($orig_val) ? 'array(' . count($orig_val) . ')' : gettype($orig_val) . '(' . strlen((string)$orig_val) . ')';
            PLGT_Logger::acf_post('Copied simple field', [
                'meta_name' => $meta_name,
                'field_type' => $field_type,
                'post_id' => $post_id,
                'value_summary' => $summary
            ], 'debug');
        }
    }
}
