<?php

namespace Syntaxx\PHPX\Framework\Hooks;

/**
 * Tracks in-flight useSuspenseData fetches so a key is fetched once even if the
 * suspended component renders several times before the data arrives. Resolved
 * values live in {@see HydrationState} (shared with useData); this only holds
 * the pending promises.
 */
final class SuspenseCache
{
    /** @var array<string,mixed> key => pending promise */
    private static array $pending = [];

    public static function isPending(string $key): bool
    {
        return isset(self::$pending[$key]);
    }

    public static function promise(string $key)
    {
        return self::$pending[$key] ?? null;
    }

    public static function setPending(string $key, $promise): void
    {
        self::$pending[$key] = $promise;
    }

    public static function clear(string $key): void
    {
        unset(self::$pending[$key]);
    }

    public static function reset(): void
    {
        self::$pending = [];
    }
}
