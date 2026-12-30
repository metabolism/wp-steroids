<?php

declare(strict_types=1);

namespace WPS\Plugins\WordpressSeo;

use WPS\Support\Config;

class SchemaGraph
{
    private const DEFAULT_ENTITY_TYPES = [
        'Service' => 'Service / Prestation',
        'WebApplication' => 'Outil en ligne / Simulateur (WebApplication)',
        'HowTo' => 'Guide pratique / Tutoriel (HowTo)',
        'Article' => 'Dossier / Article de fond',
        'Report' => 'Rapport / Étude (Report)',
        'LocalBusiness' => 'Établissement local (LocalBusiness)',
    ];

    private const PAGE_TYPES = [
        'WebPage', 'ItemPage', 'CollectionPage', 'AboutPage', 'ContactPage',
        'FAQPage', 'QAPage', 'ProfilePage', 'MedicalWebPage', 'CheckoutPage',
        'RealEstateListing', 'SearchResultsPage',
    ];

    private const ARTICLE_TYPES = [
        'Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'Report',
    ];

    public function addMetaBox(): void
    {
        $types = Config::get('schema.entity_options', self::DEFAULT_ENTITY_TYPES);
        if (empty($types) || !is_array($types)) {
            return;
        }

        add_meta_box('wps_schema_entity', 'Schema Entity (JSON-LD)', static function ($post) use ($types) {

            if (!($post instanceof \WP_Post)) {
                return;
            }

            $current = (string) get_post_meta($post->ID, '_wps_schema_entity', true);
            wp_nonce_field('wps_schema_entity_save', 'wps_schema_entity_nonce');

            echo '<select name="wps_schema_entity" style="width:100%">';
            echo '<option value="">— Par défaut (YAML / Yoast) —</option>';
            foreach ($types as $val => $label) {
                printf(
                    '<option value="%s" %s>%s</option>',
                    esc_attr((string) $val),
                    selected($current, (string) $val, false),
                    esc_html((string) $label)
                );
            }
            echo '</select>';

        }, 'page', 'side', 'low');
    }

    /**
     * @param mixed $postId
     */
    public function saveMetaBox($postId): void
    {
        $postId = (int) $postId;
        $nonce = isset($_POST['wps_schema_entity_nonce'])
            ? (string) wp_unslash($_POST['wps_schema_entity_nonce'])
            : '';

        if ($nonce === '' || !wp_verify_nonce($nonce, 'wps_schema_entity_save')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        $value = sanitize_text_field((string) wp_unslash($_POST['wps_schema_entity'] ?? ''));
        if ($value !== '') {
            update_post_meta($postId, '_wps_schema_entity', $value);
        } else {
            delete_post_meta($postId, '_wps_schema_entity');
        }
    }

    /**
     * @param mixed $data
     * @return mixed
     */
    public function filterWebPage($data)
    {
        if (!is_array($data)) {
            return $data;
        }

        $cfg = $this->getConfig();
        if (!empty($cfg['page_type'])) {
            $data['@type'] = $cfg['page_type'];
        }

        return $data;
    }

    /**
     * @param mixed $graph
     * @param mixed $context
     * @return mixed
     */
    public function filterGraph($graph, $context)
    {
        if (!is_array($graph) || !is_object($context)) {
            return $graph;
        }

        $cfg = $this->getConfig();
        if (empty($cfg['entity'])) {
            return $graph;
        }

        $foundPageId = $this->findIdByType($graph, self::PAGE_TYPES);
        $pageId = is_string($foundPageId) ? $foundPageId : (string) ($context->canonical ?? '');
        $entities = (is_string($cfg['entity']) || isset($cfg['entity']['type']))
            ? [$cfg['entity']]
            : (array) $cfg['entity'];

        foreach ($entities as $entityCfg) {
            $node = $this->buildEntity($entityCfg, $graph, $context, $pageId);
            if (is_array($node) && isset($node['@type'], $node['@id']) && !$this->findIdByType($graph, $node['@type'])) {
                $graph[] = $node;
                $this->setMainEntity($graph, $pageId, (string) $node['@id']);
            }
        }

        return $graph;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getConfig(): ?array
    {
        if (!is_singular()) {
            return null;
        }

        $postId = (int) get_the_ID();
        $postType = $postId > 0 ? (string) get_post_type($postId) : '';

        if (is_page() && $postId > 0) {
            $metaEntity = (string) get_post_meta($postId, '_wps_schema_entity', true);
            if ($metaEntity !== '') {
                $ptSchema = $postType !== '' ? Config::get('post_type.' . $postType . '.schema', []) : [];
                $base = is_array($ptSchema) ? $ptSchema : [];
                $base['entity'] = $metaEntity;

                return $base;
            }
        }

        if ($postType === '') {
            return null;
        }

        $schema = Config::get('post_type.' . $postType . '.schema', false);
        if (is_string($schema) && $schema !== '') {
            return ['entity' => $schema];
        }

        return is_array($schema) ? $schema : null;
    }

    /**
     * @param mixed $cfg
     * @param array<int, array<string, mixed>> $graph
     * @return array<string, mixed>|null
     */
    protected function buildEntity($cfg, array $graph, object $context, string $pageId): ?array
    {
        $cfg = is_string($cfg) ? ['type' => $cfg] : (is_array($cfg) ? $cfg : []);
        $type = $cfg['type'] ?? null;
        if (empty($type)) {
            return null;
        }

        $postId = (int) get_the_ID();
        $primary = is_array($type) ? (string) reset($type) : (string) $type;
        $orgId = $this->findIdByType($graph, 'Organization');
        $orgRef = is_string($orgId)
            ? ['@id' => $orgId]
            : [
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => home_url('/'),
            ];

        $canonical = (string) ($context->canonical ?? '');
        $fragment = (string) ($cfg['id_fragment'] ?? strtolower($primary));

        $node = [
            '@type' => $type,
            '@id' => $canonical . '#' . $fragment,
            'url' => $canonical,
            'inLanguage' => get_bloginfo('language'),
            'isPartOf' => ['@id' => $pageId],
            'mainEntityOfPage' => ['@id' => $pageId],
        ];

        if ($postId > 0 && in_array($primary, self::ARTICLE_TYPES, true)) {
            $node['headline'] = wp_strip_all_tags(get_the_title($postId));
            $node['datePublished'] = get_the_date(DATE_W3C, $postId);
            $node['dateModified'] = get_the_modified_date(DATE_W3C, $postId);
            $node['publisher'] = $orgRef;
            $node['author'] = $this->resolveAuthor($cfg, $graph, $postId, $orgRef);
        } else {
            if ($postId > 0) {
                $node['name'] = wp_strip_all_tags(get_the_title($postId));
            }

            if ($primary === 'Service') {
                $node['provider'] = $orgRef;
            } elseif ($primary === 'WebApplication') {
                $node['applicationCategory'] = 'UtilitiesApplication';
                $node['operatingSystem'] = 'All';
                $node['provider'] = $orgRef;
            }
        }

        $primaryImageId = $canonical . '#primaryimage';
        if (in_array($primaryImageId, array_column($graph, '@id'), true)) {
            $node['image'] = ['@id' => $primaryImageId];
        }

        foreach ((array) ($cfg['properties'] ?? []) as $key => $rawValue) {
            $resolved = $this->resolveValue($rawValue, $postId, $context);
            if ($resolved !== '' && $resolved !== null) {
                $node[(string) $key] = $resolved;
            }
        }

        $filtered = apply_filters('wps_schema_entity_node', $node, $cfg, $postId, $context);

        return is_array($filtered) ? $filtered : null;
    }

    /**
     * @param array<string, mixed> $cfg
     * @param array<int, array<string, mixed>> $graph
     * @param array<string, mixed> $orgRef
     * @return array<string, mixed>
     */
    protected function resolveAuthor(array $cfg, array $graph, int $postId, array $orgRef): array
    {
        $mode = $cfg['author'] ?? null;
        $authorId = (int) get_post_field('post_author', $postId);
        $postType = (string) get_post_type($postId);
        $useUser = $mode === 'person' || ($mode !== 'organization' && $postType !== '' && post_type_supports($postType, 'author'));

        if (!$useUser || $authorId <= 0) {
            return $orgRef;
        }

        $user = get_userdata($authorId);
        if (!($user instanceof \WP_User)) {
            return $orgRef;
        }

        $personId = $this->findIdByType($graph, 'Person');
        if (is_string($personId)) {
            return ['@id' => $personId];
        }

        $removedRewrites = (array) Config::get('rewrite_rules.remove', []);
        $archivesDisabled = in_array('author', $removedRewrites, true)
            || (class_exists('WPSEO_Options') && \WPSEO_Options::get('disable-author', false));

        $author = [
            '@type' => 'Person',
            'name' => $user->display_name,
        ];

        if (!$archivesDisabled) {
            $author['url'] = get_author_posts_url($authorId);
        }

        return $author;
    }

    /**
     * @param mixed $val
     * @return mixed
     */
    protected function resolveValue($val, int $postId, object $context)
    {
        if (is_array($val)) {
            return array_map(fn ($item) => $this->resolveValue($item, $postId, $context), $val);
        }

        if (!is_string($val)) {
            return $val;
        }

        if ($postId > 0 && preg_match('/^\{meta:([\w-]+)\}$/', $val, $matches) === 1) {
            return get_post_meta($postId, $matches[1], true);
        }

        return strtr($val, [
            '{title}' => $postId > 0 ? wp_strip_all_tags(get_the_title($postId)) : '',
            '{excerpt}' => $postId > 0 ? wp_strip_all_tags(get_the_excerpt($postId)) : '',
            '{canonical}' => (string) ($context->canonical ?? ''),
            '{site_url}' => (string) ($context->site_url ?? ''),
            '{organization}' => trailingslashit(home_url()) . '#organization',
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $graph
     * @param string|array<int, string> $types
     * @return string|bool|null
     */
    protected function findIdByType(array $graph, $types)
    {
        $targets = (array) $types;

        foreach ($graph as $piece) {
            if (!is_array($piece)) {
                continue;
            }

            if (!empty(array_intersect($targets, (array) ($piece['@type'] ?? [])))) {
                return $piece['@id'] ?? true;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $graph
     */
    protected function setMainEntity(array &$graph, string $pageId, string $entityId): void
    {
        foreach ($graph as &$piece) {
            if (($piece['@id'] ?? '') === $pageId && empty($piece['mainEntity'])) {
                $piece['mainEntity'] = ['@id' => $entityId];
                return;
            }
        }
    }
}
