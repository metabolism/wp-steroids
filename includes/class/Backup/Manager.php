<?php

declare(strict_types=1);

namespace WPS\Backup;

use Ifsnop\Mysqldump\Mysqldump;

class Manager
{
    private const EXCLUDED_UPLOAD_DIRS = [
        'wpallimport',
        'cache',
        'wpcf7_uploads',
        'acf-thumbnails',
        'wp-personal-data-exports',
    ];

    private const EXCLUDED_THUMBNAIL_PATTERN = '/(?!.*150x150).*-[0-9]+x[0-9]+(-c-default|-c-center)?\.[a-z]{3,4}$/i';

    private ?\ZipArchive $zip = null;

    public function __construct()
    {
        if (!is_admin() || !WP_DEBUG) {
            return;
        }

        add_action('admin_init', [$this, 'adminInit']);
        add_action('wpmu_options', [$this, 'wpmuOptions']);
    }

    /**
     * @param string|array<int, string> $source
     * @param array<int, string> $exclude
     * @param string|false $excludePattern
     */
    public function dumpFolder($source, array $exclude = [], $excludePattern = false): bool
    {
        if ($this->zip === null) {
            return false;
        }

        $sources = is_string($source) ? [$source] : (array) $source;
        $hasMultipleRoots = count($sources) > 1;

        foreach ($sources as $rawSource) {
            $realSource = realpath((string) $rawSource);
            if ($realSource === false) {
                continue;
            }

            $normalizedSource = str_replace('\\', '/', $realSource);
            $folderPrefix = '';

            if ($hasMultipleRoots) {
                $folderPrefix = basename($normalizedSource) . '/';
                $this->zip->addEmptyDir($folderPrefix);
            }

            if (is_dir($normalizedSource)) {
                $filter = static function (\SplFileInfo $file, $key, \RecursiveDirectoryIterator $iterator) use ($exclude): bool {
                    if ($iterator->hasChildren()) {
                        return !in_array($file->getFilename(), $exclude, true);
                    }

                    return $file->isFile();
                };

                $dirIterator = new \RecursiveDirectoryIterator($normalizedSource, \FilesystemIterator::SKIP_DOTS);
                $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator($dirIterator, $filter));

                foreach ($iterator as $fileInfo) {
                    $filePath = str_replace('\\', '/', (string) $fileInfo);
                    if (is_string($excludePattern) && $excludePattern !== '' && preg_match($excludePattern, $filePath) === 1) {
                        continue;
                    }

                    $realFile = realpath($filePath);
                    if ($realFile === false) {
                        continue;
                    }

                    $normalizedFile = str_replace('\\', '/', $realFile);
                    $relative = substr($normalizedFile, strlen($normalizedSource) + 1);

                    if (is_dir($normalizedFile)) {
                        $this->zip->addEmptyDir($folderPrefix . $relative . '/');
                    } elseif (is_file($normalizedFile)) {
                        $localName = $folderPrefix . $relative;
                        $this->zip->addFile($normalizedFile, $localName);
                        $this->zip->setCompressionName($localName, \ZipArchive::CM_STORE);
                    }
                }
            } elseif (is_file($normalizedSource)) {
                $localName = $folderPrefix . basename($normalizedSource);
                $this->zip->addFile($normalizedSource, $localName);
                $this->zip->setCompressionName($localName, \ZipArchive::CM_STORE);
            }
        }

        return true;
    }

    /**
     * @return \WP_Error|\ZipArchive
     */
    public function init(string $destination)
    {
        if (!extension_loaded('zip')) {
            return new \WP_Error('zip_extension', 'Zip Extension is not loaded');
        }

        $this->zip = new \ZipArchive();

        if ($this->zip->open($destination, \ZipArchive::CREATE) !== true) {
            return new \WP_Error('archive', "Can't create archive file");
        }

        return $this->zip;
    }

    public function close(): bool
    {
        return $this->zip !== null && $this->zip->close();
    }

    public function wpmuOptions(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        $nonce = wp_create_nonce('download_mu_backup');
        $baseUrl = get_admin_url();

        $buttons = [
            'all' => __('Download All', 'wp-steroids'),
            'sql' => __('Download SQL', 'wp-steroids'),
            'uploads' => __('Download Uploads', 'wp-steroids'),
        ];

        echo '<table id="backup" class="form-table"><tbody><tr>';
        echo '<th scope="row"><h2>' . esc_html__('Backup', 'wp-steroids') . '</h2></th><td>';

        foreach ($buttons as $type => $label) {
            $href = add_query_arg([
                'download_mu_backup' => '1',
                'type' => $type,
                '_wpnonce' => $nonce,
            ], $baseUrl);
            printf('<a class="button button-primary" href="%s">%s</a> ', esc_url($href), esc_html($label));
        }

        echo '</td></tr></tbody></table>';
    }

    public function adminInit(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        $requestedType = isset($_GET['type']) ? sanitize_key((string) wp_unslash($_GET['type'])) : 'all';

        if (isset($_GET['download_backup']) && check_admin_referer('download_backup')) {
            $this->download(false, $requestedType);
        }

        if (isset($_GET['download_mu_backup']) && check_admin_referer('download_mu_backup')) {
            $this->download(true, $requestedType);
        }

        add_settings_field('download_backup', __('Database', 'wp-steroids'), static function () {

            $href = add_query_arg([
                'download_backup' => '1',
                'type' => 'sql',
                '_wpnonce' => wp_create_nonce('download_backup'),
            ], get_admin_url());
            printf(
                '<a class="button button-primary" href="%s">%s</a> ',
                esc_url($href),
                esc_html__('Download backup', 'wp-steroids')
            );

        }, 'general');

        add_settings_field('download_backup', __('Uploads', 'wp-steroids'), static function () {

            $href = add_query_arg([
                'download_backup' => '1',
                'type' => 'uploads',
                '_wpnonce' => wp_create_nonce('download_backup'),
            ], get_admin_url());
            printf(
                '<a class="button button-primary" href="%s">%s</a>',
                esc_url($href),
                esc_html__('Download backup', 'wp-steroids')
            );

        }, 'media');
    }

    /**
     * @return string|\WP_Error
     */
    private function dumpDatabase(string $path, bool $global = false)
    {
        if ($this->zip === null) {
            return new \WP_Error('mysqldump-error', 'Archive is not initialized');
        }

        $localName = 'db.sql';
        $file = $path . '/' . $localName;

        try {
            global $wpdb;

            if (is_file($file)) {
                unlink($file);
            }

            $settings = ['add-drop-table' => true];
            if (is_multisite() && !$global) {
                $settings['include-tables'] = array_values($wpdb->tables('blog'));
            }

            $dump = new Mysqldump(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME,
                DB_USER,
                DB_PASSWORD,
                $settings
            );
            $dump->start($file);

            if (is_file($file)) {
                $this->zip->addFile($file, $localName);
                $this->zip->setCompressionName($localName, \ZipArchive::CM_DEFAULT);

                return $file;
            }

            return new \WP_Error('mysqldump-error', 'Could not create database file');
        } catch (\Throwable $exception) {
            if (is_file($file)) {
                @unlink($file);
            }

            return new \WP_Error('mysqldump-error', $exception->getMessage());
        }
    }

    /**
     * @return string|false
     */
    private function bundle(bool $global, string $type, string $filename)
    {
        if (!current_user_can('administrator') || ($global && !is_super_admin())) {
            return false;
        }

        if (!in_array($type, ['all', 'sql', 'uploads'], true)) {
            $type = 'all';
        }

        $uploads = wp_upload_dir();
        $rootPath = (string) ($uploads['basedir'] ?? '');
        $backupDir = sys_get_temp_dir() . '/wps-backup-' . bin2hex(random_bytes(16));

        if (!mkdir($backupDir, 0700)) {
            wp_die('Unable to create backup directory');
        }

        $backupFile = $backupDir . '/' . $filename;
        $dbFile = null;

        $zip = $this->init($backupFile);
        if (is_wp_error($zip)) {
            @rmdir($backupDir);
            wp_die(esc_html($zip->get_error_message()));
        }

        if (in_array($type, ['all', 'sql'], true)) {
            $dbResult = $this->dumpDatabase($backupDir, $global);
            if (is_wp_error($dbResult)) {
                $this->close();
                $this->cleanupBackupDirectory($backupFile);
                wp_die(esc_html($dbResult->get_error_message()));
            }
            $dbFile = $dbResult;
        }

        if (in_array($type, ['all', 'uploads'], true) && $rootPath !== '') {
            $this->dumpFolder($rootPath, self::EXCLUDED_UPLOAD_DIRS, self::EXCLUDED_THUMBNAIL_PATTERN);
        }

        $closed = $this->close();

        if (is_string($dbFile) && is_file($dbFile)) {
            @unlink($dbFile);
        }

        if ($closed && is_file($backupFile)) {
            return $backupFile;
        }

        $this->cleanupBackupDirectory($backupFile);
        wp_die("Can't generate archive file");
    }

    private function download(bool $global = false, string $type = 'all'): void
    {
        @ini_set('max_execution_time', '60');

        $safeType = in_array($type, ['all', 'sql', 'uploads'], true) ? $type : 'all';
        $filename = 'backup-' . $safeType . '-' . gmdate('Ymd') . '.zip';

        if (current_user_can('administrator') && (!$global || is_super_admin())) {
            $backup = $this->bundle($global, $safeType, $filename);
            if (is_string($backup)) {
                $this->stream($backup);
                exit(0);
            }
        }

        $redirectTarget = $global
            ? 'network/settings.php'
            : 'options-' . ($safeType === 'uploads' ? 'media' : 'general') . '.php';

        wp_safe_redirect(get_admin_url(null, $redirectTarget));
        exit;
    }

    private function stream(string $file): void
    {
        try {
            \WPS\Support\Stream::send($file);
        } finally {
            $this->cleanupBackupDirectory($file);
        }
    }

    private function cleanupBackupDirectory(string $file): void
    {
        if (is_file($file)) {
            @unlink($file);
        }

        $directory = dirname($file);
        if (is_dir($directory) && str_contains(basename($directory), 'wps-backup-')) {
            @rmdir($directory);
        }
    }
}
