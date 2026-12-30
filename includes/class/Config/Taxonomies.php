<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Config\Permalink\Links;
use WPS\Support\Names;

class Taxonomies
{
    private const RESERVED_TAXONOMIES = ['category', 'tag', 'edition', 'theme', 'type'];

    private const DEFAULT_ARGS = [
        'map_meta_cap' => true,
        'show_in_submenu' => true,
        'public' => true,
        'hierarchical' => true,
        'rewrite' => [],
        'show_admin_column' => true,
    ];

    private Links $permalinks;
    /** @var mixed */
    private $registered_taxonomies;
    private bool $loaded;

    /**
     * @param mixed $registeredTaxonomies
     */
    public function __construct(Links $permalinks, &$registeredTaxonomies, bool &$loaded)
    {
        $this->permalinks = $permalinks;
        $this->registered_taxonomies =& $registeredTaxonomies;
        $this->loaded =& $loaded;
    }

    public function addTaxonomies(): void
    {
        if (!is_array($this->registered_taxonomies)) {
            return;
        }

        foreach ($this->registered_taxonomies as $taxonomy => &$args) {
            $taxonomy = (string) $taxonomy;

            if (in_array($taxonomy, self::RESERVED_TAXONOMIES, true)) {
                wp_die(esc_html($taxonomy) . ' is not allowed, reserved keyword');
            }

            if (!is_array($args)) {
                continue;
            }

            $args = $this->prepareTaxonomyArgs($taxonomy, $args);
            $objectType = $args['object_type'] ?? 'post';

            register_taxonomy($taxonomy, $objectType, $args);

            if (!$args['show_in_submenu'] && !$this->loaded) {
                $this->showTaxonomyInMenu($taxonomy, $args);
            }
        }
        unset($args);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function prepareTaxonomyArgs(string $taxonomy, array $args): array
    {
        $args = array_merge(self::DEFAULT_ARGS, $args);

        if (WP_HEADLESS && !WP_URL_MAPPING) {
            $args['publicly_queryable'] = false;
        }

        if (!isset($args['capabilities']) && isset($args['capability_type'])) {
            $baseCap = is_string($args['capability_type']) ? $args['capability_type'] : $taxonomy;
            $capability = Names::plural($baseCap, false);

            $args['capabilities'] = [
                'manage_terms' => 'manage_' . $capability,
                'edit_terms' => 'edit_' . $capability,
                'delete_terms' => 'delete_' . $capability,
                'assign_terms' => 'assign_' . $capability,
            ];
        }

        if (is_bool($args['rewrite']) && $args['rewrite']) {
            $args['rewrite'] = ['slug' => $taxonomy];
        } elseif (is_string($args['rewrite'])) {
            $args['rewrite'] = ['slug' => $args['rewrite']];
        }

        if (is_array($args['rewrite']) && !isset($args['rewrite']['feed'])) {
            $args['rewrite']['feed'] = false;
        }

        if ($args['publicly_queryable'] ?? true) {
            $slug = (string) $this->permalinks->getSlug($taxonomy);
            if ($slug !== '' && is_array($args['rewrite'])) {
                $args['rewrite']['slug'] = $slug;
            }
        }

        $args['labels'] = $this->buildLabels($taxonomy, $args);

        if (isset($args['publicly_queryable']) && !$args['publicly_queryable']) {
            $args['show_in_nav_menus'] = false;
            $args['query_var'] = false;
            $args['rewrite'] = false;
        }

        if (!$args['show_in_submenu']) {
            $args['show_in_menu'] = false;
        }

        return $args;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, string>
     */
    private function buildLabels(string $taxonomy, array $args): array
    {
        $rawSingular = (string) ($args['labels']['singular_name'] ?? $taxonomy);
        $singular = str_replace(['-', '_'], ' ', $rawSingular);
        $plural = Names::plural($singular);
        $ucSingular = ucfirst($singular);
        $ucPlural = ucfirst($plural);

        $defaults = [
            'name' => ucfirst((string) ($args['labels']['name'] ?? $plural)),
            'singular_name' => $ucSingular,
            'search_items' => 'Search ' . $ucPlural,
            'popular_items' => 'Popular ' . $ucPlural,
            'all_items' => 'All ' . $ucPlural,
            'parent_item' => 'Parent ' . $ucSingular,
            'add_new_item' => 'Add New ' . $ucSingular,
            'view_item' => 'View ' . $ucSingular,
            'view_items' => 'View ' . $ucPlural,
            'update_item' => 'Update ' . $ucSingular,
            'new_item_name' => 'New ' . $ucSingular . ' Name',
            'template_name' => $ucSingular . ' Archives',
            'edit_item' => 'Edit ' . $ucSingular,
            'edit_items' => 'Edit ' . $ucPlural,
            'not_found' => 'No ' . $singular . ' found',
            'no_terms' => 'No ' . $singular,
        ];

        $merged = (isset($args['labels']) && is_array($args['labels']))
            ? array_merge($defaults, $args['labels'])
            : $defaults;

        $translated = [];
        foreach ($merged as $key => $value) {
            $translated[(string) $key] = (string) __t((string) $value);
        }

        return $translated;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function showTaxonomyInMenu(string $taxonomy, array $args): void
    {
        add_action('admin_menu', static function () use ($taxonomy, $args) {
            $capability = (string) ($args['capabilities']['manage_terms'] ?? 'manage_categories');
            $label = (string) ($args['labels']['name'] ?? $taxonomy);

            add_menu_page(
                $label,
                $label,
                $capability,
                'edit-tags.php?taxonomy=' . $taxonomy,
                '',
                'dashicons-groups',
                (int) ($args['menu_position'] ?? 25)
            );
        }, 99);

        add_filter('parent_file', static function ($parentFile) use ($taxonomy) {
            global $current_screen;

            if (isset($current_screen->taxonomy) && $current_screen->taxonomy === $taxonomy) {
                return 'edit-tags.php?taxonomy=' . $taxonomy;
            }

            return $parentFile;
        });

        add_filter('submenu_file', static function ($submenuFile) use ($taxonomy) {
            global $current_screen;

            if (isset($current_screen->taxonomy) && $current_screen->taxonomy === $taxonomy) {
                return 'edit-tags.php?taxonomy=' . $taxonomy;
            }

            return $submenuFile;
        });
    }
}
