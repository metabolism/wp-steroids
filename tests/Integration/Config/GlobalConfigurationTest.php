<?php

use WPS\Support\Names;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class GlobalConfigurationTest extends WP_UnitTestCase
{
    public function test_applies_configured_jpeg_editor_quality(): void
    {
        $this->assertSame(83, apply_filters('wp_editor_set_quality', 75, 'image/jpeg'));
    }

    public function test_maps_thumbnail_alias_to_post_thumbnails_theme_support(): void
    {
        $this->assertTrue(current_theme_supports('post-thumbnails'));
    }

    public function test_disables_custom_colors_and_core_block_patterns_by_default(): void
    {
        $this->assertTrue(current_theme_supports('disable-custom-colors'));
        $this->assertFalse(current_theme_supports('core-block-patterns'));
    }

    public function test_registers_configured_sidebar(): void
    {
        global $wp_registered_sidebars;

        $this->assertArrayHasKey('wps_test_sidebar', $wp_registered_sidebars);
        $this->assertSame('WP Steroids test sidebar', $wp_registered_sidebars['wps_test_sidebar']['name']);
    }

    public function test_exposes_taxonomy_listing_query_var(): void
    {
        $this->assertContains('taxonomy_listing', apply_filters('query_vars', []));
    }

    public function test_pluralizes_names_and_preserves_existing_plural_endings(): void
    {
        $this->assertSame('categories', Names::plural('category'));
        $this->assertSame('news', Names::plural('news'));
        $this->assertSame('all_news', Names::plural('news', false));
    }
}
