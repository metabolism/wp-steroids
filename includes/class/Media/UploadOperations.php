<?php

declare(strict_types=1);

namespace WPS\Media;

use WPS\Support\Config;

class UploadOperations
{
    private const SKIP_RESIZE_SUFFIXES = ['hd', 'cmjk', 'cmyk', 'cmjn'];
    private const RESIZABLE_MIMES = ['image/png', 'image/jpeg', 'image/jpg'];
    /** @var array<string, mixed>|null */
    private static ?array $uploadDirCache = null;

    public function __construct()
    {

        add_filter('upload_dir', [$this, 'uploadDir'], 10, 1);
        add_filter('wp_calculate_image_srcset_meta', '__return_null');
        add_filter('wp_img_tag_add_auto_sizes', '__return_false');
        add_filter('intermediate_image_sizes', [$this, 'intermediateImageSizesAdvanced']);
        add_filter('image_size_names_choose', [$this, 'intermediateImageSizesAdvanced']);
        add_action('init', [$this, 'removeImageSizes']);
        add_filter('wp_handle_upload_prefilter', [$this, 'uploadPrefilter']);

        if (is_admin()) {
            add_filter('wp_handle_upload', [$this, 'uploadResize']);
            add_action('post-plupload-upload-ui', [$this, 'addUploadInformation']);
        }
    }

    /**
     * @param array<int, string> $allowedTypes
     * @return array<string, string>|\WP_Error
     */
    public static function upload(
        string $fileKey = 'file',
        array $allowedTypes = ['image/jpeg', 'image/jpg', 'image/gif', 'image/png'],
        string $path = '/user',
        int $maxSize = 1048576
    ) {
        if (empty($_FILES[$fileKey]) || !is_array($_FILES[$fileKey])) {
            return new \WP_Error('empty', 'File ' . $fileKey . ' is empty');
        }

        $file = $_FILES[$fileKey];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return new \WP_Error('error_upload', 'There was an error uploading your file.');
        }

        if ((int) ($file['size'] ?? 0) > $maxSize) {
            return new \WP_Error('file_size', 'The file is too large');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $mimeType = $tmpName !== '' ? (string) mime_content_type($tmpName) : '';

        if (!in_array($mimeType, $allowedTypes, true)) {
            return new \WP_Error('file_format', 'Sorry, this file format is not permitted');
        }

        $originalName = basename((string) ($file['name'] ?? 'upload'));
        $safeName = (string) preg_replace('/[^A-Z0-9._-]/i', '_', $originalName);
        $targetFile = '/' . uniqid('', true) . '_' . $safeName;

        $uploads = wp_upload_dir();
        $uploadDir = (string) ($uploads['path'] ?? '');

        if (!is_dir($uploadDir) && !wp_mkdir_p($uploadDir)) {
            return new \WP_Error('right', 'Upload directory is not writable.');
        }

        if (!is_writable($uploadDir)) {
            return new \WP_Error('right', 'Upload directory is not writable.');
        }

        if (!move_uploaded_file($tmpName, $uploadDir . $targetFile)) {
            return new \WP_Error('move', 'There was an error while writing the file.');
        }

        $uploadsConstant = defined('UPLOADS') ? str_replace('..', '', (string) UPLOADS) : 'wp-content/uploads';

        return [
            'filename' => $uploadsConstant . $path . $targetFile,
            'original_filename' => $originalName,
            'type' => $mimeType,
        ];
    }

    /**
     * @param mixed $arr
     * @return mixed
     */
    public function uploadDir($arr)
    {
        if (!is_array($arr)) {
            return $arr;
        }

        if (self::$uploadDirCache !== null) {
            return self::$uploadDirCache;
        }

        $homeUrl = get_home_url();

        $arr['path'] = $this->normalizePath((string) ($arr['path'] ?? ''), DIRECTORY_SEPARATOR);
        $arr['basedir'] = $this->normalizePath((string) ($arr['basedir'] ?? ''), DIRECTORY_SEPARATOR);
        $arr['url'] = $this->normalizePath((string) ($arr['url'] ?? ''), '/');
        $arr['baseurl'] = $this->normalizePath((string) ($arr['baseurl'] ?? ''), '/');
        $arr['relative'] = str_replace($homeUrl, '', $arr['baseurl']);

        if (Config::get('multisite.shared_media', false) && is_multisite() && !is_main_site()) {
            $mainBlogUrl = get_home_url(get_main_site_id());
            $multisiteSegment = '/sites/' . get_current_blog_id();

            $arr['path'] = str_replace($multisiteSegment, '', $arr['path']);
            $arr['basedir'] = str_replace($multisiteSegment, '', $arr['basedir']);
            $arr['url'] = str_replace($homeUrl, $mainBlogUrl, str_replace($multisiteSegment, '', $arr['url']));
            $arr['baseurl'] = str_replace($homeUrl, $mainBlogUrl, str_replace($multisiteSegment, '', $arr['baseurl']));
            $arr['relative'] = str_replace($multisiteSegment, '', $arr['relative']);
        }

        self::$uploadDirCache = $arr;

        return $arr;
    }

    /**
     * @param mixed $imageData
     * @return mixed
     */
    public function uploadResize($imageData)
    {
        if (!is_array($imageData)) {
            return $imageData;
        }

        $uploadedName = isset($_POST['name']) ? (string) wp_unslash($_POST['name']) : basename((string) ($imageData['file'] ?? ''));
        if ($this->shouldSkipResize($uploadedName)) {
            return $imageData;
        }

        $type = (string) ($imageData['type'] ?? '');
        if (!in_array($type, self::RESIZABLE_MIMES, true) || !Config::get('image.resize', false)) {
            return $imageData;
        }

        $src = (string) ($imageData['file'] ?? '');
        $editor = wp_get_image_editor($src);
        if (is_wp_error($editor)) {
            return $imageData;
        }

        $sizes = $editor->get_size();
        $maxHeight = (int) Config::get('image.resize.max_height', 2160);
        $maxWidth = (int) Config::get('image.resize.max_width', 1920);
        $compression = (int) Config::get(
            'image.resize.compression',
            Config::get('image.compression', 99)
        );

        if ((int) ($sizes['width'] ?? 0) > $maxWidth || (int) ($sizes['height'] ?? 0) > $maxHeight) {
            $editor->resize($maxWidth, $maxHeight);
        }

        $editor->set_quality($compression);
        $editor->save($src);

        return $imageData;
    }

    /**
     * @param mixed $sizes
     * @return mixed
     */
    public function intermediateImageSizesAdvanced($sizes)
    {
        if (!is_array($sizes)) {
            return $sizes;
        }

        foreach ($sizes as $index => $size) {
            if ($size !== 'thumbnail' && $index !== 'thumbnail') {
                unset($sizes[$index]);
            }
        }

        return $sizes;
    }

    /**
     * @return array<int, string>
     */
    public function removeImageSizes(): array
    {
        $sizes = get_intermediate_image_sizes();

        foreach ($sizes as $size) {
            if ($size !== 'thumbnail') {
                remove_image_size($size);
            }
        }

        return $sizes;
    }

    /**
     * @param mixed $file
     * @return mixed
     */
    public function uploadPrefilter($file)
    {
        if (!is_array($file)) {
            return $file;
        }

        $limitMb = (float) Config::get('image.max_size', 0);
        if ($limitMb <= 0) {
            return $file;
        }

        $sizeKb = ((int) ($file['size'] ?? 0)) / 1024;
        $type = (string) ($file['type'] ?? '');

        if (str_contains($type, 'image') && $sizeKb > ($limitMb * 1024)) {
            $file['error'] = 'Image files must be smaller than ' . $limitMb . 'Mb';
        }

        return $file;
    }

    public function addUploadInformation(): void
    {
        $maxHeight = (int) Config::get('image.resize.max_height', 2160);
        $maxWidth = (int) Config::get('image.resize.max_width', 1920);
        $uploadCompression = (int) Config::get(
            'image.resize.compression',
            Config::get('image.compression', 99)
        );
        $flyCompression = (int) Config::get('image.compression', 95);
        $maxSize = Config::get('image.max_size', false);

        ?>
        <p class="wps-upload-info">
            <b>Pro tips:</b> Images are resized on upload (max <?= esc_html((string) $maxWidth) ?>×<?= esc_html((string) $maxHeight) ?>, compression: <?= esc_html((string) $uploadCompression) ?>%) and on front (compression: <?= esc_html((string) $flyCompression) ?>%).<br/>
            Avoid pre-compressed images; prefer high-quality 72dpi. Use PNG only for transparency.<br/>
            Use xxx-hd.jpg, xxx-cmyk.jpg, or xxx-cmjn.jpg to skip resizing.
        </p>
        <?php if ($maxSize): ?>
            <p>
                Maximum upload image file size: <?= esc_html((string) $maxSize) ?>Mb.
            </p>
        <?php endif;
    }

    private function shouldSkipResize(string $filename): bool
    {
        $stem = strtolower((string) pathinfo($filename, PATHINFO_FILENAME));
        if ($stem === '') {
            return false;
        }

        $tokens = explode('_', str_replace('-', '_', $stem));
        $lastToken = end($tokens);

        return is_string($lastToken) && in_array($lastToken, self::SKIP_RESIZE_SUFFIXES, true);
    }

    private function normalizePath(string $path, string $separator): string
    {
        if ($path === '') {
            return '';
        }

        $prefix = '';
        if ($separator === '/' && preg_match('#^[a-z]+://[^/]+#i', $path, $matches) === 1) {
            $prefix = $matches[0];
            $path = substr($path, strlen($prefix));
        }

        $isLeadingSlash = str_starts_with($path, $separator);
        $segments = explode($separator, $path);
        $resolved = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($resolved);
                continue;
            }
            $resolved[] = $segment;
        }

        return $prefix . ($isLeadingSlash ? $separator : '') . implode($separator, $resolved);
    }
}
