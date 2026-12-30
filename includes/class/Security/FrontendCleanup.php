<?php

declare(strict_types=1);

namespace WPS\Security;

use WPS\Support\Config;

class FrontendCleanup
{
    private const GENERATOR_TYPES = ['html', 'xhtml', 'atom', 'rss2', 'rdf', 'comment', 'export'];

    public function registerHooks(): void
    {
        if (!Config::get('security.xmlrpc', false)) {
            add_filter('xmlrpc_enabled', '__return_false');
        }

        if (!Config::get('security.pings', false)) {
            add_filter('pings_open', '__return_false');
        }

        foreach (self::GENERATOR_TYPES as $type) {
            add_filter('get_the_generator_' . $type, '__return_empty_string');
        }

        add_action('after_setup_theme', [$this, 'cleanHeader']);
        add_action('wp_footer', [$this, 'cleanFooter']);

        add_filter('robots_txt', '__return_empty_string');
        add_filter('wp_speculation_rules_configuration', '__return_null');

        remove_all_actions('do_favicon');

        add_action('init', [$this, 'blockAuthorEnumerationAndFeeds']);
    }

    public function cleanHeader(): void
    {
        remove_action('wp_head', 'feed_links', 2);
        remove_action('wp_head', 'feed_links_extra', 3);
        remove_action('wp_head', 'rsd_link');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'wp_shortlink_wp_head');
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('wp_head', 'rest_output_link_wp_head');
        remove_action('wp_head', 'wp_resource_hints', 2);
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('template_redirect', 'rest_output_link_header', 11);
        remove_action('template_redirect', 'wp_shortlink_header', 11);

        add_filter('wp_headers', static function ($headers) {
            if (!is_array($headers)) {
                return $headers;
            }

            unset($headers['X-Pingback'], $headers['X-Powered-By'], $headers['Server']);

            return $headers;
        });

        add_action('wp_enqueue_scripts', static function () {
            wp_dequeue_style('wp-block-styles-placeholder');
            wp_dequeue_style('wp-global-styles-placeholder');
        }, 99);
    }

    public function cleanFooter(): void
    {
        wp_deregister_script('wp-embed');
    }

    public function blockAuthorEnumerationAndFeeds(): void
    {
        if (isset($_GET['author'])) {
            $this->redirectHome();
        }

        global $wp_rewrite;
        if (is_object($wp_rewrite)) {
            $wp_rewrite->feeds = [];
        }
    }

    public function redirectHome(): void
    {
        wp_safe_redirect(get_home_url());
        exit;
    }
}
