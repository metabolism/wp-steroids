<?php

declare(strict_types=1);

namespace WPS;

use Dflydev\DotAccessData\Data;
use WPS\Support\Config;
use WPS\Support\Yaml;

final class Kernel
{
    /**
     * Core services ordered according to the historical initialization sequence.
     *
     * @var array<int, class-string>
     */
    private const CORE_SERVICES = [
        \WPS\Backup\Manager::class,
        \WPS\Config\Feature\CoreFeatures::class,
        \WPS\Config\Feature\ThemeSupport::class,
        \WPS\Config\Feature\PostTypeSupport::class,
        \WPS\Config\Configuration::class,
        \WPS\Config\Feature\Sidebars::class,
        \WPS\Admin\AssetsAndLayout::class,
        \WPS\Admin\ClassicEditor::class,
        \WPS\Admin\Dashboard::class,
        \WPS\Admin\LinkQuery::class,
        \WPS\Admin\Navigation::class,
        \WPS\Admin\StickyPosts::class,
        \WPS\Content\Guid::class,
        \WPS\Editor\Blocks::class,
        \WPS\Mail\Sender::class,
        \WPS\Admin\Maintenance::class,
        \WPS\Media\AttachmentActions::class,
        \WPS\Media\LibraryAdmin::class,
        \WPS\Media\NetworkAttachments::class,
        \WPS\Media\UploadOperations::class,
        \WPS\Navigation\Menus::class,
        \WPS\Admin\Notice::class,
        \WPS\Performance\QueryDebug::class,
        \WPS\Content\PostStates::class,
        \WPS\Query\Filters::class,
        \WPS\Config\RewriteCleanup::class,
        \WPS\Routing\Routes::class,
        \WPS\Security\Hardening::class,
        \WPS\Sitemap\ProviderFilter::class,
        \WPS\Media\Svg::class,
        \WPS\Template\Templates::class,
        \WPS\Config\TaxonomyChecklist::class,
        \WPS\Content\SearchTitle::class,
        \WPS\Admin\Toolbar::class,
        \WPS\Admin\TransientCleaner::class,
        \WPS\Translation\Translator::class,
        \WPS\Routing\UrlMapping::class,
        \WPS\Admin\Users::class
    ];

    private string $pluginPath;
    private string $yamlFile;

    public function __construct(string $pluginPath, string $yamlFile)
    {
        $this->pluginPath = rtrim($pluginPath, '/\\');
        $this->yamlFile = $yamlFile;
    }

    public function boot(): void
    {
        $this->importConfig($this->yamlFile);
        $this->bootCoreServices();
        $this->bootPlugins();
    }

    private function importConfig(string $resource): void
    {
        $rawConfig = Yaml::load('wp_steroid', $resource);
        $normalized = is_array($rawConfig) ? ($rawConfig['wordpress'] ?? $rawConfig) : [];

        $config = new Data(is_array($normalized) ? $normalized : []);
        Config::set($config);

        foreach ((array) $config->get('define', []) as $constant => $value) {

            $constantName = strtoupper((string) $constant);

            if ($constantName === '' || defined($constantName)) {
                continue;
            }

            define($constantName, $this->resolveConstantValue($value));
        }

        defined('WP_HEADLESS') || define('WP_HEADLESS', $config->get('headless', false));
        defined('WP_URL_MAPPING') || define('WP_URL_MAPPING', $config->get('headless.mapping', false));
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function resolveConstantValue($value)
    {
        if (is_string($value) && preg_match('/^env\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)$/', $value, $matches) === 1) {

            $envKey = $matches[1];

            return $_ENV[$envKey] ?? (getenv($envKey) !== false ? getenv($envKey) : false);
        }

        return $value;
    }

    private function bootCoreServices(): void
    {
        foreach (self::CORE_SERVICES as $serviceClass) {
            new $serviceClass();
        }
    }

    private function bootPlugins(): void
    {
        $pluginsDir = $this->pluginPath . '/includes/plugins';
        if (!is_dir($pluginsDir)) {
            return;
        }

        $entries = array_values(array_diff(scandir($pluginsDir) ?: [], ['.', '..']));
        sort($entries, SORT_STRING);

        foreach ($entries as $entry) {

            $fullPath = $pluginsDir . '/' . $entry;

            if (is_dir($fullPath)) {
                $className = "WPS\\Plugins\\{$entry}\\{$entry}";
            } elseif (is_file($fullPath) && str_ends_with($entry, '.php')) {
                $name = pathinfo($entry, PATHINFO_FILENAME);
                $className = "WPS\\Plugins\\{$name}";
            } else {
                continue;
            }

            if (class_exists($className)) {
                new $className();
            }
        }
    }
}
