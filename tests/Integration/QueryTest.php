<?php

/**
 * @group wp-steroids
 */
class QueryTest extends WP_UnitTestCase
{
    public function test_maps_custom_taxonomy_selectors_to_get_terms_arguments(): void
    {
        $query = (new ReflectionClass(\WPS\Query\Filters::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            ['taxonomy' => 'wps_test_genre', 'post_types' => ['wps_test_book']],
            $query->get_terms_args(
                ['taxonomy' => ['post_type' => 'wps_test_book', 'taxonomy' => 'wps_test_genre']],
                ['wps_test_genre']
            )
        );
    }

    public function test_preserves_an_explicit_post_types_list(): void
    {
        $query = (new ReflectionClass(\WPS\Query\Filters::class))->newInstanceWithoutConstructor();
        $args = ['taxonomy' => ['post_type' => 'wps_test_book', 'post_types' => ['wps_test_book', 'page']]];

        $this->assertSame(
            ['taxonomy' => $args['taxonomy'], 'post_types' => ['wps_test_book', 'page']],
            $query->get_terms_args($args, ['wps_test_genre'])
        );
    }

    public function test_leaves_unrelated_term_arguments_unchanged(): void
    {
        $query = (new ReflectionClass(\WPS\Query\Filters::class))->newInstanceWithoutConstructor();
        $args = ['taxonomy' => ['category'], 'hide_empty' => false];

        $this->assertSame($args, $query->get_terms_args($args, ['category']));
    }
}
