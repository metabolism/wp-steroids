<?php

declare(strict_types=1);

namespace WPS\Media;

use WPS\Support\Config;

class NetworkAttachments
{
    private const ORIGINAL_META_KEY = '_wp_original_attachment_id';
    private bool $preventRecursion = false;

    public function __construct()
    {

        if (!is_admin() || !is_multisite() || !Config::get('multisite.shared_media', false)) {
            return;
        }

        add_action('admin_init', [$this, 'adminInit']);
        add_action('media_convert', [$this, 'mediaConvert'], 10, 3);
        add_action('add_attachment', [$this, 'addAttachment']);
        add_action('delete_attachment', [$this, 'deleteAttachment']);
        add_filter('wp_update_attachment_metadata', [$this, 'updateAttachment'], 10, 2);
        add_filter('wpmu_delete_blog_upload_dir', '__return_false');
        add_action('edit_attachment', [$this, 'editAttachment']);
    }

    public function adminInit(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        if (isset($_GET['syncronize_images']) && check_admin_referer('syncronize_images')) {
            $this->syncMedia();
        }
    }

    /**
     * @param mixed $data
     * @param mixed $attachmentId
     * @return mixed
     */
    public function updateAttachment($data, $attachmentId)
    {
        if ($this->preventRecursion || ($_REQUEST['action'] ?? '') !== 'image-editor' || !is_array($data)) {
            return $data;
        }

        $attachmentId = (int) $attachmentId;

        $this->withRecursionGuard(function () use ($data, $attachmentId) {
            $originalId = $this->resolveRootOriginalId($attachmentId);
            if ($originalId <= 0) {
                return;
            }

            $mainSiteId = get_main_network_id();

            $this->forEachOtherSite(function (int $blogId) use ($mainSiteId, $originalId, $data) {
                $targetId = ($blogId === $mainSiteId)
                    ? $originalId
                    : $this->findSyncedAttachmentId($originalId);

                if ($targetId > 0) {
                    wp_update_attachment_metadata($targetId, $data);
                }
            });
        });

        return $data;
    }

    /**
     * @param mixed $attachmentId
     * @param mixed $path
     * @param mixed $newPath
     */
    public function mediaConvert($attachmentId, $path, $newPath): void
    {
        $attachmentId = (int) $attachmentId;
        $path = (string) $path;
        $newPath = (string) $newPath;

        $oldName = basename($path);
        $newName = basename($newPath);
        $newUrl = (string) wp_get_attachment_url($attachmentId);

        $replacements = [$oldName => $newName];
        $metadata = wp_get_attachment_metadata($attachmentId);
        $sizes = is_array($metadata['sizes'] ?? null) ? $metadata['sizes'] : [];

        foreach ($sizes as $img) {
            if (is_array($img) && !empty($img['file'])) {
                $newThumb = (string) $img['file'];
                $oldThumb = str_replace($newName, $oldName, $newThumb);
                $replacements[$oldThumb] = $newThumb;
            }
        }

        global $wpdb;

        $this->forEachOtherSite(function () use ($wpdb, $attachmentId, $newUrl, $newPath, $replacements) {
            $targetId = $this->findSyncedAttachmentId($attachmentId);

            if ($targetId > 0) {
                wp_update_post(['ID' => $targetId, 'post_mime_type' => 'image/jpeg']);
                $wpdb->update($wpdb->posts, ['guid' => $newUrl], ['ID' => $targetId], ['%s'], ['%d']);

                $attachData = wp_generate_attachment_metadata($targetId, $newPath);
                update_post_meta($targetId, '_wp_attachment_metadata', $attachData);
            }

            AttachmentActions::replaceMediaReferencesInDatabase($replacements);
            do_action('media_replace_value', $attachmentId, $replacements);
        });
    }

    /**
     * @param mixed $attachmentId
     */
    public function addAttachment($attachmentId): void
    {
        if ($this->preventRecursion) {
            return;
        }

        $attachmentId = (int) $attachmentId;

        $this->withRecursionGuard(function () use ($attachmentId) {
            $attachment = get_post($attachmentId);
            if (!($attachment instanceof \WP_Post)) {
                return;
            }

            $currentSiteId = get_current_blog_id();
            $mainSiteId = get_main_network_id();

            $attr = [
                'post_mime_type' => $attachment->post_mime_type,
                'filename' => $attachment->guid,
                'post_title' => $attachment->post_title,
                'post_status' => $attachment->post_status,
                'post_parent' => 0,
                'post_content' => $attachment->post_content,
                'guid' => $attachment->guid,
                'post_date' => $attachment->post_date,
            ];

            $file = (string) get_attached_file($attachmentId);
            $metadata = wp_get_attachment_metadata($attachmentId);
            if (!is_array($metadata) || empty($metadata)) {
                $metadata = wp_generate_attachment_metadata($attachmentId, $file);
            }
            $metadata = is_array($metadata) ? $metadata : [];

            if (!isset($metadata['file'])) {
                $attachedMeta = (string) get_post_meta($attachmentId, '_wp_attached_file', true);
                $metadata['file'] = _wp_get_attachment_relative_path($attachedMeta) . basename($attachedMeta);
            }

            $originalIdOnMain = 0;

            $this->forEachOtherSite(function (int $blogId) use (
                $attachmentId,
                $mainSiteId,
                $attr,
                $file,
                $metadata,
                &$originalIdOnMain
            ) {
                $existingSynced = get_posts([
                    'post_type' => 'attachment',
                    'meta_key' => self::ORIGINAL_META_KEY,
                    'meta_value' => $attachmentId,
                    'fields' => 'ids',
                    'posts_per_page' => 1,
                ]);

                if (!empty($existingSynced)) {
                    if ($blogId !== $mainSiteId) {
                        $originalIdOnMain = (int) $existingSynced[0];
                    }
                    return;
                }

                $matchingByFile = get_posts([
                    'post_type' => 'attachment',
                    'fields' => 'ids',
                    'posts_per_page' => 1,
                    'meta_query' => [
                        'relation' => 'AND',
                        [
                            'key' => '_wp_attached_file',
                            'value' => $metadata['file'],
                        ],
                        [
                            'key' => self::ORIGINAL_META_KEY,
                            'compare' => 'NOT EXISTS',
                        ],
                    ],
                ]);

                if (empty($matchingByFile)) {
                    $insertedId = wp_insert_attachment($attr, $file);
                    if (!is_wp_error($insertedId) && $insertedId > 0) {
                        wp_update_attachment_metadata($insertedId, $metadata);
                        if ($blogId !== $mainSiteId) {
                            update_post_meta($insertedId, self::ORIGINAL_META_KEY, $attachmentId);
                        } else {
                            $originalIdOnMain = (int) $insertedId;
                        }
                    }
                } else {
                    $matchedId = (int) $matchingByFile[0];
                    if ($blogId !== $mainSiteId) {
                        update_post_meta($matchedId, self::ORIGINAL_META_KEY, $attachmentId);
                    } else {
                        $originalIdOnMain = $matchedId;
                    }
                }
            });

            if ($currentSiteId !== $mainSiteId && $originalIdOnMain > 0) {
                update_post_meta($attachmentId, self::ORIGINAL_META_KEY, $originalIdOnMain);
            }
        });
    }

    /**
     * @param mixed $attachmentId
     */
    public function deleteAttachment($attachmentId): void
    {
        if ($this->preventRecursion) {
            return;
        }

        $attachmentId = (int) $attachmentId;

        $this->withRecursionGuard(function () use ($attachmentId) {
            $originalId = $this->resolveRootOriginalId($attachmentId);
            if ($originalId <= 0) {
                return;
            }

            $mainSiteId = get_main_network_id();

            $this->forEachOtherSite(function (int $blogId) use ($mainSiteId, $originalId) {
                $targetId = ($blogId === $mainSiteId)
                    ? $originalId
                    : $this->findSyncedAttachmentId($originalId);

                if ($targetId > 0) {
                    wp_delete_attachment($targetId);
                }
            });
        });
    }

    /**
     * @param mixed $postId
     */
    public function editAttachment($postId): void
    {
        if ($this->preventRecursion) {
            return;
        }

        $postId = (int) $postId;

        $this->withRecursionGuard(function () use ($postId) {
            $originalId = $this->resolveRootOriginalId($postId);
            $submittedData = $_REQUEST['attachments'][$postId] ?? null;

            if ($originalId <= 0 || !is_array($submittedData) || empty($submittedData)) {
                return;
            }

            $mainSiteId = get_main_network_id();

            $this->forEachOtherSite(function (int $blogId) use ($mainSiteId, $originalId, $submittedData) {
                $targetId = ($blogId === $mainSiteId)
                    ? $originalId
                    : $this->findSyncedAttachmentId($originalId);

                if ($targetId > 0) {
                    foreach ($submittedData as $key => $value) {
                        update_post_meta($targetId, sanitize_key((string) $key), wp_unslash($value));
                    }
                }
            });
        });
    }

    public function syncMedia(): void
    {
        if (current_user_can('administrator') && is_super_admin()) {
            set_time_limit(0);

            $mainSiteId = get_main_network_id();
            $currentSiteId = get_current_blog_id();

            global $wpdb;

            switch_to_blog($mainSiteId);
            $wpdb->delete($wpdb->postmeta, ['meta_key' => self::ORIGINAL_META_KEY]);
            restore_current_blog();

            $networkSiteUrl = rtrim(network_site_url(), '/');

            foreach (get_sites() as $site) {
                switch_to_blog((int) $site->blog_id);

                try {
                    $homeUrl = get_home_url();
                    $duplicatedPrefix = $networkSiteUrl . $homeUrl;

                    $wpdb->query(
                        $wpdb->prepare(
                            "UPDATE {$wpdb->posts} SET guid = REPLACE(guid, %s, %s) WHERE guid LIKE %s",
                            $duplicatedPrefix,
                            $networkSiteUrl,
                            $wpdb->esc_like($duplicatedPrefix) . '%'
                        )
                    );
                    $wpdb->query(
                        $wpdb->prepare(
                            "UPDATE {$wpdb->posts} SET guid = REPLACE(guid, %s, %s) WHERE guid LIKE %s AND post_type = 'attachment'",
                            $homeUrl,
                            $networkSiteUrl,
                            $wpdb->esc_like($homeUrl) . '%'
                        )
                    );

                    $unsyncedIds = get_posts([
                        'post_type' => 'attachment',
                        'meta_key' => self::ORIGINAL_META_KEY,
                        'meta_compare' => 'NOT EXISTS',
                        'posts_per_page' => -1,
                        'fields' => 'ids',
                    ]);

                    foreach ($unsyncedIds as $unsyncedId) {
                        $this->addAttachment((int) $unsyncedId);
                    }

                    $wpdb->query(
                        "DELETE p1 FROM {$wpdb->posts} p1 INNER JOIN {$wpdb->posts} p2 "
                        . "WHERE p1.ID > p2.ID AND p1.post_title = p2.post_title "
                        . "AND p1.post_type = 'attachment' AND p2.post_type = 'attachment'"
                    );
                    $wpdb->query(
                        "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL"
                    );
                } finally {
                    restore_current_blog();
                }
            }

            if (get_current_blog_id() !== $currentSiteId) {
                switch_to_blog($currentSiteId);
            }
        }

        wp_safe_redirect(get_admin_url(null, 'network/settings.php'));
        exit;
    }

    private function resolveRootOriginalId(int $attachmentId): int
    {
        if (get_current_blog_id() === get_main_network_id()) {
            return $attachmentId;
        }

        return (int) get_post_meta($attachmentId, self::ORIGINAL_META_KEY, true);
    }

    private function findSyncedAttachmentId(int $originalAttachmentId): int
    {
        global $wpdb;

        $postId = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_value = %s AND meta_key = %s LIMIT 1",
                (string) $originalAttachmentId,
                self::ORIGINAL_META_KEY
            )
        );

        return $postId ? (int) $postId : 0;
    }

    /**
     * @param callable(int): void $callback
     */
    private function forEachOtherSite(callable $callback): void
    {
        $currentSiteId = get_current_blog_id();

        foreach (get_sites() as $site) {
            $blogId = (int) $site->blog_id;
            if ($blogId === $currentSiteId) {
                continue;
            }

            switch_to_blog($blogId);
            try {
                $callback($blogId);
            } finally {
                restore_current_blog();
            }
        }
    }

    private function withRecursionGuard(callable $callback): void
    {
        $this->preventRecursion = true;
        try {
            $callback();
        } finally {
            $this->preventRecursion = false;
        }
    }
}
