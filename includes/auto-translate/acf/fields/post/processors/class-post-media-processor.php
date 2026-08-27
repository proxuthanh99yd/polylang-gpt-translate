<?php

/**
 * ACF Post Media Field Processor
 * Handles media field (image/file/gallery/link) processing for posts
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Media_Processor')) {
    class PLGT_ACF_Post_Media_Processor
    {
        private $media_copier;

        public function __construct(?PLGT_ACF_Post_Media_Copier $media_copier = null)
        {
            $this->media_copier = $media_copier ?: new PLGT_ACF_Post_Media_Copier();
        }

        /**
         * Process media fields recursively
         */
        public function process_media_fields($post_id, $original_id, $original_lang, $new_lang, string $mode = 'full')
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
                    $this->process_field_media_recursive(
                        $post_id,
                        $original_id,
                        $field_key,
                        $field,
                        $mode,
                        ''
                    );
                });
        }

        /**
         * Recursively process media fields inside groups/repeaters
         */
        private function process_field_media_recursive($post_id, $original_id, $field_key, array $field, string $mode, string $prefix)
        {
            $field_type = $field['type'] ?? '';
            $field_name = $field['name'] ?? $field_key;
            $pll_state = $field['translations'] ?? '';

            // Handle group
            if ($field_type === 'group' && isset($field['sub_fields']) && is_array($field['sub_fields'])) {
                $original_group = get_field($field_key, $original_id);
                $target_group = get_field($field_key, $post_id);
                Collection::get_processable_sub_fields($field['sub_fields'])
                    ->each(function ($sub_field) use ($original_group, $target_group, $field_name, $post_id, $original_id, $mode) {
                        $sub_key = $sub_field['key'];
                        $sub_name = $sub_field['name'] ?? $sub_key;
                        $orig_val = is_array($original_group) && array_key_exists($sub_name, $original_group) ? $original_group[$sub_name] : null;
                        $target_val = is_array($target_group) && array_key_exists($sub_name, $target_group) ? $target_group[$sub_name] : null;
                        $meta_name = "{$field_name}_{$sub_name}";
                        $this->process_sub_media($post_id, $original_id, $sub_key, $sub_field, $mode, $meta_name, $target_val);
                    });
                return;
            }

            // Handle repeater
            if ($field_type === 'repeater' && isset($field['sub_fields']) && is_array($field['sub_fields'])) {
                $original_rows = get_field($field_key, $original_id);
                $target_rows = get_field($field_key, $post_id);
                Collection::collect_repeater_rows($original_rows)
                    ->each(function ($row, $i) use ($target_rows, $field, $field_name, $post_id, $original_id, $mode) {
                        $target_row = is_array($target_rows) && isset($target_rows[$i]) ? $target_rows[$i] : [];
                        Collection::get_processable_sub_fields($field['sub_fields'])
                            ->each(function ($sub_field) use ($row, $target_row, $i, $field_name, $post_id, $original_id, $mode) {
                                $sub_key = $sub_field['key'];
                                $sub_name = $sub_field['name'] ?? $sub_key;
                                $orig_val = is_array($row) && array_key_exists($sub_name, $row) ? $row[$sub_name] : null;
                                $target_val = is_array($target_row) && array_key_exists($sub_name, $target_row) ? $target_row[$sub_name] : null;
                                $meta_name = "{$field_name}_{$i}_{$sub_name}";
                                $this->process_sub_media($post_id, $original_id, $sub_key, $sub_field, $mode, $meta_name, $target_val, $orig_val);
                            });
                    });
                return;
            }

            // Handle flexible_content
            if ($field_type === 'flexible_content' && isset($field['layouts']) && is_array($field['layouts'])) {
                $original_rows = get_field($field_key, $original_id);
                $target_rows = get_field($field_key, $post_id);
                $layouts = $field['layouts'];
                Collection::collect_repeater_rows($original_rows)
                    ->each(function ($row, $i) use ($target_rows, $layouts, $field_name, $post_id, $original_id, $mode) {
                        $layout_name = isset($row['acf_fc_layout']) ? $row['acf_fc_layout'] : '';
                        if (!$layout_name || !isset($layouts[$layout_name])) {
                            return;
                        }
                        $layout_def = $layouts[$layout_name];
                        $layout_sub_fields = $layout_def['sub_fields'] ?? [];
                        $target_row = is_array($target_rows) && isset($target_rows[$i]) ? $target_rows[$i] : [];
                        Collection::get_processable_sub_fields($layout_sub_fields)
                            ->each(function ($sub_field) use ($row, $target_row, $i, $field_name, $post_id, $original_id, $mode) {
                                $sub_key = $sub_field['key'];
                                $sub_name = $sub_field['name'] ?? $sub_key;
                                $orig_val = is_array($row) && array_key_exists($sub_name, $row) ? $row[$sub_name] : null;
                                $target_val = is_array($target_row) && array_key_exists($sub_name, $target_row) ? $target_row[$sub_name] : null;
                                $meta_name = "{$field_name}_{$i}_{$sub_name}";
                                $this->process_sub_media($post_id, $original_id, $sub_key, $sub_field, $mode, $meta_name, $target_val, $orig_val);
                            });
                    });
                return;
            }

            // Handle clone
            if ($field_type === 'clone') {
                // RULE 6: Use Clone_Storage_Strategy instead of is_seamless check
                $clone_sub_fields = $field['sub_fields'] ?? ($field['clone_fields'] ?? []);

                if (!empty($clone_sub_fields)) {
                    $original_clone = get_field($field_key, $original_id);
                    $target_clone = get_field($field_key, $post_id);
                    Collection::get_processable_sub_fields($clone_sub_fields)
                        ->each(function ($sub_field) use ($original_clone, $target_clone, $field, $field_name, $post_id, $original_id, $mode) {
                            $sub_key = $sub_field['key'] ?? '';
                            $sub_name = $sub_field['name'] ?? $sub_key;
                            $orig_val = is_array($original_clone) && array_key_exists($sub_name, $original_clone) ? $original_clone[$sub_name] : null;
                            $target_val = is_array($target_clone) && array_key_exists($sub_name, $target_clone) ? $target_clone[$sub_name] : null;

                            // Use strategy to resolve meta key
                            $meta_name = \PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Clone_Storage_Strategy::resolve_meta_key($field, $sub_name, $field_name);

                            $this->process_sub_media($post_id, $original_id, $sub_key, $sub_field, $mode, $meta_name, $target_val, $orig_val);
                        });
                }
                return;
            }

            // Handle top-level media fields
            $is_media = in_array($field_type, ['image', 'gallery', 'file', 'link'], true);
            if ($is_media) {
                $is_copy_state = in_array($pll_state, ['copy', 'copy_once', 'sync', ''], true);
                if (!$is_copy_state) {
                    return;
                }

                if ($mode === 'only_empty') {
                    $current = get_post_meta($post_id, $field_name, true);
                    if (!$this->is_media_empty($current, $field_type)) {
                        return;
                    }
                }

                $this->media_copier->copy_media_field($post_id, $original_id, $field_key, $field, $field_name);
            }
        }

        private function process_sub_media($post_id, $original_id, $sub_key, array $sub_field, string $mode, string $meta_name, $target_val, $orig_val = null)
        {
            $sub_type = $sub_field['type'] ?? '';
            $sub_pll = $sub_field['translations'] ?? '';
            $is_media = in_array($sub_type, ['image', 'gallery', 'file', 'link'], true);
            if (!$is_media) {
                return;
            }
            $is_copy_state = in_array($sub_pll, ['copy', 'copy_once', 'sync', ''], true);
            if (!$is_copy_state) {
                return;
            }

            if ($mode === 'only_empty' && !$this->is_media_empty($target_val, $sub_type)) {
                return;
            }

            $this->media_copier->copy_media_field($post_id, $original_id, $sub_key, $sub_field, $meta_name);
        }

        private function is_media_empty($value, string $type): bool
        {
            if ($type === 'gallery') {
                if (empty($value) || !is_array($value)) {
                    return true;
                }
                return Collection::collect($value)
                    ->every(function ($item) {
                        return !is_numeric($item) && !(is_array($item) && !empty($item['ID']));
                    });
            }
            if ($type === 'link') {
                return empty($value) || !is_array($value) || empty($value['url']);
            }
            // image/file
            if (empty($value)) {
                return true;
            }
            if (is_numeric($value) && $value > 0) {
                return false;
            }
            if (is_array($value) && !empty($value['ID'])) {
                return false;
            }
            return true;
        }
    }
}
