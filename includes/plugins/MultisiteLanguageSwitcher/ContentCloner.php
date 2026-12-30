<?php

declare(strict_types=1);

namespace WPS\Plugins\MultisiteLanguageSwitcher;

class ContentCloner
{
    private ReferenceResolver $resolver;

    public function __construct(ReferenceResolver $resolver)
    {
        $this->resolver = $resolver;
    }

    public function registerHooks(): void
    {
        add_filter('msls_admin_icon_get_edit_new', [$this, 'appendCloneQueryArgs']);
        add_action('load-post-new.php', [$this, 'handlePostCloneRequest']);
        add_action('load-edit-tags.php', [$this, 'handleTermCloneRequest']);
    }

    /**
     * @param mixed $path
     * @return mixed
     */
    public function appendCloneQueryArgs($path)
    {
        if (!is_string($path)) {
            return $path;
        }

        global $current_blog;
        $blogId = (int) ($current_blog->blog_id ?? get_current_blog_id());

        $parsedUrl = wp_parse_url($path);
        $queryArgs = [];
        parse_str((string) ($parsedUrl['query'] ?? ''), $queryArgs);

        if (!isset($queryArgs['msls_id'])) {
            if (isset($_GET['post'])) {
                $queryArgs['msls_id'] = absint($_GET['post']);
            } elseif (isset($_GET['tag_ID'])) {
                $queryArgs['msls_id'] = absint($_GET['tag_ID']);
            } else {
                return $path;
            }
        }

        $sourceId = absint($queryArgs['msls_id']);

        if (isset($queryArgs['taxonomy']) || isset($_GET['tag_ID'])) {
            return add_query_arg([
                'clone' => '1',
                '_wpnonce' => wp_create_nonce("wps_clone_tag_{$blogId}_{$sourceId}"),
                'blog_id' => $blogId,
                'tag_ID' => $sourceId,
            ], $path);
        }

        if (isset($queryArgs['post_type']) || isset($_GET['post'])) {
            return add_query_arg([
                'clone' => '1',
                '_wpnonce' => wp_create_nonce("wps_clone_post_{$blogId}_{$sourceId}"),
                'blog_id' => $blogId,
                'post_id' => $sourceId,
            ], $path);
        }

        return $path;
    }

    public function handleTermCloneRequest(): void
    {
        if (!isset($_GET['blog_id'], $_GET['tag_ID'], $_GET['clone'])) {
            return;
        }

        $mainSiteId = get_main_network_id();
        $targetBlogId = get_current_blog_id();
        $originBlogId = absint($_GET['blog_id']);
        $tagId = absint($_GET['tag_ID']);

        if (!get_site($originBlogId) || !check_admin_referer("wps_clone_tag_{$originBlogId}_{$tagId}")) {
            return;
        }

        switch_to_blog($originBlogId);
        $term = get_term($tagId);
        if (!($term instanceof \WP_Term)) {
            restore_current_blog();
            return;
        }

        $translations = (array) get_option('msls_term_' . $tagId, []);
        $meta = (array) get_term_meta($tagId);
        $translations[ReferenceResolver::getLocale()] = $tagId;
        restore_current_blog();

        $taxonomy = get_taxonomy($term->taxonomy);
        if (!$taxonomy || !current_user_can($taxonomy->cap->manage_terms)) {
            wp_die('Unauthorized cloning');
        }

        $parentId = (int) $this->resolver->resolveForTargetBlog(
            $originBlogId,
            $targetBlogId,
            $mainSiteId,
            $term->parent,
            'taxonomy'
        );

        $inserted = wp_insert_term($term->name, $term->taxonomy, [
            'description' => $term->description,
            'parent' => $parentId,
        ]);

        if (is_wp_error($inserted)) {
            wp_die(esc_html($inserted->get_error_message()));
        }

        $insertedTermId = (int) $inserted['term_id'];
        add_option('msls_term_' . $insertedTermId, $translations, '', 'no');

        $this->copyAndRemapEntityMeta(
            $insertedTermId,
            $meta,
            $originBlogId,
            $targetBlogId,
            $mainSiteId,
            'add_term_meta',
            'update_term_meta'
        );

        $translations[ReferenceResolver::getLocale()] = $insertedTermId;
        $this->propagateTranslationsAcrossNetwork($targetBlogId, $translations, 'msls_term_');

        wp_safe_redirect(get_admin_url($targetBlogId, "term.php?taxonomy={$term->taxonomy}&tag_ID={$insertedTermId}"));
        exit;
    }

    public function handlePostCloneRequest(): void
    {
        if (!isset($_GET['blog_id'], $_GET['post_id'], $_GET['clone'])) {
            return;
        }

        $mainSiteId = get_main_network_id();
        $targetBlogId = get_current_blog_id();
        $originBlogId = absint($_GET['blog_id']);
        $postId = absint($_GET['post_id']);

        if (!get_site($originBlogId) || !check_admin_referer("wps_clone_post_{$originBlogId}_{$postId}")) {
            return;
        }

        switch_to_blog($originBlogId);
        $post = get_post($postId, ARRAY_A);
        if (!is_array($post) || !current_user_can('read_post', $postId)) {
            restore_current_blog();
            return;
        }

        $taxonomies = get_object_taxonomies((string) $post['post_type']);
        $terms = wp_get_post_terms($postId, $taxonomies);
        $translations = (array) get_option('msls_' . $postId, []);
        $meta = (array) get_post_meta($postId);
        $translations[ReferenceResolver::getLocale()] = $postId;
        restore_current_blog();

        unset($post['tags_input']);
        $post['ID'] = '';

        $postTypeObject = get_post_type_object((string) $post['post_type']);
        if (!$postTypeObject || !current_user_can($postTypeObject->cap->create_posts)) {
            wp_die('Unauthorized cloning.');
        }

        $post['post_parent'] = (int) $this->resolver->resolveForTargetBlog(
            $originBlogId,
            $targetBlogId,
            $mainSiteId,
            $post['post_parent'] ?? 0,
            'post_object'
        );
        $post['post_status'] = 'draft';
        $post['post_content'] = $this->remapGutenbergBlockReferences(
            (string) ($post['post_content'] ?? ''),
            $originBlogId,
            $targetBlogId,
            $mainSiteId
        );

        $insertedPostId = wp_insert_post($post, true);
        if (is_wp_error($insertedPostId)) {
            wp_die(esc_html($insertedPostId->get_error_message()));
        }

        global $wpdb;
        $wpdb->update(
            $wpdb->posts,
            ['post_name' => '', 'post_content' => $post['post_content']],
            ['ID' => $insertedPostId]
        );

        add_option('msls_' . $insertedPostId, $translations, '', 'no');

        $this->copyAndRemapEntityMeta(
            $insertedPostId,
            $meta,
            $originBlogId,
            $targetBlogId,
            $mainSiteId,
            'add_post_meta',
            'update_post_meta'
        );

        if (is_array($terms)) {
            foreach ($terms as $term) {
                if (!($term instanceof \WP_Term)) {
                    continue;
                }
                $mappedTermId = (int) $this->resolver->resolveForTargetBlog(
                    $originBlogId,
                    $targetBlogId,
                    $mainSiteId,
                    $term->term_id,
                    'taxonomy'
                );
                if ($mappedTermId > 0) {
                    wp_add_object_terms($insertedPostId, [$mappedTermId], $term->taxonomy);
                }
            }
        }

        $translations[ReferenceResolver::getLocale()] = $insertedPostId;
        $this->propagateTranslationsAcrossNetwork($targetBlogId, $translations, 'msls_');

        wp_safe_redirect(get_admin_url($targetBlogId, "post.php?post={$insertedPostId}&action=edit"));
        exit;
    }

    private function remapGutenbergBlockReferences(
        string $content,
        int $originBlogId,
        int $targetBlogId,
        int $mainSiteId
    ): string {
        if ($content === '' || !has_blocks($content) || !class_exists('ACF')) {
            return $content;
        }

        $blocks = parse_blocks($content);

        foreach ($blocks as &$block) {
            $data = $block['attrs']['data'] ?? null;
            if (!is_array($data)) {
                continue;
            }

            foreach ($data as $key => $value) {
                $key = (string) $key;
                if (!str_starts_with($key, '_') || !is_string($value) || !str_starts_with($value, 'field_')) {
                    continue;
                }

                $field = get_field_object($value);
                $fieldType = (string) ($field['type'] ?? '');
                if (!in_array($fieldType, ReferenceResolver::REMAPPABLE_ACF_TYPES, true)) {
                    continue;
                }

                $targetKey = substr($key, 1);
                $rawFieldValue = $block['attrs']['data'][$targetKey] ?? '';
                $block['attrs']['data'][$targetKey] = $this->resolver->remapAcfFieldValue(
                    $originBlogId,
                    $targetBlogId,
                    $mainSiteId,
                    $rawFieldValue,
                    $fieldType
                );
            }
        }
        unset($block);

        return serialize_blocks($blocks);
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function copyAndRemapEntityMeta(
        int $entityId,
        array $meta,
        int $originBlogId,
        int $targetBlogId,
        int $mainSiteId,
        callable $adder,
        callable $updater
    ): void {
        $hasAcf = class_exists('ACF');

        foreach ($meta as $key => $rawValues) {
            $key = (string) $key;
            $firstRaw = is_array($rawValues) ? ($rawValues[0] ?? null) : $rawValues;
            $value = maybe_unserialize($firstRaw);

            $adder($entityId, $key, $value);

            if (empty($value)) {
                continue;
            }

            if ($key === '_thumbnail_id') {
                $mappedId = $this->resolver->resolveForTargetBlog($originBlogId, $targetBlogId, $mainSiteId, $value, 'image');
                $updater($entityId, $key, $mappedId);
                continue;
            }

            if ($hasAcf && str_starts_with($key, '_') && is_string($value) && str_starts_with($value, 'field_')) {
                $field = get_field_object($value);
                $fieldType = (string) ($field['type'] ?? '');

                if (in_array($fieldType, ReferenceResolver::REMAPPABLE_ACF_TYPES, true)) {
                    $valueKey = substr($key, 1);
                    $rawFieldMeta = is_array($meta[$valueKey] ?? null) ? ($meta[$valueKey][0] ?? '') : '';
                    $unserializedMeta = maybe_unserialize($rawFieldMeta);

                    $remapped = $this->resolver->remapAcfFieldValue(
                        $originBlogId,
                        $targetBlogId,
                        $mainSiteId,
                        $unserializedMeta,
                        $fieldType
                    );
                    $updater($entityId, $valueKey, $remapped);
                }
            }
        }
    }

    /**
     * @param array<string, int> $translations
     */
    private function propagateTranslationsAcrossNetwork(int $currentBlogId, array $translations, string $optionPrefix): void
    {
        foreach (get_sites() as $site) {
            $siteId = (int) $site->blog_id;
            if ($siteId === $currentBlogId) {
                continue;
            }

            switch_to_blog($siteId);
            try {
                $blogLocale = ReferenceResolver::getLocale();
                if (isset($translations[$blogLocale])) {
                    $remoteObjectId = $translations[$blogLocale];
                    $peerTranslations = $translations;
                    unset($peerTranslations[$blogLocale]);
                    update_option($optionPrefix . $remoteObjectId, $peerTranslations);
                }
            } finally {
                restore_current_blog();
            }
        }
    }
}
