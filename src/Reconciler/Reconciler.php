<?php

namespace Syntaxx\PHPX\Framework\Reconciler;

use Syntaxx\PHPX\Framework\Commit\DomProps;
use Syntaxx\PHPX\Framework\Environment;
use Syntaxx\PHPX\Framework\Fiber\FiberNode;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Hooks\Ref;
use Syntaxx\PHPX\Framework\Hooks\Suspension;
use Syntaxx\PHPX\Framework\StreamContext;
use Syntaxx\PHPX\Framework\VirtualDOM\VNode;

/**
 * The persistent-fiber reconciler: it diffs a freshly-rendered VNode tree
 * against the live fiber tree and applies the minimal set of host mutations
 * through a {@see HostConfig}.
 *
 * Design (see /home/kambo/.claude/plans/twinkly-herding-crab.md):
 *   - Fibers persist across renders, so host nodes and hook state survive.
 *   - Each render rebuilds the subtree (build phase: create/update nodes,
 *     reconcile children, append within fresh subtrees), then a placement pass
 *     per host parent inserts/moves only the nodes whose flattened position
 *     changed. Unchanged nodes are never touched -> focus/caret preserved.
 *   - Components have no host node; their produced nodes are flattened into the
 *     nearest host ancestor, so placement is owned solely by host/root fibers.
 *
 * Rendering is synchronous; a SelectionManager (browser only) wraps commits to
 * save/restore focus and caret around the mutation phase as a safety net.
 */
final class Reconciler
{
    private HostConfig $host;
    /** The host container node the root renders into. */
    private $container;
    private ?FiberNode $rootFiber = null;
    private ?VNode $element = null;

    /** Re-entrancy / batching guards. */
    private bool $rendering = false;
    private bool $dirty = false;

    /** Hydration: adopt an existing (server-rendered) DOM instead of creating it. */
    private bool $hydrating = false;
    /** Per real-DOM-parent adoption cursors: id(parentNode) => {children,index,degraded}. */
    private array $hydrationCursors = [];

    /** Optional hook invoked around the mutation phase (focus/caret preservation). */
    private $beforeCommit = null;
    private $afterCommit = null;

    public function __construct(HostConfig $host, $container)
    {
        $this->host = $host;
        $this->container = $container;
    }

    /** Browser backends register selection save/restore around commits. */
    public function setCommitHooks(?callable $before, ?callable $after): void
    {
        $this->beforeCommit = $before;
        $this->afterCommit = $after;
    }

    public function getHost(): HostConfig
    {
        return $this->host;
    }

    /** Mount or update the tree from the given top-level element. */
    public function render($element): void
    {
        $this->element = VNode::normalizeOne($element);
        $this->performWork();
    }

    /**
     * Adopt the server-rendered DOM already inside the container: bind fibers to
     * existing nodes, wire event handlers (reusing server data-phpx-id), and only
     * create/move nodes where the markup genuinely diverges (self-heal). After
     * this single pass the reconciler behaves exactly like a normal render.
     */
    public function hydrate($element): void
    {
        $this->element = VNode::normalizeOne($element);
        $this->hydrating = true;
        $this->pushCursor($this->container);
        try {
            // Adoption pass only — do NOT flush effects here. An effect's
            // setState would otherwise re-render while still in hydration mode,
            // and the cursor logic would wrongly remove already-adopted nodes.
            $this->performWork(true);
        } finally {
            $this->popCursor($this->container);
            $this->hydrating = false;
            $this->hydrationCursors = [];
        }
        // Now run effects + any updates they schedule as normal (non-hydrating) renders.
        HookManager::flushEffects();
        if ($this->dirty) {
            $this->dirty = false;
            $this->performWork();
        }
    }

    /** Schedule a re-render (called by setState). Synchronous with re-entrancy guard. */
    public function scheduleUpdate(): void
    {
        if ($this->element === null) {
            return;
        }
        if ($this->rendering) {
            $this->dirty = true; // a render triggered another update; run once more after
            return;
        }
        $this->performWork();
    }

    private function performWork(bool $hydratePass = false): void
    {
        if ($this->rootFiber === null) {
            $this->rootFiber = new FiberNode(FiberNode::ROOT);
            $this->rootFiber->isRoot = true;
            $this->rootFiber->stateNode = $this->container;
        }

        $this->rendering = true;
        if (is_callable($this->beforeCommit)) {
            ($this->beforeCommit)();
        }

        try {
            $this->reconcileChildren($this->rootFiber, [$this->element], $this->container);
            $this->placeChildren($this->rootFiber, $this->container);
        } catch (Suspension $s) {
            // A component suspended with no <Suspense> boundary above it. Re-render
            // when it settles; until then, leave the existing DOM in place.
            $self = $this;
            $s->promise->then(static function () use ($self) {
                $self->scheduleUpdate();
            });
        }

        if (is_callable($this->afterCommit)) {
            ($this->afterCommit)();
        }
        $this->rendering = false;

        // The hydrate() entry handles effect flushing + scheduled updates itself,
        // after leaving hydration mode, so a re-render never runs while adopting.
        if ($hydratePass) {
            return;
        }

        HookManager::flushEffects();
        if ($this->dirty) {
            $this->dirty = false;
            $this->performWork();
        }
    }

    /**
     * Diff $parentFiber's children against $newVnodes, update fiber.children,
     * delete dropped nodes from $hostParent, and recursively build each child.
     * Placement (insert/move) is NOT done here — see placeChildren().
     *
     * @param VNode[] $newVnodes
     */
    private function reconcileChildren(FiberNode $parentFiber, array $newVnodes, $hostParent): void
    {
        $old = $parentFiber->children;

        // Index reusable old fibers: keyed by explicit key, plus an ordered pool
        // of keyless fibers for positional reuse.
        $keyed = [];
        $keylessPool = [];
        foreach ($old as $fiber) {
            if ($fiber->key !== null) {
                $keyed[$fiber->key] = $fiber;
            } else {
                $keylessPool[] = $fiber;
            }
        }

        $newChildren = [];
        $used = [];
        foreach ($newVnodes as $vnode) {
            $match = null;
            if ($vnode->key !== null) {
                $cand = $keyed[$vnode->key] ?? null;
                if ($cand !== null && $this->typeMatches($cand, $vnode)) {
                    $match = $cand;
                    unset($keyed[$vnode->key]);
                }
            } else {
                foreach ($keylessPool as $i => $cand) {
                    if ($this->typeMatches($cand, $vnode)) {
                        $match = $cand;
                        unset($keylessPool[$i]);
                        break;
                    }
                }
            }

            if ($match === null) {
                $match = $this->createFiber($vnode);
                $match->isNew = true; // host node (if any) created during build
            }
            $match->parent = $parentFiber;
            $match->key = $vnode->key;
            $newChildren[] = $match;
            $used[spl_object_id($match)] = true;
        }

        // Delete old fibers not reused.
        foreach ($old as $fiber) {
            if (!isset($used[spl_object_id($fiber)])) {
                HookManager::runCleanups($fiber);
                foreach ($fiber->collectHostNodes() as $node) {
                    $this->host->removeNode($node);
                }
            }
        }

        $parentFiber->children = $newChildren;

        // Build each child subtree (no placement into $hostParent yet).
        foreach ($newChildren as $i => $childFiber) {
            $this->buildSubtree($childFiber, $newVnodes[$i], $hostParent);
        }
    }

    private function typeMatches(FiberNode $fiber, VNode $vnode): bool
    {
        if ($vnode->isText()) {
            return $fiber->isText;
        }
        return !$fiber->isText && $fiber->type === $vnode->type;
    }

    private function createFiber(VNode $vnode): FiberNode
    {
        if ($vnode->isText()) {
            $fiber = new FiberNode(VNode::TEXT);
            $fiber->isText = true;
            return $fiber;
        }

        if ($vnode->type === 'Suspense') {
            $fiber = new FiberNode('Suspense');
            $fiber->isComponent = true; // host-less boundary, not an element
            $fiber->isSuspense = true;
            return $fiber;
        }

        $fiber = new FiberNode($vnode->type);
        $callable = ComponentResolver::resolve($vnode->type);
        if ($callable !== null) {
            $fiber->isComponent = true;
            $fiber->renderFn = $callable;
        }
        return $fiber;
    }

    /**
     * Create/update the fiber's own host node and recurse into its children.
     * For component fibers, children are reconciled against the same $hostParent
     * (pass-through), so their produced nodes land in the nearest host ancestor.
     */
    private function buildSubtree(FiberNode $fiber, VNode $vnode, $hostParent): void
    {
        if ($fiber->isText) {
            if ($fiber->stateNode === null) {
                $adopted = $this->hydrating ? $this->adoptNextChild($hostParent, $vnode) : null;
                if ($adopted !== null) {
                    $fiber->stateNode = $adopted;
                    $fiber->isNew = false; // already in place; don't move it
                    if ($this->host->textOf($adopted) !== $vnode->text) {
                        $this->host->setText($adopted, $vnode->text);
                    }
                } else {
                    // fresh mount, or hydration self-heal (isNew stays true -> placed)
                    $fiber->stateNode = $this->host->createTextNode($vnode->text);
                }
            } elseif ($fiber->text !== $vnode->text) {
                $this->host->setText($fiber->stateNode, $vnode->text);
            }
            $fiber->text = $vnode->text;
            return;
        }

        if ($fiber->isSuspense) {
            $this->buildSuspense($fiber, $vnode, $hostParent);
            return;
        }

        if ($fiber->isComponent) {
            $self = $this;
            HookManager::begin($fiber, static function () use ($self) {
                $self->scheduleUpdate();
            });
            try {
                $props = $vnode->props;
                // Pass children as authored (Component objects/scalars) so apps
                // that introspect them (e.g. `$child instanceof Component`) work.
                $props['children'] = $vnode->rawChildren;
                $result = ($fiber->renderFn)($props);
            } finally {
                HookManager::end();
            }
            $fiber->props = $vnode->props;
            $this->reconcileChildren($fiber, VNode::normalizeChildren($result), $hostParent);
            return;
        }

        // Host element.
        $oldProps = $fiber->props;
        $adopted = false;
        if ($fiber->stateNode === null) {
            $existing = $this->hydrating ? $this->adoptNextChild($hostParent, $vnode) : null;
            if ($existing !== null) {
                $fiber->stateNode = $existing;
                $fiber->isNew = false; // already in place; don't move it
                $adopted = true;
            } else {
                // fresh mount, or hydration self-heal (isNew stays true -> placed)
                $fiber->stateNode = $this->host->createElement($fiber->type);
            }
            $oldProps = [];
        }

        if ($adopted) {
            // Trust the server markup; only wire handlers + live form state.
            $this->applyHydrationProps($fiber->stateNode, $vnode->props);
        } else {
            DomProps::apply($this->host, $fiber->stateNode, $oldProps, $vnode->props);
        }
        $fiber->props = $vnode->props;

        // Wire up ref to the live node (never on the server: stateNode is a string node).
        $ref = $vnode->props['ref'] ?? null;
        if ($ref instanceof Ref && !Environment::isServer()) {
            $ref->current = $fiber->stateNode;
        }

        // dangerouslySetInnerHTML marks an uncontrolled subtree (e.g. a
        // contentEditable surface): the reconciler does not diff its children;
        // the owning component manages the inner DOM via its ref. During
        // hydration we must NOT rewrite it (would wipe the server content).
        $fiber->hostBoundary = array_key_exists('dangerouslySetInnerHTML', $vnode->props);
        if ($fiber->hostBoundary) {
            $fiber->children = [];
            return;
        }

        if ($this->hydrating) {
            // Children adopt from THIS node's own existing children.
            $this->pushCursor($fiber->stateNode);
            $this->reconcileChildren($fiber, $vnode->children, $fiber->stateNode);
            $this->placeChildren($fiber, $fiber->stateNode);
            $this->popCursor($fiber->stateNode);
        } else {
            $this->reconcileChildren($fiber, $vnode->children, $fiber->stateNode);
            $this->placeChildren($fiber, $fiber->stateNode);
        }
    }

    /**
     * Insert/move only the host nodes whose position within $hostParent's
     * flattened child list changed. Right-to-left so each insertion's reference
     * (the next sibling node) is already finalized.
     */
    private function placeChildren(FiberNode $ownerFiber, $hostParent): void
    {
        $flat = [];
        $this->flattenHostChildren($ownerFiber, $flat);

        // Decide which entries must be (re)inserted: new nodes, or reused nodes
        // whose previous flat index regressed below the high-water mark (moved).
        $needsInsert = [];
        $lastPlaced = -1;
        foreach ($flat as $i => $fiber) {
            if ($fiber->isNew) {
                $needsInsert[$i] = true;
            } elseif ($fiber->prevFlatIndex < $lastPlaced) {
                $needsInsert[$i] = true;
            } else {
                $lastPlaced = $fiber->prevFlatIndex;
            }
        }

        $reference = null;
        for ($i = count($flat) - 1; $i >= 0; $i--) {
            $fiber = $flat[$i];
            if (!empty($needsInsert[$i])) {
                $this->host->insertBefore($hostParent, $fiber->stateNode, $reference);
            }
            $reference = $fiber->stateNode;
        }

        foreach ($flat as $i => $fiber) {
            $fiber->prevFlatIndex = $i;
            $fiber->isNew = false;
        }
    }

    /**
     * Collect the host/text fibers that are DOM children of $fiber, descending
     * through component/root fibers (which contribute no host node of their own)
     * but stopping at host/text fibers (their nodes are nested, not siblings).
     *
     * @param FiberNode[] $out
     */
    private function flattenHostChildren(FiberNode $fiber, array &$out): void
    {
        foreach ($fiber->children as $child) {
            if ($child->isText || $child->isHost()) {
                $out[] = $child;
            } else {
                $this->flattenHostChildren($child, $out);
            }
        }
    }

    // ----- Suspense -----

    /**
     * Build a <Suspense> boundary: try to render its children; if a descendant
     * suspends (throws a Suspension), discard the partial subtree, render the
     * fallback instead, and re-render once the in-flight data settles. Like
     * components, Suspense has no host node — its children/fallback flatten into
     * the nearest host ancestor.
     */
    private function buildSuspense(FiberNode $fiber, VNode $vnode, $hostParent): void
    {
        $fallback = $vnode->props['fallback'] ?? null;

        // A <Suspense> renders a stable wrapper element so the DOM structure is
        // identical whether it shows children or fallback, and so streaming has a
        // placeholder to reveal content into.
        if (Environment::isServer() && StreamContext::isStreaming()) {
            // Streaming SSR: render the fallback now, defer the children to a
            // later chunk keyed by the wrapper id.
            $id = StreamContext::nextId();
            StreamContext::defer($id, $vnode->children);
            $wrapper = new VNode('div', ['data-pxs' => (string) $id, 'class' => 'phpx-suspense'],
                VNode::normalizeChildren($fallback));
            $this->reconcileChildren($fiber, [$wrapper], $hostParent);
            $fiber->showingFallback = true;
            return;
        }

        $self = $this;
        $retry = static function () use ($self) {
            $self->scheduleUpdate();
        };
        $childWrapper = new VNode('div', ['class' => 'phpx-suspense'], $vnode->children);
        try {
            $this->reconcileChildren($fiber, [$childWrapper], $hostParent);
            $fiber->showingFallback = false;
        } catch (Suspension $s) {
            $this->discardChildren($fiber, $hostParent);
            $fallbackWrapper = new VNode('div', ['class' => 'phpx-suspense'], VNode::normalizeChildren($fallback));
            $this->reconcileChildren($fiber, [$fallbackWrapper], $hostParent);
            $fiber->showingFallback = true;
            // Re-render (retry the children) once the data resolves or fails.
            $s->promise->then($retry, $retry);
        }
    }

    /** Tear down a fiber's children (cleanups + detach any host nodes). */
    private function discardChildren(FiberNode $fiber, $hostParent): void
    {
        foreach ($fiber->children as $child) {
            HookManager::runCleanups($child);
            foreach ($child->collectHostNodes() as $node) {
                $this->host->removeNode($node);
            }
        }
        $fiber->children = [];
    }

    // ----- Hydration adoption -----

    /** Snapshot the live children of a real DOM parent as an adoption cursor. */
    private function pushCursor($parentDom): void
    {
        $this->hydrationCursors[spl_object_id($parentDom)] = [
            'parent' => $parentDom,
            'children' => $this->host->childNodesOf($parentDom),
            'index' => 0,
            'degraded' => false,
        ];
    }

    /** Tear down a cursor, removing any server children the client didn't claim. */
    private function popCursor($parentDom): void
    {
        $key = spl_object_id($parentDom);
        if (!isset($this->hydrationCursors[$key])) {
            return;
        }
        $cur = $this->hydrationCursors[$key];
        $children = $cur['children'];
        for ($i = $cur['index']; $i < count($children); $i++) {
            $this->host->removeNode($children[$i]);
        }
        unset($this->hydrationCursors[$key]);
    }

    /**
     * Claim the next existing child of $hostParent that matches $vnode. Returns
     * null on miss (caller creates a fresh node — self-heal). A genuine tag/type
     * mismatch degrades the cursor so the remaining children are recreated.
     */
    private function adoptNextChild($hostParent, VNode $vnode)
    {
        $key = spl_object_id($hostParent);
        if (!isset($this->hydrationCursors[$key])) {
            return null;
        }
        $cur = &$this->hydrationCursors[$key];
        if ($cur['degraded']) {
            return null;
        }
        $children = $cur['children'];
        $n = count($children);
        while ($cur['index'] < $n) {
            $candidate = $children[$cur['index']];
            if ($this->host->nodeMatches($candidate, $vnode)) {
                $cur['index']++;
                return $candidate;
            }
            // Defensive: skip whitespace-only text the engine didn't author.
            if ($this->isInsignificantWhitespace($candidate)) {
                $cur['index']++;
                continue;
            }
            $cur['degraded'] = true; // recreate the rest of this parent
            return null;
        }
        return null;
    }

    private function isInsignificantWhitespace($candidate): bool
    {
        static $textProbe = null;
        if ($textProbe === null) {
            $textProbe = VNode::text('');
        }
        if (!$this->host->nodeMatches($candidate, $textProbe)) {
            return false;
        }
        return trim($this->host->textOf($candidate)) === '';
    }

    /**
     * On adopt, trust the server's static markup: only (re)bind event handlers
     * and set live form state. Never rewrite dangerouslySetInnerHTML.
     */
    private function applyHydrationProps($node, array $props): void
    {
        foreach ($props as $key => $value) {
            if ($key === 'children' || $key === 'key' || $key === 'ref'
                || $key === 'dangerouslySetInnerHTML') {
                continue;
            }
            $isEvent = strncmp($key, 'on', 2) === 0 && ctype_upper($key[2] ?? 'x');
            if ($isEvent || $key === 'value' || $key === 'checked') {
                $this->host->setProp($node, $key, $value, null);
            }
            // other static attributes: trust the server-emitted markup
        }
    }
}
