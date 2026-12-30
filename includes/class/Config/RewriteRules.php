<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Config\Permalink\Links;

class RewriteRules
{
    private Links $permalinks;
    /** @var mixed */
    private $registered_post_types;
    /** @var mixed */
    private $registered_taxonomies;

    /**
     * @param mixed $registeredPostTypes
     * @param mixed $registeredTaxonomies
     */
    public function __construct(Links $permalinks, &$registeredPostTypes, &$registeredTaxonomies)
    {
        $this->permalinks = $permalinks;
        $this->registered_post_types =& $registeredPostTypes;
        $this->registered_taxonomies =& $registeredTaxonomies;
    }

    public function addRewriteRules(): void
    {
        if (WP_HEADLESS) {
            return;
        }

        if (is_array($this->registered_taxonomies)) {
            $this->registerTaxonomyRules($this->registered_taxonomies);
        }

        if (is_array($this->registered_post_types)) {
            $this->registerPostTypeRules($this->registered_post_types);
        }
    }

    /**
     * @param array<string, mixed> $taxonomies
     */
    private function registerTaxonomyRules(array $taxonomies): void
    {
        foreach ($taxonomies as $taxonomy => $args) {
            if (!is_array($args)) {
                continue;
            }

            $taxonomy = (string) $taxonomy;

            if ($args['has_archive'] ?? false) {
                $archive = get_option($taxonomy . '_rewrite_archive');
                if (!empty($archive)) {
                    $args['has_archive'] = $archive;
                }

                if (is_string($args['has_archive']) && $args['has_archive'] !== '') {
                    add_rewrite_rule(
                        '^' . $args['has_archive'] . '/?$',
                        'index.php?taxonomy_listing=' . $taxonomy,
                        'top'
                    );
                }
            }

            if (!($args['publicly_queryable'] ?? true)) {
                continue;
            }

            $slug = (string) $this->permalinks->getSlug($taxonomy);

            if ($slug === '{empty}') {
                $slugs = $this->getSlugs($taxonomy);
                if (!empty($slugs)) {
                    add_rewrite_rule(
                        '^(' . implode('|', $slugs) . ')$',
                        'index.php?' . $taxonomy . '=$matches[1]',
                        'top'
                    );
                }
                continue;
            }

            if ($slug !== '' && preg_match_all('/\/\{.+?\}/', $slug, $tokens) > 0) {
                $rule = '^' . $slug . '/([^/]+)/?$';
                $hasParent = false;

                foreach ($tokens[0] as $token) {
                    if ($token === '/{parent}') {
                        $hasParent = true;
                    } else {
                        $rule = str_replace($token, '/[^/]+', $rule);
                    }
                }

                if ($hasParent) {
                    add_rewrite_rule(
                        str_replace('/{parent}', '/[^/]+', $rule),
                        'index.php?' . $taxonomy . '=$matches[1]',
                        'top'
                    );
                    add_rewrite_rule(
                        str_replace('/{parent}', '', $rule),
                        'index.php?' . $taxonomy . '=$matches[1]',
                        'top'
                    );
                } else {
                    add_rewrite_rule($rule, 'index.php?' . $taxonomy . '=$matches[1]', 'top');
                }
                continue;
            }

            $objectTypes = $args['object_type'] ?? null;
            if (($args['rewrite'] ?? true) && is_array($objectTypes) && count($objectTypes) > 1) {
                $this->registerSharedTaxonomyRules($taxonomy, $slug, $objectTypes);
            }
        }
    }

    /**
     * @param array<int, string> $objectTypes
     */
    private function registerSharedTaxonomyRules(string $taxonomy, string $slug, array $objectTypes): void
    {
        $hasCustom = false;

        foreach ($objectTypes as $postType) {
            $postTypeObject = get_post_type_object((string) $postType);

            if ($postTypeObject && is_string($postTypeObject->has_archive) && $postTypeObject->has_archive !== '') {
                add_rewrite_rule(
                    '^' . $postTypeObject->has_archive . '/' . $slug . '/([^/]+)/?$',
                    'index.php?post_type=' . $postType . '&' . $taxonomy . '=$matches[1]',
                    'top'
                );
                add_rewrite_rule(
                    '^' . $postTypeObject->has_archive . '/' . $slug . '/([^/]+)/page/([0-9]{1,})?$',
                    'index.php?post_type=' . $postType . '&' . $taxonomy . '=$matches[1]&paged=$matches[2]',
                    'top'
                );
                $hasCustom = true;
            }
        }

        if ($hasCustom) {
            add_filter($taxonomy . '_rewrite_rules', '__return_empty_array');
        }
    }

    /**
     * @param array<string, mixed> $postTypes
     */
    private function registerPostTypeRules(array $postTypes): void
    {
        foreach ($postTypes as $postType => $args) {
            if (!is_array($args) || !($args['publicly_queryable'] ?? true)) {
                continue;
            }

            $postType = (string) $postType;
            $slug = (string) $this->permalinks->getSlug($postType);

            if ($slug === '' || preg_match_all('/\{.+?\}/', $slug, $tokens) === 0) {
                continue;
            }

            $rule = '^' . $slug . '/([^/]+)/?$';

            foreach ($tokens[0] as $index => $token) {
                if (str_starts_with($slug, '{') && $index === 0) {
                    $slugs = $this->getSlugs($token);
                    if (!empty($slugs)) {
                        $rule = str_replace($token, '(' . implode('|', $slugs) . ')', $rule);
                    }
                } else {
                    $rule = str_replace($token, '[^/]+', $rule);
                }
            }

            add_rewrite_rule($rule, 'index.php?' . $postType . '=$matches[1]', 'top');
        }
    }

    /**
     * @return array<int, string>
     */
    private function getSlugs(string $taxonomy): array
    {
        $cleanTaxonomy = str_replace(['{', '}'], '', $taxonomy);
        $slugs = get_terms([
            'taxonomy' => $cleanTaxonomy,
            'fields' => 'slugs',
        ]);

        if (is_wp_error($slugs) || !is_array($slugs)) {
            return ['default'];
        }

        return array_values(array_map('strval', $slugs));
    }
}
