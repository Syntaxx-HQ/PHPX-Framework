<?php

namespace Syntaxx\PHPX\Framework;

/**
 * Tells components which side they are rendering on and provides a location
 * abstraction so the SAME component code runs natively on the server (SSR) and
 * as WASM in the browser.
 *
 * The golden rule for isomorphic components: never touch \Vrzno (window/document)
 * directly during render — guard with Environment::isServer() and read the URL
 * via Environment::location(). DOM work belongs in effects, which never run on
 * the server.
 */
final class Environment
{
    /** True while a server-side render (ServerRenderer) is in progress. */
    public static bool $isServer = false;

    /**
     * A plain location stub used during SSR (e.g. ['pathname' => '/about',
     * 'search' => '?q=1', 'href' => '...']). On the client this stays null and
     * location() reads the real window.location.
     *
     * @var array<string,string>|null
     */
    public static ?array $ssrLocation = null;

    public static function isServer(): bool
    {
        return self::$isServer;
    }

    /**
     * Current location as an array with at least 'pathname' and 'search'.
     * Server: returns the SSR stub. Client: reads window.location via VRZNO.
     *
     * @return array<string,string>
     */
    public static function location(): array
    {
        if (self::$isServer) {
            return self::$ssrLocation ?? ['pathname' => '/', 'search' => ''];
        }

        // Once client-side routing is active, the router is the source of truth
        // (it tracks pushState/popstate without a page reload).
        if (Router::isActive()) {
            return Router::current();
        }

        $loc = Browser::window()->location;
        return [
            'pathname' => (string) $loc->pathname,
            'search' => (string) $loc->search,
            'href' => (string) $loc->href,
        ];
    }

    /** Run $fn as a server render with the given location, restoring state after. */
    public static function withServer(?array $location, callable $fn)
    {
        $prevServer = self::$isServer;
        $prevLoc = self::$ssrLocation;
        self::$isServer = true;
        self::$ssrLocation = $location;
        try {
            return $fn();
        } finally {
            self::$isServer = $prevServer;
            self::$ssrLocation = $prevLoc;
        }
    }
}
