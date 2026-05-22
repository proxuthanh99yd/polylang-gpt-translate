<?php

/**
 * Polylang sync guard for term translations
 * Temporarily disables Polylang term meta sync to avoid overwriting source terms
 */

use PLGT\PLGT_Logger;

class PLGT_ACF_Term_Sync_Guard
{
    private static $is_disabled = false;
    
    /**
     * Check if sync is currently disabled
     * 
     * @return bool
     */
    public static function is_disabled(): bool
    {
        return self::$is_disabled;
    }

    /**
     * Disable Polylang term meta sync for the current request
     */
    public static function disable()
    {
        if (self::$is_disabled) {
            return;
        }

        global $plgt_disable_sync;
        $plgt_disable_sync = true;

        add_filter(
            'pll_sync_term_metas',
            function ($metas, $from, $to, $lang) {
                global $plgt_disable_sync;
                if ($plgt_disable_sync) {
                    PLGT_Logger::acf_term('Blocking Polylang term meta sync during translation', [], 'debug');
                    return [];
                }
                return $metas;
            },
            999,
            4
        );

        self::$is_disabled = true;
        PLGT_Logger::acf_term('Sync disabled for translation run', [], 'debug');
    }

    /**
     * Restore Polylang term meta sync to normal
     */
    public static function restore()
    {
        if (!self::$is_disabled) {
            return;
        }

        global $plgt_disable_sync;
        $plgt_disable_sync = false;

        // Remove only the filter we added
        remove_filter('pll_sync_term_metas', '__return_empty_array', 999);
        remove_all_filters('pll_sync_term_metas', 999);

        self::$is_disabled = false;
        PLGT_Logger::acf_term('Sync restored after translation run', [], 'debug');
    }
}

