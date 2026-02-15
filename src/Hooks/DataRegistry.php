<?php

namespace Syntaxx\PHPX\Framework\Hooks;

/**
 * Server-side collector for useData(). During SSR, each useData(key, fetcher)
 * call records its fetched value here; ServerRenderer flushes the collection
 * into the seed blob after rendering, so the client hydrates with the data the
 * server already fetched — no double fetch.
 */
final class DataRegistry
{
    /** @var array<string,mixed> */
    private static array $collected = [];

    public static function record(string $key, $value): void
    {
        self::$collected[$key] = $value;
    }

    /** Return and clear everything collected during the current render. */
    public static function flush(): array
    {
        $collected = self::$collected;
        self::$collected = [];
        return $collected;
    }

    public static function reset(): void
    {
        self::$collected = [];
    }
}
