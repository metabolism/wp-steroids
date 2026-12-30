<?php

use WPS\Admin\ClassicEditor;
use WPS\Admin\Navigation;
use WPS\Query\Filters;
use WPS\Security\Hardening;
use WPS\Security\UploadPermissions;
use WPS\Support\Config;

/**
 * @group wp-steroids
 */
class SecurityAndAdminRefactorTest extends WP_UnitTestCase
{
    public function test_hardening_sanitizes_encoded_octets_and_collapses_hyphens_in_slugs(): void
    {
        $hardening = (new ReflectionClass(Hardening::class))->newInstanceWithoutConstructor();

        $this->assertSame('hello-world', $hardening->sanitizeTitle('hello%20%20world'));
        $this->assertSame('cafe-creme', $hardening->sanitizeTitle('%c3--cafe---creme--'));
    }

    public function test_hardening_forces_https_except_on_local_domains(): void
    {
        $hardening = (new ReflectionClass(Hardening::class))->newInstanceWithoutConstructor();

        $this->assertSame('https://example.com', $hardening->forceHttpsOrigin('http://example.com'));
        $this->assertSame('http://project.local', $hardening->forceHttpsOrigin('http://project.local'));
        $this->assertSame('http://localhost:3000', $hardening->forceHttpsOrigin('http://localhost:3000'));
    }

    public function test_upload_permissions_cleans_dimension_suffixes_and_special_characters_safely(): void
    {
        $permissions = new UploadPermissions();

        $cleaned = $permissions->cleanFilename(['name' => 'Große·Datei-1920x1080.JPG']);
        $this->assertSame('grosse-datei.jpg', $cleaned['name']);

        $noFalseMatch = $permissions->cleanFilename(['name' => 'reportXpdf.pdf']);
        $this->assertSame('reportxpdf.pdf', $noFalseMatch['name']);
    }

    public function test_classic_editor_applies_configured_mce_css_and_buttons_or_defaults(): void
    {
        Config::with([
            'mce' => [
                'css'     => '/assets/editor.css',
                'buttons' => ['bold', 'italic', 'link']
            ]
        ], function () {
            $configured = new ClassicEditor();
            $this->assertSame('base.css,/assets/editor.css', $configured->filterCss('base.css'));
            $this->assertSame('/assets/editor.css', $configured->filterCss(''));
            $this->assertSame(['bold', 'italic', 'link'], $configured->filterButtons([]));
        });

        Config::with([], function () {
            $defaults = new ClassicEditor();
            $this->assertContains('formatselect', $defaults->filterButtons([]));
            $this->assertSame('named', $defaults->filterBeforeInit([])['entity_encoding']);
        });
    }

    public function test_admin_navigation_truncates_taxonomy_column_links_above_two_items(): void
    {
        $navigation = (new ReflectionClass(Navigation::class))->newInstanceWithoutConstructor();
        $links = ['<a>News</a>', '<a>Tech</a>', '<a>Design</a>', '<a>Culture</a>'];

        $filtered = $navigation->filterTaxonomyLinks($links, 'category', []);

        $this->assertCount(3, $filtered);
        $this->assertSame('<a>Design</a>', $filtered[0]);
        $this->assertSame('<a>Culture</a>', $filtered[1]);
        $this->assertStringContainsString('taxonomy-more', $filtered[2]);
        $this->assertStringContainsString('2', $filtered[2]);
    }

    public function test_sticky_posts_orderby_sanitizes_option_ids_to_positive_integers(): void
    {
        $originalSticky = get_option('sticky_posts', null);
        $filters = (new ReflectionClass(Filters::class))->newInstanceWithoutConstructor();

        try {
            update_option('sticky_posts', [12, '34', 'invalid', 0, -5]);
            $sql = $filters->add_sticky_posts('wp_posts.post_date DESC');

            $this->assertStringContainsString('IN (12,34)', $sql);
            $this->assertStringEndsWith('wp_posts.post_date DESC', $sql);
        } finally {
            if ($originalSticky === null) {
                delete_option('sticky_posts');
            } else {
                update_option('sticky_posts', $originalSticky);
            }
        }
    }
}
