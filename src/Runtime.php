<?php

namespace Syntaxx\PHPX\Framework;

use Syntaxx\PHPX\Framework\Commit\SelectionManager;
use Syntaxx\PHPX\Framework\Events\EventDelegator;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;
use Syntaxx\PHPX\Framework\Reconciler\VrznoBackend;

/**
 * Public entry point and backward-compatible facade over the fiber engine.
 *
 * The historical surface is preserved exactly so existing apps run unchanged:
 *   - Runtime::createRoot($node)->render($component)
 *   - Runtime::registerComponent($name, $callable)
 *   - Runtime::useState($initial)  and the global useState() function
 *
 * Internally this now wires a {@see Reconciler} backed by {@see VrznoBackend}
 * with delegated events and focus/caret preservation — instead of the old
 * innerHTML re-render loop. The big behavioural win: re-renders mutate only the
 * DOM that changed, so input focus and caret survive (the historical pain).
 */
class Runtime
{
    private Reconciler $reconciler;
    /** True until the first render, which then performs hydration instead of mount. */
    private bool $pendingHydrate = false;

    /** Kept for back-compat: previously the global current root. */
    private static ?Runtime $currentRoot = null;

    private function __construct($containerElement, bool $hydrate = false)
    {
        $window = new \Vrzno();
        $document = $window->document;

        if (!$hydrate) {
            // Fresh mount: clear any pre-render placeholder once, like
            // ReactDOM.createRoot. After this the engine owns the subtree.
            // Hydration must NOT clear — it adopts the server-rendered DOM.
            $containerElement->innerHTML = '';
        }

        $events = new EventDelegator($containerElement);
        $backend = new VrznoBackend($document, $events);
        $this->reconciler = new Reconciler($backend, $containerElement);

        $selection = new SelectionManager($window);
        $this->reconciler->setCommitHooks(
            static function () use ($selection) {
                $selection->save();
            },
            static function () use ($selection) {
                $selection->restore();
            }
        );
    }

    /**
     * @param mixed $containerElement a VRZNO DOM element (e.g. #root)
     */
    public static function createRoot($containerElement): self
    {
        self::$currentRoot = new self($containerElement);
        $GLOBALS['__PHPX_ROOT__'] = self::$currentRoot;
        return self::$currentRoot;
    }

    /**
     * Hydrate a server-rendered container: adopt the existing DOM instead of
     * rebuilding it. Reads the server state blob (#__phpx_state__) so useState
     * seeding works, then the first render() adopts; later renders are normal.
     *
     * @param mixed $containerElement a VRZNO DOM element (e.g. #root)
     */
    public static function hydrateRoot($containerElement): self
    {
        Environment::$isServer = false;
        self::seedFromDocument();
        $root = new self($containerElement, true);
        $root->pendingHydrate = true;
        self::$currentRoot = $root;
        $GLOBALS['__PHPX_ROOT__'] = $root;
        return $root;
    }

    /** Read the server-embedded JSON state blob and seed HydrationState. */
    private static function seedFromDocument(): void
    {
        try {
            $el = (new \Vrzno())->document->getElementById('__phpx_state__');
            if ($el !== null) {
                $json = (string) $el->textContent;
                $data = json_decode($json, true);
                if (is_array($data)) {
                    HydrationState::seed($data);
                }
            }
        } catch (\Throwable $e) {
            // No/invalid blob: components fall back to their default initials.
        }
    }

    /** Mount or update the given element tree into the root. */
    public function render($component): void
    {
        $GLOBALS['__PHPX_COMPONENT__'] = $component;
        if ($this->pendingHydrate) {
            $this->pendingHydrate = false;
            $this->reconciler->hydrate($component);
            return;
        }
        $this->reconciler->render($component);
    }

    /** Register a named component (resolved before namespace/global lookup). */
    public static function registerComponent(string $name, callable $component): void
    {
        ComponentResolver::register($name, $component);
    }

    /** Back-compat static hook entry points; delegate to the per-instance HookManager. */
    public static function useState($initialValue, ?string $hydrationKey = null): array
    {
        return HookManager::useState($initialValue, $hydrationKey);
    }
}
