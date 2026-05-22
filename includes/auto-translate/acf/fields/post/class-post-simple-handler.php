<?php
/**
 * ACF Post Simple Field Handler
 * Handles simple (non-complex) ACF field updates for posts
 */

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_ACF_Post_Simple_Handler')) {
    class PLGT_ACF_Post_Simple_Handler
    {
        /**
         * Update simple field (non-group, non-repeater)
         */
        public static function update_simple_field($post_id, array $field, string $field_key, $translated_value): void
        {
            $field_name = $field['name'] ?? $field_key;
            $field_label = $field['label'] ?? $field_name;

            PLGT_Logger::acf_post('Updating simple field', [
                'field_label' => $field_label,
                'field_type' => $field['type'],
                'field_key' => $field_key,
                'post_id' => $post_id
            ], 'debug');

            try {
                update_field($field_key, $translated_value, $post_id);
            } catch (Exception $e) {
                PLGT_Logger::acf_post('Error updating simple field', [
                    'field_label' => $field_label,
                    'field_key' => $field_key,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ], 'error');
            }
        }
    }
}