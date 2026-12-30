<?php

use Dflydev\DotAccessData\Data;
use WPS\Support\Config;

/**
 * @group wp-steroids
 */
class PluginBootstrapTest extends WP_UnitTestCase
{
    public function test_defines_plugin_constants_on_boot(): void
    {
        $this->assertSame('1.6.0', WPS_VERSION);
        $this->assertDirectoryExists(WPS_PATH);
        $this->assertFalse(WP_HEADLESS);
        $this->assertFalse(WP_URL_MAPPING);
    }

    public function test_loads_configuration_into_registry_and_helper(): void
    {
        $this->assertInstanceOf(Data::class, Config::instance());
        $this->assertSame(Config::instance(), wps_config());
        $this->assertSame('Test Books', wps_config('post_type.wps_test_book.labels.name'));
    }
}
