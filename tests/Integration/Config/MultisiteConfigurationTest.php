<?php

use WPS\Config\Configuration;
use WPS\Config\Permalink\Links;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 * @group ms-required
 */
class MultisiteConfigurationTest extends WP_UnitTestCase
{
    public function test_content_types_are_enabled_or_disabled_for_the_current_blog(): void
    {
        if (!is_multisite()) {
            $this->markTestSkipped('This characterization requires the multisite WordPress test installation.');
        }

        $config = $this->configWithFixtureDefinitions();
        $mainBlogId = get_current_blog_id();
        $blogId = self::factory()->blog->create();
        if (get_current_blog_id() !== $mainBlogId) {
            restore_current_blog();
        }

        global $wp_post_types, $wp_taxonomies, $wp_rewrite;
        $originalPostTypes = $wp_post_types;
        $originalTaxonomies = $wp_taxonomies;
        $originalRewrite = clone $wp_rewrite;
        unset($wp_post_types['wps_primary'], $wp_post_types['wps_secondary'], $wp_taxonomies['wps_test_genre']);

        try {
            $config->configureContentType();
            $this->assertArrayHasKey('wps_primary', $wp_post_types);
            $this->assertArrayNotHasKey('wps_secondary', $wp_post_types);

            switch_to_blog($blogId);
            $wp_post_types = [];
            $wp_taxonomies = [];
            $config->configureContentType();

            $this->assertArrayNotHasKey('wps_primary', $wp_post_types);
            $this->assertArrayHasKey('wps_secondary', $wp_post_types);
            $this->assertArrayHasKey('wps_test_genre', $wp_taxonomies);
        } finally {
            if (ms_is_switched()) {
                restore_current_blog();
            }
            $wp_post_types = $originalPostTypes;
            $wp_taxonomies = $originalTaxonomies;
            $wp_rewrite = $originalRewrite;
            $this->deleteBlogWithoutConfigCacheHook($blogId);
        }
    }

    public function test_archive_base_is_resolved_for_the_current_blog(): void
    {
        if (!is_multisite()) {
            $this->markTestSkipped('This characterization requires the multisite WordPress test installation.');
        }

        $config = (new ReflectionClass(Configuration::class))->newInstanceWithoutConstructor();
        $mainBlogId = get_current_blog_id();
        $blogId = self::factory()->blog->create();
        if (get_current_blog_id() !== $mainBlogId) {
            restore_current_blog();
        }
        $optionName = 'wps_test_book_rewrite_archive';
        $originalMain = get_option($optionName, '__missing__');
        update_option($optionName, 'main-library');
        $originalSubsite = '__missing__';

        try {
            switch_to_blog($blogId);
            $originalSubsite = get_option($optionName, '__missing__');
            update_option($optionName, 'branch-library');

            $this->assertSame(
                'http://example.org/branch-library',
                (new Links())->updatePostTypeArchivePermalink('http://example.org/main-library', 'wps_test_book')
            );

            restore_current_blog();
            $this->assertSame(
                'http://example.org/main-library',
                (new Links())->updatePostTypeArchivePermalink('http://example.org/main-library', 'wps_test_book')
            );
        } finally {
            if (ms_is_switched()) {
                restore_current_blog();
            }
            $this->restoreOption($optionName, $originalMain);
            switch_to_blog($blogId);
            $this->restoreOption($optionName, $originalSubsite);
            restore_current_blog();
            $this->deleteBlogWithoutConfigCacheHook($blogId);
        }
    }

    private function configWithFixtureDefinitions(): Configuration
    {
        $reflection = new ReflectionClass(Configuration::class);
        $config = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'registered_post_types' => \WPS\Support\Config::get('post_type', []),
            'registered_taxonomies' => \WPS\Support\Config::get('taxonomy', []),
        ] as $property => $value) {
            (new ReflectionProperty(Configuration::class, $property))->setValue($config, $value);
        }

        return $config;
    }

    private function restoreOption(string $name, $value): void
    {
        if ($value === '__missing__') {
            delete_option($name);
            return;
        }

        update_option($name, $value);
    }

    private function deleteBlogWithoutConfigCacheHook(int $blogId): void
    {
        global $wp_filter;
        $callbacks = $wp_filter['clean_site_cache']->callbacks ?? [];
        $removed = [];
        foreach ($callbacks as $priority => $entries) {
            foreach ($entries as $entry) {
                $callback = $entry['function'];
                if (is_array($callback) && $callback[0] instanceof Configuration) {
                    remove_action('clean_site_cache', $callback, $priority);
                    $removed[] = [$callback, $priority, $entry['accepted_args']];
                }
            }
        }

        wpmu_delete_blog($blogId, true);
        foreach ($removed as [$callback, $priority, $acceptedArgs]) {
            add_action('clean_site_cache', $callback, $priority, $acceptedArgs);
        }
    }
}
