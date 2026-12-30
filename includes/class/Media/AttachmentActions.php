<?php

declare(strict_types=1);

namespace WPS\Media;

use WPS\Support\Config;

class AttachmentActions
{
    private const CROP_POSITIONS = [
        'center', 'top', 'bottom', 'left', 'right', 'top-center', 'bottom-center',
    ];

    public function __construct()
    {

        if (!is_admin()) {
            return;
        }

        add_filter('media_meta', [$this, 'mediaMeta'], 10, 2);
        add_action('delete_attachment', [$this, 'cleanGeneratedFiles']);
        add_filter('media_row_actions', [$this, 'mediaRowActions'], 10, 3);
        add_action('post_action_convert', [$this, 'postActionConvert']);
        add_action('post_action_regenerate_metadata', [$this, 'postActionRegenerateMetadata']);
        add_filter('wp_get_attachment_metadata', [$this, 'checkGeneratedFile'], 10, 2);

        if (!class_exists('WP_Smart_Crop')) {
            add_filter('attachment_fields_to_edit', [$this, 'addCropField'], 10, 2);
            add_action('edit_attachment', [$this, 'SaveAttachment']);
        }

        add_filter('manage_upload_columns', static function ($columns) {
            if (is_array($columns)) {
                $columns['filesize'] = 'File Size';
            }

            return $columns;
        });

        add_action('manage_media_custom_column', static function ($columnName, $mediaItem) {
            if ($columnName !== 'filesize' || !wp_attachment_is_image((int) $mediaItem)) {
                return;
            }

            $attachedFile = get_attached_file((int) $mediaItem);
            if (is_string($attachedFile) && is_file($attachedFile)) {
                echo esc_html((string) size_format(wp_filesize($attachedFile), 2));
            }
        }, 10, 2);
    }

    /**
     * @param mixed $postId
     */
    public function cleanGeneratedFiles($postId): void
    {
        $file = get_attached_file((int) $postId);
        if (!is_string($file) || !is_file($file)) {
            return;
        }

        $folder = dirname($file);
        $baseFilename = pathinfo(basename($file), PATHINFO_FILENAME);
        if ($baseFilename === '' || !is_dir($folder)) {
            return;
        }

        $pattern = '/^' . preg_quote($baseFilename, '/') . '-[0-9]+x[0-9]+(-c-default|-c-center)?(-[a-z0-9]*)?\.[a-z]{3,4}$/i';

        foreach (new \DirectoryIterator($folder) as $item) {
            if ($item->isFile() && preg_match($pattern, $item->getFilename()) === 1) {
                wp_delete_file($item->getPathname());
            }
        }
    }

    /**
     * @param mixed $actions
     * @param mixed $post
     * @param mixed $detached
     * @return mixed
     */
    public function mediaRowActions($actions, $post, $detached = false)
    {
        if (!is_array($actions) || !($post instanceof \WP_Post)) {
            return $actions;
        }

        if ($post->post_mime_type === 'image/png') {
            $actions['convert'] = $this->buildConvertLink($post);
        }

        $metadata = wp_get_attachment_metadata($post->ID);
        if (empty($metadata)) {
            $actions['fix_metadata'] = sprintf(
                '<a href="%s" class="submitregenerate aria-button-if-js" aria-label="%s">%s</a>',
                esc_url(wp_nonce_url("post.php?action=regenerate_metadata&post={$post->ID}", 'fix_metadata-post_' . $post->ID)),
                esc_attr(sprintf(__('Regenerate metadata &#8220;%s&#8221;', 'wp-steroids'), $post->post_title)),
                esc_html__('Regenerate metadata', 'wp-steroids')
            );
        }

        return $actions;
    }

    /**
     * @param mixed $html
     * @param mixed $post
     * @return mixed
     */
    public function mediaMeta($html, $post)
    {
        if (is_string($html) && $post instanceof \WP_Post && $post->post_mime_type === 'image/png') {
            $html .= $this->buildConvertLink($post);
        }

        return $html;
    }

    /**
     * @return string|false
     */
    public function convertToJpg(string $path)
    {
        if (!is_file($path) || mime_content_type($path) !== 'image/png') {
            return false;
        }

        $img = imagecreatefrompng($path);
        if ($img === false) {
            return false;
        }

        $width = imagesx($img);
        $height = imagesy($img);
        $background = imagecreatetruecolor($width, $height);
        if ($background === false) {
            imagedestroy($img);
            return false;
        }

        $white = (int) imagecolorallocate($background, 255, 255, 255);
        imagefill($background, 0, 0, $white);
        imagealphablending($background, true);
        imagecopy($background, $img, 0, 0, 0, 0, $width, $height);
        imagedestroy($img);

        $stem = (string) preg_replace('/\.png$/i', '', $path);
        $newPath = $stem . '.jpg';
        $suffix = 1;

        while (is_file($newPath)) {
            $newPath = $stem . '-' . $suffix . '.jpg';
            ++$suffix;
        }

        $compression = (int) Config::get(
            'image.resize.compression',
            Config::get('image.compression', 99)
        );
        $tmpPath = tempnam(sys_get_temp_dir(), 'wps_jpg_');

        if ($tmpPath === false) {
            imagedestroy($background);
            return false;
        }

        try {
            if (!imagejpeg($background, $tmpPath, $compression)) {
                return false;
            }

            $editor = wp_get_image_editor($tmpPath);
            if (is_wp_error($editor)) {
                return false;
            }

            $status = $editor->save($newPath, 'image/jpeg');

            return !is_wp_error($status) ? $newPath : false;
        } finally {
            imagedestroy($background);
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * @param mixed $postId
     */
    public function postActionRegenerateMetadata($postId): void
    {
        $postId = (int) $postId;
        $sendback = wp_get_referer() ?: admin_url('upload.php');
        $file = get_attached_file($postId);
        $post = get_post($postId);

        if (
            $post instanceof \WP_Post
            && is_string($file)
            && $file !== ''
            && is_file($file)
            && check_admin_referer('fix_metadata-post_' . $postId)
        ) {
            if (in_array($post->post_mime_type, ['image/svg', 'image/svg+xml'], true)) {
                $imageMeta = ['filesize' => wp_filesize($file)];
            } else {
                $imageSize = wp_getimagesize($file);
                $imageMeta = [
                    'width' => $imageSize[0] ?? 0,
                    'height' => $imageSize[1] ?? 0,
                    'filesize' => wp_filesize($file),
                    'file' => _wp_relative_upload_path($file),
                    'sizes' => [],
                ];

                $exifMeta = wp_read_image_metadata($file);
                if ($exifMeta) {
                    $imageMeta['image_meta'] = $exifMeta;
                }

                $pathInfo = pathinfo($file);
                $ext = $pathInfo['extension'] ?? '';
                if ($ext !== '') {
                    $thumbnail = substr($file, 0, -(strlen($ext) + 1)) . '-150x150.' . $ext;
                    if (is_readable($thumbnail)) {
                        $imageMeta['sizes']['thumbnail'] = [
                            'file' => basename($thumbnail),
                            'width' => 150,
                            'height' => 150,
                            'mime-type' => $imageSize['mime'] ?? 'image/jpeg',
                            'filesize' => wp_filesize($thumbnail),
                        ];
                    }
                }
            }

            wp_update_attachment_metadata($postId, $imageMeta);
        }

        wp_safe_redirect($sendback);
        exit;
    }

    /**
     * @param mixed $postId
     */
    public function postActionConvert($postId): void
    {
        $postId = (int) $postId;
        $sendback = wp_get_referer() ?: admin_url('upload.php');
        $path = get_attached_file($postId);
        $url = (string) wp_get_attachment_url($postId);

        if (
            is_string($path)
            && $path !== ''
            && check_admin_referer('convert-post_' . $postId)
            && ($newPath = $this->convertToJpg($path)) !== false
        ) {
            $oldName = basename($path);
            $newName = basename($newPath);
            $newUrl = str_replace($oldName, $newName, $url);

            $oldStem = pathinfo($oldName, PATHINFO_FILENAME);
            $newStem = pathinfo($newName, PATHINFO_FILENAME);

            $replacements = [$oldName => $newName];
            wp_delete_file($path);

            $metadata = wp_get_attachment_metadata($postId);
            $sizes = is_array($metadata['sizes'] ?? null) ? $metadata['sizes'] : [];

            foreach ($sizes as $sizeData) {
                if (!is_array($sizeData) || empty($sizeData['file'])) {
                    continue;
                }

                $oldThumbFile = (string) $sizeData['file'];
                $thumbPath = dirname($path) . '/' . $oldThumbFile;

                if (is_file($thumbPath)) {
                    $newThumbFile = (string) preg_replace('/\.png$/i', '.jpg', $oldThumbFile);
                    if ($oldStem !== $newStem) {
                        $newThumbFile = str_replace($oldStem, $newStem, $newThumbFile);
                    }

                    $replacements[$oldThumbFile] = $newThumbFile;
                    wp_delete_file($thumbPath);
                }
            }

            wp_update_post(['ID' => $postId, 'post_mime_type' => 'image/jpeg']);

            global $wpdb;
            $wpdb->update($wpdb->posts, ['guid' => $newUrl], ['ID' => $postId], ['%s'], ['%d']);

            $attachedMeta = (string) get_post_meta($postId, '_wp_attached_file', true);
            update_post_meta($postId, '_wp_attached_file', str_replace($oldName, $newName, $attachedMeta));

            require_once ABSPATH . 'wp-admin/includes/image.php';
            $newAttachData = wp_generate_attachment_metadata($postId, $newPath);
            update_post_meta($postId, '_wp_attachment_metadata', $newAttachData);

            self::replaceMediaReferencesInDatabase($replacements);

            do_action('media_replace_value', $postId, $replacements);
            do_action('media_convert', $postId, $path, $newPath);
        }

        wp_safe_redirect($sendback);
        exit;
    }

    /**
     * @param array<string, string> $replacements
     */
    public static function replaceMediaReferencesInDatabase(array $replacements): void
    {
        global $wpdb;

        foreach ($replacements as $old => $new) {
            $oldNeedle = '/' . $old;
            $newNeedle = '/' . $new;
            $likePattern = '%' . $wpdb->esc_like($oldNeedle) . '%';

            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
                    $oldNeedle,
                    $newNeedle,
                    $likePattern
                )
            );
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_value LIKE %s",
                    $oldNeedle,
                    $newNeedle,
                    $likePattern
                )
            );
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$wpdb->options} SET option_value = REPLACE(option_value, %s, %s) WHERE option_value LIKE %s",
                    $oldNeedle,
                    $newNeedle,
                    $likePattern
                )
            );
        }
    }

    /**
     * @param mixed $formFields
     * @param mixed $post
     * @return mixed
     */
    public function addCropField($formFields, $post)
    {
        if (!is_array($formFields) || !($post instanceof \WP_Post)) {
            return $formFields;
        }

        $fieldValue = (string) get_post_meta($post->ID, 'crop', true);
        $optionsHtml = '';

        foreach (self::CROP_POSITIONS as $option) {
            $optionsHtml .= sprintf(
                '<option value="%s" %s>%s</option>',
                esc_attr($option),
                selected($fieldValue, $option, false),
                esc_html((string) __t(ucfirst(str_replace('-', ' ', $option))))
            );
        }

        $formFields['crop'] = [
            'value' => $fieldValue,
            'label' => __t('Crop'),
            'input' => 'select',
            'select' => sprintf('<select name="attachments[%d][crop]">%s</select>', $post->ID, $optionsHtml),
        ];

        return $formFields;
    }

    /**
     * @param mixed $attachmentId
     */
    public function SaveAttachment($attachmentId): void
    {
        $attachmentId = (int) $attachmentId;
        $submitted = $_REQUEST['attachments'][$attachmentId]['crop'] ?? null;

        if (is_string($submitted)) {
            $sanitized = sanitize_key(wp_unslash($submitted));
            if (in_array($sanitized, self::CROP_POSITIONS, true)) {
                update_post_meta($attachmentId, 'crop', $sanitized);
            }
        }
    }

    /**
     * @param mixed $data
     * @param mixed $attachmentId
     * @return mixed
     */
    public function checkGeneratedFile($data, $attachmentId)
    {
        if (!is_array($data) || !wp_doing_ajax() || ($_POST['action'] ?? '') !== 'query-attachments') {
            return $data;
        }

        $thumbFile = $data['sizes']['thumbnail']['file'] ?? '';
        $mainFile = $data['file'] ?? '';

        if (!is_string($thumbFile) || $thumbFile === '' || !is_string($mainFile) || $mainFile === '') {
            return $data;
        }

        $uploads = wp_get_upload_dir();
        $baseDir = (string) ($uploads['basedir'] ?? '');
        $relativeDir = str_replace(wp_basename($mainFile), '', $mainFile);
        $sourcePath = $baseDir . '/' . $mainFile;
        $thumbPath = $baseDir . '/' . $relativeDir . $thumbFile;

        if (!is_file($thumbPath) && is_file($sourcePath)) {
            $editor = wp_get_image_editor($sourcePath);
            if (!is_wp_error($editor)) {
                $width = (int) ($data['sizes']['thumbnail']['width'] ?? 150);
                $height = (int) ($data['sizes']['thumbnail']['height'] ?? 150);
                $editor->resize($width, $height, true);
                $editor->save($thumbPath);
            }
        }

        return $data;
    }

    private function buildConvertLink(\WP_Post $post): string
    {
        return sprintf(
            '<a href="%s" class="submitconvert aria-button-if-js" aria-label="%s">%s</a>',
            esc_url(wp_nonce_url("post.php?action=convert&post={$post->ID}", 'convert-post_' . $post->ID)),
            esc_attr(sprintf(__('Convert &#8220;%s&#8221;', 'wp-steroids'), $post->post_title)),
            esc_html__('Convert to jpg', 'wp-steroids')
        );
    }
}
