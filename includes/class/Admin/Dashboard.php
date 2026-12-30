<?php

declare(strict_types=1);

namespace WPS\Admin;

class Dashboard
{
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('wp_dashboard_setup', [$this, 'disableDefaultWidgets']);
        add_action('dashboard_glance_items', [$this, 'renderCustomPostTypeCounts']);
    }

    public function disableDefaultWidgets(): void
    {
        if (!current_user_can('administrator')) {
            remove_meta_box('dashboard_site_health', 'dashboard', 'normal');
        }

        remove_meta_box('dashboard_incoming_links', 'dashboard', 'normal');
        remove_meta_box('dashboard_plugins', 'dashboard', 'normal');
        remove_meta_box('dashboard_quick_press', 'dashboard', 'side');
        remove_meta_box('dashboard_primary', 'dashboard', 'side');
        remove_meta_box('dashboard_secondary', 'dashboard', 'side');
        remove_action('welcome_panel', 'wp_welcome_panel');
    }

    public function renderCustomPostTypeCounts(): void
    {
        $postTypes = get_post_types(['_builtin' => false, 'public' => true], 'objects');

        foreach ($postTypes as $postType) {

            $counts = wp_count_posts($postType->name);
            $publishedCount = (int) ($counts->publish ?? 0);
            $formatted = number_format_i18n($publishedCount);
            $label = _n($postType->labels->singular_name, $postType->labels->name, $publishedCount);

            if (current_user_can('edit_posts')) {

                printf(
                    '<li class="post-count dashicons-before %s"><a href="%s">%s %s</a></li>',
                    esc_attr((string) $postType->menu_icon),
                    esc_url('edit.php?post_type=' . $postType->name),
                    esc_html($formatted),
                    esc_html($label)
                );

            } else {

                echo esc_html($formatted);
            }
        }
    }
}
