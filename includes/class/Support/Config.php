<?php

declare(strict_types=1);

namespace WPS\Support;

use Dflydev\DotAccessData\Data;

final class Config
{
    private static ?Data $instance = null;

    /**
     * @param Data|array<string, mixed> $config
     */
    public static function set(Data|array $config): void
    {
        self::$instance = is_array($config) ? new Data($config) : $config;
    }

    public static function instance(): Data
    {
        return self::$instance ??= new Data([]);
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        return self::instance()->get($key, $default);
    }

    /**
     * Temporarily swaps configuration during a callback and restores the previous one.
     *
     * @template T
     * @param Data|array<string, mixed> $temporaryConfig
     * @param callable(): T $callback
     * @return T
     */
    public static function with(Data|array $temporaryConfig, callable $callback)
    {
        $previous = self::$instance;
        self::set($temporaryConfig);

        try {

            return $callback();
        } finally {

            self::$instance = $previous;
        }
    }
}
