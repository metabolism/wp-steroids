<?php

use WPS\Config\QueryFilters;
use WPS\Config\Permalink\Links;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class PermalinkFilterEdgeCasesTest extends WP_UnitTestCase
{
    public function test_post_permalink_uses_default_segment_when_the_post_has_no_matching_term(): void
    {
        $postId = self::factory()->post->create([
            'post_type' => 'wps_test_book',
            'post_status' => 'publish',
        ]);
        $links = new Links();

        $this->assertSame(
            'https://example.org/library/default/untagged/',
            $links->updatePostTypePermalink(
                'https://example.org/library/{wps_test_genre}/untagged/',
                get_post($postId)
            )
        );
    }

    public function test_post_permalink_is_unchanged_for_invalid_inputs_and_null_for_unviewable_types(): void
    {
        $links = new Links();

        $this->assertSame('', $links->updatePostTypePermalink('', null));
        $this->assertSame('permalink', $links->updatePostTypePermalink('permalink', null));
        $this->assertNull(
            $links->updatePostTypePermalink('https://example.org/attachment/file.jpg', (object) [
                'ID' => 1,
                'post_type' => 'wps_unknown_type',
            ])
        );
    }

    public function test_child_term_permalink_replaces_parent_placeholder_with_parent_slug(): void
    {
        $parentId = self::factory()->term->create([
            'taxonomy' => 'wps_test_genre',
            'slug' => 'literature',
        ]);
        $childId = self::factory()->term->create([
            'taxonomy' => 'wps_test_genre',
            'slug' => 'fiction',
            'parent' => $parentId,
        ]);
        $term = get_term($childId, 'wps_test_genre');

        $this->assertSame(
            'https://example.org/library/literature/genre/fiction/',
            (new Links())->updateTermPermalink(
                'https://example.org/library/{parent}/genre/fiction/',
                $term
            )
        );
    }

    public function test_term_permalink_is_unchanged_for_non_object_input(): void
    {
        $this->assertSame('term-link', (new Links())->updateTermPermalink('term-link', null));
    }

    public function test_viewability_and_custom_query_var_helpers_preserve_existing_values(): void
    {
        $this->assertTrue(QueryFilters::isPostTypeViewable(true, (object) ['query_var' => 'book', '_builtin' => false]));
        $this->assertTrue(QueryFilters::isPostTypeViewable(true, (object) ['query_var' => false, '_builtin' => true]));
        $this->assertFalse(QueryFilters::isPostTypeViewable(true, (object) ['query_var' => false, '_builtin' => false]));
        $this->assertFalse(QueryFilters::isPostTypeViewable(false, (object) ['query_var' => 'book', '_builtin' => true]));
        $this->assertSame(['existing', 'taxonomy_listing'], QueryFilters::addTaxonomyListing(['existing']));
    }

    public function test_archive_filter_leaves_link_untouched_when_the_request_is_not_switched(): void
    {
        $this->assertSame(
            'https://example.org/library',
            (new Links())->updatePostTypeArchivePermalink('https://example.org/library', 'wps_test_book')
        );
    }
}
