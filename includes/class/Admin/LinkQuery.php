<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Config\Permalink\Links;

class LinkQuery
{
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_filter('wp_link_query', [$this, 'enhanceResults'], 99, 2);
    }

    /**
     * @param mixed $results
     * @param mixed $query
     * @return mixed
     */
    public function enhanceResults($results, $query)
    {
        if (!is_array($results) || !is_array($query)) {
            return $results;
        }

        foreach ($results as &$entry) {

            if (!is_array($entry) || empty($entry['ID'])) {
                continue;
            }

            $parent = get_post_parent((int) $entry['ID']);

            if ($parent instanceof \WP_Post) {
                $entry['title'] = '<b>' . esc_html($parent->post_title) . '</b> — ' . $entry['title'];
            }
        }
        unset($entry);

        $search = (string) ($query['s'] ?? '');

        if ($search === '') {

            if (empty($query['offset'])) {
                $results = $this->prependArchives($results);
            }

            return $results;
        }

        $results = $this->appendMatchingTerms($results, $search);
        $results = $this->appendMatchingPostTypeArchives($results, $query, $search);

        return $results;
    }

    /**
     * @param array<int, array<string, mixed>> $results
     * @return array<int, array<string, mixed>>
     */
    private function prependArchives(array $results): array
    {
        foreach (get_post_types(['has_archive' => true], 'objects') as $postType => $object) {

            array_unshift($results, [
                'ID'        => $postType,
                'title'     => trim(esc_html(wp_strip_all_tags((string) $object->labels->name))),
                'permalink' => get_post_type_archive_link($postType),
                'info'      => __('Post archive')
            ]);
        }

        foreach (get_taxonomies(['has_archive' => true], 'objects') as $taxonomy => $object) {

            array_unshift($results, [
                'ID'        => $taxonomy,
                'title'     => trim(esc_html(wp_strip_all_tags((string) $object->labels->name))),
                'permalink' => Links::getTaxonomyArchiveLink($taxonomy),
                'info'      => __('Term archive')
            ]);
        }

        return $results;
    }

    /**
     * @param array<int, array<string, mixed>> $results
     * @return array<int, array<string, mixed>>
     */
    private function appendMatchingTerms(array $results, string $search): array
    {
        $taxonomies = get_taxonomies(['publicly_queryable' => true]);
        if (empty($taxonomies)) {
            return $results;
        }

        $terms = get_terms([
            'taxonomy'   => array_values($taxonomies),
            'name__like' => $search,
            'number'     => 20,
            'hide_empty' => true
        ]);

        if (empty($terms) || is_wp_error($terms)) {
            return $results;
        }

        $charset = (string) get_bloginfo('charset');

        foreach ($terms as $term) {

            $taxObject = get_taxonomy($term->taxonomy);

            $results[] = [
                'ID'        => 'term-' . $term->term_id,
                'title'     => html_entity_decode($term->name, ENT_QUOTES, $charset),
                'permalink' => get_term_link($term->term_id, $term->taxonomy),
                'info'      => $taxObject ? $taxObject->labels->singular_name : $term->taxonomy
            ];
        }

        return $results;
    }

    /**
     * @param array<int, array<string, mixed>> $results
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    private function appendMatchingPostTypeArchives(array $results, array $query, string $search): array
    {
        $pattern = '/' . preg_quote(remove_accents($search), '/') . '/i';
        $postTypes = is_array($query['post_type'] ?? null) ? $query['post_type'] : [];

        foreach ($postTypes as $postType) {

            $object = get_post_type_object((string) $postType);
            if (!$object || $object->has_archive === false) {
                continue;
            }

            if (preg_match($pattern, remove_accents((string) $object->labels->name)) > 0) {

                $results[] = [
                    'ID'        => $postType,
                    'title'     => trim(esc_html(wp_strip_all_tags((string) $object->labels->name))),
                    'permalink' => get_post_type_archive_link((string) $postType),
                    'info'      => __('Post archive')
                ];
            }
        }

        return $results;
    }
}
