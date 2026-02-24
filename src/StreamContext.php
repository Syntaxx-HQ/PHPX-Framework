<?php

namespace Syntaxx\PHPX\Framework;

/**
 * Coordinates streaming SSR. While streaming, a <Suspense> boundary renders its
 * fallback into a stable wrapper (<div data-pxs="id">) and defers its children;
 * StreamRenderer then renders each deferred boundary as a later chunk. The id
 * counter persists across the shell render and all boundary-content renders so
 * the placeholder and its streamed content share the same id.
 */
final class StreamContext
{
    private static bool $streaming = false;
    private static int $counter = 0;
    /** @var array<int,array{0:int,1:array}> queue of [id, childrenVNodes] */
    private static array $deferred = [];

    public static function begin(): void
    {
        self::$streaming = true;
        self::$counter = 0;
        self::$deferred = [];
    }

    public static function end(): void
    {
        self::$streaming = false;
        self::$deferred = [];
    }

    public static function isStreaming(): bool
    {
        return self::$streaming;
    }

    public static function nextId(): int
    {
        return self::$counter++;
    }

    /** @param array $childrenVNodes the Suspense boundary's children VNodes */
    public static function defer(int $id, array $childrenVNodes): void
    {
        self::$deferred[] = [$id, $childrenVNodes];
    }

    /** Drain the queue (nested boundaries discovered while rendering content
     *  are added back and drained on the next call). */
    public static function takeDeferred(): array
    {
        $deferred = self::$deferred;
        self::$deferred = [];
        return $deferred;
    }
}
