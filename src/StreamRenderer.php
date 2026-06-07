<?php

namespace Syntaxx\PHPX\Framework;

use Syntaxx\PHPX\Framework\Hooks\DataRegistry;
use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;
use Syntaxx\PHPX\Framework\Reconciler\SsrBackend;
use Syntaxx\PHPX\Framework\Reconciler\SsrNode;

/**
 * Streaming server-side rendering. It renders the shell immediately — with each
 * <Suspense> boundary shown as its fallback inside a placeholder wrapper — then
 * yields each boundary's real content as a later chunk. The caller flushes each
 * chunk, so the browser shows the shell at once and content streams in as the
 * server produces it (great TTFB). A tiny inline runtime reveals each chunk into
 * its placeholder; the WASM client then hydrates the completed DOM.
 *
 * Yields associative chunks:
 *   ['type' => 'shell',    'html'  => string]           // #root inner HTML (fallbacks)
 *   ['type' => 'boundary', 'id' => int, 'html' => string] // content for one boundary
 *   ['type' => 'close',    'state' => array]            // seed state for the client
 */
final class StreamRenderer
{
    public static function stream($component, array $state = [], ?array $location = null): \Generator
    {
        ComponentResolver::register('__StreamFragment', static fn ($props) => $props['children']);

        $prevServer = Environment::$isServer;
        $prevLoc = Environment::$ssrLocation;
        Environment::$isServer = true;
        Environment::$ssrLocation = $location;
        DataRegistry::reset();
        HydrationState::seed($state);
        StreamContext::begin();

        try {
            // 1) Shell: full tree, Suspense boundaries rendered as fallbacks.
            $container = new SsrNode('#ssr-root');
            $backend = new SsrBackend();
            (new Reconciler($backend, $container))->render($component);
            yield ['type' => 'shell', 'html' => $backend->rootHtml($container)];

            // 2) Each deferred boundary's content (nested boundaries are queued
            //    as they render and drained on the next pass).
            while (true) {
                $deferred = StreamContext::takeDeferred();
                if ($deferred === []) {
                    break;
                }
                foreach ($deferred as [$id, $children]) {
                    $c = new SsrNode('#boundary');
                    $b = new SsrBackend();
                    (new Reconciler($b, $c))->render(Component::create('__StreamFragment', [], $children));
                    yield ['type' => 'boundary', 'id' => $id, 'html' => $b->rootHtml($c)];
                }
            }

            // 3) Seed state (explicit + everything useSuspenseData/useData fetched).
            yield ['type' => 'close', 'state' => array_merge($state, DataRegistry::flush())];
        } finally {
            StreamContext::end();
            HydrationState::reset();
            Environment::$isServer = $prevServer;
            Environment::$ssrLocation = $prevLoc;
        }
    }

    /** Inline JS that swaps a streamed <template> into its placeholder wrapper. */
    public static function revealRuntime(): string
    {
        return 'window.__pxReveal=function(id){'
            . 'var t=document.querySelector(\'template[data-pxc="\'+id+\'"]\'),'
            . 'd=document.querySelector(\'[data-pxs="\'+id+\'"]\');'
            . 'if(t&&d){d.replaceChildren(t.content.cloneNode(true));t.remove();}};';
    }
}
