<?php

declare(strict_types=1);

namespace WPS\Config\Permalink;

class Links
{
    /**
     * @param mixed $taxonomy
     * @return string|false
     */
    public static function getTaxonomyArchiveLink($taxonomy)
    {
        if (!is_string($taxonomy) || $taxonomy === '') {
            return false;
        }

        $object = get_taxonomy($taxonomy);

        if ($object && ($object->has_archive ?? false)) {
            return home_url((string) get_option($taxonomy . '_rewrite_archive', ''));
        }

        return false;
    }

    /**
     * @return mixed
     */
    public function getArchiveSlug(string $postType)
    {
        return get_option($postType . '_rewrite_archive');
    }

    public function getSlug(string $entity): string
    {
        $cached = wp_cache_get($entity, 'rewrite_slug');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $rawSlug = get_option($entity . '_rewrite_slug');
        if (!is_string($rawSlug) || $rawSlug === '') {
            return '';
        }

        $slug = (string) preg_replace('/^%/', '{', (string) preg_replace('/%$/', '}', $rawSlug));
        $slug = (string) preg_replace('/%\//', '}/', (string) preg_replace('/\/%/', '/{', $slug));

        wp_cache_set($entity, $slug, 'rewrite_slug');

        return $slug;
    }

    /**
     * @param mixed $link
     * @param mixed $postType
     * @return mixed
     */
    public function updatePostTypeArchivePermalink($link, $postType)
    {
        if (!is_string($link) || !is_string($postType) || !is_multisite() || !ms_is_switched()) {
            return $link;
        }

        $targetSlug = (string) $this->getArchiveSlug($postType);
        $originalSlug = (string) $this->readFromOriginBlog(fn () => $this->getArchiveSlug($postType));

        if ($originalSlug === '' || $targetSlug === '') {
            return $link;
        }

        return str_replace('/' . $originalSlug, '/' . $targetSlug, $link);
    }

    /**
     * @param mixed $postLink
     * @param mixed $post
     * @return string|null
     */
    public function updatePostTypePermalink($postLink, $post)
    {
        if (!is_object($post) || !is_string($postLink) || $postLink === '') {
            return $postLink;
        }

        $postType = (string) ($post->post_type ?? '');
        if ($postType === '' || !is_post_type_viewable($postType)) {
            return null;
        }

        if (is_multisite() && ms_is_switched()) {
            $targetSlug = $this->getSlug($postType);
            $originalSlug = (string) $this->readFromOriginBlog(fn () => $this->getSlug($postType));

            if ($originalSlug !== '' && $targetSlug !== '' && $originalSlug !== $targetSlug) {
                $postLink = str_replace('/' . $originalSlug . '/', '/' . $targetSlug . '/', $postLink);
            }
        }

        if (preg_match_all('/\/\{.+?\}/', $postLink, $tokens) > 0) {
            foreach ($tokens[0] as $token) {
                $taxonomy = str_replace(['/{', '}'], '', $token);
                $terms = wp_get_object_terms((int) $post->ID, $taxonomy, [
                    'fields' => 'slugs',
                    'orderby' => 'term_id',
                    'order' => 'ASC',
                    'number' => 1,
                ]);

                $replacement = (!is_wp_error($terms) && is_array($terms) && !empty($terms))
                    ? (string) $terms[0]
                    : 'default';

                $postLink = str_replace('{' . $taxonomy . '}', $replacement, $postLink);
            }
        }

        return $postLink;
    }

    /**
     * @param mixed $termLink
     * @param mixed $term
     * @return mixed
     */
    public function updateTermPermalink($termLink, $term)
    {
        if (!is_object($term) || !is_string($termLink)) {
            return $termLink;
        }

        $taxonomy = (string) ($term->taxonomy ?? '');

        if ($taxonomy !== '' && is_multisite() && ms_is_switched()) {
            $targetSlug = $this->getSlug($taxonomy);
            $originalSlug = (string) $this->readFromOriginBlog(fn () => $this->getSlug($taxonomy));

            if ($originalSlug !== '' && $targetSlug !== '' && $originalSlug !== $targetSlug) {
                $termLink = str_replace('/' . $originalSlug . '/', '/' . $targetSlug . '/', $termLink);
            }
        }

        if (preg_match_all('/\/\{.+?\}/', $termLink, $tokens) > 0) {
            foreach ($tokens[0] as $token) {
                $match = str_replace(['/{', '}'], '', $token);

                if ($match === 'parent' && !empty($term->parent)) {
                    $parentTerm = get_term((int) $term->parent, $taxonomy);
                    if (is_object($parentTerm) && !is_wp_error($parentTerm) && isset($parentTerm->slug)) {
                        $termLink = str_replace('{' . $match . '}', (string) $parentTerm->slug, $termLink);
                    }
                }

                $termLink = str_replace('/{' . $match . '}', '', $termLink);
            }
        }

        return $termLink;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function readFromOriginBlog(callable $callback)
    {
        $blogId = get_current_blog_id();
        restore_current_blog();

        try {
            return $callback();
        } finally {
            switch_to_blog($blogId);
        }
    }
}
