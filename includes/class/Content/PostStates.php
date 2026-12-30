<?php

declare(strict_types=1);

namespace WPS\Content;

use WPS\Support\Config;

class PostStates
{
    /** @var array<int, string> */
    private array $postStates = [];

    public function __construct()
    {

        if (!is_admin()) {
            add_filter('body_class', [$this, 'addPostStateClass'], 10, 1);
            return;
        }

        add_action('admin_init', [$this, 'setPostStates']);
        add_filter('display_post_states', [$this, 'addPostState'], 10, 2);
        add_action('admin_init', [$this, 'addReadingOptions']);
    }

    /**
     * @param mixed $state
     * @param string $output
     * @return \WP_Post|array<string, mixed>|false|null
     */
    public static function getPageByState($state, $output = OBJECT)
    {
        if (!is_string($state) || $state === '') {
            return false;
        }

        $pageId = (int) get_option('page_on_' . $state);

        return $pageId > 0 ? (get_post($pageId, $output) ?: false) : false;
    }

    public function setPostStates(): void
    {
        $configuredStates = (array) Config::get('page_states', []);
        $nonce = isset($_POST['_wpnonce']) ? (string) wp_unslash($_POST['_wpnonce']) : '';
        $canSave = current_user_can('manage_options') && $nonce !== '' && (bool) wp_verify_nonce($nonce, 'reading-options');

        foreach ($configuredStates as $stateKey => $label) {
            $optionName = 'page_on_' . $stateKey;

            if ($canSave && isset($_POST[$optionName])) {
                $postId = absint($_POST[$optionName]);
                if ($postId > 0 && get_post($postId)) {
                    update_option($optionName, $postId);
                    $this->postStates[$postId] = (string) __t((string) $label);
                } else {
                    delete_option($optionName);
                }
                continue;
            }

            $savedPostId = (int) get_option($optionName);
            if ($savedPostId > 0) {
                if (get_post($savedPostId)) {
                    $this->postStates[$savedPostId] = (string) __t((string) $label);
                } else {
                    delete_option($optionName);
                }
            }
        }
    }

    /**
     * @param mixed $postStates
     * @param mixed $post
     * @return mixed
     */
    public function addPostState($postStates, $post)
    {
        if (is_array($postStates) && $post instanceof \WP_Post && isset($this->postStates[$post->ID])) {
            $postStates[] = $this->postStates[$post->ID];
        }

        return $postStates;
    }

    /**
     * @param mixed $classes
     * @return mixed
     */
    public function addPostStateClass($classes)
    {
        if (!is_array($classes)) {
            return $classes;
        }

        $postId = (int) get_the_ID();
        if ($postId <= 0) {
            return $classes;
        }

        global $wpdb;
        $likePattern = $wpdb->esc_like('page_on_') . '%';
        $results = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_value = %s AND option_name LIKE %s",
                (string) $postId,
                $likePattern
            )
        );

        if (!empty($results[0])) {
            $stateSlug = str_replace('page_on_', 'page-state-', (string) $results[0]);
            $classes[] = str_replace('_', '-', $stateSlug);
        }

        return $classes;
    }

    public function addReadingOptions(): void
    {
        $configuredStates = (array) Config::get('page_states', []);
        if (empty($configuredStates)) {
            return;
        }

        add_settings_field('page_states', __('Page states', 'wp-steroids'), static function () use ($configuredStates) {

            foreach ($configuredStates as $stateKey => $label) {
                $optionName = 'page_on_' . $stateKey;
                $dropdown = wp_dropdown_pages([
                    'name' => $optionName,
                    'echo' => 0,
                    'show_option_none' => __('&mdash; Select &mdash;'),
                    'option_none_value' => '0',
                    'selected' => get_option($optionName),
                ]);

                printf('%s : %s <br/><br/>', esc_html((string) __t((string) $label)), $dropdown);
            }

        }, 'reading');
    }
}
