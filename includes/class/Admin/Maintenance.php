<?php

declare(strict_types=1);

namespace WPS\Admin;

use WPS\Support\Config;

class Maintenance
{
    public function __construct()
    {

        if (Config::get('maintenance', true)) {
            add_action('init', [$this, 'addMaintenanceMode']);
        }
    }

    /**
     * @return mixed
     */
    public static function isEnabled(bool $strict = false)
    {
        if ($strict) {
            return get_option('maintenance_field', false);
        }

        return !current_user_can('editor')
            && !current_user_can('administrator')
            && get_option('maintenance_field', false);
    }

    public function addMaintenanceMode(): void
    {
        if (!current_user_can('editor') && !current_user_can('administrator')) {
            return;
        }

        if (is_admin()) {
            add_action('admin_init', static function () {

                add_settings_field('maintenance_field', __('Maintenance', 'wp-steroids'), static function () {

                        printf(
                            '<input type="checkbox" id="maintenance_field" name="maintenance_field" value="1" %s />%s',
                            checked(1, (int) get_option('maintenance_field'), false),
                            esc_html__('Enable', 'wp-steroids')
                        );
                    }, 'general');

                register_setting('general', 'maintenance_field');

            });
        }

        if (self::isEnabled(true)) {
            add_action('admin_bar_menu', static function ($wpAdminBar) {

                if (!is_object($wpAdminBar)) {
                    return;
                }

                $wpAdminBar->add_node([
                    'id' => 'maintenance',
                    'title' => '<span style="position: fixed; left: 0; top: 0; width: 100%; background: #ff7600; height: 2px; z-index: 99999"></span>'
                        . esc_html__('Maintenance', 'wp-steroids'),
                    'href' => get_admin_url(null, '/options-general.php#maintenance_field'),
                ]);

            }, 999);
        }
    }
}
