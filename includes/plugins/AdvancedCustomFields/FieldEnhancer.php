<?php

declare(strict_types=1);

namespace WPS\Plugins\AdvancedCustomFields;

use WPS\Support\Config;
use WPS\Translation\Translator;

class FieldEnhancer
{
    private const INVALID_RELATIONSHIP_STATUSES = ['trash', 'inherit', 'auto-draft', '', false];
    private const TRANSLATABLE_FIELD_TYPES = ['text', 'textarea', 'wysiwyg', 'inline_editor'];

    public function registerGlobalHooks(): void
    {
        add_filter('acf/pre_load_value', [$this, 'shortCircuitLayoutFields'], 10, 3);
        add_filter('acf/load_value/type=relationship', [$this, 'filterInvalidRelationshipPosts']);
        add_filter('acf/prepare_field', [$this, 'prepareField']);
        add_filter('acf/fields/relationship/query/name=items', [$this, 'filterPostsByTermTemplateMeta'], 10, 3);
        add_filter('acf/get_image_sizes', [$this, 'limitPreviewImageSizes']);
        add_filter('acf/settings/enable_post_types', '__return_false');
        add_filter('acf/settings/enable_options_pages_ui', '__return_false');
        add_filter('acf/rest/format_value_for_rest', [$this, 'formatRestValue'], 10, 5);
        add_filter('acf/get_field_label', [Translator::class, 'translate'], 9);
        add_filter('acf/load_fields', [$this, 'translateFieldConfigurations'], 9);

        $jsonPath = Config::get('acf.json_path', '/config/packages/acf');
        if (is_string($jsonPath) && $jsonPath !== '') {
            $resolvedPath = ABSPATH . '../..' . $jsonPath;
            add_filter('acf/settings/save_json', static fn (): string => $resolvedPath);
            add_filter('acf/settings/load_json', static fn (): array => [$resolvedPath]);
        }
    }

    public function registerAdminHooks(): void
    {
        add_action('acf/init', [$this, 'applyConfiguredSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminStyle'], 99);
        add_filter('acf/fields/wysiwyg/toolbars', [$this, 'customizeToolbars']);
        add_filter('admin_body_class', [$this, 'appendBlockVersionBodyClass']);
        add_filter('acf/settings/show_admin', static fn (): bool => current_user_can('administrator'));
        add_filter('acf/load_field_groups', [$this, 'translateFieldGroupTitles'], 99);

        $canTranslateMain = defined('WP_TRANSLATE_MAIN_SITE') && WP_TRANSLATE_MAIN_SITE;
        if (!is_main_site() || $canTranslateMain) {
            add_action('acf/render_field', [$this, 'renderTranslationAction']);
        }
    }

    public function applyConfiguredSettings(): void
    {
        foreach ((array) Config::get('acf.settings', []) as $name => $value) {
            if (acf_get_setting((string) $name) !== $value) {
                acf_update_setting((string) $name, $value);
            }
        }

        if (defined('WP_GOOGLE_MAP_API_KEY') && acf_get_setting('google_api_key') !== WP_GOOGLE_MAP_API_KEY) {
            acf_update_setting('google_api_key', WP_GOOGLE_MAP_API_KEY);
        }

        foreach ((array) Config::get('acf.user_settings', []) as $name => $value) {
            if (acf_get_user_setting((string) $name) !== $value) {
                acf_update_user_setting((string) $name, $value);
            }
        }
    }

    /**
     * @param mixed $toolbars
     * @return mixed
     */
    public function customizeToolbars($toolbars)
    {
        $customToolbars = Config::get('acf.toolbars', false);

        return (is_array($customToolbars) && !empty($customToolbars)) ? $customToolbars : $toolbars;
    }

    /**
     * @param mixed $values
     * @return mixed
     */
    public function filterInvalidRelationshipPosts($values)
    {
        if (!is_array($values)) {
            return $values;
        }

        foreach ($values as $index => $postId) {
            $status = get_post_status((int) $postId);
            if (in_array($status, self::INVALID_RELATIONSHIP_STATUSES, true)) {
                unset($values[$index]);
            }
        }

        return $values;
    }

    /**
     * @param mixed $field
     * @return mixed
     */
    public function prepareField($field)
    {
        if (!is_array($field)) {
            return $field;
        }

        $lockMaxLength = (bool) Config::get('acf.input.lock_max_length', true);
        $fieldType = (string) ($field['type'] ?? '');

        if (!$lockMaxLength && in_array($fieldType, ['text', 'textarea'], true) && !empty($field['maxlength'])) {
            $field['maxlength_hint'] = $field['maxlength'];
            $field['maxlength'] = '';
        }

        if ($fieldType === 'select' && ($field['_name'] ?? '') === 'taxonomy') {
            $types = (array) Config::get('template.taxonomy', []);
            $allTemplates = [];

            foreach ($types as $type => $templates) {
                if (!is_array($templates)) {
                    continue;
                }
                foreach ($templates as $key => $name) {
                    $allTemplates['template_' . $type . ':' . $key] = ucfirst(str_replace('_', ' ', (string) $type)) . ' : ' . $name;
                }
            }

            $field['choices'][__t('Template')] = $allTemplates;
        }

        return $field;
    }

    /**
     * @param mixed $unused
     * @param mixed $postId
     * @param mixed $field
     */
    public function shortCircuitLayoutFields($unused, $postId, $field): ?string
    {
        if (is_array($field) && in_array($field['type'] ?? '', ['message', 'tab'], true)) {
            return '';
        }

        return null;
    }

    /**
     * @param mixed $sizes
     * @return array<string, mixed>
     */
    public function limitPreviewImageSizes($sizes): array
    {
        if (!is_array($sizes)) {
            return [];
        }

        return array_intersect_key($sizes, ['thumbnail' => true, 'full' => true]);
    }

    /**
     * @param mixed $args
     * @param mixed $field
     * @param mixed $postId
     * @return mixed
     */
    public function filterPostsByTermTemplateMeta($args, $field, $postId = 0)
    {
        if (!is_array($args) || !is_array($field) || ($field['type'] ?? '') !== 'relationship' || !isset($field['taxonomy'])) {
            return $args;
        }

        if (!isset($args['tax_query']) || !is_array($args['tax_query'])) {
            return $args;
        }

        foreach ($args['tax_query'] as &$taxClause) {
            if (!is_array($taxClause) || !isset($taxClause['taxonomy']) || !str_starts_with((string) $taxClause['taxonomy'], 'template_')) {
                continue;
            }

            $realTaxonomy = substr((string) $taxClause['taxonomy'], strlen('template_'));
            $taxClause['taxonomy'] = $realTaxonomy;

            $terms = get_terms(['taxonomy' => $realTaxonomy, 'hide_empty' => false]);
            $termsByTemplate = [];

            if (is_array($terms)) {
                foreach ($terms as $term) {
                    $templateMeta = get_term_meta($term->term_id, 'template', true);
                    if (is_string($templateMeta) && $templateMeta !== '') {
                        $termsByTemplate[$templateMeta][] = $term->slug;
                    }
                }
            }

            $matchedSlugs = [];
            foreach ((array) ($taxClause['terms'] ?? []) as $requestedTemplate) {
                if (isset($termsByTemplate[$requestedTemplate])) {
                    $matchedSlugs = array_merge($matchedSlugs, $termsByTemplate[$requestedTemplate]);
                }
            }

            $taxClause['terms'] = $matchedSlugs;
        }
        unset($taxClause);

        return $args;
    }

    /**
     * @param mixed $fields
     * @return mixed
     */
    public function translateFieldConfigurations($fields)
    {
        if (!is_array($fields)) {
            return $fields;
        }

        global $post;
        if ($post instanceof \WP_Post && $post->ID && get_post_type($post->ID) === 'acf-field-group') {
            return $fields;
        }

        foreach ($fields as &$field) {
            if (!is_array($field)) {
                continue;
            }

            if (isset($field['placeholder'])) {
                $field['placeholder'] = __t($field['placeholder']);
            }

            $type = (string) ($field['type'] ?? '');

            if ($type === 'flexible_content') {
                if (isset($field['button_label'])) {
                    $field['button_label'] = __t($field['button_label']);
                }
                if (isset($field['layouts']) && is_array($field['layouts'])) {
                    foreach ($field['layouts'] as &$layout) {
                        if (is_array($layout) && isset($layout['label'])) {
                            $layout['label'] = __t($layout['label']);
                        }
                    }
                    unset($layout);
                }
            } elseif ($type === 'tab' && isset($field['label'])) {
                $field['label'] = __t($field['label']);
            } elseif ($type === 'true_false' && isset($field['message'])) {
                $field['message'] = __t($field['message']);
            } elseif (in_array($type, ['select', 'radio', 'checkbox'], true) && isset($field['choices']) && is_array($field['choices'])) {
                foreach ($field['choices'] as &$choiceLabel) {
                    $choiceLabel = __t($choiceLabel);
                }
                unset($choiceLabel);
            }
        }
        unset($field);

        return $fields;
    }

    /**
     * @param mixed $groups
     * @return mixed
     */
    public function translateFieldGroupTitles($groups)
    {
        if (!is_array($groups)) {
            return $groups;
        }

        foreach ($groups as &$group) {
            if (is_array($group) && isset($group['title'])) {
                $group['title'] = __t($group['title']);
            }
        }
        unset($group);

        return $groups;
    }

    /**
     * @param mixed $field
     * @return mixed
     */
    public function renderTranslationAction($field)
    {
        if (is_array($field) && in_array($field['type'] ?? '', self::TRANSLATABLE_FIELD_TYPES, true)) {
            if (defined('WP_GOOGLE_TRANSLATE_KEY') && WP_GOOGLE_TRANSLATE_KEY) {
                printf(
                    '<a class="wps-translate wps-translate--google" title="%s"></a>',
                    esc_attr((string) __t('Translate with Google'))
                );
            } elseif (defined('WP_DEEPL_KEY') && WP_DEEPL_KEY) {
                printf(
                    '<a class="wps-translate wps-translate--deepl" title="%s"></a>',
                    esc_attr((string) __t('Translate with Deepl'))
                );
            }
        }

        return $field;
    }

    /**
     * @param mixed $formattedValue
     * @param mixed $postId
     * @param mixed $field
     * @param mixed $rawValue
     * @param mixed $format
     * @return mixed
     */
    public function formatRestValue($formattedValue, $postId, $field, $rawValue, $format = null)
    {
        if (!is_array($field) || !$rawValue || !is_numeric($rawValue)) {
            return $formattedValue;
        }

        $targetId = (int) $rawValue;
        $type = (string) ($field['type'] ?? '');

        if ($type === 'image' || $type === 'file') {
            return wp_get_attachment_url($targetId);
        }

        if ($type === 'post_object') {
            $postType = get_post_type($targetId);
            $postTypeObject = $postType ? get_post_type_object($postType) : null;

            if ($postTypeObject && function_exists('acf_get_object_type_rest_base')) {
                $restBase = acf_get_object_type_rest_base($postTypeObject);

                return rest_url(sprintf('/wp/v2/%s/%d', $restBase, $targetId));
            }
        }

        return $formattedValue;
    }

    public function enqueueAdminStyle(): void
    {
        wp_enqueue_style('wps-acf', WPS_PLUGIN_URL . 'public/css/acf.css', [], WPS_VERSION);
    }

    /**
     * @param mixed $classes
     */
    public function appendBlockVersionBodyClass($classes): string
    {
        $classes = is_string($classes) ? $classes : '';
        $acfVersion = (int) Config::get('acf.block.version', 2);

        return $classes . ' acf-block-version-' . $acfVersion;
    }
}
