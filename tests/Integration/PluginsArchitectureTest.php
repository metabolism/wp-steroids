<?php

use WPS\Plugins\AdvancedCustomFields\FieldFactory;
use WPS\Plugins\WordpressSeo\WordpressSeo;
use WPS\Support\Config;

/**
 * @group wp-steroids
 */
class PluginsArchitectureTest extends WP_UnitTestCase
{
    public function test_acf_field_factory_clones_shared_fields_and_generates_deterministic_hashes(): void
    {
        Config::with([
            'acf' => [
                'shared_fields' => [
                    'cta_component' => [
                        'type'  => 'link',
                        'label' => 'Shared CTA'
                    ]
                ]
            ]
        ], function () {
            $factory = new FieldFactory();

            $cloned = $factory->createField('hero', 'primary_cta', [
                'type'     => 'clone',
                'id'       => 'cta_component',
                'required' => 1
            ]);

            $this->assertSame('link', $cloned['type']);
            $this->assertSame('Shared CTA', $cloned['label']);
            $this->assertSame('primary_cta', $cloned['name']);
            $this->assertSame(1, $cloned['required']);
            $this->assertStringStartsWith('field_', $cloned['key']);
        });
    }

    public function test_wordpress_seo_canonical_strips_query_string_and_trailing_slash(): void
    {
        $yoast = (new ReflectionClass(WordpressSeo::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            'https://example.org/library/sample-book',
            $yoast->filterCanonical('https://example.org/library/sample-book/?utm_source=newsletter')
        );
        $this->assertSame(
            '# Sitemap',
            WordpressSeo::cleanUpRobots("# START YOAST BLOCK\n# ---------------------------\n# Sitemap\n# ---------------------------\n# END YOAST BLOCK")
        );
    }
}
