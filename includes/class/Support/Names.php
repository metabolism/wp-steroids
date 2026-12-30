<?php

declare(strict_types=1);

namespace WPS\Support;

final class Names
{
    public static function plural(string $name, bool $space = true): string
    {
        if ($name === '') {
            return '';
        }

        $lastChar = substr($name, -1);

        if ($lastChar === 's') {
            $plural = ($space ? '' : 'all ') . $name;
        } elseif ($lastChar === 'y' && !in_array(substr($name, -2, 1), ['a', 'e', 'i', 'o', 'u'], true)) {
            $plural = substr($name, 0, -1) . 'ies';
        } else {
            $plural = $name . 's';
        }

        return $space ? $plural : str_replace(' ', '_', $plural);
    }
}
