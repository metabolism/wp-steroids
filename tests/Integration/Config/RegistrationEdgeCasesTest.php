<?php

use Dflydev\DotAccessData\Data;
use WPS\Config\PostTypes;
use WPS\Config\Taxonomies;
use WPS\Config\Permalink\Links;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class RegistrationEdgeCasesTest extends WP_UnitTestCase
{
    public function test_normalizes_string_post_type_rewrite_and_query_var_disabled_flags(): void
    {
        global $wp_post_types, $wp_rewrite;
        $originalPostTypes = $wp_post_types;
        $originalRewrite = clone $wp_rewrite;
        $config = $this->config([
            'post_type' => [
                'wps_edge_rewrite' => [
                    'rewrite' => 'edge-books',
                    'has_archive' => false,
                ],
                'wps_edge_no_query' => [
                    'query_var' => false,
                    'has_archive' => false,
                ],
            ],
        ]);

        try {
            $postTypes = $config->get('post_type', []);
            $loaded = false;
            (new PostTypes(new Links(), $postTypes, $loaded))->addPostTypes();
            $rewritten = get_post_type_object('wps_edge_rewrite');
            $noQuery = get_post_type_object('wps_edge_no_query');

            $this->assertSame('edge-books', $rewritten->rewrite['slug']);
            $this->assertFalse($rewritten->rewrite['paged']);
            $this->assertFalse($noQuery->query_var);
            $this->assertFalse($noQuery->show_in_nav_menus);
            $this->assertTrue($noQuery->exclude_from_search);
        } finally {
            $wp_post_types = $originalPostTypes;
            $wp_rewrite = $originalRewrite;
        }
    }

    public function test_non_publicly_queryable_post_type_disables_querying_navigation_and_rewrites(): void
    {
        global $wp_post_types, $wp_rewrite;
        $originalPostTypes = $wp_post_types;
        $originalRewrite = clone $wp_rewrite;
        $config = $this->config([
            'post_type' => [
                'wps_edge_hidden' => [
                    'publicly_queryable' => false,
                    'has_archive' => false,
                ],
            ],
        ]);

        try {
            $postTypes = $config->get('post_type', []);
            $loaded = false;
            (new PostTypes(new Links(), $postTypes, $loaded))->addPostTypes();
            $hidden = get_post_type_object('wps_edge_hidden');

            $this->assertFalse($hidden->publicly_queryable);
            $this->assertFalse($hidden->show_in_nav_menus);
            $this->assertFalse($hidden->query_var);
            $this->assertTrue($hidden->exclude_from_search);
            $this->assertFalse($hidden->rewrite);
        } finally {
            $wp_post_types = $originalPostTypes;
            $wp_rewrite = $originalRewrite;
        }
    }

    public function test_non_publicly_queryable_taxonomy_disables_querying_and_rewrites(): void
    {
        global $wp_taxonomies, $wp_rewrite;
        $originalTaxonomies = $wp_taxonomies;
        $originalRewrite = clone $wp_rewrite;
        $config = $this->config([
            'taxonomy' => [
                'wps_edge_hidden_tax' => [
                    'publicly_queryable' => false,
                    'object_type' => ['post'],
                ],
            ],
        ]);

        try {
            $taxonomies = $config->get('taxonomy', []);
            $loaded = true;
            (new Taxonomies(new Links(), $taxonomies, $loaded))->addTaxonomies();
            $taxonomy = get_taxonomy('wps_edge_hidden_tax');

            $this->assertFalse($taxonomy->publicly_queryable);
            $this->assertFalse($taxonomy->show_in_nav_menus);
            $this->assertFalse($taxonomy->query_var);
            $this->assertFalse($taxonomy->rewrite);
        } finally {
            $wp_taxonomies = $originalTaxonomies;
            $wp_rewrite = $originalRewrite;
        }
    }

    private function config(array $definitions): Data
    {
        return new Data($definitions);
    }
}
