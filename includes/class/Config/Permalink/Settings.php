<?php

declare(strict_types=1);

namespace WPS\Config\Permalink;

use WPS\Support\Config;

class Settings
{
    /** @var mixed */
    private $registered_post_types;
    /** @var mixed */
    private $registered_taxonomies;

    /**
     * @param mixed $registeredPostTypes
     * @param mixed $registeredTaxonomies
     */
    public function __construct($registeredPostTypes, $registeredTaxonomies)
    {
        $this->registered_post_types = $registeredPostTypes;
        $this->registered_taxonomies = $registeredTaxonomies;
    }

    /**
     * @param mixed $path
     */
    public function sanitize_path($path): string
    {
        if (!is_string($path)) {
            return '';
        }

        $segments = explode('/', $path);

        foreach ($segments as &$segment) {
            if (str_starts_with($segment, '%') && str_ends_with($segment, '%')) {
                $segment = '%' . sanitize_title($segment) . '%';
            } else {
                $segment = sanitize_title($segment);
            }
        }
        unset($segment);

        return implode('/', $segments);
    }

    public function LoadPermalinks(): void
    {
        $updated = false;

        if (!empty($_POST)) {
            check_admin_referer('update-permalink');
        }

        add_settings_section('page_rewrite', '', '__return_empty_string', 'permalink');
        $updated = $this->maybeSaveSlugOption('page_rewrite_slug') || $updated;
        $this->registerBaseField('page_rewrite_slug', 'Page base', 'page', 'page_rewrite');

        add_settings_section('search_rewrite', '', '__return_empty_string', 'permalink');
        $updated = $this->maybeSaveSlugOption('search_rewrite_slug') || $updated;
        $this->registerBaseField('search_rewrite_slug', 'Search base', 'search', 'search_rewrite');

        add_settings_section('custom_post_type_rewrite', 'Custom post type', '__return_empty_string', 'permalink');
        if (is_array($this->registered_post_types)) {
            $updated = $this->registerPostTypeFields($this->registered_post_types) || $updated;
        }

        add_settings_section('custom_taxonomy_rewrite', 'Custom taxonomy', '__return_empty_string', 'permalink');
        if (is_array($this->registered_taxonomies)) {
            $updated = $this->registerTaxonomyFields($this->registered_taxonomies) || $updated;
        }

        if ($updated) {
            global $wp_rewrite;
            $wp_rewrite->flush_rules(false);

            do_action('reset_cache');
        }
    }

    private function maybeSaveSlugOption(string $optionKey): bool
    {
        $submitted = wp_unslash($_POST[$optionKey] ?? '');
        if (!is_string($submitted) || $submitted === '') {
            return false;
        }

        update_option($optionKey, $this->sanitize_path($submitted), true);

        return true;
    }

    private function registerBaseField(string $key, string $label, string $placeholder, string $section): void
    {
        add_settings_field($key, $label, static function () use ($key, $placeholder) {

            $value = (string) get_option($key, '');
            printf(
                '<input type="text" value="%s" name="%s" placeholder="%s" id="%s" class="regular-text" />',
                esc_attr($value),
                esc_attr($key),
                esc_attr($placeholder),
                esc_attr($key)
            );

        }, 'permalink', $section);
    }

    /**
     * @param array<string, mixed> $postTypes
     */
    private function registerPostTypeFields(array $postTypes): bool
    {
        $updated = false;

        foreach ($postTypes as $postType => $args) {
            $postType = (string) $postType;
            if ($postType === 'page' || !is_array($args)) {
                continue;
            }

            foreach (['slug', 'archive'] as $type) {
                $isEligible = ($type === 'slug' && is_post_type_viewable($postType))
                    || ($type === 'archive' && ($args['has_archive'] ?? false));

                if (!$isEligible) {
                    continue;
                }

                $key = $postType . '_rewrite_' . $type;
                $updated = $this->maybeSaveSlugOption($key) || $updated;

                add_settings_field($key, (string) __t(ucfirst(str_replace('_', ' ', $postType)) . ' ' . $type), function () use ($postType, $type, $key) {

                    $value = get_option($key);
                    if (empty($value)) {
                        $configPath = 'post_type.' . $postType . ($type === 'slug' ? '.rewrite.slug' : '.has_archive');
                        $fallback = Config::get($configPath, $postType);
                        $value = is_string($fallback) ? $fallback : $postType;
                    }

                    printf(
                        '<input type="text" value="%s" name="%s" placeholder="%s" id="%s" class="regular-text" />',
                        esc_attr((string) $value),
                        esc_attr($key),
                        esc_attr($postType),
                        esc_attr($key)
                    );

                    if ($type === 'slug') {
                        $taxonomies = get_object_taxonomies($postType);
                        if (!empty($taxonomies)) {
                            echo '<p class="description">You can add %' . esc_html(implode('%, %', $taxonomies)) . '%</p>';
                        }
                    }

                }, 'permalink', 'custom_post_type_rewrite');
            }
        }

        return $updated;
    }

    /**
     * @param array<string, mixed> $taxonomies
     */
    private function registerTaxonomyFields(array $taxonomies): bool
    {
        $updated = false;

        foreach ($taxonomies as $taxonomy => $args) {
            $taxonomy = (string) $taxonomy;
            if (!is_array($args)) {
                continue;
            }

            foreach (['slug', 'archive'] as $type) {
                $isEligible = ($type === 'slug' && is_taxonomy_viewable($taxonomy))
                    || ($type === 'archive' && ($args['has_archive'] ?? false));

                if (!$isEligible) {
                    continue;
                }

                $key = $taxonomy . '_rewrite_' . $type;
                $updated = $this->maybeSaveSlugOption($key) || $updated;

                add_settings_field($key, (string) __t(ucfirst(str_replace('_', ' ', $taxonomy)) . ' ' . $type), function () use ($taxonomy, $type, $key) {

                    $value = get_option($key);
                    if (empty($value)) {
                        $fallback = Config::get('taxonomy.' . $taxonomy . '.rewrite.' . $type, $taxonomy);
                        $value = is_string($fallback) ? $fallback : $taxonomy;
                    }

                    printf(
                        '<input type="text" value="%s" name="%s" placeholder="%s" id="%s" class="regular-text" />',
                        esc_attr((string) $value),
                        esc_attr($key),
                        esc_attr($taxonomy),
                        esc_attr($key)
                    );

                    if ($type === 'slug') {
                        echo '<p class="description">You can add %parent% or use %empty%</p>';
                    }

                }, 'permalink', 'custom_taxonomy_rewrite');
            }
        }

        return $updated;
    }
}
