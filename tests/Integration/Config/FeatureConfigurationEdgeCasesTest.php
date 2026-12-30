<?php

use WPS\Config\Feature\CoreFeatures;
use WPS\Config\Feature\PostTypeSupport;
use WPS\Config\Feature\ThemeSupport;
use WPS\Support\Config;

/**
 * @group wp-steroids
 * @group wp-steroids-config
 */
class FeatureConfigurationEdgeCasesTest extends WP_UnitTestCase
{
    public function test_disable_features_hides_builtin_content_and_removes_comment_support(): void
    {
        global $wp_post_types, $wp_taxonomies, $wp_rewrite;
        $originalPostTypes = $wp_post_types;
        $originalTaxonomies = $wp_taxonomies;
        $originalRewrite = clone $wp_rewrite;

        try {
            Config::with([
                'support'          => [],
                'remove_menu_page' => ['edit-comments.php']
            ], function () {

                $coreFeatures = new CoreFeatures();
                $coreFeatures->disableUnsupported();

                $this->assertFalse(get_post_type_object('post')->public);
                $this->assertFalse(get_post_type_object('page')->public);
                $this->assertFalse(get_taxonomy('category')->public);
                $this->assertFalse(get_taxonomy('post_tag')->public);
                $this->assertFalse(post_type_supports('post', 'comments'));
                $this->assertFalse(post_type_supports('page', 'comments'));

            });
        } finally {
            $wp_post_types = $originalPostTypes;
            $wp_taxonomies = $originalTaxonomies;
            $wp_rewrite = $originalRewrite;
        }
    }

    public function test_theme_support_accepts_feature_arguments_and_post_type_support_accepts_scalar_features(): void
    {
        global $_wp_theme_features;
        $originalThemeFeatures = $_wp_theme_features;

        try {
            Config::with([
                'theme_support'     => [
                    ['custom-logo' => ['width' => 320, 'height' => 180]],
                    'post_thumbnail'
                ],
                'post_type_support' => ['post' => 'wps_scalar_feature']
            ], function () {

                $themeSupport = new ThemeSupport();
                $themeSupport->apply();

                $postTypeSupport = new PostTypeSupport();
                $postTypeSupport->apply();

                $logoSupport = get_theme_support('custom-logo');
                $this->assertSame(320, $logoSupport[0]['width']);
                $this->assertSame(180, $logoSupport[0]['height']);
                $this->assertTrue(current_theme_supports('post-thumbnails'));
                $this->assertTrue(post_type_supports('post', 'wps_scalar_feature'));

            });
        } finally {
            $_wp_theme_features = $originalThemeFeatures;
            remove_post_type_support('post', 'wps_scalar_feature');
        }
    }
}
