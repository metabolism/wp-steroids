<?php

declare(strict_types=1);

namespace WPS\Config;

use WPS\Support\Config;

class RewriteCleanup
{

    public function __construct()
    {
        add_action('generate_rewrite_rules', [$this, 'remove']);
    }

    /**
     * @param mixed $rewrite
     */
    public function remove($rewrite): void
    {
        if (!is_object($rewrite)) {
            return;
        }

        $remove = (array) Config::get('rewrite_rules.remove', []);
        if (empty($remove)) {
            return;
        }

        foreach (['rules', 'extra_rules_top'] as $property) {
            if (!isset($rewrite->$property) || !is_array($rewrite->$property)) {
                continue;
            }

            foreach ($rewrite->$property as $rule => $query) {
                if ($this->shouldRemoveRule((string) $rule, (string) $query, $remove)) {
                    unset($rewrite->$property[$rule]);
                }
            }
        }
    }

    /**
     * @param array<int, mixed> $remove
     */
    private function shouldRemoveRule(string $rule, string $query, array $remove): bool
    {
        if (in_array('attachment', $remove, true) && (str_contains($rule, '/attachment/') || str_contains($query, 'attachment='))) {
            return true;
        }

        if (in_array('embed', $remove, true) && str_contains($rule, '/embed/')) {
            return true;
        }

        if (in_array('feed', $remove, true) && (str_contains($rule, '/(feed|rdf|rss|rss2|atom)/') || str_contains($rule, '/feed/'))) {
            return true;
        }

        if (in_array('trackback', $remove, true) && str_contains($rule, '/trackback/')) {
            return true;
        }

        if (in_array('comment', $remove, true) && str_contains($rule, '/comment-page-')) {
            return true;
        }

        return false;
    }
}
