<?php

/**
 * Logger Usage Examples
 * 
 * This file demonstrates how to use PLGT Logger
 * DO NOT include this file in production
 */

namespace PLGT;

if (!defined('ABSPATH')) {
    exit;
}

// Example 1: Simple logging with helper functions
function example_simple_logging()
{
    // ACF Post operations
    log_acf_post('Starting post translation');
    log_acf_post('Field translated successfully', 'info');
    log_acf_post('Translation failed', 'error');

    // GPT API operations
    log_gpt_api('Calling OpenAI API');
    log_gpt_api('API response received', 'info');
    log_gpt_api('API rate limit exceeded', 'warning');

    // ACF Field Helpers
    log_acf_field_helpers('Processing complex field');
    log_acf_field_helpers('Field value is empty', 'debug');
}

// Example 2: Logging with context
function example_logging_with_context()
{
    PLGT_Logger::acf_post('Field translated', [
        'field_name' => 'title',
        'field_type' => 'text',
        'post_id' => 123,
        'from_lang' => 'vi',
        'to_lang' => 'en',
        'original_length' => 100,
        'translated_length' => 95
    ], 'info');

    PLGT_Logger::gpt_api('API call completed', [
        'model' => 'gpt-3.5-turbo',
        'tokens_used' => 150,
        'response_time' => '1.2s',
        'cost' => '$0.0002'
    ], 'info');
}

// Example 3: Error logging
function example_error_logging()
{
    try {
        // Some operation that might fail
        $result = some_risky_operation();
        
        PLGT_Logger::acf_post('Operation successful', [
            'result' => $result
        ], 'info');
    } catch (\Exception $e) {
        PLGT_Logger::acf_post('Operation failed', [
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ], 'error');
    }
}

// Example 4: Debug logging (only in development)
function example_debug_logging()
{
    // This will only log if WP_DEBUG is true
    PLGT_Logger::acf_post('Debug information', [
        'field_value' => $field_value,
        'field_config' => $field_config,
        'processing_time' => microtime(true) - $start_time
    ], 'debug');
}

// Example 5: Migration from error_log
function example_migration()
{
    // OLD WAY:
    // error_log("PLGT ACF Post: Processing field '{$field_name}' for post {$post_id}");
    
    // NEW WAY (Option 1 - Simple):
    log_acf_post("Processing field '{$field_name}' for post {$post_id}");
    
    // NEW WAY (Option 2 - With Context):
    PLGT_Logger::acf_post('Processing field', [
        'field_name' => $field_name,
        'post_id' => $post_id
    ], 'info');
}

// Example 6: Different log levels
function example_log_levels()
{
    // Debug - detailed information (only in development)
    PLGT_Logger::acf_post('Field value details', ['value' => $value], 'debug');
    
    // Info - general information
    PLGT_Logger::acf_post('Translation started', [], 'info');
    
    // Warning - something unexpected but not critical
    PLGT_Logger::acf_post('Field missing translation', ['field' => 'title'], 'warning');
    
    // Error - something went wrong
    PLGT_Logger::acf_post('Translation failed', ['error' => $error], 'error');
}
