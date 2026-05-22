<?php
/**
 * ACF Post Group Hook Manager
 * Manages Polylang hook disabling/enabling for group field updates
 */

namespace PLGT\AutoTranslate\ACF\Fields\Post\Helpers;

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

class Group_Hook_Manager
    {
        /**
         * Disable Polylang hooks temporarily
         */
        public static function disable_hooks($field_name = '')
        {
            $polylang_hooks_removed = [];
            global $wp_filter;

            // Remove Polylang hooks on acf/update_value using Collection
            if (isset($wp_filter['acf/update_value'])) {
                Collection::collect($wp_filter['acf/update_value']->callbacks)
                    ->each(function ($callbacks, $priority) use (&$polylang_hooks_removed) {
                        Collection::collect($callbacks)
                            ->each(function ($callback, $callback_id) use ($priority, &$polylang_hooks_removed) {
                                $function = $callback['function'];
                                $is_polylang = false;

                                if (is_array($function) && is_object($function[0])) {
                                    $class_name = get_class($function[0]);
                                    if (strpos($class_name, 'PLL') !== false || strpos($class_name, 'Polylang') !== false) {
                                        $is_polylang = true;
                                    }
                                } elseif (is_string($function) && (strpos($function, 'pll_') === 0 || strpos($function, 'polylang') !== false)) {
                                    $is_polylang = true;
                                }

                                if ($is_polylang) {
                                    $polylang_hooks_removed[] = [
                                        'priority' => $priority,
                                        'function' => $function,
                                        'accepted_args' => $callback['accepted_args'] ?? 1
                                    ];
                                    remove_filter('acf/update_value', $function, $priority);
                                }
                            });
                    });
            }

            // Disable all filters temporarily
            remove_all_filters('acf/update_value');
            remove_all_filters('acf/update_value/type=group');
            if ($field_name) {
                remove_all_filters('acf/update_value/name=' . $field_name);
            }

            return $polylang_hooks_removed;
        }

        /**
         * Restore Polylang hooks
         */
        public static function restore_hooks(array $hooks_removed)
        {
            // Use Collection to restore hooks
            Collection::collect($hooks_removed)
                ->each(function ($hook_info) {
                    add_filter('acf/update_value', $hook_info['function'], $hook_info['priority'], $hook_info['accepted_args']);
                });
        }

        /**
         * Clear ACF cache for post
         */
        public static function clear_cache($post_id)
        {
            if (function_exists('acf_get_store')) {
                $store = acf_get_store('values');
                if ($store) {
                    $store->remove($post_id);
                }
            }
        }
    }
