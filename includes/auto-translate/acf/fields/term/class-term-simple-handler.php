<?php

/**
 * ACF Term Simple Handler
 * Handles simple field processing for terms
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Term_Simple_Handler')) {
    class PLGT_ACF_Term_Simple_Handler extends PLGT_ACF_Term_Handler_Base
    {
        /**
         * Process simple field
         */
        public function process_simple_field(
            int $term_id,
            string $field_key,
            array $field,
            $translated_value,
            string $pll_state,
            callable $field_updater_factory
        ): bool {
            // Use Field Updater for simple fields
            $field_updater = call_user_func($field_updater_factory, $term_id, $this->original_id);
            return $field_updater->update_field($term_id, $field_key, $translated_value, $field, $pll_state);
        }
    }
}
