<?php

declare(strict_types=1);

namespace WPS\Plugins;

use WPS\Support\Config;

class ContactForm7
{
    public function __construct()
    {
        if (!defined('WPCF7_VERSION')) {
            return;
        }

        add_filter('wpcf7_load_js', '__return_false');
        add_filter('wpcf7_load_css', '__return_false');

        add_action('wp_enqueue_scripts', static function () {
            wp_dequeue_script('google-recaptcha');
            remove_action('wp_enqueue_scripts', 'wpcf7_recaptcha_enqueue_scripts', 20);
        });

        if (!Config::get('security.rest_api', false)) {
            add_filter('rest_authentication_errors', static function ($result) {
                if (!is_wp_error($result) || $result->get_error_code() !== 'restricted_rest_api_access') {
                    return $result;
                }

                if (!class_exists('WPCF7_REST_Controller')) {
                    return $result;
                }

                global $wp;
                $route = (string) ($wp->query_vars['rest_route'] ?? '');
                $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
                $namespace = preg_quote((string) \WPCF7_REST_Controller::route_namespace, '#');

                if (in_array($method, ['POST', 'GET'], true) && preg_match('#^/' . $namespace . '/(.*)?$#', $route) === 1) {
                    return null;
                }

                return $result;
            }, 11);
        }
    }

    public static function enqueueScripts(): void
    {
        add_action('wp_enqueue_scripts', static function () {
            if (function_exists('wpcf7_enqueue_scripts')) {
                wpcf7_enqueue_scripts();
            }

            if (function_exists('wpcf7_enqueue_styles')) {
                wpcf7_enqueue_styles();
            }
        });
    }
}
