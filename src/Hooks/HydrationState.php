<?php

namespace Syntaxx\PHPX\Framework\Hooks;

/**
 * Holds the seed state shared between server and client.
 *
 * The server serializes this into the page (ServerRenderer::stateScript); the
 * client reads it once in hydrateRoot and seeds it here. useState($init, $key)
 * then takes its initial value from here instead of refetching — so data is
 * fetched once on the server and never again on the client.
 */
final class HydrationState
{
    /** @var array<string,mixed> */
    private static array $state = [];

    /** @param array<string,mixed> $state */
    public static function seed(array $state): void
    {
        self::$state = $state;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::$state);
    }

    public static function get(string $key, $default = null)
    {
        return self::$state[$key] ?? $default;
    }

    /** Cache a value (e.g. data fetched on the client) for later reads. */
    public static function set(string $key, $value): void
    {
        self::$state[$key] = $value;
    }

    public static function reset(): void
    {
        self::$state = [];
    }
}
