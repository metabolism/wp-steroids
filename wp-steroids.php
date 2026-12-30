<?php
/**
 * Plugin Name: WordPress on Steroids
 * Description: Configure WordPress using yml and add amazing features
 * Version: 2.0.0
 * Author: Metabolism
 */

declare(strict_types=1);

use WPS\Kernel;

if (!defined('ABSPATH') || (defined('WP_INSTALLING') && WP_INSTALLING) || !defined('WPINC')) {
    return;
}

if (!defined('WPS_YAML_FILE')) {
    die('WPS_YAML_FILE is not defined');
}

defined('WPS_YAML_TRANSLATION_FILES') || define('WPS_YAML_TRANSLATION_FILES', WP_LANG_DIR);
defined('WPS_PATH') || define('WPS_PATH', __DIR__);
defined('WPS_PLUGIN_URL') || define('WPS_PLUGIN_URL', plugin_dir_url(__FILE__));
defined('WPS_VERSION') || define('WPS_VERSION', '2.0.0');

require_once __DIR__ . '/includes/vendor/autoload.php';

$kernel = new Kernel(WPS_PATH, WPS_YAML_FILE);
$kernel->boot();
