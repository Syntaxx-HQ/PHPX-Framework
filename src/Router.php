<?php

namespace Syntaxx\PHPX\Framework;

/**
 * Client-side router (browser only). After hydration, it intercepts internal
 * link clicks and back/forward navigation, updates the History API, and asks
 * the app to re-render — so navigating between routes does NOT reload the page
 * (and, crucially for PHPX, does NOT re-boot the PHP-WASM runtime). Components
 * stay isomorphic: they read the current path via {@see Environment::location()},
 * which delegates here once the router is active.
 */
final class Router
{
    private static bool $started = false;
    /** @var array<string,string> */
    private static array $current = ['pathname' => '/', 'search' => ''];
    /** @var callable|null invoked (no args) when the route changes */
    private static $onChange = null;

    public static function isActive(): bool
    {
        return self::$started;
    }

    /** @return array<string,string> */
    public static function current(): array
    {
        return self::$current;
    }

    /**
     * Begin client-side routing. $onChange is called after each navigation and
     * should re-render the application root.
     */
    public static function start(callable $onChange): void
    {
        $window = Browser::window();
        self::$onChange = $onChange;
        self::syncFromWindow($window);
        self::$started = true;

        // Intercept internal link clicks (delegated at the document level).
        $window->document->addEventListener('click', static function ($event) use ($window) {
            if ($event->defaultPrevented) {
                return;
            }
            // Let modified / non-primary / middle clicks fall through to the browser.
            if ($event->metaKey || $event->ctrlKey || $event->shiftKey || $event->altKey) {
                return;
            }
            if ((int) ($event->button ?? 0) !== 0) {
                return;
            }

            // Find the nearest enclosing <a>.
            $anchor = $event->target;
            while ($anchor !== null && strtolower((string) ($anchor->tagName ?? '')) !== 'a') {
                $anchor = $anchor->parentElement ?? null;
            }
            if ($anchor === null) {
                return;
            }

            $target = (string) ($anchor->getAttribute('target') ?? '');
            if ($target !== '' && $target !== '_self') {
                return;
            }
            $href = (string) ($anchor->getAttribute('href') ?? '');
            if ($href === '' || $href[0] === '#') {
                return;
            }

            // Resolve to a same-origin path; let external links go to the browser.
            if (strpos($href, '://') !== false) {
                $origin = (string) $window->location->origin;
                if ($origin === '' || strpos($href, $origin) !== 0) {
                    return;
                }
                $href = substr($href, strlen($origin));
            }
            if ($href === '' || $href[0] !== '/') {
                return; // not a root-relative internal path
            }

            $event->preventDefault();
            self::navigate($href);
        });

        // Back/forward buttons.
        $window->addEventListener('popstate', static function () use ($window) {
            self::syncFromWindow($window);
            if (self::$onChange !== null) {
                (self::$onChange)();
            }
        });
    }

    /** Navigate to an internal path, pushing a history entry and re-rendering. */
    public static function navigate(string $href): void
    {
        $window = Browser::window();
        $parts = explode('?', $href, 2);
        self::$current = [
            'pathname' => ($parts[0] !== '' ? $parts[0] : '/'),
            'search' => isset($parts[1]) ? '?' . $parts[1] : '',
        ];
        $window->history->pushState(null, '', $href);
        if (self::$onChange !== null) {
            (self::$onChange)();
        }
    }

    private static function syncFromWindow($window): void
    {
        $loc = $window->location;
        self::$current = [
            'pathname' => ((string) $loc->pathname !== '' ? (string) $loc->pathname : '/'),
            'search' => (string) $loc->search,
        ];
    }

    /** Test helper. */
    public static function reset(): void
    {
        self::$started = false;
        self::$current = ['pathname' => '/', 'search' => ''];
        self::$onChange = null;
    }
}
