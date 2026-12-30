<?php

declare(strict_types=1);

namespace WPS\Content;

class SearchTitle
{
    public function __construct()
    {
        add_filter('wp_title', [$this, 'betterTitle']);
    }

    /**
     * @param mixed $title
     * @return mixed
     */
    public function betterTitle($title)
    {
        if (is_search()) {
            $search = (string) get_query_var('s');

            return sprintf(__('Search Results for &#8220;%s&#8221;'), strip_tags($search));
        }

        return $title;
    }
}
