<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Config\Permalink\Links;
use WPS\Support\Names;

class PostTypes
{
    private const RESERVED_TYPES = ['post', 'page', 'edition', 'media'];

    private const DEFAULT_ARGS = [
        'public' => true,
        'map_meta_cap' => true,
        'has_archive' => true,
        'rewrite' => [
            'pages' => true,
            'paged' => false,
            'feeds' => false,
        ],
        'supports' => [],
        'menu_position' => 25,
    ];

    private Links $permalinks;
    /** @var mixed */
    private $registered_post_types;
    private bool $loaded;

    /**
     * @param mixed $registeredPostTypes
     */
    public function __construct(Links $permalinks, &$registeredPostTypes, bool &$loaded)
    {
        $this->permalinks = $permalinks;
        $this->registered_post_types =& $registeredPostTypes;
        $this->loaded =& $loaded;
    }

    public function addPostTypes(): void
    {
        if (!is_array($this->registered_post_types)) {
            return;
        }

        $isAdmin = is_admin();
        $currentBlogId = get_current_blog_id();

        foreach ($this->registered_post_types as $postType => &$args) {
            if (!is_array($args)) {
                continue;
            }

            if (!in_array($postType, self::RESERVED_TYPES, true)) {
                if (!$this->isEnabledForBlog($args, $currentBlogId)) {
                    continue;
                }

                $args = $this->preparePostTypeArgs((string) $postType, $args);
                register_post_type((string) $postType, $args);
            }

            if ($isAdmin && !$this->loaded && isset($args['columns']) && is_array($args['columns'])) {
                $this->registerAdminColumns((string) $postType, $args);
            }
        }
        unset($args);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function isEnabledForBlog(array $args, int $blogId): bool
    {
        if (isset($args['enable_for_blogs']) && !in_array($blogId, (array) $args['enable_for_blogs'], false)) {
            return false;
        }

        if (isset($args['disable_for_blogs']) && in_array($blogId, (array) $args['disable_for_blogs'], false)) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function preparePostTypeArgs(string $postType, array $args): array
    {
        $args = array_merge(self::DEFAULT_ARGS, $args);

        if (WP_HEADLESS && !WP_URL_MAPPING) {
            $args['publicly_queryable'] = false;
        }

        $args['labels'] = $this->buildLabels($postType, $args);

        if (isset($args['menu_icon']) && is_string($args['menu_icon']) && !str_starts_with($args['menu_icon'], 'dashicons-')) {
            $args['menu_icon'] = 'dashicons-' . $args['menu_icon'];
        }

        if (isset($args['capability_type']) && !isset($args['capabilities'])) {
            $baseCap = is_string($args['capability_type']) ? $args['capability_type'] : $postType;
            $args['capability_type'] = [$baseCap, Names::plural($baseCap, false)];
        }

        return $this->normalizeRewriteAndVisibility($postType, $args);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, string>
     */
    private function buildLabels(string $postType, array $args): array
    {
        $rawSingular = (string) ($args['labels']['singular_name'] ?? $postType);
        $singular = str_replace(['-', '_'], ' ', $rawSingular);
        $plural = Names::plural($singular);
        $ucSingular = ucfirst($singular);
        $ucPlural = ucfirst($plural);

        $defaults = [
            'name' => ucfirst((string) ($args['labels']['name'] ?? $plural)),
            'singular_name' => $ucSingular,
            'add_new' => 'Add New ' . $ucSingular,
            'add_new_item' => 'Add New ' . $ucSingular,
            'edit_item' => 'Edit ' . $ucSingular,
            'new_item' => 'New ' . $ucSingular,
            'view_item' => 'View ' . $ucSingular,
            'view_items' => 'View ' . $ucPlural,
            'edit_items' => 'Edit ' . $ucPlural,
            'search_items' => 'Search ' . $ucPlural,
            'not_found' => 'No ' . $singular . ' found',
            'not_found_in_trash' => 'No ' . $singular . ' found in Trash',
            'parent_item_colon' => 'Parent ' . $ucSingular,
            'all_items' => 'All ' . $ucPlural,
            'archives' => $ucSingular . ' Archives',
            'attributes' => $ucSingular . ' Attributes',
            'insert_into_item' => 'Insert into ' . $singular,
            'uploaded_to_this_item' => 'Uploaded to this ' . $singular,
            'filter_items_list' => 'Filter ' . $plural . ' list',
            'items_list_navigation' => $ucPlural . ' list navigation',
            'items_list' => $ucPlural . ' list',
            'item_published' => $ucSingular . ' published',
            'item_published_privately' => $ucSingular . ' published privately',
            'item_reverted_to_draft' => $ucSingular . ' reverted to draft',
            'item_trashed' => $ucSingular . ' trashed',
            'item_scheduled' => $ucSingular . ' scheduled',
            'item_updated' => $ucSingular . ' updated',
            'item_link' => $ucSingular . ' Link',
            'item_link_description' => 'A link to a ' . $singular,
        ];

        if (isset($args['labels']) && is_array($args['labels'])) {
            $merged = array_merge($defaults, $args['labels']);
            $merged['singular_name'] = ucfirst((string) $merged['singular_name']);
        } else {
            $merged = $defaults;
        }

        $translated = [];
        foreach ($merged as $key => $value) {
            $translated[(string) $key] = (string) __t((string) $value);
        }

        return $translated;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function normalizeRewriteAndVisibility(string $postType, array $args): array
    {
        if (is_bool($args['rewrite']) && $args['rewrite']) {
            $args['rewrite'] = ['slug' => $postType];
        } elseif (is_string($args['rewrite'])) {
            $args['rewrite'] = ['slug' => $args['rewrite']];
        }

        if (is_array($args['rewrite'])) {
            $args['rewrite']['paged'] = false;
        }

        $slug = '';
        $isPubliclyQueryable = (bool) ($args['publicly_queryable'] ?? true);

        if ($isPubliclyQueryable) {
            $slug = (string) $this->permalinks->getSlug($postType);

            if ($slug !== '' && is_array($args['rewrite'])) {
                $args['rewrite']['slug'] = $slug;
            }
        }

        if (!empty($args['has_archive'])) {
            $archive = $this->permalinks->getArchiveSlug($postType);

            if (!empty($archive)) {
                $args['has_archive'] = $archive;
            }

            if (is_array($args['rewrite'])) {
                $args['rewrite']['pages'] = $args['rewrite']['pages'] ?? true;
                $args['rewrite']['feeds'] = $args['rewrite']['feeds'] ?? false;
            }
        }

        if ($isPubliclyQueryable && $slug !== '' && preg_match_all('/\{.+?\}/', $slug, $tokens) > 0) {
            $rule = '^' . $slug . '/([^/]+)/?$';
            foreach ($tokens[0] as $token) {
                $rule = str_replace($token, '[^/]+', $rule);
            }

            add_rewrite_rule($rule, 'index.php?' . $postType . '=$matches[1]', 'top');
        }

        if (isset($args['query_var']) && !$args['query_var']) {
            $args['show_in_nav_menus'] = false;
            $args['exclude_from_search'] = true;
        }

        if (isset($args['publicly_queryable']) && !$args['publicly_queryable']) {
            $args['show_in_nav_menus'] = false;
            $args['query_var'] = false;
            $args['exclude_from_search'] = true;
            $args['rewrite'] = false;
        }

        return $args;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function registerAdminColumns(string $postType, array &$args): void
    {
        $customColumns = [];
        foreach ($args['columns'] as $id => $column) {
            $columnKey = is_int($id) ? (string) $column : (string) $id;
            $customColumns[$columnKey] = ucfirst(str_replace('_', ' ', $columnKey));
        }

        $args['custom_columns'] = $customColumns;
        $capturedArgs = $args;

        add_filter('manage_' . $postType . '_posts_columns', static function ($columns) use ($capturedArgs) {

            if (!is_array($columns)) {
                return $columns;
            }

            $position = array_search('date', array_keys($columns), true);
            if ($position !== false) {
                return array_slice($columns, 0, $position, true)
                    + $capturedArgs['custom_columns']
                    + array_slice($columns, $position, null, true);
            }

            return array_merge($columns, $capturedArgs['custom_columns']);

        });

        add_action('manage_' . $postType . '_posts_custom_column', function ($column, $postId) use ($capturedArgs, $postType) {

            $column = (string) $column;
            $postId = (int) $postId;

            if (!isset($capturedArgs['custom_columns'][$column])) {
                return;
            }

            if ($column === 'thumbnail') {
                $this->renderThumbnailColumn($postType, $postId, $capturedArgs);
                return;
            }

            $suffix = (string) ($capturedArgs['columns'][$column] ?? '');
            $value = get_post_meta($postId, $column, true);
            $value = apply_filters('manage_' . $postType . '_posts_custom_column_value', $value, $column, $postId);

            if ($value !== false && $value !== null) {
                echo esc_html((string) __t((string) $value) . ($suffix !== '' ? ' ' . $suffix : ''));
            }

        }, 10, 2);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function renderThumbnailColumn(string $postType, int $postId, array $args): void
    {
        $supports = is_array($args['supports'] ?? null) ? $args['supports'] : [];

        if (in_array('thumbnail', $supports, true) || $postType === 'page') {
            $thumbnail = get_the_post_thumbnail($postId, 'thumbnail');
            $thumbnailHover = get_the_post_thumbnail($postId, 'thumbnail', ['style' => 'display:none']);
            echo '<a class="attachment-thumbnail-container">' . $thumbnail . $thumbnailHover . '</a>';
            return;
        }

        $thumbnailMeta = get_post_meta($postId, 'thumbnail', true);

        if (is_string($thumbnailMeta) && $thumbnailMeta !== '' && !is_numeric($thumbnailMeta)) {
            $src = esc_url($thumbnailMeta);
            echo '<a class="attachment-thumbnail-container">'
                . '<img class="attachment-thumbnail size-thumbnail wp-post-image" src="' . $src . '" alt="">'
                . '<img class="attachment-thumbnail size-thumbnail wp-post-image" src="' . $src . '" alt="">'
                . '</a>';
            return;
        }

        if ($thumbnailMeta) {
            $image = wp_get_attachment_image_src((int) $thumbnailMeta);
            if (is_array($image) && !empty($image[0])) {
                $src = esc_url((string) $image[0]);
                echo '<a class="attachment-thumbnail-container">'
                    . '<img class="attachment-thumbnail size-thumbnail wp-post-image" src="' . $src . '" alt="">'
                    . '<img class="attachment-thumbnail size-thumbnail wp-post-image" src="' . $src . '" alt="">'
                    . '</a>';
            }
        }
    }
}
