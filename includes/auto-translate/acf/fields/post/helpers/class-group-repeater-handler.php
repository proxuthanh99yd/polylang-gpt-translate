<?php
/**
 * ACF Post Group Repeater Handler
 * Handles repeater field updates within group fields
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\AutoTranslate\ACF\Fields\Post\Post_Repeater_Updater;
use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Repeater_Handler
{
        /**
         * Handle repeater sub field in group
         * Note: This delegates to PLGT_ACF_Post_Repeater_Updater which already handles repeater fields
         */
        public static function handle_sub_field($post_id, $sub_field, $sub_field_key, $sub_value, $original_id, $original_lang, $new_lang)
        {
            // For repeater sub fields in group, use update_repeater_field_with_sub_fields
            // Note: For repeater in group, meta key is field_name_sub_field_name (with prefix), not just sub_field_name
            // Pass $sub_field_key as meta_key_prefix to ensure correct meta key generation
            PLGT_Logger::acf_post('Processing repeater sub field in group', [
                'sub_field_label' => $sub_field['label'],
                'sub_field_key' => $sub_field_key,
                'post_id' => $post_id
            ], 'debug');
            Post_Repeater_Updater::update_field($post_id, $sub_field, $sub_field['key'], $sub_value, $original_id, $original_lang, $new_lang, $sub_field_key);
        }
    }
