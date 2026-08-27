<?php

namespace PLGT\AutoTranslate\ACF\Helpers;

if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\ACF_Batch_Translation_Helper')) {
    class ACF_Batch_Translation_Helper
    {
        public static function translate_batchable_fields($value, $field, $from_lang, $to_lang)
        {
            if (!is_array($value) || empty($field['type'])) {
                return $value;
            }

            $items = [];
            self::collect_batchable_items($value, $field, $items);
            if (empty($items)) {
                return $value;
            }

            $translations = \PLGT_GPT_API_Handler::gpt_translate_batch($items, $from_lang, $to_lang);
            if (empty($translations)) {
                return $value;
            }

            return self::apply_translations($value, $translations);
        }

        private static function collect_batchable_items($value, $field, array &$items, $path = '')
        {
            if (!is_array($value) || empty($field['type'])) {
                return;
            }

            if ($field['type'] === 'group') {
                foreach (($field['sub_fields'] ?? []) as $sub_field) {
                    $name = $sub_field['name'] ?? '';
                    if ($name === '' || !array_key_exists($name, $value)) {
                        continue;
                    }

                    self::collect_field_value($value[$name], $sub_field, self::join_path($path, $name), $items);
                }
                return;
            }

            if ($field['type'] === 'repeater') {
                foreach ($value as $row_index => $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    foreach (($field['sub_fields'] ?? []) as $sub_field) {
                        $name = $sub_field['name'] ?? '';
                        if ($name === '' || !array_key_exists($name, $row)) {
                            continue;
                        }

                        self::collect_field_value($row[$name], $sub_field, self::join_path($path, (string) $row_index, $name), $items);
                    }
                }
                return;
            }

            if ($field['type'] === 'flexible_content') {
                $layouts = $field['layouts'] ?? [];
                foreach ($value as $row_index => $row) {
                    if (!is_array($row) || empty($row['acf_fc_layout']) || empty($layouts[$row['acf_fc_layout']]['sub_fields'])) {
                        continue;
                    }

                    foreach ($layouts[$row['acf_fc_layout']]['sub_fields'] as $sub_field) {
                        $name = $sub_field['name'] ?? '';
                        if ($name === '' || !array_key_exists($name, $row)) {
                            continue;
                        }

                        self::collect_field_value($row[$name], $sub_field, self::join_path($path, (string) $row_index, $name), $items);
                    }
                }
            }
        }

        private static function collect_field_value($value, $field, $path, array &$items)
        {
            $type = $field['type'] ?? '';
            $state = $field['translations'] ?? '';

            if (in_array($type, ['text', 'textarea'], true) && in_array($state, ['translate', 'translate_once'], true) && is_string($value) && trim($value) !== '') {
                $items[] = [
                    'id' => $path,
                    'text' => $value,
                ];
                return;
            }

        }

        private static function apply_translations($value, array $translations)
        {
            foreach ($translations as $path => $translated_text) {
                if (!is_string($translated_text)) {
                    continue;
                }

                self::set_path_value($value, explode('.', (string) $path), $translated_text);
            }

            return $value;
        }

        private static function set_path_value(&$value, array $segments, $translated_text)
        {
            $current =& $value;
            $last = array_pop($segments);

            foreach ($segments as $segment) {
                if (!is_array($current) || !array_key_exists($segment, $current)) {
                    return;
                }

                $current =& $current[$segment];
            }

            if (is_array($current) && $last !== null && array_key_exists($last, $current)) {
                $current[$last] = $translated_text;
            }
        }

        private static function join_path(...$segments)
        {
            $parts = [];
            foreach ($segments as $segment) {
                if ($segment === '') {
                    continue;
                }

                $parts[] = str_replace('.', '_', (string) $segment);
            }

            return implode('.', $parts);
        }
    }
}
