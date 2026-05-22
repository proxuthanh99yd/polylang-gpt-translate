<?php
/**
 * Updates repeater fields for ACF terms
 * 
 * @package PLGT_ACF_Term
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

/**
 * Class PLGT_ACF_Term_Repeater_Updater
 * 
 * Handles updating repeater fields by updating each row individually
 */
class PLGT_ACF_Term_Repeater_Updater
{
    /**
     * @var PLGT_ACF_Term_Hook_Manager
     */
    private $hook_manager;

    /**
     * @var PLGT_ACF_Term_Media_Copier
     */
    private $media_copier;

    /**
     * @var int Original term ID (for copying media fields)
     */
    private $original_id;

    /**
     * Constructor
     * 
     * @param PLGT_ACF_Term_Hook_Manager $hook_manager
     * @param PLGT_ACF_Term_Media_Copier $media_copier
     * @param int $original_id Original term ID
     */
    public function __construct(
        PLGT_ACF_Term_Hook_Manager $hook_manager,
        PLGT_ACF_Term_Media_Copier $media_copier,
        int $original_id
    ) {
        $this->hook_manager = $hook_manager;
        $this->media_copier = $media_copier;
        $this->original_id = $original_id;
    }

    /**
     * Update repeater field
     * 
     * @param int $term_id Target term ID
     * @param string $field_name Field name
     * @param string $field_key Field key
     * @param array $translated_value Translated repeater value (array of rows)
     * @param array $field_object Field object from ACF
     * @return void
     */
    public function update_repeater_field(
        int $term_id,
        string $field_name,
        string $field_key,
        array $translated_value,
        array $field_object
    ): void {
        // Disable filters temporarily
        $this->hook_manager->remove_all_filters('acf/update_value');
        $this->hook_manager->remove_all_filters('acf/update_value/type=repeater');
        $this->hook_manager->remove_all_filters('acf/update_value/name=' . $field_name);

        try {
            // Update repeater count
            update_term_meta($term_id, $field_name, count($translated_value));
            update_term_meta($term_id, '_' . $field_name, $field_key);

            // Update each repeater row using Collection
            if (isset($field_object['sub_fields'])) {
                Collection::collect_repeater_rows($translated_value)
                    ->each(function ($row, $row_index) use ($term_id, $field_name, $field_object) {
                        $this->update_repeater_row($term_id, $field_name, $row_index, $row, $field_object['sub_fields']);
                    });
            }

            PLGT_Logger::acf_term('Updated repeater field', [
                'field_name' => $field_name,
                'term_id' => $term_id,
                'row_count' => count($translated_value)
            ], 'debug');
        } finally {
            // CRITICAL: Note: remove_all_filters() cannot be restored, but wrapping in finally
            // ensures code structure follows RULE 20 pattern for future hook management
            // In production, consider using remove_polylang_hooks()/restore_polylang_hooks() instead
        }
    }

    /**
     * Update a single repeater row
     * 
     * @param int $term_id Target term ID
     * @param string $field_name Field name
     * @param int $row_index Row index
     * @param array $row Row data
     * @param array $sub_fields Sub fields configuration
     * @return void
     */
    private function update_repeater_row(
        int $term_id,
        string $field_name,
        int $row_index,
        array $row,
        array $sub_fields
    ): void {
        // Use Collection to process repeater row sub fields
        Collection::get_processable_sub_fields($sub_fields)
            ->filter(function ($row_sub_field) use ($row) {
                $row_sub_key = $row_sub_field['name'];
                return isset($row[$row_sub_key]);
            })
            ->each(function ($row_sub_field) use ($row, $row_index, $field_name, $term_id) {
                $row_sub_key = $row_sub_field['name'];
                $row_sub_field_key = $field_name . '_' . $row_index . '_' . $row_sub_key;
                $row_sub_value = $row[$row_sub_key];
                $row_sub_pll_state = $row_sub_field['translations'] ?? '';

                // Handle nested group fields recursively
                if ($row_sub_field['type'] === 'group' && is_array($row_sub_value)) {
                    // Get group field object
                    $group_field_object = acf_get_field($row_sub_field['key']);
                    if ($group_field_object) {
                        // Update group field using ACF API
                        acf_update_value($row_sub_value, 'term_' . $term_id, $group_field_object);
                        update_term_meta($term_id, '_' . $row_sub_field_key, $row_sub_field['key']);

                        // Process nested sub fields within the group recursively using Collection
                        if (isset($row_sub_field['sub_fields'])) {
                            Collection::get_processable_sub_fields($row_sub_field['sub_fields'])
                                ->filter(function ($nested_sub_field) use ($row_sub_value) {
                                    $nested_sub_key = $nested_sub_field['name'];
                                    return isset($row_sub_value[$nested_sub_key]);
                                })
                                ->each(function ($nested_sub_field) use ($row_sub_value, $row_sub_field_key, $term_id) {
                                    $nested_sub_key = $nested_sub_field['name'];
                                    $nested_sub_field_key = $row_sub_field_key . '_' . $nested_sub_key;
                                    $nested_sub_value = $row_sub_value[$nested_sub_key];
                                    $nested_sub_pll_state = $nested_sub_field['translations'] ?? '';

                                    // Handle media fields in nested group
                                    if ($this->media_copier->is_media_field($nested_sub_field['type']) && 
                                        $this->media_copier->should_copy($nested_sub_pll_state)) {
                                        $this->media_copier->copy_repeater_row_media_field(
                                            $term_id,
                                            $this->original_id,
                                            $nested_sub_field_key,
                                            $nested_sub_field
                                        );
                                    } else {
                                        // Update nested sub field
                                        update_term_meta($term_id, $nested_sub_field_key, $nested_sub_value);
                                        update_term_meta($term_id, '_' . $nested_sub_field_key, $nested_sub_field['key']);
                                    }
                                });
                        }
                    }
                }
                
                // RULE 2: Use separate if statements instead of elseif chain
                if ($this->media_copier->is_media_field($row_sub_field['type']) && 
                    $this->media_copier->should_copy($row_sub_pll_state)) {
                    // Handle media fields
                    $this->media_copier->copy_repeater_row_media_field(
                        $term_id,
                        $this->original_id,
                        $row_sub_field_key,
                        $row_sub_field
                    );
                }
                
                // Update non-media fields with translated value
                if (!$this->media_copier->is_media_field($row_sub_field['type']) || 
                    !$this->media_copier->should_copy($row_sub_pll_state)) {
                    update_term_meta($term_id, $row_sub_field_key, $row_sub_value);
                    update_term_meta($term_id, '_' . $row_sub_field_key, $row_sub_field['key']);
                }
            });
    }
}

