<?php

declare(strict_types=1);

namespace WPS\Plugins\AdvancedCustomFields;

use WPS\Support\Config;

class FieldFactory
{
    /** @var array<string, array<string, mixed>> */
    private array $sharedFields;

    public function __construct()
    {
        $shared = Config::get('acf.shared_fields', Config::get('shared_fields', []));
        $this->sharedFields = is_array($shared) ? $shared : [];
    }

    public function generateHash(string $prefix, string $key): string
    {
        return $prefix . '_' . substr(md5($key), 0, 12);
    }

    /**
     * @param array<string, mixed> $postTypes
     * @param array<string, mixed> $taxonomies
     */
    public function registerConfiguredEntityGroups(array $postTypes, array $taxonomies): void
    {
        foreach ($postTypes as $postType => $args) {
            if (is_array($args)) {
                $this->registerFieldGroup((string) $postType, $args, 'group', 'post_type');
            }
        }

        foreach ($taxonomies as $taxonomy => $args) {
            if (is_array($args)) {
                $this->registerFieldGroup((string) $taxonomy, $args, 'group', 'taxonomy');
            }
        }

        $menuPath = Config::get('menu.register', false) ? 'menu.register' : 'menu';
        $locations = Config::get($menuPath, []);

        if (is_array($locations)) {
            foreach ($locations as $location => $args) {
                if (is_array($args)) {
                    $this->registerFieldGroup((string) $location, $args, 'group', 'nav_menu');
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    public function registerFieldGroup(string $name, array $args, string $prefix, string $location): void
    {
        if (!isset($args['fields']) || !is_array($args['fields']) || !function_exists('acf_add_local_field_group')) {
            return;
        }

        $fields = [];
        foreach ($args['fields'] as $fieldName => $fieldArgs) {
            if (is_array($fieldArgs)) {
                $fields[] = $this->createField($name, (string) $fieldName, $fieldArgs);
            }
        }

        $locationPrefix = match ($location) {
            'block' => 'acf/',
            'nav_menu' => 'location/',
            default => '',
        };

        $fieldGroup = [
            'key' => $this->generateHash($prefix, $name),
            'title' => 'Fields',
            'fields' => $fields,
            'location' => [
                [
                    [
                        'param' => $location,
                        'operator' => '==',
                        'value' => $locationPrefix . $name,
                    ],
                ],
            ],
        ];

        if ($location === 'options_page') {
            $fieldGroup['style'] = 'seamless';
        } elseif ($location === 'post_type') {
            $fieldGroup['position'] = 'side';
        }

        if (isset($args['field_group']) && is_array($args['field_group'])) {
            $fieldGroup = array_merge($fieldGroup, $args['field_group']);
        }

        acf_add_local_field_group($fieldGroup);
    }

    /**
     * @param array<string, mixed> $fieldArgs
     * @return array<string, mixed>
     */
    public function createField(string $parentName, string $fieldName, array $fieldArgs): array
    {
        if (($fieldArgs['type'] ?? '') === 'clone') {
            $componentId = (string) ($fieldArgs['id'] ?? $fieldName);
            $component = $this->sharedFields[$componentId] ?? [];
            unset($fieldArgs['type'], $fieldArgs['id']);

            if (is_array($component)) {
                $fieldArgs = array_merge($component, $fieldArgs);
            }
        }

        $type = (string) ($fieldArgs['type'] ?? 'text');
        $key = $parentName . '_' . $fieldName;

        $field = array_merge($fieldArgs, [
            'key' => $this->generateHash('field', $key),
            'label' => $fieldArgs['label'] ?? ucfirst(str_replace('_', ' ', $fieldName)),
            'name' => $fieldName,
            'type' => $type,
        ]);

        $subfields = [];
        if (isset($fieldArgs['sub_fields']) && is_array($fieldArgs['sub_fields'])) {
            foreach ($fieldArgs['sub_fields'] as $subfieldName => $subfieldArgs) {
                if (is_array($subfieldArgs)) {
                    $subfields[] = $this->createField($key, (string) $subfieldName, $subfieldArgs);
                }
            }
        }

        $field['sub_fields'] = $subfields;

        return $field;
    }
}
