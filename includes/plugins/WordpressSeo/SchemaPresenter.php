<?php

declare(strict_types=1);

namespace WPS\Plugins\WordpressSeo;

if (class_exists('Yoast\WP\SEO\Presenters\Schema_Presenter')) {
    class SchemaPresenter extends \Yoast\WP\SEO\Presenters\Schema_Presenter
    {
        public function present(): string
        {
            $deprecatedData = [
                '_deprecated' => 'Please use the "wpseo_schema_*" filters to extend the Yoast SEO schema data - see the WPSEO_Schema class.',
            ];

            $return = \apply_filters('wpseo_json_ld_output', $deprecatedData, '');
            if ($return === [] || $return === false) {
                return '';
            }

            \do_action('wpseo_json_ld');

            $schema = $this->get();
            if (\is_array($schema) && \class_exists(\WPSEO_Utils::class)) {
                $output = \WPSEO_Utils::format_json_encode($schema);
                $output = \str_replace("\n", \PHP_EOL . "\t", (string) $output);

                return '<script type="application/ld+json">' . $output . '</script>';
            }

            return '';
        }
    }
}
