<?php

/**
 * ACF Post Logger
 * Delegates to new logger implementation
 */
class PLGT_ACF_Post_Logger
{
    public static function log_all_acf_fields_for_all_languages($post_id)
    {
        // Class is autoloaded via Composer
        return PLGT_ACF_Post_Logger_Impl::log_all_acf_fields_for_all_languages($post_id);
    }
}

