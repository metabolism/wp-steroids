<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Config\Permalink\Links;
use WPS\Support\Config;

class Navigation
{
    public function __construct()
    {
        add_action('wp_before_admin_bar_render', [$this, 'removeCustomizeNode']);
        add_action('admin_bar_menu', [$this, 'configureAdminBar'], 81);

        if (is_admin()) {

            add_action('admin_menu', [$this, 'filterAdminMenu'], 99);
            add_filter('post_row_actions', [$this, 'filterPostRowActions'], 10, 2);
            add_filter('page_row_actions', [$this, 'filterPostRowActions'], 10, 2);
            add_filter('tag_row_actions', [$this, 'filterTermRowActions'], 10, 2);
            add_filter('post_column_taxonomy_links', [$this, 'filterTaxonomyLinks'], 10, 3);
        }
    }

    public function removeCustomizeNode(): void
    {
        global $wp_admin_bar;

        if (is_object($wp_admin_bar) && method_exists($wp_admin_bar, 'remove_menu')) {

            $wp_admin_bar->remove_menu('customize');
        }
    }

    /**
     * @param mixed $wpAdminBar
     */
    public function configureAdminBar($wpAdminBar): void
    {
        if (!is_object($wpAdminBar)) {
            return;
        }

        $this->maybeAddFrontendArchiveEditLinks($wpAdminBar);
        $this->maybeAddAdminArchiveViewLinks($wpAdminBar);

        $wpAdminBar->remove_node('themes');
        $wpAdminBar->remove_node('updates');
        $wpAdminBar->remove_node('wp-logo');

        if (in_array('edit-comments.php', (array) Config::get('remove_menu_page', []), true)) {

            $wpAdminBar->remove_node('comments');
        }
    }

    public function filterAdminMenu(): void
    {
        foreach ((array) Config::get('remove_menu_page', []) as $menu) {

            if (is_string($menu) && $menu !== '') {
                remove_menu_page($menu);
            }
        }

        foreach ((array) Config::get('remove_submenu_page', []) as $menu => $submenu) {

            if (is_array($submenu) && !empty($submenu)) {

                $parentSlug = (string) array_key_first($submenu);
                $submenuSlug = (string) reset($submenu);
                remove_submenu_page($parentSlug, $submenuSlug);

            } elseif (is_string($submenu)) {

                remove_submenu_page((string) $menu, $submenu);
            }
        }

        if (!current_user_can('administrator')) {
            remove_submenu_page('themes.php', 'themes.php');
        }

        if (WP_HEADLESS && !WP_URL_MAPPING) {

            remove_submenu_page('options-general.php', 'options-reading.php');
            remove_submenu_page('options-general.php', 'options-permalink.php');
        }

        global $submenu;

        if (isset($submenu['themes.php']) && is_array($submenu['themes.php'])) {

            foreach ($submenu['themes.php'] as $index => $menuItem) {

                if (is_array($menuItem) && in_array('customize', $menuItem, true)) {
                    unset($submenu['themes.php'][$index]);
                }
            }

            if (empty($submenu['themes.php'])) {
                remove_menu_page('themes.php');
            }
        }
    }

    /**
     * @param mixed $actions
     * @param mixed $post
     * @return mixed
     */
    public function filterPostRowActions($actions, $post)
    {
        if (!is_array($actions)) {
            return $actions;
        }

        $postType = get_post_type($post);
        $postTypeObject = $postType ? get_post_type_object($postType) : null;

        if ($postTypeObject && !$postTypeObject->query_var && !$postTypeObject->_builtin) {
            unset($actions['view']);
        }

        return $actions;
    }

    /**
     * @param mixed $actions
     * @param mixed $term
     * @return mixed
     */
    public function filterTermRowActions($actions, $term)
    {
        if (!is_array($actions) || !is_object($term) || !isset($term->taxonomy)) {
            return $actions;
        }

        if (isset($actions['view']) && !$this->canViewTaxonomy(get_taxonomy((string) $term->taxonomy))) {
            unset($actions['view']);
        }

        return $actions;
    }

    /**
     * @param mixed $termLinks
     * @param mixed $taxonomy
     * @param mixed $terms
     * @return mixed
     */
    public function filterTaxonomyLinks($termLinks, $taxonomy, $terms)
    {
        if (!is_array($termLinks)) {
            return $termLinks;
        }

        $count = count($termLinks);

        if ($count > 2) {

            $fullList = wp_strip_all_tags(implode(', ', $termLinks));
            $remaining = $count - 2;

            $termLinks = array_slice($termLinks, -2);
            $termLinks[] = sprintf(
                '<span class="taxonomy-more" title="%s">%s %d %s…</span>',
                esc_attr($fullList),
                esc_html__('and'),
                $remaining,
                esc_html__('more')
            );
        }

        return $termLinks;
    }

    /**
     * @param mixed $taxonomy
     */
    public function canViewTaxonomy($taxonomy): bool
    {
        if (!is_object($taxonomy)) {
            return false;
        }

        $postTypes = is_array($taxonomy->object_type ?? null) ? $taxonomy->object_type : [];
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $current = $screen->post_type ?? ($_POST['post_type'] ?? null);

        if (is_string($current) && in_array($current, $postTypes, true)) {
            $postTypes = [$current];
        }

        foreach ($postTypes as $postType) {

            $postType = (string) $postType;

            if ($postType === 'post') {
                return true;
            }

            $postTypeObject = get_post_type_object($postType);

            if ($postTypeObject && !empty($postTypeObject->has_archive)) {
                return true;
            }
        }

        return false;
    }

    private function maybeAddFrontendArchiveEditLinks(object $wpAdminBar): void
    {
        if (is_admin()) {
            return;
        }

        $object = get_queried_object();

        if (is_post_type_archive() && is_object($object) && current_user_can($object->cap->edit_posts ?? 'edit_posts')) {

            $wpAdminBar->add_node([
                'id'    => 'edit',
                'title' => __t($object->labels->edit_items ?? 'Edit items'),
                'href'  => get_admin_url(null, '/edit.php?post_type=' . $object->name),
                'meta'  => ['class' => 'ab-item']
            ]);
        }

        $taxonomyListing = get_query_var('taxonomy_listing');

        if (is_string($taxonomyListing) && $taxonomyListing !== '') {

            $taxObject = get_taxonomy($taxonomyListing);

            if ($taxObject && current_user_can($taxObject->cap->edit_terms ?? 'edit_terms')) {

                $wpAdminBar->add_node([
                    'id'    => 'edit',
                    'title' => __t($taxObject->labels->edit_items ?? 'Edit items'),
                    'href'  => get_admin_url(null, '/edit-tags.php?taxonomy=' . $taxObject->name),
                    'meta'  => ['class' => 'ab-item']
                ]);
            }
        }
    }

    private function maybeAddAdminArchiveViewLinks(object $wpAdminBar): void
    {
        if (!is_admin()) {
            return;
        }

        global $pagenow;

        $postTypeParam = isset($_GET['post_type']) ? sanitize_key((string) wp_unslash($_GET['post_type'])) : '';
        $pageParam = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';

        if ($pagenow === 'edit.php' && $postTypeParam !== '' && $pageParam === 'options_' . $postTypeParam) {

            $object = get_post_type_object($postTypeParam);

            if ($object && ($object->has_archive ?? false)) {

                $wpAdminBar->add_node([
                    'id'    => 'archive',
                    'title' => __t($object->labels->view_items ?? 'View items'),
                    'href'  => get_post_type_archive_link($postTypeParam),
                    'meta'  => ['class' => 'ab-item']
                ]);
            }
        }

        if (in_array($pagenow, ['edit-tags.php', 'term.php'], true)) {

            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            $taxonomy = (string) ($screen->taxonomy ?? '');
            $object = $taxonomy !== '' ? get_taxonomy($taxonomy) : false;

            if (!$this->canViewTaxonomy($object)) {

                $wpAdminBar->remove_node('view');

            } elseif ($pagenow === 'edit-tags.php' && is_object($object) && !empty($object->has_archive)) {

                $wpAdminBar->add_node([
                    'id'    => 'archive',
                    'title' => __t($object->labels->view_items ?? 'View items'),
                    'href'  => Links::getTaxonomyArchiveLink($taxonomy),
                    'meta'  => ['class' => 'ab-item']
                ]);
            }
        }
    }
}
