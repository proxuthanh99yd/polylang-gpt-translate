<?php

$autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    throw new RuntimeException('Composer autoloader not found. Run: composer install');
}
require_once $autoload;

$wp_tests_dir = getenv('WP_TESTS_DIR') ?: '/tmp/wordpress-tests-lib';
$wp_tests_bootstrap = rtrim($wp_tests_dir, '/\\') . '/includes/bootstrap.php';

if (!file_exists($wp_tests_bootstrap)) {
    throw new RuntimeException(
        'WordPress test library not found. Set WP_TESTS_DIR or run: bash bin/install-wp-tests.sh <db-name> <db-user> <db-auth> <db-host> latest'
    );
}

define('PLGT_PLUGIN_FILE', dirname(__DIR__, 2) . '/polylang-gpt-translate.php');

tests_add_filter('muplugins_loaded', function () {
    require PLGT_PLUGIN_FILE;
});

require $wp_tests_bootstrap;
