<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Support\Config;

class TaxonomyChecklist
{

    public function __construct()
    {

        if (is_admin()) {
            add_action('admin_footer', [$this, 'adminFooter']);
            add_filter('wp_terms_checklist_args', [$this, 'filterChecklistArgs']);
        }
    }

    /**
     * @param mixed $args
     * @return mixed
     */
    public function filterChecklistArgs($args)
    {
        if (!is_array($args)) {
            return $args;
        }

        $args['checked_ontop'] = false;
        $taxonomy = (string) ($args['taxonomy'] ?? '');

        if ($taxonomy !== '' && !isset($args['walker']) && Config::get('taxonomy.' . $taxonomy . '.radio', false)) {
            if (!class_exists(\Walker_Category_Checklist::class)) {
                require_once ABSPATH . 'wp-admin/includes/class-walker-category-checklist.php';
            }

            $args['walker'] = new class extends \Walker_Category_Checklist {
                public function start_el(&$output, $data_object, $depth = 0, $args = [], $current_object_id = 0): void
                {
                    parent::start_el($output, $data_object, $depth, $args, $current_object_id);
                    $output = str_replace('type="checkbox"', 'type="radio"', $output);
                }
            };
        }

        return $args;
    }

    public function adminFooter(): void
    {
        ?>
        <script type="text/javascript">
            jQuery(function () {
                jQuery('[id$="-all"] > ul.categorychecklist').each(function () {
                    var $list = jQuery(this);
                    var $firstChecked = $list.find(':checkbox:checked').first();

                    if (!$firstChecked.length) {
                        return;
                    }

                    var posFirst = $list.find(':checkbox').position().top;
                    var posChecked = $firstChecked.position().top;

                    $list.closest('.tabs-panel').scrollTop(posChecked - posFirst + 5);
                });
            });
        </script>
        <?php
    }
}
