<?php

// An in-memory stand-in for Laravel's Cache facade. Put a value in the form a real cache store gives it back (Redis
// gives a number back as a string) and see what the plugin does with it.

declare(strict_types=1);

namespace Illuminate\Support\Facades;

class Cache
{
    /** @var array<string, mixed> */
    public static array $store = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$store[$key] ?? $default;
    }

    public static function put(string $key, mixed $value, mixed $ttl = null): bool
    {
        self::$store[$key] = $value;

        return true;
    }
}
