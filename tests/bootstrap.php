<?php

/**
 * PHPUnit bootstrap for the isolated WordPress test site.
 */

define('WPS_TESTS_PLUGIN_DIR', dirname(__DIR__));
define('WPS_YAML_FILE', __DIR__ . '/fixtures/wordpress.yaml');

if (!defined('WP_HOME')) {
    define('WP_HOME', 'http://example.org');
}

$testsDir = getenv('WP_TESTS_DIR') ?: rtrim(sys_get_temp_dir(), '/\\') . '/wordpress-tests-lib';
$polyfillsPath = dirname(__DIR__) . '/vendor/yoast/phpunit-polyfills';

if (!defined('WP_TESTS_PHPUNIT_POLYFILLS_PATH')) {
    define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $polyfillsPath);
}

if (getenv('WP_TESTS_MULTISITE') && !defined('WP_TESTS_MULTISITE')) {
    define('WP_TESTS_MULTISITE', true);
}

if (!is_file($testsDir . '/includes/functions.php')) {
    fwrite(STDERR, "WordPress test suite missing. Run composer test-install with a dedicated test database.\n");
    exit(1);
}

require_once $testsDir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function (): void {
    wp_cache_set('wps_test_book', 'library/{wps_test_genre}', 'rewrite_slug');
    wp_cache_set('wps_test_genre', 'library/genre/{parent}', 'rewrite_slug');
    require_once WPS_TESTS_PLUGIN_DIR . '/wp-steroids.php';
});

require $testsDir . '/includes/bootstrap.php';
