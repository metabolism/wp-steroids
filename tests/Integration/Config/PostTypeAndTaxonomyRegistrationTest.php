<?php

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class PostTypeAndTaxonomyRegistrationTest extends WP_UnitTestCase
{
    public function test_registers_the_configured_public_post_type(): void
    {
        $this->assertTrue(post_type_exists('wps_test_book'));

        $postType = get_post_type_object('wps_test_book');

        $this->assertInstanceOf(WP_Post_Type::class, $postType);
        $this->assertTrue($postType->public);
        $this->assertTrue($postType->has_archive);
        $this->assertSame('Test Books', $postType->labels->name);
        $this->assertSame('Test Book', $postType->labels->singular_name);
        $this->assertSame('dashicons-book', $postType->menu_icon);
    }

    public function test_expands_boolean_post_type_capability_type(): void
    {
        $postType = get_post_type_object('wps_test_book');

        $this->assertSame('wps_test_book', $postType->capability_type);
        $this->assertSame('edit_wps_test_books', $postType->cap->edit_posts);
        $this->assertSame('delete_wps_test_book', $postType->cap->delete_post);
    }

    public function test_skips_post_types_disabled_for_the_current_blog(): void
    {
        $this->assertFalse(post_type_exists('wps_test_unavailable'));
    }

    public function test_registers_the_taxonomy_for_its_configured_post_type(): void
    {
        $taxonomy = get_taxonomy('wps_test_genre');

        $this->assertInstanceOf(WP_Taxonomy::class, $taxonomy);
        $this->assertSame(['wps_test_book'], $taxonomy->object_type);
        $this->assertSame('Test Genres', $taxonomy->labels->name);
        $this->assertSame('manage_wps_test_genres', $taxonomy->cap->manage_terms);
        $this->assertTrue(is_object_in_taxonomy('wps_test_book', 'wps_test_genre'));
    }

    public function test_applies_configured_support_to_an_already_registered_core_type(): void
    {
        $this->assertTrue(post_type_supports('page', 'excerpt'));
    }

    public function test_applies_configured_support_to_the_custom_type(): void
    {
        $this->assertTrue(post_type_supports('wps_test_book', 'excerpt'));
    }
}
