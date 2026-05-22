<?php

/**
 * ACF Option Page Field Processor
 * Handles field processing for option pages
 */

use PLGT\PLGT_Collection_Helper as Collection;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Option_Page_Field_Processor')) {
    class PLGT_ACF_Option_Page_Field_Processor
    {
        /**
         * Process fields for option page translation
         */
        public function process_fields($target_option_slug, $source_option_slug, $source_fields, $source_lang, $target_lang, $group_handler)
        {
            // Get all field objects for target option page to check existing values
            $target_fields = get_field_objects($target_option_slug);
            
            // Get current values from target option page using Collection
            $target_current_values = !empty($target_fields) && is_array($target_fields)
                ? Collection::collect($target_fields)
                    ->mapWithKeys(function ($target_field_config, $target_field_name) {
                        return [$target_field_name => $target_field_config['value'] ?? null];
                    })
                    ->all()
                : [];

            $translated_count = 0;
            $copied_count = 0;
            $skipped_count = 0;

            // Process source fields using Collection
            Collection::collect($source_fields)
                ->each(function ($field_config, $field_name) use ($target_current_values, $target_option_slug, $source_option_slug, $source_lang, $target_lang, $group_handler, &$translated_count, &$copied_count, &$skipped_count) {
                    $field_key = $field_config['key'];
                    $field_type = $field_config['type'];
                    $field_value = $field_config['value'];
                    
                    // Get pll_state for this field
                    $pll_state = $field_config['translations'] ?? '';
                    
                    // Get current value in target option page
                    $current_value = $target_current_values[$field_name] ?? null;
                    $is_current_empty = PLGT_ACF_Field_Helpers::is_empty_value($current_value, $field_type);
                    
                    // Skip if source field is empty
                    if (empty($field_value) && $field_value !== '0' && $field_value !== 0) {
                        $skipped_count++;
                        PLGT_Logger::option_page('Skipped field - empty source', [
                            'field_name' => $field_name,
                            'target_option_slug' => $target_option_slug
                        ], 'debug');
                        return;
                    }
                    
                    // Use unified handler for pll_state logic
                    $result = PLGT_ACF_Field_Helpers::handle_pll_state(
                        $field_config,
                        $field_value,
                        $current_value,
                        $pll_state,
                        $source_lang,
                        $target_lang,
                        'full',
                        $is_current_empty
                    );
                    
                    // Skip if handler says to skip
                    if ($result['action'] === 'skip' || !$result['should_update']) {
                        $skipped_count++;
                        PLGT_Logger::option_page('Skipped field - handler says skip', [
                            'field_name' => $field_name,
                            'pll_state' => $pll_state,
                            'action' => $result['action'],
                            'target_option_slug' => $target_option_slug
                        ], 'debug');
                        return;
                    }
                    
                    $translated_value = $result['value'];
                    
                    // Update counters based on action
                    // RULE 2: Use early returns instead of elseif
                    if ($result['action'] === 'translate') {
                        $translated_count++;
                    }
                    if ($result['action'] === 'copy' || $result['action'] === 'link') {
                        $copied_count++;
                    }
                    
                    // Update field if we have a value to set
                    if ($translated_value !== null) {
                        // For group fields, delegate to group handler (RULE 4: Updater only delegates, doesn't process)
                        if ($field_type === 'group' && is_array($translated_value)) {
                            update_field($field_key, $translated_value, $target_option_slug);
                            $group_handler->update_nested_group_fields($target_option_slug, $source_option_slug, $field_name, $field_config, $translated_value, $source_lang, $target_lang);
                        } else {
                            update_field($field_key, $translated_value, $target_option_slug);
                        }
                        
                        $value_preview = is_string($field_value) ? (strlen($field_value) > 50 ? substr($field_value, 0, 50) . '...' : $field_value) : gettype($field_value);
                        if ($translated_value !== $field_value) {
                            $translated_preview = is_string($translated_value) ? (strlen($translated_value) > 50 ? substr($translated_value, 0, 50) . '...' : $translated_value) : gettype($translated_value);
                            PLGT_Logger::option_page('Translated field', [
                                'field_name' => $field_name,
                                'field_type' => $field_type,
                                'target_option_slug' => $target_option_slug,
                                'value_preview' => $value_preview,
                                'translated_preview' => $translated_preview
                            ], 'info');
                        } else {
                            PLGT_Logger::option_page('Copied field', [
                                'field_name' => $field_name,
                                'field_type' => $field_type,
                                'target_option_slug' => $target_option_slug,
                                'value_preview' => $value_preview
                            ], 'info');
                        }
                    }
                });

            // Log summary
            PLGT_Logger::option_page('Summary for option page', [
                'target_option_slug' => $target_option_slug,
                'translated_count' => $translated_count,
                'copied_count' => $copied_count,
                'skipped_count' => $skipped_count
            ], 'info');
        }
    }
}
