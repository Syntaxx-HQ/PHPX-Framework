<?php

namespace Syntaxx\PHPX\Framework;

use Syntaxx\PHPX\Framework\Hooks\DataRegistry;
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
        return self::render($component, $state, $location)['html'];
    }

    /**
     * Render to HTML and return the full seed state (explicit $state merged with
     * everything useData() fetched during the render). Emit ['html'] into #root
     * and ServerRenderer::stateScript(['state']) so the client hydrates with the
     * exact data the server used.
     *
     * @param array<string,mixed>       $state
     * @param array<string,string>|null $location
     * @return array{html:string,state:array<string,mixed>}
     */
    public static function render($component, array $state = [], ?array $location = null): array
    {
        return Environment::withServer($location, static function () use ($component, $state) {
            DataRegistry::reset();
            HydrationState::seed($state);
            try {
                $container = new SsrNode('#ssr-root');
                $backend = new SsrBackend();
                $reconciler = new Reconciler($backend, $container);
                $reconciler->render($component);
                $html = $backend->rootHtml($container);
                // Explicit state plus everything useData() fetched this render.
                $full = array_merge($state, DataRegistry::flush());
                return ['html' => $html, 'state' => $full];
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
