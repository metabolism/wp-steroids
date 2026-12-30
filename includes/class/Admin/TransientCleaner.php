<?php

declare(strict_types=1);

namespace WPS\Admin;

class TransientCleaner
{
    private const ALLOWED_TYPES = ['feed', 'browser', 'wp_remote_block_patterns'];

    public function __construct()
    {
        if (!is_admin() || !WP_DEBUG) {
            return;
        }

        add_action('admin_init', [$this, 'adminInit']);
    }

    /**
     * @param mixed $type
     */
    public function clean($type): void
    {
        $type = is_string($type) ? $type : '';
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            return;
        }

        global $wpdb;

        $transientLike = $wpdb->esc_like('_transient_' . $type . '_') . '%';
        $timeoutLike = $wpdb->esc_like('_transient_timeout_' . $type . '_') . '%';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $transientLike,
                $timeoutLike
            )
        );

        if (is_multisite() && !empty($wpdb->sitemeta)) {
            $siteTransientLike = $wpdb->esc_like('_site_transient_' . $type . '_') . '%';
            $siteTimeoutLike = $wpdb->esc_like('_site_transient_timeout_' . $type . '_') . '%';
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                    $siteTransientLike,
                    $siteTimeoutLike
                )
            );
        }
    }

    public function adminInit(): void
    {
        if (!current_user_can('administrator')) {
            return;
        }

        if (isset($_GET['clean_transients']) && check_admin_referer('clean_transients')) {
            $this->clean(sanitize_key((string) wp_unslash($_GET['clean_transients'])));
        }

        add_settings_field('clean_transients', __('Transients', 'wp-steroids'), static function () {

            $baseUrl = get_admin_url(null, 'options-general.php');
            $nonce = wp_create_nonce('clean_transients');
            $buttons = [
                'feed' => __('Clean feed', 'wp-steroids'),
                'browser' => __('Clean browser', 'wp-steroids'),
                'wp_remote_block_patterns' => __('Clean remove block patterns', 'wp-steroids'),
            ];

            foreach ($buttons as $type => $label) {
                $href = add_query_arg([
                    'clean_transients' => $type,
                    '_wpnonce' => $nonce,
                ], $baseUrl);
                printf('<a class="button button-primary" href="%s">%s</a> ', esc_url($href), esc_html($label));
            }

        }, 'general');
    }
}
