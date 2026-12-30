<?php

use WPS\Config\Permalink\Links;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class RewriteRulesTest extends WP_UnitTestCase
{
    public function test_adds_post_type_rule_for_taxonomy_placeholder(): void
    {
        global $wp_rewrite;

        $this->assertArrayHasKey('^library/[^/]+/([^/]+)/?$', $wp_rewrite->extra_rules_top);
        $this->assertSame(
            'index.php?wps_test_book=$matches[1]',
            $wp_rewrite->extra_rules_top['^library/[^/]+/([^/]+)/?$']
        );
    }

    public function test_adds_taxonomy_rules_with_and_without_parent(): void
    {
        global $wp_rewrite;

        $this->assertArrayHasKey('^library/genre/[^/]+/([^/]+)/?$', $wp_rewrite->extra_rules_top);
        $this->assertArrayHasKey('^library/genre/([^/]+)/?$', $wp_rewrite->extra_rules_top);
        $this->assertSame(
            'index.php?wps_test_genre=$matches[1]',
            $wp_rewrite->extra_rules_top['^library/genre/([^/]+)/?$']
        );
    }

    public function test_removes_parent_placeholder_for_a_root_term_permalink(): void
    {
        $link = (new Links())->updateTermPermalink(
            '/library/{parent}/genre/fiction/',
            (object) ['parent' => 0, 'taxonomy' => 'wps_test_genre']
        );

        $this->assertSame('/library/genre/fiction/', $link);
    }

    public function test_fills_post_permalink_taxonomy_placeholder_from_assigned_term(): void
    {
        $termId = self::factory()->term->create([
            'taxonomy' => 'wps_test_genre',
            'slug' => 'fiction',
        ]);
        $postId = self::factory()->post->create([
            'post_type' => 'wps_test_book',
            'post_status' => 'publish',
            'post_name' => 'sample-book',
        ]);
        wp_set_object_terms($postId, [$termId], 'wps_test_genre');

        $post = get_post($postId);
        $permalink = apply_filters(
            'post_type_link',
            'http://example.org/library/{wps_test_genre}/sample-book/',
            $post
        );

        $this->assertSame('http://example.org/library/fiction/sample-book/', $permalink);
    }
}
