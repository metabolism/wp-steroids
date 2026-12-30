<?php

declare(strict_types=1);

namespace WPS\Admin;

class StickyPosts
{
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('add_meta_boxes', [$this, 'registerBlockEditorMetaBox']);
        add_action('post_submitbox_misc_actions', [$this, 'renderClassicSubmitboxField']);
    }

    /**
     * @param mixed $postType
     */
    public function registerBlockEditorMetaBox($postType): void
    {
        $postType = (string) $postType;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if (!$screen || !$screen->is_block_editor() || !current_user_can('edit_others_posts') || !post_type_supports($postType, 'sticky')) {
            return;
        }

        add_meta_box('wps_settings', __('Settings'), static function ($post) {

            $postId = is_object($post) && isset($post->ID) ? (int) $post->ID : 0;
            $checked = checked(is_sticky($postId), true, false);

            printf(
                '<div id="sticky-span" style="margin-left:0"><input id="sticky" name="sticky" type="checkbox" value="sticky" %s /> <label for="sticky" class="selectit">%s</label><br /></div>',
                $checked,
                esc_html__('Make this post sticky')
            );

        }, null, 'side', 'high');
    }

    /**
     * @param mixed $post
     */
    public function renderClassicSubmitboxField($post): void
    {
        if (!is_object($post) || !isset($post->post_type, $post->ID)) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if (($screen && $screen->is_block_editor()) || !current_user_can('edit_others_posts') || !post_type_supports((string) $post->post_type, 'sticky')) {
            return;
        }

        $checked = checked(is_sticky((int) $post->ID), true, false);

        printf(
            '<div class="misc-pub-section misc-pub-section-sticky"><input id="sticky" name="sticky" type="checkbox" value="sticky" %s /> <label for="sticky" class="selectit">%s</label><br /></div>',
            $checked,
            esc_html__('Make this post sticky')
        );
    }
}
