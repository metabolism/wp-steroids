<?php

declare(strict_types=1);

namespace WPS\Security;

class UploadPermissions
{
    public function registerAdminHooks(): void
    {
        add_action('admin_init', [$this, 'registerSettingsAndActions']);
        add_filter('wp_handle_upload_prefilter', [$this, 'cleanFilename']);
    }

    /**
     * @param mixed $file
     * @return mixed
     */
    public function cleanFilename($file)
    {
        if (!is_array($file) || !isset($file['name']) || !is_string($file['name'])) {
            return $file;
        }

        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        if ($extension === '') {
            return $file;
        }

        $quotedExt = preg_quote($extension, '/');
        $baseName = (string) preg_replace('/\.' . $quotedExt . '$/i', '', $file['name']);
        $baseName = (string) preg_replace('/-([0-9]+x[0-9]+)$/', '', $baseName);
        $baseName = str_replace(['ß', '·'], ['ss', '.'], $baseName);

        $file['name'] = sanitize_title($baseName) . '.' . strtolower($extension);

        return $file;
    }

    public function registerSettingsAndActions(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        if (isset($_GET['permissions']) && check_admin_referer('fix_permissions')) {
            $type = isset($_GET['type']) ? sanitize_key((string) wp_unslash($_GET['type'])) : 'all';
            $this->fixPermissions($type);
        }

        add_settings_field('fix_permissions', __('Permissions', 'wp-steroids'), static function () {

            $href = add_query_arg([
                'permissions' => '1',
                'type' => 'uploads',
                '_wpnonce' => wp_create_nonce('fix_permissions'),
            ], get_admin_url());

            printf(
                '<a class="button button-primary" href="%s">%s</a>',
                esc_url($href),
                esc_html__('Try to fix it', 'wp-steroids')
            );

        }, 'media');
    }

    public function fixPermissions(string $type = 'all'): void
    {
        if (
            current_user_can('administrator')
            && function_exists('posix_getpwuid')
            && function_exists('posix_geteuid')
        ) {
            $uploads = wp_upload_dir();
            $uploadDir = (string) ($uploads['path'] ?? '');
            $pwuid = posix_getpwuid(posix_geteuid());
            $webUser = is_array($pwuid) ? (string) ($pwuid['name'] ?? '') : '';

            if ($uploadDir !== '' && $webUser !== '' && is_dir($uploadDir)) {
                $this->chownRecursive($uploadDir, $webUser);
            }
        }

        wp_safe_redirect(get_admin_url(null, 'options-media.php'));
        exit;
    }

    private function chownRecursive(string $directory, string $user): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item instanceof \SplFileInfo && !$item->isLink()) {
                @chown($item->getPathname(), $user);
            }
        }

        @chown($directory, $user);
    }
}
