<?php

/**
 * ACF Term Handler (Refactored)
 * Facade/Orchestrator for ACF term field translation
 * Uses Dependency Injection and follows SOLID principles
 */

use PLGT\PLGT_Logger;

if (!class_exists('PLGT_ACF_Term_Handler')) {
    class PLGT_ACF_Term_Handler
    {
        private static $translation_service = null;
        private static $save_callback = null;

        /**
         * Get or create translation service instance (Singleton with lazy initialization)
         * 
         * @return PLGT_ACF_Term_Translation_Service
         */
        private static function get_translation_service(): PLGT_ACF_Term_Translation_Service
        {
            if (self::$translation_service === null) {
                // Create dependencies
                $value_converter = new PLGT_ACF_Term_Value_Converter();
                $media_copier = new PLGT_ACF_Term_Media_Copier($value_converter);
                $sync_guard = new PLGT_ACF_Term_Sync_Guard();

                // Factory function for Field Updater
                $field_updater_factory = function(int $term_id, int $original_id) use ($media_copier) {
                    $hook_manager = new PLGT_ACF_Term_Hook_Manager();
                    $value_converter = new PLGT_ACF_Term_Value_Converter();
                    $repeater_updater = new PLGT_ACF_Term_Repeater_Updater($hook_manager, $media_copier, $original_id);
                    
                    $ensure_blocker_callback = function() {
                        PLGT_ACF_Term_Blocker_Manager::ensure_acf_blocker_present();
                    };

                    return new PLGT_ACF_Term_Field_Updater(
                        $hook_manager,
                        $repeater_updater,
                        $media_copier,
                        $ensure_blocker_callback,
                        $original_id
                    );
                };

                // Create Field Processor
                $field_processor = new PLGT_ACF_Term_Field_Processor(
                    $field_updater_factory,
                    $media_copier,
                    0 // Will be set per translation
                );

                // Create Translation Service
                self::$translation_service = new PLGT_ACF_Term_Translation_Service(
                    $field_processor,
                    $sync_guard
                );
            }

            return self::$translation_service;
        }

        /**
         * Get or create save callback instance (Singleton with lazy initialization)
         * 
         * @return PLGT_ACF_Term_Save_Callback
         */
        private static function get_save_callback(): PLGT_ACF_Term_Save_Callback
        {
            if (self::$save_callback === null) {
                // Create a temporary translation service for save callback
                // (Save callback uses legacy logic, so we create a minimal service)
                $value_converter = new PLGT_ACF_Term_Value_Converter();
                $media_copier = new PLGT_ACF_Term_Media_Copier($value_converter);
                $sync_guard = new PLGT_ACF_Term_Sync_Guard();
                
                $field_updater_factory = function(int $term_id, int $original_id) use ($media_copier) {
                    $hook_manager = new PLGT_ACF_Term_Hook_Manager();
                    $value_converter = new PLGT_ACF_Term_Value_Converter();
                    $repeater_updater = new PLGT_ACF_Term_Repeater_Updater($hook_manager, $media_copier, $original_id);
                    
                    $ensure_blocker_callback = function() {
                        PLGT_ACF_Term_Blocker_Manager::ensure_acf_blocker_present();
                    };

                    return new PLGT_ACF_Term_Field_Updater(
                        $hook_manager,
                        $repeater_updater,
                        $media_copier,
                        $ensure_blocker_callback,
                        $original_id
                    );
                };

                $field_processor = new PLGT_ACF_Term_Field_Processor(
                    $field_updater_factory,
                    $media_copier,
                    0
                );

                $translation_service = new PLGT_ACF_Term_Translation_Service(
                    $field_processor,
                    $sync_guard
                );

                self::$save_callback = new PLGT_ACF_Term_Save_Callback($translation_service);
            }

            return self::$save_callback;
        }

        /**
         * Translate ACF fields for term (full translation)
         * Public API - delegates to Translation Service
         * 
         * @param int $term_id Target term ID
         * @param int $original_id Original term ID
         * @param string $original_lang Original language code
         * @param string $new_lang New language code
         * @return void
         */
        public static function translate_acf_fields_for_term($term_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::acf_term('translate_acf_fields_for_term called', [
                'term_id' => $term_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'debug');
            
            // Update Field Processor with correct original_id
            $service = self::get_translation_service();
            $service->translate_full($term_id, $original_id, $original_lang, $new_lang);
        }

        /**
         * Translate ACF fields for term (only empty fields)
         * Public API - delegates to Translation Service
         * 
         * @param int $term_id Target term ID
         * @param int $original_id Original term ID
         * @param string $original_lang Original language code
         * @param string $new_lang New language code
         * @return void
         */
        public static function translate_acf_fields_for_term_only_empty($term_id, $original_id, $original_lang, $new_lang)
        {
            PLGT_Logger::acf_term('translate_acf_fields_for_term_only_empty called', [
                'term_id' => $term_id,
                'original_id' => $original_id,
                'original_lang' => $original_lang,
                'new_lang' => $new_lang
            ], 'debug');
            
            // Update Field Processor with correct original_id
            $service = self::get_translation_service();
            $service->translate_only_empty($term_id, $original_id, $original_lang, $new_lang);
        }

        /**
         * Callback for term save to auto-translate ACF fields
         * Public API - delegates to Save Callback
         * 
         * @param int $term_id Term ID
         * @param int $tt_id Term taxonomy ID
         * @param string $taxonomy Taxonomy name
         * @return void
         */
        public static function acf_term_translate_on_save_callback($term_id, $tt_id, $taxonomy)
        {
            $callback = self::get_save_callback();
            $callback->handle_term_save($term_id, $tt_id, $taxonomy);
        }

        /**
         * Log all ACF fields for all term translations
         * Public API - delegates to Logger
         * 
         * @param int $term_id Term ID
         * @return void
         */
        public static function log_all_acf_fields_for_all_languages($term_id)
        {
            PLGT_ACF_Term_Logger::log_all_acf_fields_for_all_languages($term_id);
        }

        /**
         * Legacy method: Block source term updates (delegates to Blocker Manager)
         * Kept for backward compatibility
         * 
         * @param mixed $value Value to update
         * @param string|int $post_id Post/Term ID
         * @param array $field Field object
         * @param mixed $original Original value
         * @return mixed
         */
        public static function block_source_term_updates($value, $post_id, $field, $original)
        {
            return PLGT_ACF_Term_Blocker_Manager::block_source_term_updates($value, $post_id, $field, $original);
        }
    }
}
