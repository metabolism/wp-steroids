<?php

declare(strict_types=1);

namespace WPS\Template;

use WPS\Support\Config;

class Templates
{

    public function __construct()
    {
        $this->addPostTemplates();
        $this->addTermTemplates();
    }

    /**
     * @param mixed $taxonomy
     * @return array<string, mixed>
     */
    public static function getTaxonomyTemplates($taxonomy): array
    {
        if (!is_string($taxonomy) || $taxonomy === '') {
            return [];
        }

        $templates = Config::get('template.taxonomy.' . $taxonomy, []);

        return is_array($templates) ? $templates : [];
    }

    public function addPostTemplates(): void
    {
        foreach ((array) Config::get('template', []) as $postType => $templates) {
            if ($postType === 'taxonomy' || !is_array($templates)) {
                continue;
            }

            add_filter('theme_' . $postType . '_templates', static function ($postTemplates) use ($templates): array {

                $postTemplates = is_array($postTemplates) ? $postTemplates : [];
                $translated = [];
                foreach ($templates as $key => $label) {
                    $translated[$key] = __t((string) $label);
                }

                return array_merge($postTemplates, $translated);

            });
        }
    }

    /**
     * @param mixed $termId
     */
    public function saveTaxonomy($termId): void
    {
        $termId = (int) $termId;
        if ($termId <= 0 || wp_term_is_shared($termId) || !isset($_POST['term_template'])) {
            return;
        }

        $selectedTemplate = sanitize_text_field((string) wp_unslash($_POST['term_template']));
        update_term_meta($termId, 'template', $selectedTemplate);
    }

    /**
     * @param mixed $tag
     */
    public function termTemplateSelect($tag): void
    {
        if (!($tag instanceof \WP_Term)) {
            return;
        }

        $types = (array) Config::get('template.taxonomy.' . $tag->taxonomy, []);
        $currentTemplate = (string) get_term_meta($tag->term_id, 'template', true);
        ?>
        <tr class="form-field">
            <th scope="row" valign="top"><label for="term_template"><?= esc_html__('Template', 'wp-steroids') ?></label></th>
            <td>
                <select name="term_template" id="term_template">
                    <option value="default"><?php esc_html_e('None'); ?></option>
                    <?php foreach ($types as $value => $label): ?>
                        <option value="<?= esc_attr((string) $value) ?>" <?php selected($currentTemplate, (string) $value); ?>>
                            <?= esc_html((string) __t((string) $label)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php
    }

    public function addTermTemplates(): void
    {
        $termTypes = (array) Config::get('template.taxonomy', []);
        if (empty($termTypes)) {
            return;
        }

        foreach (array_keys($termTypes) as $taxonomy) {
            add_action($taxonomy . '_edit_form_fields', [$this, 'termTemplateSelect']);
        }

        add_action('edit_term', [$this, 'saveTaxonomy']);
    }
}
