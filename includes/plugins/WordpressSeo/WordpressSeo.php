<?php

declare(strict_types=1);

namespace WPS\Plugins\WordpressSeo;

class WordpressSeo
{
    private static bool $preventRecursion = false;

    public function __construct()
    {
        if (!defined('WPSEO_VERSION') && !class_exists('WPSEO_Options')) {
            return;
        }

        add_action('admin_init', [$this, 'updateEditorRole']);
        add_filter('terms_clauses', [$this, 'prioritizePrimaryTerm'], 99, 3);
        add_filter('wpseo_frontend_presenters', [self::class, 'replaceSchemaPresenter']);

        add_filter('wpseo_sitemap_exclude_taxonomy', static function ($excluded, $taxonomyName): bool {
            $taxonomy = is_string($taxonomyName) ? get_taxonomy($taxonomyName) : false;

            return $taxonomy ? !$taxonomy->publicly_queryable : (bool) $excluded;
        }, 10, 2);

        $schemaGraph = new SchemaGraph();

        if (is_admin()) {
            add_filter('wp_editor_settings', [$this, 'simplifyTermDescriptionEditor'], 10, 2);
            add_filter('wpseo_metabox_prio', static fn (): string => 'low');

            add_action('add_meta_boxes', [$schemaGraph, 'addMetaBox']);
            add_action('save_post_page', [$schemaGraph, 'saveMetaBox']);
        } else {
            add_filter('wpseo_stylesheet_url', '__return_empty_string');
            add_filter('wpseo_debug_markers', '__return_false');
            add_filter('wpseo_canonical', [$this, 'filterCanonical']);
            add_filter('robots_txt', [self::class, 'cleanUpRobots'], 999999, 1);

            add_filter('wpseo_schema_webpage', [$schemaGraph, 'filterWebPage'], 11);
            add_filter('wpseo_schema_graph', [$schemaGraph, 'filterGraph'], 11, 2);
        }
    }

    /**
     * @param mixed $settings
     * @param mixed $editorId
     * @return mixed
     */
    public function simplifyTermDescriptionEditor($settings, $editorId)
    {
        if (
            is_array($settings)
            && $editorId === 'description'
            && class_exists('WPSEO_Taxonomy')
            && \WPSEO_Taxonomy::is_term_edit($GLOBALS['pagenow'] ?? '')
        ) {
            $settings['tinymce'] = false;
            $settings['wpautop'] = false;
            $settings['media_buttons'] = false;
            $settings['quicktags'] = false;
            $settings['default_editor'] = '';
            $settings['textarea_rows'] = 4;
        }

        return $settings;
    }

    public function updateEditorRole(): void
    {
        $editorRole = get_role('editor');
        if (!($editorRole instanceof \WP_Role)) {
            return;
        }

        foreach (['wpseo_edit_advanced_metadata', 'wpseo_manage_options'] as $capability) {
            if (!$editorRole->has_cap($capability)) {
                $editorRole->add_cap($capability);
            }
        }
    }

    /**
     * @param mixed $canonical
     * @return mixed
     */
    public function filterCanonical($canonical)
    {
        if (!is_string($canonical) || $canonical === '') {
            return $canonical;
        }

        $withoutQuery = explode('?', $canonical, 2)[0];

        return rtrim($withoutQuery, '/');
    }

    /**
     * @param mixed $clauses
     * @param mixed $taxonomies
     * @param mixed $args
     * @return mixed
     */
    public function prioritizePrimaryTerm($clauses, $taxonomies, $args)
    {
        if (
            self::$preventRecursion
            || !is_array($clauses)
            || !is_array($args)
            || !class_exists('WPSEO_Primary_Term')
        ) {
            return $clauses;
        }

        $objectIds = is_array($args['object_ids'] ?? null) ? array_values($args['object_ids']) : [];
        $taxonomyList = is_array($args['taxonomy'] ?? null) ? array_values($args['taxonomy']) : [];

        if (count($objectIds) !== 1 || count($taxonomyList) !== 1) {
            return $clauses;
        }

        self::$preventRecursion = true;

        try {
            $primaryTerm = new \WPSEO_Primary_Term((string) $taxonomyList[0], (int) $objectIds[0]);
            $primaryTermId = (int) $primaryTerm->get_primary_term();

            if ($primaryTermId > 0 && !empty($clauses['orderby'])) {
                $existingOrder = str_replace('ORDER BY ', '', (string) $clauses['orderby']);
                $clauses['orderby'] = sprintf(
                    'ORDER BY CASE WHEN t.term_id=%d THEN 0 ELSE 1 END, %s',
                    $primaryTermId,
                    $existingOrder
                );
            }
        } finally {
            self::$preventRecursion = false;
        }

        return $clauses;
    }

    public static function hasTitle(int $postId): bool
    {
        return strlen((string) get_post_meta($postId, '_yoast_wpseo_title', true)) > 1;
    }

    public static function hasDescription(int $postId): bool
    {
        return strlen((string) get_post_meta($postId, '_yoast_wpseo_metadesc', true)) > 1;
    }

    /**
     * @param mixed $output
     */
    public static function cleanUpRobots($output): string
    {
        if (!is_string($output)) {
            return '';
        }

        return str_replace(
            [
                "# START YOAST BLOCK\n# ---------------------------\n",
                "# ---------------------------\n# END YOAST BLOCK",
            ],
            '',
            $output
        );
    }

    /**
     * @param mixed $presenters
     * @return mixed
     */
    public static function replaceSchemaPresenter($presenters)
    {
        if (!is_array($presenters) || !class_exists(SchemaPresenter::class)) {
            return $presenters;
        }

        foreach ($presenters as $key => $presenter) {
            if ($presenter instanceof \Yoast\WP\SEO\Presenters\Schema_Presenter) {
                unset($presenters[$key]);
                $presenters[] = new SchemaPresenter();
            }
        }

        return $presenters;
    }
}
