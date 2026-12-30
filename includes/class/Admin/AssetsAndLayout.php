<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Support\Config;

class AssetsAndLayout
{
    public function __construct()
    {
        add_action('password_protected_login_head', [$this, 'renderLoginStylesheet']);
        add_action('login_head', [$this, 'renderLoginStylesheet']);
        add_action('customize_register', [$this, 'configureCustomizer'], 15);

        if (is_admin()) {

            add_filter('upload_mimes', [$this, 'allowJsonMime']);
            add_filter('admin_body_class', [$this, 'appendBodyClasses']);
            add_action('admin_enqueue_scripts', [$this, 'enqueueAdminStyles'], 99);
            add_action('admin_print_footer_scripts', [$this, 'enqueueAdminScripts']);
            add_action('admin_init', [$this, 'ensureEditorRoleCapabilities']);

        } else {

            add_action('init', [$this, 'enqueueFrontendAdminBarStyle'], 99);
        }
    }

    public function enqueueFrontendAdminBarStyle(): void
    {
        if (is_admin_bar_showing()) {
            wp_enqueue_style('wps-admin-bar', WPS_PLUGIN_URL . 'public/css/admin_bar.css', [], WPS_VERSION);
        }
    }

    public function enqueueAdminStyles(): void
    {
        wp_enqueue_style('wps-admin', WPS_PLUGIN_URL . 'public/css/admin.css', [], WPS_VERSION);
        wp_enqueue_style('wps-admin-bar', WPS_PLUGIN_URL . 'public/css/admin_bar.css', [], WPS_VERSION);
    }

    public function enqueueAdminScripts(): void
    {
        wp_enqueue_script('wps-admin', WPS_PLUGIN_URL . 'public/js/admin.js', ['jquery', 'jquery-ui-resizable'], WPS_VERSION, true);

        wp_localize_script('wps-admin', 'wps', [
            'ajax_url'           => admin_url('admin-ajax.php'),
            'enable_translation' => $this->resolveTranslationProvider()
        ]);
    }

    public function renderLoginStylesheet(): void
    {
        echo '<link rel="stylesheet" href="' . esc_url(WPS_PLUGIN_URL . 'public/css/login.css') . '"/>';
    }

    /**
     * @param mixed $wpCustomize
     */
    public function configureCustomizer($wpCustomize): void
    {
        if (!is_object($wpCustomize)) {
            return;
        }

        foreach ((array) Config::get('wp_customize.remove_section', []) as $sectionName) {
            $wpCustomize->remove_section((string) $sectionName);
        }

        foreach ((array) Config::get('wp_customize.add_section', []) as $sectionName => $args) {
            $wpCustomize->add_section((string) $sectionName, (array) $args);
        }

        foreach ((array) Config::get('wp_customize.add_setting', []) as $settingName => $args) {
            $wpCustomize->add_setting((string) $settingName, (array) $args);
        }

        foreach ((array) Config::get('wp_customize.add_control', []) as $id => $args) {
            $wpCustomize->add_control(new \WP_Customize_Color_Control($wpCustomize, (string) $id, (array) $args));
        }
    }

    public function ensureEditorRoleCapabilities(): void
    {
        $editorRole = get_role('editor');

        if ($editorRole && !$editorRole->has_cap('edit_theme_options')) {
            $editorRole->add_cap('edit_theme_options');
        }
    }

    /**
     * @param mixed $mimes
     * @return mixed
     */
    public function allowJsonMime($mimes)
    {
        if (is_array($mimes)) {
            $mimes['json'] = 'text/plain';
        }

        return $mimes;
    }

    /**
     * @param mixed $classes
     */
    public function appendBodyClasses($classes): string
    {
        $classes = is_string($classes) ? $classes : '';
        $userData = get_userdata(get_current_user_id());
        $caps = [];

        if ($userData instanceof \WP_User) {

            foreach ($userData->allcaps as $cap => $granted) {
                $caps[] = $granted ? (string) $cap : 'no-' . $cap;
            }

            $configuredRoles = (array) Config::get('role', []);

            foreach ($userData->roles as $role) {

                $roleCaps = $configuredRoles[$role]['capabilities'] ?? null;

                if (is_array($roleCaps)) {

                    foreach ($roleCaps as $cap => $granted) {
                        $caps[] = $granted ? (string) $cap : 'no-' . $cap;
                    }
                }
            }
        }

        $caps = array_unique($caps);

        global $post;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && $screen->base === 'post' && $post instanceof \WP_Post) {

            $classes .= ' single-' . $post->post_type;
            $classes .= ' post-status-' . $post->post_status;

            $templateSlug = get_page_template_slug($post->ID);

            if (is_string($templateSlug) && $templateSlug !== '') {

                $classes .= " {$post->post_type}-template";

                foreach (explode('/', $templateSlug) as $part) {
                    $sanitizedPart = sanitize_html_class(str_replace(['.', '/'], '-', basename($part, '.php')));
                    $classes .= " {$post->post_type}-template-{$sanitizedPart}";
                }

                $sanitizedFull = sanitize_html_class(str_replace('.', '-', $templateSlug));
                $classes .= " {$post->post_type}-template-{$sanitizedFull}";
            }
        }

        return implode(' ', $caps) . $classes . (WP_HEADLESS ? ' headless' : '') . (WP_URL_MAPPING ? ' url-mapping' : '');
    }

    /**
     * @return string|false
     */
    private function resolveTranslationProvider()
    {
        $canTranslateMain = defined('WP_TRANSLATE_MAIN_SITE') && WP_TRANSLATE_MAIN_SITE;
        if (is_main_site() && !$canTranslateMain) {
            return false;
        }

        if (defined('WP_GOOGLE_TRANSLATE_KEY') && WP_GOOGLE_TRANSLATE_KEY) {
            return 'google';
        }

        if (defined('WP_DEEPL_KEY') && WP_DEEPL_KEY) {
            return 'deepl';
        }

        return false;
    }
}
