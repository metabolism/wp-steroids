<?php

declare(strict_types=1);

namespace WPS\Support;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;

final class Yaml
{
    /**
     * @return mixed
     */
    public static function load(string $name, string $file)
    {
        if (!is_file($file) || !is_readable($file)) {
            wp_die('File ' . esc_html(basename($file)) . ' does not exist');
        }

        $filemtime = filemtime($file);
        $option = get_option($name);

        if (
            is_array($option)
            && ($option['version'] ?? false) === WPS_VERSION
            && ($option['filemtime'] ?? 0) === $filemtime
            && array_key_exists('config', $option)
        ) {
            return $option['config'];
        }

        try {
            $config = SymfonyYaml::parseFile($file);
            update_option(
                $name,
                [
                    'version' => WPS_VERSION,
                    'config' => $config,
                    'filemtime' => $filemtime,
                ],
                true
            );
        } catch (ParseException|\Throwable $exception) {
            wp_die(esc_html(basename($file)) . ' loading error: ' . esc_html($exception->getMessage()));
        }

        return $config;
    }
}
