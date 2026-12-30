<?php

declare(strict_types=1);

namespace WPS\Query;

use WPS\Support\Config;

class Filters
{
    private const ADMIN_PREVIEW_STATUSES = ['publish', 'draft', 'pending', 'private'];

    public function __construct()
    {

        if (!is_admin()) {
            add_action('pre_get_posts', [$this, 'pre_get_posts']);
            add_filter('posts_results', [$this, 'preview_access'], 10, 2);
            add_filter('posts_orderby', [$this, 'custom_order'], 10, 2);
        }

        if (Config::get('search.use_metafields', false)) {
            $this->search_in_meta();
        }

        add_action('init', [$this, 'fix_page_query']);

        add_filter('terms_clauses', [$this, 'terms_clauses'], 99999, 3);
        add_filter('get_terms_args', [$this, 'get_terms_args'], 99999, 2);
        add_filter('wp_link_query_args', [$this, 'wp_link_query_args']);
        add_filter('posts_orderby', [$this, 'add_sticky_posts'], 10, 2);
    }

    /**
     * @param mixed $args
     * @param mixed $taxonomies
     * @return mixed
     */
    public function get_terms_args($args, $taxonomies = null)
    {
        if (!is_array($args)) {
            return $args;
        }

        if (is_array($args['taxonomy'] ?? null)) {
            if (isset($args['taxonomy']['post_type'])) {
                $args['post_types'] = [$args['taxonomy']['post_type']];
            }

            if (isset($args['taxonomy']['post_types'])) {
                $args['post_types'] = $args['taxonomy']['post_types'];
            }

            if (isset($args['taxonomy']['taxonomy'])) {
                $args['taxonomy'] = $args['taxonomy']['taxonomy'];
            }
        }

        return $args;
    }

    /**
     * @param mixed $clauses
     * @param mixed $taxonomy
     * @param mixed $args
     * @return mixed
     */
    public function terms_clauses($clauses, $taxonomy, $args)
    {
        if (!is_array($clauses) || !is_array($args)) {
            return $clauses;
        }

        if (isset($args['post_type'])) {
            $args['post_types'] = [$args['post_type']];
        }

        if (!empty($args['post_types'])) {
            global $wpdb;

            $escapedTypes = array_map(
                static fn ($type): string => esc_sql((string) $type),
                (array) $args['post_types']
            );
            $inList = "'" . implode("','", $escapedTypes) . "'";

            $clauses['join'] = ($clauses['join'] ?? '')
                . " INNER JOIN {$wpdb->term_relationships} AS r ON r.term_taxonomy_id = tt.term_taxonomy_id"
                . " INNER JOIN {$wpdb->posts} AS p ON p.ID = r.object_id";
            $clauses['where'] = ($clauses['where'] ?? '')
                . " AND p.post_type IN ({$inList}) GROUP BY t.term_id";
        }

        return $clauses;
    }

    /**
     * @param mixed $query
     */
    public function pre_get_posts($query): void
    {
        if (!($query instanceof \WP_Query)) {
            return;
        }

        if (!$query->is_main_query()) {
            if (!$query->get('post_status') && current_user_can('administrator')) {
                $query->set('post_status', self::ADMIN_PREVIEW_STATUSES);
                $query->query['post_status'] = self::ADMIN_PREVIEW_STATUSES;
            }
            return;
        }

        $object = $query->get_queried_object();

        if ($query->is_tax && !get_query_var('post_type') && $object instanceof \WP_Term) {
            global $wp_taxonomies;
            $postType = $wp_taxonomies[$object->taxonomy]->object_type ?? '';
            if (!empty($postType)) {
                $query->set('post_type', $postType);
                $query->query['post_type'] = $postType;
            }
        }

        if ($query->is_archive && is_object($object)) {
            $this->applyArchiveOrderingAndPagination($query, $object);
        }

        if ($query->is_search) {
            $searchPpp = Config::get('search.posts_per_page', false);
            if ($searchPpp) {
                $query->set('posts_per_page', $searchPpp);
            }
        }

        $postType = $query->get('post_type');
        if (is_array($postType) && count($postType) === 1) {
            $singleType = reset($postType);
            $query->set('post_type', $singleType);
            $query->query['post_type'] = $singleType;
        }
    }

    public function search_in_meta(): void
    {
        add_filter('posts_distinct', static fn ($distinct): string => is_search() ? 'DISTINCT' : (string) $distinct);

        add_filter('posts_where', static function ($where) {
            if (!is_string($where) || !is_search()) {
                return $where;
            }

            global $wpdb;

            return (string) preg_replace(
                "/\(\s*{$wpdb->posts}\.post_title\s+LIKE\s*('[^']+')\s*\)/",
                "({$wpdb->posts}.post_title LIKE $1) OR ({$wpdb->postmeta}.meta_value LIKE $1) OR ({$wpdb->posts}.ID LIKE $1)",
                $where
            );
        });

        add_filter('posts_join', static function ($join) {
            if (!is_string($join) || !is_search()) {
                return $join;
            }

            global $wpdb;

            return $join . " LEFT JOIN {$wpdb->postmeta} ON {$wpdb->posts}.ID = {$wpdb->postmeta}.post_id ";
        });
    }

    /**
     * @param mixed $posts
     * @return mixed
     */
    public function preview_access($posts)
    {
        if (!is_array($posts) || empty($posts) || !is_main_query()) {
            return $posts;
        }

        $firstPost = $posts[0];
        if (!($firstPost instanceof \WP_Post)) {
            return $posts;
        }

        if ($firstPost->post_status === 'draft' && current_user_can('read_draft_posts')) {
            $firstPost->post_status = 'publish';
        } elseif ($firstPost->post_status === 'pending' && current_user_can('read_pending_posts')) {
            $firstPost->post_status = 'publish';
        } elseif ($firstPost->post_status === 'future' && current_user_can('read_future_posts')) {
            $firstPost->post_status = 'publish';
        }

        return $posts;
    }

    /**
     * @param mixed $orderby
     * @param mixed $query
     */
    public function custom_order($orderby, $query = null): string
    {
        $orderby = is_string($orderby) ? $orderby : '';
        if (!($query instanceof \WP_Query) || $query->get('orderby') !== 'last_word') {
            return $orderby;
        }

        $direction = strtoupper((string) $query->get('order', ''));
        if (in_array($direction, ['ASC', 'DESC'], true)) {
            global $wpdb;

            return " SUBSTRING_INDEX( {$wpdb->posts}.post_title, ' ', -1 ) {$direction}";
        }

        return $orderby;
    }

    /**
     * @param mixed $orderby
     */
    public function add_sticky_posts($orderby): string
    {
        $orderby = is_string($orderby) ? $orderby : '';
        if ($orderby === '') {
            return $orderby;
        }

        $stickyPosts = get_option('sticky_posts');
        if (!is_array($stickyPosts) || empty($stickyPosts)) {
            return $orderby;
        }

        $stickyIds = array_values(array_filter(array_map('absint', $stickyPosts)));
        if (empty($stickyIds)) {
            return $orderby;
        }

        global $wpdb;
        $idList = implode(',', $stickyIds);

        return "CASE WHEN {$wpdb->posts}.ID IN ({$idList}) THEN -1 ELSE 0 END, {$orderby}";
    }

    /**
     * @param mixed $query
     * @return mixed
     */
    public function wp_link_query_args($query)
    {
        if (!is_array($query) || !is_array($query['post_type'] ?? null)) {
            return $query;
        }

        foreach (get_post_types(['public' => true], 'objects') as $postType => $object) {
            if (!$object->publicly_queryable || !$object->query_var) {
                $index = array_search($postType, $query['post_type'], true);
                if ($index !== false) {
                    unset($query['post_type'][$index]);
                }
            }
        }

        return $query;
    }

    public function fix_page_query(): void
    {
        if (post_type_exists('page')) {
            global $wp_post_types;
            $wp_post_types['page']->publicly_queryable = true;
        }
    }

    private function applyArchiveOrderingAndPagination(\WP_Query $query, object $object): void
    {
        if ($object instanceof \WP_Post_Type) {
            $basePath = 'post_type.' . $object->name;
            $this->applyQueryParameters($query, [
                'posts_per_page' => Config::get($basePath . '.posts_per_page', false),
                'orderby' => Config::get($basePath . '.orderby', false),
                'order' => Config::get($basePath . '.order', false),
            ]);
            return;
        }

        if ($object instanceof \WP_Term) {
            $rawPostType = get_query_var('post_type');
            $fallbackPostType = is_array($rawPostType) ? (string) ($rawPostType[0] ?? '') : (string) $rawPostType;
            $taxPath = 'taxonomy.' . $object->taxonomy;
            $ptPath = 'post_type.' . $fallbackPostType;

            $this->applyQueryParameters($query, [
                'posts_per_page' => Config::get($taxPath . '.posts_per_page', Config::get($ptPath . '.posts_per_page', false)),
                'orderby' => Config::get($taxPath . '.orderby', Config::get($ptPath . '.orderby', false)),
                'order' => Config::get($taxPath . '.order', Config::get($ptPath . '.order', false)),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function applyQueryParameters(\WP_Query $query, array $parameters): void
    {
        foreach ($parameters as $key => $value) {
            if ($value !== false && $value !== null && $value !== '') {
                $query->set($key, $value);
                $query->query[$key] = $value;
            }
        }
    }
}
