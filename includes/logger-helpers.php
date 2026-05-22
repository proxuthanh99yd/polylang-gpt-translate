<?php

/**
 * Logger Helper Functions
 * Convenience functions for easy migration from error_log()
 */

namespace PLGT;

if (!defined('ABSPATH')) {
    exit;
}

use PLGT\PLGT_Logger;

/**
 * Quick log functions for backward compatibility
 * These can be used as drop-in replacements for error_log()
 */

/**
 * Log ACF Post message (replaces "PLGT ACF Post: ...")
 *
 * @param string $message
 * @param string $level
 */
function log_acf_post($message, $level = 'info')
{
    PLGT_Logger::acf_post($message, [], $level);
}

/**
 * Log ACF Term message (replaces "PLGT ACF Term: ...")
 *
 * @param string $message
 * @param string $level
 */
function log_acf_term($message, $level = 'info')
{
    PLGT_Logger::acf_term($message, [], $level);
}

/**
 * Log GPT API message (replaces "PLGT GPT API: ...")
 *
 * @param string $message
 * @param string $level
 */
function log_gpt_api($message, $level = 'info')
{
    PLGT_Logger::gpt_api($message, [], $level);
}

/**
 * Log ACF Field Helpers message (replaces "PLGT ACF Field Helpers: ...")
 *
 * @param string $message
 * @param string $level
 */
function log_acf_field_helpers($message, $level = 'info')
{
    PLGT_Logger::acf_field_helpers($message, [], $level);
}

/**
 * Log Option Page message (replaces "PLGT Option Page: ...")
 *
 * @param string $message
 * @param string $level
 */
function log_option_page($message, $level = 'info')
{
    PLGT_Logger::option_page($message, [], $level);
}

/**
 * Log general message
 *
 * @param string $message
 * @param string $level
 */
function log_general($message, $level = 'info')
{
    $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
    PLGT_Logger::$method($message, [], 'general');
}
