<?php
/**
 * ACF Post Field Type Dispatcher
 * Dispatches field types to appropriate handlers (replaces elseif chains)
 * 
 * Follows RULE 2: Field type must be handled by dispatcher/strategy, not if/elseif
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Field_Type_Dispatcher
{
    /**
     * Dispatch sub field to appropriate handler based on field type
     * 
     * @param int $post_id
     * @param array $sub_field
     * @param string $sub_field_key
     * @param mixed $sub_value
     * @param array|false $sub_field_object
     * @param int|null $original_id
     * @param string|null $original_lang
     * @param string|null $new_lang
     * @param bool $is_seamless
     * @param string $sub_pll_state
     * @param string $sub_field_label
     * @return mixed|null Updated sub field value or null if not updated
     */
    public static function dispatch_sub_field(
        $post_id,
        $sub_field,
        $sub_field_key,
        $sub_value,
        $sub_field_object,
        $original_id,
        $original_lang,
        $new_lang,
        $is_seamless,
        $sub_pll_state,
        $sub_field_label
    ) {
        $field_type = $sub_field['type'] ?? '';

        // Map field types to handlers
        $handler_map = [
            'post_object' => 'relationship',
            'page_link' => 'relationship',
            'relationship' => 'relationship',
            'taxonomy' => 'relationship',
            'group' => 'nested',
            'clone' => 'nested',
            'repeater' => 'repeater',
            'image' => 'media',
            'link' => 'media',
            'file' => 'media',
            'gallery' => 'media',
        ];

        $handler_type = $handler_map[$field_type] ?? 'simple';

        // Log dispatch for debugging
        PLGT_Logger::acf_post('Field_Type_Dispatcher: Dispatching sub field', [
            'sub_field_label' => $sub_field_label,
            'sub_field_type' => $field_type,
            'handler_type' => $handler_type,
            'sub_field_key' => $sub_field_key,
            'original_lang' => $original_lang ?: 'null',
            'new_lang' => $new_lang ?: 'null',
            'original_id' => $original_id ?: 'null',
            'post_id' => $post_id,
            'sub_value_type' => gettype($sub_value),
            'sub_value_empty' => empty($sub_value) ? 'yes' : 'no'
        ], 'debug');

        // Dispatch to appropriate handler
        switch ($handler_type) {
            case 'relationship':
                if (in_array($field_type, ['post_object', 'page_link', 'relationship', 'taxonomy'])) {
                    $updated_sub_value = Group_Relationship_Handler::handle_sub_field(
                        $post_id,
                        $sub_field,
                        $sub_field_key,
                        $sub_value,
                        $sub_field_object,
                        $original_id,
                        $original_lang,
                        $new_lang
                    );

                    // Return the updated value if handler returned one
                    if ($updated_sub_value !== null) {
                        return $updated_sub_value;
                    }
                }
                break;

            case 'nested':
                if (($field_type === 'group' || $field_type === 'clone') && is_array($sub_value)) {
                    $base_context = new Field_Translation_Context($post_id, $original_id, $original_lang, $new_lang, $is_seamless, '');
                    $context = new Sub_Field_Context($base_context, $sub_field, $sub_field_key, $sub_value, $sub_field_object, $sub_field_label, '');
                    Group_Nested_Handler::handle_nested_sub_field($context);
                }
                break;

            case 'repeater':
                if ($field_type === 'repeater' && is_array($sub_value)) {
                    Group_Repeater_Handler::handle_sub_field(
                        $post_id,
                        $sub_field,
                        $sub_field_key,
                        $sub_value,
                        $original_id,
                        $original_lang,
                        $new_lang
                    );
                }
                break;

            case 'media':
                // For media fields with copy/copy_once, copy raw meta from original post
                // BUT: Skip if original_id === post_id (cross-site sync) - keep imported attachment IDs
                if (in_array($sub_pll_state, ['copy', 'copy_once', '']) && $original_id !== $post_id) {
                    $original_meta_value = get_post_meta($original_id, $sub_field_key, true);
                    $original_meta_key = get_post_meta($original_id, '_' . $sub_field_key, true);

                    // Copy raw meta first
                    update_post_meta($post_id, $sub_field_key, $original_meta_value);
                    if (!empty($original_meta_key)) {
                        update_post_meta($post_id, '_' . $sub_field_key, $original_meta_key);
                    }

                    // CRITICAL: Use acf_update_value() to trigger ACF refresh
                    $value_for_acf = $original_meta_value;
                    if (is_numeric($original_meta_value) && $field_type === 'image') {
                        $attachment = acf_get_attachment($original_meta_value);
                        if ($attachment) {
                            $value_for_acf = $attachment;
                        } else {
                            $value_for_acf = $original_meta_value;
                        }
                    }

                    acf_update_value($value_for_acf, $post_id, $sub_field_object);

                    // Clear ACF cache
                    if (function_exists('acf_get_store')) {
                        $store = acf_get_store('values');
                        if ($store && method_exists($store, 'remove')) {
                            $store->remove("post_{$post_id}_{$sub_field_key}");
                        }
                    }

                    $verify_value = get_field($sub_field_key, $post_id);
                    $verify_meta = get_post_meta($post_id, $sub_field_key, true);
                    $verify_value_str = is_array($verify_value) ? 'array(' . count($verify_value) . ')' : (is_numeric($verify_value) ? 'ID=' . $verify_value : (empty($verify_value) ? 'empty' : gettype($verify_value)));
                    $verify_meta_str = is_array($verify_meta) ? 'array(' . count($verify_meta) . ')' : (is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta)));
                    PLGT_Logger::acf_post('Copied media field from main post via raw meta', [
                        'sub_field_label' => $sub_field_label,
                        'field_type' => $field_type,
                        'sub_field_key' => $sub_field_key,
                        'pll_state' => $sub_pll_state,
                        'verify_value' => $verify_value_str,
                        'verify_meta' => $verify_meta_str
                    ], 'debug');
                } elseif ($original_id === $post_id && in_array($sub_pll_state, ['copy', 'copy_once', ''])) {
                    // Cross-site sync: Keep imported attachment IDs, but refresh field to ensure ACF cache is updated
                    $current_attachment_id = is_numeric($sub_value) ? $sub_value : (is_array($sub_value) && !empty($sub_value) ? (is_numeric($sub_value[0]) ? $sub_value[0] : null) : null);
                    
                    if ($current_attachment_id) {
                        // CRITICAL: For group sub fields, ACF stores directly in post meta
                        // Use update_post_meta() directly (same as Group_Simple_Handler does for other fields)
                        // For gallery fields, ACF stores as array of attachment IDs
                        if ($field_type === 'gallery' && is_array($sub_value)) {
                            update_post_meta($post_id, $sub_field_key, $sub_value);
                        } else {
                            // Image/File: store attachment ID directly
                            update_post_meta($post_id, $sub_field_key, is_numeric($sub_value) ? $sub_value : $sub_value);
                        }
                        // Update field reference meta
                        update_post_meta($post_id, '_' . $sub_field_key, $sub_field_object['key'] ?? '');
                        
                        // CRITICAL: Use acf_update_value() to trigger ACF refresh and ensure field is recognized
                        $value_for_acf = $sub_value;
                        if ($field_type === 'image' && is_numeric($sub_value)) {
                            $attachment = acf_get_attachment($sub_value);
                            if ($attachment) {
                                $value_for_acf = $attachment;
                            }
                        }
                        acf_update_value($value_for_acf, $post_id, $sub_field_object);
                        
                        // Clear ACF cache
                        if (function_exists('acf_get_store')) {
                            $store = acf_get_store('values');
                            if ($store && method_exists($store, 'remove')) {
                                $store->remove("post_{$post_id}_{$sub_field_key}");
                            }
                        }
                        
                        // Verify the update
                        $verify_value = get_field($sub_field_key, $post_id);
                        $verify_meta = get_post_meta($post_id, $sub_field_key, true);
                        $verify_value_str = is_array($verify_value) ? 'array(' . count($verify_value) . ')' : (is_numeric($verify_value) ? 'ID=' . $verify_value : (empty($verify_value) ? 'empty' : gettype($verify_value)));
                        $verify_meta_str = is_array($verify_meta) ? 'array(' . count($verify_meta) . ')' : (is_numeric($verify_meta) ? 'ID=' . $verify_meta : (empty($verify_meta) ? 'empty' : gettype($verify_meta)));
                        
                        PLGT_Logger::acf_post('Refreshed media field in cross-site sync (keeping imported attachment IDs)', [
                            'sub_field_label' => $sub_field_label,
                            'field_type' => $field_type,
                            'sub_field_key' => $sub_field_key,
                            'pll_state' => $sub_pll_state,
                            'attachment_id' => is_numeric($sub_value) ? $sub_value : (is_array($sub_value) ? 'array(' . count($sub_value) . ')' : 'N/A'),
                            'verify_value' => $verify_value_str,
                            'verify_meta' => $verify_meta_str
                        ], 'debug');
                    } else {
                        PLGT_Logger::acf_post('Skipping media field refresh in cross-site sync (no attachment ID found)', [
                            'sub_field_label' => $sub_field_label,
                            'field_type' => $field_type,
                            'sub_field_key' => $sub_field_key,
                            'pll_state' => $sub_pll_state,
                            'current_value' => is_numeric($sub_value) ? 'ID=' . $sub_value : (is_array($sub_value) ? 'array(' . count($sub_value) . ')' : gettype($sub_value))
                        ], 'debug');
                    }
                } elseif (in_array($field_type, ['image', 'link', 'file', 'gallery'])) {
                    // For media fields, delegate to media handler
                    Group_Media_Handler::handle_sub_field_media(
                        $post_id,
                        $sub_field,
                        $sub_field_key,
                        $sub_value,
                        $sub_field_object,
                        $original_id,
                        $sub_field_label
                    );
                }
                break;

            case 'simple':
            default:
                if ($field_type !== 'repeater' && $field_type !== 'group' && $field_type !== 'clone') {
                    // Log dispatch to simple handler for debugging
                    PLGT_Logger::acf_post('Dispatching to Group_Simple_Handler', [
                        'sub_field_label' => $sub_field_label,
                        'sub_field_type' => $field_type,
                        'sub_field_key' => $sub_field_key,
                        'original_lang' => $original_lang ?: 'null',
                        'new_lang' => $new_lang ?: 'null',
                        'original_id' => $original_id ?: 'null',
                        'post_id' => $post_id,
                        'sub_value_type' => gettype($sub_value),
                        'sub_value_empty' => empty($sub_value) ? 'yes' : 'no'
                    ], 'debug');
                    
                    Group_Simple_Handler::handle_sub_field(
                        $post_id,
                        $sub_field,
                        $sub_field_key,
                        $sub_value,
                        $original_id,
                        $original_lang,
                        $new_lang
                    );
                }
                break;
        }

        // Return null if no handler updated the value
        return null;
    }
}
