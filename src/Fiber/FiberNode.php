<?php
namespace Syntaxx\PHPX\Framework\Fiber;

use Syntaxx\PHPX\Framework\VirtualDOM\VNode;

/**
 * Fiber Node - Unit of work in reconciliation
 *
 * Based on React Fiber architecture.
 * Each FiberNode represents one element/component in the tree.
 *
 * The fiber tree uses a linked-list structure for efficient traversal:
 * - return: parent fiber
 * - child: first child
 * - sibling: next sibling
 */
class FiberNode {
    // === Tree Structure (linked list) ===
    public ?FiberNode $return = null;      // Parent fiber
    public ?FiberNode $child = null;       // First child
    public ?FiberNode $sibling = null;     // Next sibling

    // === Work ===
    public string $type;                   // Element type (div, MyComponent, etc)
    public ?string $key = null;            // Reconciliation key
    public ?VNode $pendingProps = null;    // New props (from render)
    public ?VNode $memoizedProps = null;   // Current props (committed)
    public mixed $memoizedState = null;    // Component state
    public ?array $updateQueue = null;     // Pending state updates

    // === Effects (what work needs to be done) ===
    public int $effectTag = 0;             // Bit flags for work type
    public ?FiberNode $nextEffect = null;  // Next effect in list
    public ?FiberNode $firstEffect = null; // First child effect
    public ?FiberNode $lastEffect = null;  // Last child effect

    // === DOM ===
    public ?object $stateNode = null;      // VRZNO DOM element reference (CRITICAL!)
    public ?FiberNode $alternate = null;   // Previous fiber (double buffering)

    // === Priority ===
    public int $expirationTime = 0;        // When this work expires
    public int $childExpirationTime = 0;   // When children work expires

    // === Hooks ===
    public ?array $hooks = null;           // Hook state for function components
    public int $hookIndex = 0;             // Current hook index during render

    // Effect tag constants (bit flags)
    const NO_EFFECT = 0;
    const PLACEMENT = 1;      // Insert node
    const UPDATE = 2;         // Update properties
    const DELETION = 4;       // Remove node
    const CONTENT_RESET = 8;  // Reset text content
    const CALLBACK = 16;      // Callback after commit
    const REF = 32;           // Update ref
    const SNAPSHOT = 64;      // Get snapshot before mutation

    public function __construct(
        string $type,
        ?VNode $pendingProps = null,
        ?string $key = null
    ) {
        $this->type = $type;
        $this->pendingProps = $pendingProps;
        $this->key = $key;
    }

    /**
     * Check if this fiber has any work to do
     */
    public function hasEffect(): bool {
        return $this->effectTag !== self::NO_EFFECT;
    }

    /**
     * Check if specific effect tag is set
     */
    public function hasEffectTag(int $tag): bool {
        return ($this->effectTag & $tag) === $tag;
    }

    /**
     * Add effect tag (bitwise OR)
     */
    public function addEffectTag(int $tag): void {
        $this->effectTag |= $tag;
    }

    /**
     * Remove effect tag (bitwise AND NOT)
     */
    public function removeEffectTag(int $tag): void {
        $this->effectTag &= ~$tag;
    }

    /**
     * Clear all effect tags
     */
    public function clearEffectTags(): void {
        $this->effectTag = self::NO_EFFECT;
    }

    /**
     * Append effect to effect list
     */
    public function appendEffect(FiberNode $effect): void {
        if ($this->lastEffect === null) {
            $this->firstEffect = $effect;
            $this->lastEffect = $effect;
        } else {
            $this->lastEffect->nextEffect = $effect;
            $this->lastEffect = $effect;
        }
    }

    /**
     * Append all child effects to this fiber's effect list
     */
    public function appendAllChildEffects(): void {
        // Traverse children and collect their effects
        $child = $this->child;
        while ($child !== null) {
            if ($child->hasEffect() || $child->firstEffect !== null) {
                // Append child's effect list
                if ($child->firstEffect !== null) {
                    if ($this->lastEffect === null) {
                        $this->firstEffect = $child->firstEffect;
                        $this->lastEffect = $child->lastEffect;
                    } else {
                        $this->lastEffect->nextEffect = $child->firstEffect;
                        $this->lastEffect = $child->lastEffect;
                    }
                }

                // Append child itself if it has work
                if ($child->hasEffect()) {
                    $this->appendEffect($child);
                }
            }

            $child = $child->sibling;
        }
    }

    /**
     * Create alternate fiber (for double buffering)
     */
    public function createAlternate(): FiberNode {
        $alternate = new FiberNode($this->type, $this->pendingProps, $this->key);
        $alternate->alternate = $this;
        $alternate->stateNode = $this->stateNode; // Reuse DOM node!
        $alternate->memoizedState = $this->memoizedState;
        $alternate->hooks = $this->hooks;

        return $alternate;
    }

    /**
     * Get string representation (for debugging)
     */
    public function __toString(): string {
        $effects = [];
        if ($this->hasEffectTag(self::PLACEMENT)) $effects[] = 'PLACEMENT';
        if ($this->hasEffectTag(self::UPDATE)) $effects[] = 'UPDATE';
        if ($this->hasEffectTag(self::DELETION)) $effects[] = 'DELETION';

        $effectStr = empty($effects) ? 'NO_EFFECT' : implode('|', $effects);
        $keyStr = $this->key ? "[key:{$this->key}]" : '';

        return "Fiber({$this->type}{$keyStr}, {$effectStr})";
    }
}
