<?php

declare(strict_types=1);

namespace WPS\Config\Permalink;

class Structure
{
    public function updatePageStructure(): void
    {
        $value = get_option('page_rewrite_slug');
        if (empty($value) || !is_string($value)) {
            return;
        }

        global $wp_rewrite;

        $pageStructure = $wp_rewrite->get_page_permastruct();
        $wp_rewrite->page_structure = $value . '/' . $pageStructure;

        if ($value === 'page' && $wp_rewrite->pagination_base === 'page') {
            $wp_rewrite->pagination_base = 'paged';
            $wp_rewrite->comments_pagination_base = 'comment-paged';
        }
    }

    public function updateSearchStructure(): void
    {
        global $wp_rewrite, $wp_search_base;

        $searchSlug = get_option('search_rewrite_slug');

        if (empty($wp_search_base)) {
            $wp_search_base = $wp_rewrite->search_base;
        }

        if (isset($wp_rewrite->search_structure)) {
            unset($wp_rewrite->search_structure);
        }

        $wp_rewrite->search_base = (!empty($searchSlug) && is_string($searchSlug))
            ? $searchSlug
            : $wp_search_base;
    }
}
