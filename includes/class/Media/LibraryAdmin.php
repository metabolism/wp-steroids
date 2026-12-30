<?php

declare(strict_types=1);

namespace WPS\Media;

use WPS\Support\Config;

class LibraryAdmin
{
    private const GENERATED_THUMBNAIL_REGEX = '/(?!.*150x150).*-[0-9]+x[0-9]+(-c-default|-c-center)?(-[a-z0-9]*)?\.[a-z]{3,4}$/i';

    public function __construct()
    {

        if (is_admin()) {
            add_action('admin_init', [$this, 'adminInit']);
            add_action('wpmu_options', [$this, 'wpmuOptions']);
        }
    }

    public function wpmuOptions(): void
    {
        echo '<h2>' . esc_html__('Images', 'wp-steroids') . '</h2>';
        echo '<table id="thumbnails" class="form-table"><tbody>';

        $thumbnails = $this->getThumbnails(true);
        $count = count($thumbnails);

        if ($count > 0) {
            $clearUrl = add_query_arg([
                'clear_all_thumbnails' => '1',
                '_wpnonce' => wp_create_nonce('clear_all_thumbnails'),
            ], get_admin_url());

            printf(
                '<tr><th scope="row">%s</th><td><a class="button button-primary" href="%s">%s</a></td></tr>',
                esc_html__('Generated thumbnails', 'wp-steroids'),
                esc_url($clearUrl),
                esc_html(sprintf('Remove %d image(s)', $count))
            );
        }

        if (Config::get('multisite.shared_media', false)) {
            $syncUrl = add_query_arg([
                'syncronize_images' => '1',
                '_wpnonce' => wp_create_nonce('syncronize_images'),
            ], get_admin_url());

            printf(
                '<tr><th scope="row">%s</th><td><a class="button button-primary" href="%s">%s</a></td></tr>',
                esc_html__('Multisite', 'wp-steroids'),
                esc_url($syncUrl),
                esc_html__('Synchronize images', 'wp-steroids')
            );
        }

        echo '</tbody></table>';
    }

    public function adminInit(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        if (isset($_GET['clear_thumbnails']) && check_admin_referer('clear_thumbnails')) {
            $this->clearThumbnails(false);
        }

        if (isset($_GET['clear_all_thumbnails']) && check_admin_referer('clear_all_thumbnails')) {
            $this->clearThumbnails(true);
        }

        add_settings_field('clean_image_thumbnails', __('Generated thumbnails', 'wp-steroids'), function () {

            $count = count($this->getThumbnails());
            if ($count > 0) {
                $href = add_query_arg([
                    'clear_thumbnails' => '1',
                    '_wpnonce' => wp_create_nonce('clear_thumbnails'),
                ], get_admin_url());

                printf(
                    '<a class="button button-primary" href="%s">%s %d image(s)</a>',
                    esc_url($href),
                    esc_html__('Remove', 'wp-steroids'),
                    $count
                );
            } else {
                echo esc_html__('Nothing to remove', 'wp-steroids');
            }

        }, 'media');
    }

    /**
     * @return array<int, string>
     */
    private function getThumbnails(bool $all = false): array
    {
        $uploads = wp_upload_dir();
        $folder = (string) ($uploads['basedir'] ?? '');

        if (
            !$all
            && is_multisite()
            && get_current_blog_id() !== 1
            && !Config::get('multisite.shared_media', false)
        ) {
            $folder .= '/sites/' . get_current_blog_id() . '/';
        }

        if ($folder === '' || !is_dir($folder)) {
            return [];
        }

        $files = [];
        $dirIterator = new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS);
        $iterator = new \RecursiveIteratorIterator($dirIterator);
        $matches = new \RegexIterator($iterator, self::GENERATED_THUMBNAIL_REGEX, \RegexIterator::GET_MATCH);

        foreach ($matches as $match) {
            if (isset($match[0]) && is_file($match[0])) {
                $files[] = $match[0];
            }
        }

        return $files;
    }

    private function clearThumbnails(bool $all = false): void
    {
        if (current_user_can('administrator') && (!$all || is_super_admin())) {
            foreach ($this->getThumbnails($all) as $file) {
                if (is_file($file)) {
                    wp_delete_file($file);
                }
            }
        }

        clearstatcache();

        wp_safe_redirect(get_admin_url(null, $all ? 'network/settings.php' : 'options-media.php'));
        exit;
    }
}
