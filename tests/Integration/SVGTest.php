<?php

/**
 * @group wp-steroids
 */
class SVGTest extends WP_UnitTestCase
{
    public function test_treats_svg_files_as_displayable_images(): void
    {
        $svg = (new ReflectionClass(\WPS\Media\Svg::class))->newInstanceWithoutConstructor();

        $this->assertTrue($svg->fileIsDisplayableImage(false, '/tmp/logo.svg'));
        $this->assertFalse($svg->fileIsDisplayableImage(false, '/tmp/photo.jpg'));
        $this->assertTrue($svg->fileIsDisplayableImage(true, '/tmp/photo.jpg'));
    }

    public function test_adds_svg_and_svgz_upload_mime_types(): void
    {
        $svg = (new ReflectionClass(\WPS\Media\Svg::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            ['jpg' => 'image/jpeg', 'svg' => 'image/svg', 'svgz' => 'image/svg+xml'],
            $svg->uploadMimes(['jpg' => 'image/jpeg'])
        );
    }

    public function test_corrects_svg_mime_data_and_preserves_non_svg_data(): void
    {
        $svg = (new ReflectionClass(\WPS\Media\Svg::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            ['ext' => 'svg', 'type' => 'image/svg'],
            $svg->fixMimeTypeSvg(['ext' => ''], null, 'LOGO.SVG')
        );
        $this->assertSame(
            ['ext' => 'svgz', 'type' => 'image/svg+xml'],
            $svg->fixMimeTypeSvg(['ext' => 'svgz'], null, 'logo.svgz')
        );

        $png = ['ext' => 'png', 'type' => 'image/png'];
        $this->assertSame($png, $svg->fixMimeTypeSvg($png, null, 'logo.png'));
    }
}
