<?php

namespace Syntaxx\PHPX\Framework;

/**
 * The single, stable seam for reaching the browser. Nothing else in the codebase
 * should call `new \Vrzno()` directly: obtaining the JS global lives here, so the
 * bridge (Vrzno today) can be swapped via setProvider() without touching any call
 * site. On the server there is no DOM, so window() returns null.
 */
final class Browser
{
    /** @var (callable():object)|null  How to obtain the JS global. */
    private static $provider = null;
    private static ?object $window = null;

    /** Swap the bridge (default is Vrzno). A different PHP-WASM runtime
     *  registers its own provider here — nothing else changes. */
    public static function setProvider(callable $provider): void
    {
        self::$provider = $provider;
        self::$window = null;
    }

    /** The JS global (window), cached. Null on the server (no DOM). */
    public static function window(): ?object
    {
        if (Environment::isServer()) {
            return null;
        }
        return self::$window ??= (self::$provider ?? static fn() => new \Vrzno())();
    }

    public static function document(): ?object
    {
        return self::window()?->document;
    }

    public static function navigator(): ?object
    {
        return self::window()?->navigator;
    }
}
