<?php

/**
 * ACF Post Empty Field Handler
 * Handles translation for empty fields only (sync functionality)
 * 
 * RULE 1: This class now delegates to Empty_Field_Processor for single responsibility
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Post_Empty_Field_Handler')) {
    class PLGT_ACF_Post_Empty_Field_Handler
    {
        /**
         * Translate only empty fields
         * 
         * RULE 1: Delegates to Empty_Field_Processor for single responsibility
         * 
         * @param int $post_id
         * @param int $original_id
         * @param string $original_lang
         * @param string $new_lang
         * @return void
         */
        public static function translate_only_empty($post_id, $original_id, $original_lang, $new_lang)
        {
            // RULE 1: Use Empty_Field_Processor for single responsibility
            // Delegate to Empty_Field_Processor which handles all field processing logic
            if (!class_exists('PLGT_Empty_Field_Processor')) {
                return;
            }
            PLGT_Empty_Field_Processor::process_fields(
                $post_id,
                $original_id,
                $original_lang,
                $new_lang
            );
        }
    }
}
