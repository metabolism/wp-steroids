<?php

use WPS\Config\Permalink\Settings;
use WPS\Config\Permalink\Structure;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class PermalinkOptionsTest extends WP_UnitTestCase
{
    private const MISSING_OPTION = '__wps_config_permalink_option_missing__';

    public function test_saves_sanitized_page_search_post_type_and_taxonomy_bases(): void
    {
                $optionNames = [
            'page_rewrite_slug',
            'search_rewrite_slug',
            'wps_test_book_rewrite_slug',
            'wps_test_book_rewrite_archive',
            'wps_test_genre_rewrite_slug',
            'wps_test_genre_rewrite_archive',
            'rewrite_rules',
        ];
        $originalOptions = $this->snapshotOptions($optionNames);

        global $wp_rewrite, $wp_settings_fields, $wp_settings_sections;
        $originalRewrite = clone $wp_rewrite;
        $hadSettingsFields = isset($wp_settings_fields['permalink']);
        $originalSettingsFields = $wp_settings_fields['permalink'] ?? null;
        $hadSettingsSections = isset($wp_settings_sections['permalink']);
        $originalSettingsSections = $wp_settings_sections['permalink'] ?? null;
        $originalPost = $_POST;
        $originalRequest = $_REQUEST;
        $resetCacheCalls = 0;
        $resetCacheCallback = static function () use (&$resetCacheCalls): void {
            ++$resetCacheCalls;
        };

        add_action('reset_cache', $resetCacheCallback);
        $_POST = [
            '_wpnonce' => wp_create_nonce('update-permalink'),
            'page_rewrite_slug' => 'page/%year%/%postname%',
            'search_rewrite_slug' => 'find articles',
            'wps_test_book_rewrite_slug' => 'library/%wps_test_genre%',
            'wps_test_book_rewrite_archive' => 'books and media',
            'wps_test_genre_rewrite_slug' => 'genre/%parent%',
            'wps_test_genre_rewrite_archive' => 'genres & topics',
        ];
        $_REQUEST = $_POST;

        try {
            $this->settings()->LoadPermalinks();

            $this->assertSame('page/%year%/%postname%', get_option('page_rewrite_slug'));
            $this->assertSame('find-articles', get_option('search_rewrite_slug'));
            $this->assertSame('library/%wps_test_genre%', get_option('wps_test_book_rewrite_slug'));
            $this->assertSame('books-and-media', get_option('wps_test_book_rewrite_archive'));
            $this->assertSame('genre/%parent%', get_option('wps_test_genre_rewrite_slug'));
            $this->assertSame('genres-topics', get_option('wps_test_genre_rewrite_archive'));
            $this->assertSame(1, $resetCacheCalls);
            $this->assertArrayHasKey('page_rewrite_slug', $wp_settings_fields['permalink']['page_rewrite']);
            $this->assertArrayHasKey('search_rewrite_slug', $wp_settings_fields['permalink']['search_rewrite']);
            $this->assertArrayHasKey('wps_test_book_rewrite_slug', $wp_settings_fields['permalink']['custom_post_type_rewrite']);
            $this->assertArrayHasKey('wps_test_genre_rewrite_slug', $wp_settings_fields['permalink']['custom_taxonomy_rewrite']);
            $this->assertArrayHasKey('wps_test_genre_rewrite_archive', $wp_settings_fields['permalink']['custom_taxonomy_rewrite']);
        } finally {
            remove_action('reset_cache', $resetCacheCallback);
            remove_action('wp_loaded', [$wp_rewrite, 'flush_rules']);
            $_POST = $originalPost;
            $_REQUEST = $originalRequest;
            $wp_rewrite = $originalRewrite;

            if ($hadSettingsFields) {
                $wp_settings_fields['permalink'] = $originalSettingsFields;
            } else {
                unset($wp_settings_fields['permalink']);
            }
            if ($hadSettingsSections) {
                $wp_settings_sections['permalink'] = $originalSettingsSections;
            } else {
                unset($wp_settings_sections['permalink']);
            }

            $this->restoreOptions($originalOptions);
        }
    }

    public function test_empty_submitted_fields_do_not_clear_saved_bases_or_trigger_cache_reset(): void
    {
                $optionNames = ['page_rewrite_slug', 'search_rewrite_slug', 'wps_test_book_rewrite_slug'];
        $originalOptions = $this->snapshotOptions($optionNames);
        foreach ($optionNames as $optionName) {
            update_option($optionName, 'existing-base');
        }

        $originalPost = $_POST;
        $originalRequest = $_REQUEST;
        $resetCacheCalls = 0;
        $resetCacheCallback = static function () use (&$resetCacheCalls): void {
            ++$resetCacheCalls;
        };
        add_action('reset_cache', $resetCacheCallback);
        $_POST = [
            '_wpnonce' => wp_create_nonce('update-permalink'),
            'page_rewrite_slug' => '',
            'search_rewrite_slug' => '',
            'wps_test_book_rewrite_slug' => '',
        ];
        $_REQUEST = $_POST;

        try {
            $this->settings()->LoadPermalinks();

            foreach ($optionNames as $optionName) {
                $this->assertSame('existing-base', get_option($optionName));
            }
            $this->assertSame(0, $resetCacheCalls);
        } finally {
            remove_action('reset_cache', $resetCacheCallback);
            $_POST = $originalPost;
            $_REQUEST = $originalRequest;
            $this->restoreOptions($originalOptions);
        }
    }

    public function test_applies_saved_page_base_to_wordpress_page_structure(): void
    {
                $originalOptions = $this->snapshotOptions(['page_rewrite_slug']);

        global $wp_rewrite;
        $originalRewrite = clone $wp_rewrite;

        try {
            update_option('page_rewrite_slug', 'articles');
            $originalPageStructure = $wp_rewrite->get_page_permastruct();

            (new Structure())->updatePageStructure();

            $this->assertSame('articles/' . $originalPageStructure, $wp_rewrite->page_structure);
        } finally {
            $wp_rewrite = $originalRewrite;
            $this->restoreOptions($originalOptions);
        }
    }

    public function test_applies_saved_page_base_and_adjusts_page_pagination_bases(): void
    {
                $originalOptions = $this->snapshotOptions(['page_rewrite_slug']);

        global $wp_rewrite;
        $originalRewrite = clone $wp_rewrite;

        try {
            update_option('page_rewrite_slug', 'page');
            (new Structure())->updatePageStructure();

            $this->assertSame('paged', $wp_rewrite->pagination_base);
            $this->assertSame('comment-paged', $wp_rewrite->comments_pagination_base);
        } finally {
            $wp_rewrite = $originalRewrite;
            $this->restoreOptions($originalOptions);
        }
    }

    public function test_applies_saved_search_base_and_restores_the_original_when_empty(): void
    {
                $originalOptions = $this->snapshotOptions(['search_rewrite_slug']);

        global $wp_rewrite, $wp_search_base;
        $originalRewrite = clone $wp_rewrite;
        $hadSearchBase = array_key_exists('wp_search_base', $GLOBALS);
        $originalSearchBase = $wp_search_base ?? null;

        try {
            $wp_search_base = 'search';
            update_option('search_rewrite_slug', 'find');
            $wp_rewrite->search_structure = 'old-structure';
            (new Structure())->updateSearchStructure();

            $this->assertSame('find', $wp_rewrite->search_base);
            $this->assertFalse(isset($wp_rewrite->search_structure));

            update_option('search_rewrite_slug', '');
            (new Structure())->updateSearchStructure();
            $this->assertSame('search', $wp_rewrite->search_base);
        } finally {
            $wp_rewrite = $originalRewrite;
            if ($hadSearchBase) {
                $wp_search_base = $originalSearchBase;
            } else {
                unset($GLOBALS['wp_search_base']);
            }
            $this->restoreOptions($originalOptions);
        }
    }

    private function settings(): Settings
    {
        return new Settings(\WPS\Support\Config::get('post_type', []), \WPS\Support\Config::get('taxonomy', []));
    }

    private function snapshotOptions(array $names): array
    {
        $options = [];

        foreach ($names as $name) {
            $options[$name] = get_option($name, self::MISSING_OPTION);
        }

        return $options;
    }

    private function restoreOptions(array $options): void
    {
        foreach ($options as $name => $value) {
            if ($value === self::MISSING_OPTION) {
                delete_option($name);
                continue;
            }

            update_option($name, $value);
        }
    }
}
