<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Config\Permalink\Links;
use WPS\Config\Permalink\Settings;
use WPS\Config\Permalink\Structure;
use WPS\Support\Config;

class Configuration
{
    protected bool $loaded = false;
    /** @var array<string, mixed> */
    protected array $registered_post_types = [];
    /** @var array<string, mixed> */
    protected array $registered_taxonomies = [];
    private ?PostTypes $postTypes = null;
    private ?Taxonomies $taxonomies = null;
    private ?RewriteRules $rewriteRules = null;

    public function __construct()
    {
        $this->ensureServices();
        $this->registerHooks();
    }

    public function configureContentType(): void
    {
        $this->ensureServices();

        $postTypes = apply_filters('registered_post_types', Config::get('post_type', []));
        $taxonomies = apply_filters('registered_taxonomies', Config::get('taxonomy', []));

        $this->registered_post_types = is_array($postTypes) ? $postTypes : [];
        $this->registered_taxonomies = is_array($taxonomies) ? $taxonomies : [];

        $this->postTypes->addPostTypes();
        $this->taxonomies->addTaxonomies();
        $this->rewriteRules->addRewriteRules();

        $structure = new Structure();
        $structure->updateSearchStructure();
        $structure->updatePageStructure();
        $this->loaded = true;
    }

    private function ensureServices(): void
    {
        $links = new Links();

        if ($this->postTypes === null) {
            $this->postTypes = new PostTypes($links, $this->registered_post_types, $this->loaded);
        }

        if ($this->taxonomies === null) {
            $this->taxonomies = new Taxonomies($links, $this->registered_taxonomies, $this->loaded);
        }

        if ($this->rewriteRules === null) {
            $this->rewriteRules = new RewriteRules($links, $this->registered_post_types, $this->registered_taxonomies);
        }
    }

    private function registerHooks(): void
    {
        $jpegQuality = Config::get('image.compression', false);

        if ($jpegQuality) {
            add_filter('wp_editor_set_quality', static fn () => $jpegQuality);
        }

        add_action('init', function () {

            $this->configureContentType();

            add_filter('is_post_type_viewable', [QueryFilters::class, 'isPostTypeViewable'], 10, 2);
            add_filter('query_vars', [QueryFilters::class, 'addTaxonomyListing']);

            if (!WP_HEADLESS || WP_URL_MAPPING) {

                $links = new Links();
                add_filter('post_type_link', [$links, 'updatePostTypePermalink'], 10, 2);
                add_filter('post_type_archive_link', [$links, 'updatePostTypeArchivePermalink'], 10, 2);
                add_filter('term_link', [$links, 'updateTermPermalink'], 10, 2);
            }

        });

        add_action('clean_site_cache', [$this, 'configureContentType']);

        if (!WP_HEADLESS || WP_URL_MAPPING) {

            add_action('load-options-permalink.php', function () {

                $settings = new Settings($this->registered_post_types, $this->registered_taxonomies);
                $settings->LoadPermalinks();

            });
        }
    }
}
