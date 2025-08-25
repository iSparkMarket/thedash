<?php
declare(strict_types=1);

namespace RoleUserManager;

/**
 * Typed proxy container used by namespaced classes to access the global plugin container
 */
class Container
{
    /** @var array<string,mixed> */
    private static array $components = [];
    /**
     * Get a component from the global container
     * @return mixed|null
     */
    public static function get(string $key)
    {
        if (isset(self::$components[$key])) {
            return self::$components[$key];
        }
        if (function_exists('rum_get_component')) {
            return rum_get_component($key);
        }
        return null;
    }

    /**
     * Register a component into the global container
     */
    public static function register(string $key, $instance): void
    {
        self::$components[$key] = $instance;
        if (function_exists('rum_register_component')) {
            rum_register_component($key, $instance);
        }
    }
}


