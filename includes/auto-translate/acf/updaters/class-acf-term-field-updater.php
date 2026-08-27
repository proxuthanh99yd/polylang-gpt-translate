<?php
/**
 * Main field updater for ACF term fields
 * 
 * @package PLGT_ACF_Term
 */

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

/**
 * Class PLGT_ACF_Term_Field_Updater
 * 
 * Main updater that coordinates updating different field types
 * Uses Dependency Injection for all dependencies
 */
class PLGT_ACF_Term_Field_Updater
{
    /**
     * @var PLGT_ACF_Term_Hook_Manager
     */
    private $hook_manager;

    /**
     * @var PLGT_ACF_Term_Repeater_Updater
     */
    private $repeater_updater;

    /**
     * @var PLGT_ACF_Term_Media_Copier
     */
    private $media_copier;

    /**
     * @var callable Callback to ensure blocker is present
     */
    private $ensure_blocker_callback;

    /**
     * @var int Original term ID
     */
    private $original_id;

    /**
     * Constructor with Dependency Injection
     * 
     * @param PLGT_ACF_Term_Hook_Manager $hook_manager
     * @param PLGT_ACF_Term_Repeater_Updater $repeater_updater
     * @param PLGT_ACF_Term_Media_Copier $media_copier
     * @param callable $ensure_blocker_callback Callback to ensure blocker is present
     * @param int $original_id Original term ID
     */
    public function __construct(
        PLGT_ACF_Term_Hook_Manager $hook_manager,
        PLGT_ACF_Term_Repeater_Updater $repeater_updater,
        PLGT_ACF_Term_Media_Copier $media_copier,
        callable $ensure_blocker_callback,
        int $original_id
    ) {
        $this->hook_manager = $hook_manager;
        $this->repeater_updater = $repeater_updater;
        $this->media_copier = $media_copier;
        $this->ensure_blocker_callback = $ensure_blocker_callback;
        $this->original_id = $original_id;
    }

    /**
     * Update a field based on its type
     * 
     * @param int $term_id Target term ID
     * @param string $field_key Field key
     * @param mixed $translated_value Translated value
     * @param array $field Field configuration
     * @param string $pll_state Polylang translation state
     * @return bool Success status
     */
    public function update_field(
        int $term_id,
        string $field_key,
        $translated_value,
        array $field,
        string $pll_state
    ): bool {
        $field_object = acf_get_field($field_key);
        if (!$field_object) {
            return $this->fallback_update($term_id, $field_key, $translated_value, $field);
        }

        $field_name = $field_object['name'];
        $field_type = $field_object['type'] ?? '';

        // Remove Polylang hooks
        $removed_hooks = $this->hook_manager->remove_polylang_hooks();
        $success = false;

        try {
            // Handle different field types
                // RULE 2: Use separate if statements instead of elseif chain
                if ($field_type === 'repeater') {
                    if (is_array($translated_value)) {
                        $this->repeater_updater->update_repeater_field(
                            $term_id,
                            $field_name,
                            $field_key,
                            $translated_value,
                            $field_object
                        );
                        $success = true;
                    } else {
                        // Do not coerce to [] - that would wipe existing rows on the target term
                        PLGT_Logger::acf_term('Repeater translated_value is not an array - skipping update', [
                            'term_id' => $term_id,
                            'field_key' => $field_key,
                            'field_name' => $field_name,
                            'translated_value_type' => gettype($translated_value)
                        ], 'warning');
                    }
                }
                
                if ($field_type !== 'repeater' && 
                    $this->media_copier->is_media_field($field_type) && 
                    $this->media_copier->should_copy($pll_state)) {
                    // For media fields, we need to restore hooks before calling update_field
                    // because update_field may need ACF filters to work correctly
                    $this->hook_manager->restore_polylang_hooks($removed_hooks);
                    
                    $success = $this->media_copier->copy_media_field(
                        $term_id,
                        $this->original_id,
                        $field_name,
                        $field_key,
                        $field_type,
                        $field_object
                    );
                    
                    // Remove hooks again after copying (they will be restored in finally block)
                    $removed_hooks = $this->hook_manager->remove_polylang_hooks();
                }
                
                if ($field_type !== 'repeater' && 
                    (!$this->media_copier->is_media_field($field_type) || 
                     !$this->media_copier->should_copy($pll_state))) {
                    $success = $this->update_standard_field(
                        $term_id,
                        $field_name,
                        $field_key,
                        $field_type,
                        $translated_value,
                        $field_object
                    );
                }
        } finally {
            // Always restore hooks
            $this->hook_manager->restore_polylang_hooks($removed_hooks);
            call_user_func($this->ensure_blocker_callback);
        }

        // Clear ACF cache
        $this->clear_acf_cache($term_id);

        return $success;
    }

    /**
     * Update standard (non-repeater, non-media) field
     * 
     * @param int $term_id Target term ID
     * @param string $field_name Field name
     * @param string $field_key Field key
     * @param string $field_type Field type
     * @param mixed $translated_value Translated value
     * @param array $field_object Field object
     * @return bool Success status
     */
    private function update_standard_field(
        int $term_id,
        string $field_name,
        string $field_key,
        string $field_type,
        $translated_value,
        array $field_object
    ): bool {
        // Disable filters temporarily
        $this->hook_manager->remove_all_filters('acf/update_value');
        $this->hook_manager->remove_all_filters('acf/update_value/type=' . $field_type);
        $this->hook_manager->remove_all_filters('acf/update_value/name=' . $field_name);

        // Update using ACF's low-level API
        $result = acf_update_value($translated_value, 'term_' . $term_id, $field_object);
        PLGT_Logger::acf_term('Updated field using acf_update_value directly', [
            'term_id' => $term_id,
            'field_name' => $field_name,
            'field_type' => $field_type,
            'result' => $result ? 'success' : 'failed'
        ], 'debug');

        // Fallback if acf_update_value failed
        if (!$result) {
            PLGT_Logger::acf_term('acf_update_value failed, falling back to direct term_meta update', [
                'term_id' => $term_id,
                'field_name' => $field_name,
                'field_type' => $field_type
            ], 'warning');
            update_term_meta($term_id, $field_name, $translated_value);
            update_term_meta($term_id, '_' . $field_name, $field_key);
            return false;
        }

        // Update field reference meta
        update_term_meta($term_id, '_' . $field_name, $field_key);
        return true;
    }

    /**
     * Fallback update when field object cannot be retrieved
     * 
     * @param int $term_id Target term ID
     * @param string $field_key Field key
     * @param mixed $translated_value Translated value
     * @param array $field Field configuration
     * @return bool Success status
     */
    private function fallback_update(
        int $term_id,
        string $field_key,
        $translated_value,
        array $field
    ): bool {
        $field_name = $field['name'] ?? $field_key;
        update_term_meta($term_id, $field_name, $translated_value);
        update_term_meta($term_id, '_' . $field_name, $field_key);
        PLGT_Logger::acf_term('Updated field directly to term_meta', [
            'term_id' => $term_id,
            'field_name' => $field_name,
            'field_key' => $field_key
        ], 'debug');
        return true;
    }

    /**
     * Clear ACF cache for a term
     * 
     * @param int $term_id Term ID
     * @return void
     */
    private function clear_acf_cache(int $term_id): void
    {
        if (function_exists('acf_get_store')) {
            $store = acf_get_store('values');
            if ($store) {
                $store->remove('term_' . $term_id);
            }
        }
    }
}

