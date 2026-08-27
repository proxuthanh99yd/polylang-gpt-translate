<?php

/**
 * PHPUnit Bootstrap File
 * 
 * This file is used to bootstrap the test environment
 */

// Define test constants
if (!defined('PLGT_TESTING')) {
    define('PLGT_TESTING', true);
}

// Define ABSPATH if not defined (for WordPress functions)
if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__FILE__, 4) . '/');
}

// Mock WordPress functions for unit tests
if (!function_exists('__')) {
    function __($text, $domain = 'default')
    {
        return $text;
    }
}

if (!function_exists('_e')) {
    function _e($text, $domain = 'default')
    {
        echo $text;
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false)
    {
        return $default;
    }
}

if (!function_exists('get_transient')) {
    function get_transient($transient)
    {
        return false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0)
    {
        return true;
    }
}

// Load Composer autoloader
$autoloader = dirname(__FILE__, 3) . '/vendor/autoload.php';
if (file_exists($autoloader)) {
    require_once $autoloader;
} else {
    throw new RuntimeException('Composer autoloader not found. Run: composer install');
}

// Mock WordPress functions that might be needed
if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path($file)
    {
        return dirname($file) . '/';
    }
}

if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir()
    {
        return ['basedir' => sys_get_temp_dir()];
    }
}

if (!function_exists('wp_mkdir_p')) {
    function wp_mkdir_p($dir)
    {
        return @mkdir($dir, 0755, true);
    }
}

// Don't load plugin file in tests - load only autoloader