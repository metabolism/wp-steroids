<?php

declare(strict_types=1);

namespace WPS\Navigation;

use WPS\Config\Permalink\Links;
use WPS\Support\Config;

class Menus
{

    public function __construct()
    {

        add_action('init', [$this, 'addMenus']);
        add_action('wp_update_nav_menu_item', [$this, 'updateNavMenuItem'], 10, 2);
        add_action('admin_head-nav-menus.php', [$this, 'addColumn']);
        add_action('wp_nav_menu_item_custom_fields', [$this, 'addCustomFields'], 9, 2);
    }

    public function addMenus(): void
    {
        $menuPath = Config::get('menu.register', false) ? 'menu.register' : 'menu';

        foreach ((array) Config::get($menuPath, []) as $location => $args) {
            $normalizedLocation = str_replace('-', '_', sanitize_title((string) $location));
            $label = is_array($args)
                ? (string) ($args['title'] ?? $normalizedLocation)
                : (string) $args;

            register_nav_menu($normalizedLocation, (string) __t($label));
        }
    }

    public function addColumnForm(): void
    {
        global $_nav_menu_placeholder;
        $_nav_menu_placeholder = (0 > $_nav_menu_placeholder) ? (int) $_nav_menu_placeholder - 1 : -1;
        $placeholder = (int) $_nav_menu_placeholder;
        ?>
        <div class="columndiv">
            <input type="hidden" value="column" name="menu-item[<?= esc_attr((string) $placeholder) ?>][menu-item-type]" />
            <input class="url-columndiv" name="menu-item[<?= esc_attr((string) $placeholder) ?>][menu-item-url]" type="hidden" value="#column"/>
            <input class="title-columndiv" name="menu-item[<?= esc_attr((string) $placeholder) ?>][menu-item-title]" type="hidden" value="<?= esc_attr__('Column') ?>"/>
            <p class="button-controls wp-clearfix">
                <span class="add-to-menu">
                    <input id="submit-columndiv" name="add-custom-menu-item" type="submit" class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu'); ?>"/>
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }

    public function addPostArchiveForm(): void
    {
        global $_nav_menu_placeholder;
        $postTypes = get_post_types(['has_archive' => true], 'object');
        $items = [];
        $args = ['walker' => new \Walker_Nav_Menu_Checklist(false)];

        foreach ($postTypes as $postType) {
            $_nav_menu_placeholder = (0 > $_nav_menu_placeholder) ? (int) $_nav_menu_placeholder - 1 : -1;

            $items[] = (object) [
                'ID' => 0,
                'object_id' => $_nav_menu_placeholder,
                'object' => $postType->name,
                'post_content' => '',
                'post_excerpt' => '',
                'post_title' => $postType->labels->name,
                'classes' => [],
                'post_type' => 'nav_menu_item',
                'type' => 'post_type_archive',
                'url' => get_post_type_archive_link($postType->name),
            ];
        }

        $items = (array) apply_filters('nav_menu_items_post_type_archives', $items, $args, 'post_type_archive');
        $checkboxItems = walk_nav_menu_tree(array_map('wp_setup_nav_menu_item', $items), 0, (object) $args);

        $this->renderArchiveChecklistBox('posttype-archives', 'posttypediv', 'posttype-archive', 'submit-posttype-archives', $checkboxItems);
    }

    public function addTermArchiveForm(): void
    {
        global $_nav_menu_placeholder;
        $taxonomies = get_taxonomies(['has_archive' => true], 'object');
        $items = [];
        $args = ['walker' => new \Walker_Nav_Menu_Checklist(false)];

        foreach ($taxonomies as $taxonomy) {
            $_nav_menu_placeholder = (0 > $_nav_menu_placeholder) ? (int) $_nav_menu_placeholder - 1 : -1;

            $items[] = (object) [
                'ID' => 0,
                'object_id' => $_nav_menu_placeholder,
                'object' => $taxonomy->name,
                'post_content' => '',
                'post_excerpt' => '',
                'post_title' => $taxonomy->labels->name,
                'classes' => [],
                'post_type' => 'nav_menu_item',
                'type' => 'custom',
                'url' => Links::getTaxonomyArchiveLink($taxonomy->name),
            ];
        }

        $items = (array) apply_filters('nav_menu_items_term_archives', $items, $args, 'term_archive');
        $checkboxItems = walk_nav_menu_tree(array_map('wp_setup_nav_menu_item', $items), 0, (object) $args);

        $this->renderArchiveChecklistBox('term-archives', 'termdiv', 'term-archive', 'submit-term-archives', $checkboxItems);
    }

    /**
     * @param mixed $itemId
     * @param mixed $menuItem
     */
    public function addCustomFields($itemId, $menuItem = null): void
    {
        $itemId = (int) $itemId;
        $ariaLabel = (string) get_post_meta($itemId, '_menu_item_aria_label', true);
        $anchor = (string) get_post_meta($itemId, '_menu_item_anchor', true);
        ?>
        <p class="field-aria-label description">
            <label for="edit-menu-item-aria-label-<?= esc_attr((string) $itemId) ?>">
                Aria label<br/>
                <input type="text" id="edit-menu-item-aria-label-<?= esc_attr((string) $itemId) ?>" class="widefat edit-menu-item-attr-title" value="<?= esc_attr($ariaLabel) ?>" name="menu-item-aria-label[<?= esc_attr((string) $itemId) ?>]">
            </label>
        </p>
        <p class="field-aria-label description">
            <label for="edit-menu-item-anchor-<?= esc_attr((string) $itemId) ?>">
                Anchor<br/>
                <input type="text" id="edit-menu-item-anchor-<?= esc_attr((string) $itemId) ?>" class="widefat edit-menu-item-attr-title" value="<?= esc_attr($anchor) ?>" name="menu-item-anchor[<?= esc_attr((string) $itemId) ?>]">
            </label>
        </p>
        <?php
    }

    /**
     * @param mixed $menuId
     * @param mixed $menuItemDbId
     */
    public function updateNavMenuItem($menuId, $menuItemDbId): void
    {
        $menuItemDbId = (int) $menuItemDbId;

        if (isset($_POST['menu-item-aria-label'][$menuItemDbId])) {
            $ariaLabel = sanitize_text_field((string) wp_unslash($_POST['menu-item-aria-label'][$menuItemDbId]));
            update_post_meta($menuItemDbId, '_menu_item_aria_label', $ariaLabel);
        } else {
            delete_post_meta($menuItemDbId, '_menu_item_aria_label');
        }

        if (isset($_POST['menu-item-anchor'][$menuItemDbId])) {
            $anchor = sanitize_title((string) wp_unslash($_POST['menu-item-anchor'][$menuItemDbId]));
            update_post_meta($menuItemDbId, '_menu_item_anchor', $anchor);
        } else {
            delete_post_meta($menuItemDbId, '_menu_item_anchor');
        }
    }

    public function addColumn(): void
    {
        global $wp_meta_boxes;

        $wp_meta_boxes['nav-menus']['side']['default']['add-term-archives'] = [
            'id' => 'add-term-archive',
            'title' => __('Term Archives'),
            'callback' => [$this, 'addTermArchiveForm'],
            'args' => '',
        ];

        $wp_meta_boxes['nav-menus']['side']['default']['add-post-archives'] = [
            'id' => 'add-post-archive',
            'title' => __('Post Type Archives'),
            'callback' => [$this, 'addPostArchiveForm'],
            'args' => '',
        ];

        $wp_meta_boxes['nav-menus']['side']['default']['add-columns'] = [
            'id' => 'add-column',
            'title' => __('Column'),
            'callback' => [$this, 'addColumnForm'],
            'args' => '',
        ];
    }

    private function renderArchiveChecklistBox(
        string $containerId,
        string $wrapperClass,
        string $itemsType,
        string $submitId,
        string $checkboxItems
    ): void {
        ?>
        <div id="<?= esc_attr($containerId) ?>" class="<?= esc_attr($wrapperClass) ?>">
            <div id="tabs-panel-archives" class="tabs-panel tabs-panel-view-all tabs-panel-active" role="region" aria-label="All Archives" tabindex="0">
                <ul id="archives-typechecklist" data-wp-lists="list:<?= esc_attr($containerId) ?>" class="categorychecklist form-no-clear">
                    <?= $checkboxItems ?>
                </ul>
            </div>
            <p class="button-controls wp-clearfix" data-items-type="<?= esc_attr($itemsType) ?>">
                <span class="add-to-menu">
                    <input type="submit" class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu'); ?>"
                           name="add-post-type-menu-item" id="<?= esc_attr($submitId) ?>"
                    />
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }
}
