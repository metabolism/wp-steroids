<?php

declare(strict_types=1);

namespace WPS\Plugins\MultisiteLanguageSwitcher;

class BlogSynchronizer
{
    public function registerAdminHooks(): void
    {
        add_action('msls_admin_register', function ($pageSlug) {
            add_settings_section('sync', 'Sync', [$this, 'renderSyncSettings'], (string) $pageSlug);
        });

        $mslsOptions = get_blog_option(get_current_blog_id(), 'msls');
        if (!is_array($mslsOptions)) {
            return;
        }

        if (!empty($mslsOptions['blog_id'])) {
            add_action('init', [$this, 'syncIds']);
        }

        if (!empty($mslsOptions['blog_config'])) {
            add_action('init', [$this, 'syncConfig']);
        }
    }

    public function syncIds(): void
    {
        $currentBlogId = get_current_blog_id();
        $mslsOptions = (array) get_blog_option($currentBlogId, 'msls', []);
        $sourceBlogId = (int) ($mslsOptions['blog_id'] ?? 0);
        if ($sourceBlogId <= 0) {
            return;
        }

        $sourceLocale = ReferenceResolver::getLocale($sourceBlogId);

        unset($mslsOptions['blog_id']);
        update_blog_option($currentBlogId, 'msls', $mslsOptions);

        $postTypes = get_post_types(['_builtin' => false]);
        unset($postTypes['acf-field-group'], $postTypes['acf-field']);
        $postTypes['page'] = 'page';

        $taxonomies = get_taxonomies(['_builtin' => false]);

        $postIds = get_posts([
            'numberposts' => -1,
            'post_type' => array_keys($postTypes),
            'fields' => 'ids',
        ]);

        foreach ($postIds as $postId) {
            $postId = (int) $postId;
            $option = maybe_unserialize(get_option('msls_' . $postId));
            $option = is_array($option) ? $option : [];
            $option[$sourceLocale] = $postId;
            update_option('msls_' . $postId, $option);
        }

        if (!empty($taxonomies)) {
            $termIds = get_terms([
                'taxonomy' => array_keys($taxonomies),
                'hide_empty' => false,
                'fields' => 'ids',
            ]);

            if (is_array($termIds)) {
                foreach ($termIds as $termId) {
                    $termId = (int) $termId;
                    $option = maybe_unserialize(get_option('msls_term_' . $termId));
                    $option = is_array($option) ? $option : [];
                    $option[$sourceLocale] = $termId;
                    update_option('msls_term_' . $termId, $option);
                }
            }
        }
    }

    public function syncConfig(): void
    {
        $currentBlogId = get_current_blog_id();
        $mslsOptions = (array) get_blog_option($currentBlogId, 'msls', []);
        $copyBlogId = (int) ($mslsOptions['blog_config'] ?? 0);
        if ($copyBlogId <= 0) {
            return;
        }

        unset($mslsOptions['blog_config']);
        update_blog_option($currentBlogId, 'msls', $mslsOptions);

        global $wpdb;
        $options = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'msls_%'");
        $copyLocale = ReferenceResolver::getLocale($copyBlogId);
        $languageReferences = [];

        foreach ((array) $options as $row) {
            $suffix = substr((string) $row->option_name, strlen('msls_'));
            $cleanId = str_replace('term_', '', $suffix);
            $value = maybe_unserialize($row->option_value);

            if (!is_array($value)) {
                continue;
            }

            $isTerm = $suffix !== $cleanId;
            foreach ($value as $lang => $targetId) {
                $refKey = $isTerm ? 'term_' . $targetId : (string) $targetId;
                $languageReferences[$lang][$refKey] = $cleanId;
            }

            $value[$copyLocale] = $cleanId;
            update_option((string) $row->option_name, $value);
        }

        $currentLocale = ReferenceResolver::getLocale($currentBlogId);

        foreach (get_sites() as $site) {
            $siteId = (int) $site->blog_id;
            if ($siteId === $currentBlogId) {
                continue;
            }

            switch_to_blog($siteId);
            try {
                $peerOptions = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'msls_%'");
                $siteLocale = ReferenceResolver::getLocale($siteId);

                foreach ((array) $peerOptions as $row) {
                    $suffix = substr((string) $row->option_name, strlen('msls_'));
                    $value = maybe_unserialize($row->option_value);
                    $targetId = $languageReferences[$siteLocale][$suffix] ?? false;

                    if (is_array($value) && $targetId) {
                        $value[$currentLocale] = $targetId;
                        update_option((string) $row->option_name, $value);
                    }
                }
            } finally {
                restore_current_blog();
            }
        }
    }

    public function renderSyncSettings(): void
    {
        $currentBlogId = get_current_blog_id();
        $sites = get_sites();
        ?>
        <table class="form-table" role="presentation">
            <tbody>
            <tr>
                <th scope="row"><label for="msls_blog_config">Copy Msls configuration</label></th>
                <td>
                    <select id="msls_blog_config" name="msls[blog_config]">
                        <option value="" disabled selected>Select Blog ID</option>
                        <?php foreach ($sites as $site): ?>
                            <?php if ((int) $site->blog_id !== $currentBlogId): ?>
                                <option value="<?= esc_attr((string) $site->blog_id) ?>"><?= esc_html(ReferenceResolver::getLocale((int) $site->blog_id)) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="msls_blog_id">Copy Ids ( fresh clone )</label></th>
                <td>
                    <select id="msls_blog_id" name="msls[blog_id]">
                        <option value="" disabled selected>Select Blog ID</option>
                        <?php foreach ($sites as $site): ?>
                            <?php if ((int) $site->blog_id !== $currentBlogId): ?>
                                <option value="<?= esc_attr((string) $site->blog_id) ?>"><?= esc_html(ReferenceResolver::getLocale((int) $site->blog_id)) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            </tbody>
        </table>
        <?php
    }
}
