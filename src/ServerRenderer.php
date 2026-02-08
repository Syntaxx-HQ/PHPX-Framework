<?php

namespace Syntaxx\PHPX\Framework;

use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;
use Syntaxx\PHPX\Framework\Reconciler\SsrBackend;
use Syntaxx\PHPX\Framework\Reconciler\SsrNode;

/**
 * Server-side rendering entry. Runs the SAME fiber reconciler natively (no
 * \Vrzno) with an {@see SsrBackend} and returns an HTML string.
 *
 * Both server and client seed their hydration state from the SAME $state array,
 * so useState($init, 'key') yields identical initial values on both sides — the
 * server emits markup that matches what the client will render, eliminating the
 * hydration-mismatch class of bugs by construction.
 */
final class ServerRenderer
{
    /**
     * Render $component to HTML.
     *
     * @param mixed                 $component a VNode/Component tree
     * @param array<string,mixed>   $state     initial state shared with the client
     * @param array<string,string>|null $location SSR location (pathname/search)
     */
    public static function renderToString($component, array $state = [], ?array $location = null): string
    {
        return Environment::withServer($location, static function () use ($component, $state) {
            HydrationState::seed($state);
            try {
                $container = new SsrNode('#ssr-root');
                $backend = new SsrBackend();
                $reconciler = new Reconciler($backend, $container);
                $reconciler->render($component);
                return $backend->rootHtml($container);
            } finally {
                HydrationState::reset();
            }
        });
    }

    /**
     * A <script> tag carrying the seed state for the client. JSON is escaped so
     * it is safe to embed directly inside <script>…</script>.
     *
     * @param array<string,mixed> $state
     */
    public static function stateScript(array $state): string
    {
        $json = json_encode(
            $state,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );
        return '<script id="__phpx_state__" type="application/json">' . $json . '</script>';
    }
}
