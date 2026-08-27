<?php
if (!defined('ABSPATH')) exit;

/**
 * Legacy function for backward compatibility
 * Now uses the new GPT API Handler module
 */
function plgt_gpt_translate($text, $original_lang, $new_lang)
{
    // Use the new module if available
    if (class_exists('PLGT_GPT_API_Handler')) {
        return PLGT_GPT_API_Handler::gpt_translate($text, $original_lang, $new_lang);
    }

    return $text;
}
