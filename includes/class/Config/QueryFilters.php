<?php

declare(strict_types=1);

namespace WPS\Config;

class QueryFilters
{
    /**
     * @param mixed $isViewable
     * @param mixed $postType
     */
    public static function isPostTypeViewable($isViewable, $postType): bool
    {
        if (!is_object($postType)) {
            return (bool) $isViewable;
        }

        return (bool) $isViewable && (!empty($postType->query_var) || !empty($postType->_builtin));
    }

    /**
     * @param mixed $vars
     * @return array<int, mixed>
     */
    public static function addTaxonomyListing($vars): array
    {
        $vars = is_array($vars) ? $vars : [];
        $vars[] = 'taxonomy_listing';

        return $vars;
    }
}
