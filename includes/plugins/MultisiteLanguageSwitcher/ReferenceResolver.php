<?php

declare(strict_types=1);

namespace WPS\Plugins\MultisiteLanguageSwitcher;

class ReferenceResolver
{
    private const MEDIA_TYPES = ['image', 'file', 'gallery'];
    private const CONTENT_TYPES = ['post_object', 'taxonomy', 'relationship'];
    public const REMAPPABLE_ACF_TYPES = ['image', 'file', 'post_object', 'taxonomy', 'relationship', 'gallery', 'link'];

    public static function getLocale(int $blogId = 0): string
    {
        $resolvedBlogId = $blogId > 0 ? $blogId : get_current_blog_id();
        $wpLang = (string) get_blog_option($resolvedBlogId, 'WPLANG');

        return $wpLang !== '' ? $wpLang : 'en_US';
    }

    /**
     * @param mixed $value
     * @return int|array<string, mixed>|null
     */
    public function resolveForTargetBlog(int $originBlogId, int $targetBlogId, int $mainSiteId, $value, string $type)
    {
        if (empty($value) || $originBlogId <= 0) {
            return null;
        }

        if (in_array($type, self::MEDIA_TYPES, true)) {
            return $this->resolveSharedAttachmentId($originBlogId, $targetBlogId, $mainSiteId, (int) $value);
        }

        if (in_array($type, self::CONTENT_TYPES, true)) {
            return $this->resolveTranslatedObjectId($originBlogId, (int) $value, $type === 'taxonomy');
        }

        if ($type === 'link' && is_array($value)) {
            return $this->resolveTranslatedLinkField($originBlogId, $value);
        }

        return null;
    }

    /**
     * @param mixed $metaValue
     * @return mixed
     */
    public function remapAcfFieldValue(
        int $originBlogId,
        int $targetBlogId,
        int $mainSiteId,
        $metaValue,
        string $fieldType
    ) {
        if (is_array($metaValue) && $fieldType !== 'link') {
            $mapped = [];
            foreach ($metaValue as $singleValue) {
                $mapped[] = $this->resolveForTargetBlog($originBlogId, $targetBlogId, $mainSiteId, $singleValue, $fieldType);
            }

            return array_values(array_filter($mapped));
        }

        return $this->resolveForTargetBlog($originBlogId, $targetBlogId, $mainSiteId, $metaValue, $fieldType);
    }

    private function resolveSharedAttachmentId(int $originBlogId, int $targetBlogId, int $mainSiteId, int $attachmentId): ?int
    {
        if ($originBlogId === $mainSiteId) {
            $originalId = $attachmentId;
        } else {
            switch_to_blog($originBlogId);
            try {
                $originalId = (int) get_post_meta($attachmentId, '_wp_original_attachment_id', true);
            } finally {
                restore_current_blog();
            }
        }

        if ($originalId <= 0) {
            return null;
        }

        if ($targetBlogId === $mainSiteId) {
            return $originalId;
        }

        $attachments = get_posts([
            'numberposts' => 1,
            'post_type' => 'attachment',
            'meta_key' => '_wp_original_attachment_id',
            'meta_value' => $originalId,
            'fields' => 'ids',
        ]);

        return !empty($attachments[0]) ? (int) $attachments[0] : 0;
    }

    private function resolveTranslatedObjectId(int $originBlogId, int $sourceId, bool $isTerm): int
    {
        $targetLang = self::getLocale();
        $optionKey = ($isTerm ? 'msls_term_' : 'msls_') . $sourceId;

        switch_to_blog($originBlogId);
        try {
            $translations = get_option($optionKey, []);
        } finally {
            restore_current_blog();
        }

        return is_array($translations) && isset($translations[$targetLang])
            ? (int) $translations[$targetLang]
            : 0;
    }

    /**
     * @param array<string, mixed> $linkValue
     * @return array<string, mixed>
     */
    private function resolveTranslatedLinkField(int $originBlogId, array $linkValue): array
    {
        $sourcePostId = (int) ($linkValue['post_id'] ?? 0);
        if ($sourcePostId <= 0) {
            return $linkValue;
        }

        unset($linkValue['post_id']);
        $translatedPostId = $this->resolveTranslatedObjectId($originBlogId, $sourcePostId, false);

        if ($translatedPostId > 0) {
            $translatedPost = get_post($translatedPostId);
            if ($translatedPost instanceof \WP_Post) {
                return [
                    'title' => $translatedPost->post_title,
                    'url' => get_permalink($translatedPost->ID),
                    'target' => $linkValue['target'] ?? null,
                    'aria_label' => $linkValue['aria_label'] ?? null,
                    'post_id' => $translatedPost->ID,
                    'is_title' => $linkValue['is_title'] ?? null,
                ];
            }
        }

        return $linkValue;
    }
}
