<?php

declare(strict_types=1);

namespace WPS\Media;

use enshrined\svgSanitize\Sanitizer;
use WPS\Support\Config;

class Svg
{
    private const SVG_MIMES = ['image/svg+xml', 'image/svg'];

    public function __construct()
    {

        if (!is_admin() || !Config::get('image.svg', true)) {
            return;
        }

        add_filter('wp_get_attachment_image_src', [$this, 'onePixelFix'], 10, 4);
        add_filter('wp_handle_upload_prefilter', [$this, 'sanitizeSVG']);
        add_filter('upload_mimes', [$this, 'uploadMimes']);
        add_filter('acf/validate_is_image_attachment/vector_mime_types', [$this, 'uploadMimes']);
        add_filter('file_is_displayable_image', [$this, 'fileIsDisplayableImage'], 10, 2);
        add_filter('wp_get_attachment_metadata', [$this, 'metadataErrorFix'], 10, 2);
        add_filter('wp_check_filetype_and_ext', [$this, 'fixMimeTypeSvg'], 75, 4);
        add_filter('get_image_tag', [$this, 'getImageTag'], 10, 6);
    }

    /**
     * @param mixed $data
     * @param mixed $postId
     * @return mixed
     */
    public function metadataErrorFix($data, $postId)
    {
        if (is_wp_error($data)) {
            $attachedFile = get_attached_file((int) $postId);
            if (is_string($attachedFile) && $attachedFile !== '') {
                $data = wp_generate_attachment_metadata((int) $postId, $attachedFile);
                wp_update_attachment_metadata((int) $postId, $data);
            }
        }

        return $data;
    }

    /**
     * @param mixed $result
     * @param mixed $path
     */
    public function fileIsDisplayableImage($result, $path): bool
    {
        if (is_string($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
            return true;
        }

        return (bool) $result;
    }

    /**
     * @param mixed $mimes
     * @return mixed
     */
    public function uploadMimes($mimes)
    {
        if (is_array($mimes)) {
            $mimes['svg'] = 'image/svg';
            $mimes['svgz'] = 'image/svg+xml';
        }

        return $mimes;
    }

    /**
     * @param mixed $data
     * @param mixed $file
     * @param mixed $filename
     * @param mixed $mimes
     * @return mixed
     */
    public function fixMimeTypeSvg($data = null, $file = null, $filename = null, $mimes = null)
    {
        if (!is_array($data)) {
            return $data;
        }

        $ext = (string) ($data['ext'] ?? '');
        if ($ext === '' && is_string($filename) && $filename !== '') {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        }

        if ($ext === 'svg') {
            $data['type'] = 'image/svg';
            $data['ext'] = 'svg';
        } elseif ($ext === 'svgz') {
            $data['type'] = 'image/svg+xml';
            $data['ext'] = 'svgz';
        }

        return $data;
    }

    /**
     * @param mixed $html
     * @param mixed $id
     * @param mixed $alt
     * @param mixed $title
     * @param mixed $align
     * @param mixed $size
     * @return mixed
     */
    public function getImageTag($html, $id, $alt, $title, $align, $size)
    {
        if (!is_string($html)) {
            return $html;
        }

        $mime = get_post_mime_type((int) $id);
        if (!in_array($mime, self::SVG_MIMES, true)) {
            return $html;
        }

        if (is_array($size)) {
            $width = $size[0] ?? false;
            $height = $size[1] ?? false;
        } else {
            $sizeName = (string) $size;
            $width = get_option("{$sizeName}_size_w", false);
            $height = get_option("{$sizeName}_size_h", false);
        }

        if ($width && $height) {
            $html = str_replace('width="1" ', sprintf('width="%s" ', esc_attr((string) $width)), $html);
            $html = str_replace('height="1" ', sprintf('height="%s" ', esc_attr((string) $height)), $html);
        } else {
            $html = str_replace(['width="1" ', 'height="1" '], '', $html);
        }

        return $html;
    }

    /**
     * @param mixed $file
     * @return mixed
     */
    public function sanitizeSVG($file)
    {
        if (
            is_array($file)
            && isset($file['type'], $file['tmp_name'])
            && in_array($file['type'], self::SVG_MIMES, true)
            && !$this->sanitize((string) $file['tmp_name'])
        ) {
            $file['error'] = __(
                "Sorry, this file couldn't be sanitized so for security reasons wasn't uploaded",
                'wp-steroids'
            );
        }

        return $file;
    }

    /**
     * @param mixed $image
     * @param mixed $attachmentId
     * @param mixed $size
     * @param mixed $icon
     * @return mixed
     */
    public function onePixelFix($image, $attachmentId, $size = null, $icon = null)
    {
        if (is_array($image) && in_array(get_post_mime_type((int) $attachmentId), self::SVG_MIMES, true)) {
            $image[1] = false;
            $image[2] = false;
        }

        return $image;
    }

    protected function sanitize(string $file): bool
    {
        if (!is_file($file)) {
            return false;
        }

        $dirty = file_get_contents($file);
        if ($dirty === false || $dirty === '') {
            return false;
        }

        $isZipped = $this->is_gzipped($dirty);
        if ($isZipped) {
            $decoded = gzdecode($dirty);
            if ($decoded === false) {
                return false;
            }
            $dirty = $decoded;
        }

        $sanitizer = new Sanitizer();
        $clean = $sanitizer->sanitize($dirty);
        if ($clean === false) {
            return false;
        }

        if ($isZipped) {
            $encoded = gzencode($clean);
            if ($encoded === false) {
                return false;
            }
            $clean = $encoded;
        }

        return file_put_contents($file, $clean) !== false;
    }

    protected function is_gzipped(string $contents): bool
    {
        return str_starts_with($contents, "\x1f\x8b\x08");
    }
}
