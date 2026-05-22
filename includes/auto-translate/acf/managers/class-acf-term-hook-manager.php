<?php
/**
 * Manages Polylang hooks during ACF field updates
 * 
 * @package PLGT_ACF_Term
 */

use PLGT\PLGT_Collection_Helper as Collection;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PLGT_ACF_Term_Hook_Manager
 * 
 * Manages temporary removal and restoration of Polylang hooks
 * to prevent interference during ACF field updates
 */
class PLGT_ACF_Term_Hook_Manager
{
    /**
     * @var array Stores removed hook information for restoration
     */
    private $removed_hooks = [];

    /**
     * Remove Polylang hooks from acf/update_value filter
     * 
     * @return array Information about removed hooks for later restoration
     */
    public function remove_polylang_hooks(): array
    {
        $this->removed_hooks = [];
        global $wp_filter;

        if (!isset($wp_filter['acf/update_value'])) {
            return $this->removed_hooks;
        }

        // Use Collection to remove Polylang hooks
        Collection::collect($wp_filter['acf/update_value']->callbacks)
            ->each(function ($callbacks, $priority) {
                Collection::collect($callbacks)
                    ->each(function ($callback, $callback_id) use ($priority) {
                        $function = $callback['function'];
                        $is_polylang = $this->is_polylang_function($function);

                        if ($is_polylang) {
                            $this->removed_hooks[] = [
                                'priority' => $priority,
                                'function' => $function,
                                'accepted_args' => $callback['accepted_args'] ?? 1
                            ];
                            remove_filter('acf/update_value', $function, $priority);
                        }
                    });
            });

        return $this->removed_hooks;
    }

    /**
     * Restore previously removed Polylang hooks
     * 
     * @param array $hooks Optional. If provided, restores these hooks instead of stored ones
     * @return void
     */
    public function restore_polylang_hooks(array $hooks = []): void
    {
        $hooks_to_restore = !empty($hooks) ? $hooks : $this->removed_hooks;

        // Use Collection to restore hooks
        Collection::collect($hooks_to_restore)
            ->each(function ($hook_info) {
                add_filter(
                    'acf/update_value',
                    $hook_info['function'],
                    $hook_info['priority'],
                    $hook_info['accepted_args']
                );
            });

        $this->removed_hooks = [];
    }

    /**
     * Remove all filters from a specific hook
     * 
     * @param string $hook_name The hook name
     * @return void
     */
    public function remove_all_filters(string $hook_name): void
    {
        remove_all_filters($hook_name);
    }

    /**
     * Check if a function is a Polylang function
     * 
     * @param callable $function The function to check
     * @return bool
     */
    private function is_polylang_function($function): bool
    {
        if (is_array($function) && is_object($function[0])) {
            $class_name = get_class($function[0]);
            return strpos($class_name, 'PLL') !== false || strpos($class_name, 'Polylang') !== false;
        }

        if (is_string($function)) {
            return strpos($function, 'pll_') === 0 || strpos($function, 'polylang') !== false;
        }

        return false;
    }
}

