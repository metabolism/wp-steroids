<?php

/**
 * @group wp-steroids
 */
class TitleTest extends WP_UnitTestCase
{
    public function test_preserves_the_title_outside_search_requests(): void
    {
        global $wp_query;
        $originalQuery = $wp_query;

        try {
            $wp_query = new WP_Query();

            $this->assertSame('Original title', apply_filters('wp_title', 'Original title'));
        } finally {
            $wp_query = $originalQuery;
        }
    }

    public function test_formats_search_title_after_stripping_html_from_the_query(): void
    {
        global $wp_query;
        $originalQuery = $wp_query;

        try {
            $wp_query = new WP_Query();
            $wp_query->is_search = true;
            $wp_query->query_vars['s'] = 'needle <em>term</em>';

            $expected = sprintf(__('Search Results for &#8220;%s&#8221;'), 'needle term');
            $this->assertSame($expected, apply_filters('wp_title', 'Original title'));
        } finally {
            $wp_query = $originalQuery;
        }
    }
}
