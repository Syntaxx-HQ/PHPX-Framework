<?php
namespace Syntaxx\PHPX\Framework\Reconciler;

use Syntaxx\PHPX\Framework\Core\VrznoContext;
use Syntaxx\PHPX\Framework\VirtualDOM\VNode;
use Syntaxx\PHPX\Framework\DOM\DOMPropertyOperations;
use Syntaxx\PHPX\Framework\DOM\DOMChildrenOperations;
use Syntaxx\PHPX\Framework\Commit\FocusManager;

/**
 * Simple Reconciler (MVP Version)
 *
 * This is a simplified reconciler that solves the immediate focus problem.
 * It performs basic Virtual DOM diffing and updates DOM efficiently.
 *
 * Future: Replace with full Fiber reconciler for concurrent rendering.
 */
class SimpleReconciler {
    private static array $domNodeCache = [];
    private static array $eventHandlerMap = []; // Maps element ID -> [eventType => handler]

    /**
     * Reconcile VNode tree with DOM
     *
     * This is the main entry point for rendering
     */
    public static function reconcile(object $container, VNode $newVNode, ?VNode $oldVNode = null): void {
        echo "🟢 SimpleReconciler::reconcile START";
        echo "🟢 New VNode type: " . $newVNode->type;

        // Save focus BEFORE any DOM changes
        FocusManager::saveFocusState();

        // Perform reconciliation
        if ($oldVNode === null) {
            echo "🟢 Initial mount - creating everything";
            // Initial mount - create everything
            $domNode = self::mount($newVNode);
            echo "🟢 Mounted, clearing container...";
            DOMChildrenOperations::removeAllChildren($container);
            echo "🟢 Appending to container...";
            DOMChildrenOperations::appendChild($container, $domNode);
            echo "🟢 Append complete!";
        } else {
            echo "🟢 Update - diffing";
            // Update - diff and patch
            $containerFirstChild = self::getFirstChild($container);
            if ($containerFirstChild) {
                self::diff($containerFirstChild, $newVNode, $oldVNode);
            } else {
                echo "🟢 No first child, mounting fresh";
                $domNode = self::mount($newVNode);
                DOMChildrenOperations::appendChild($container, $domNode);
            }
        }

        // Restore focus AFTER all DOM changes
        FocusManager::restoreFocusState();

        echo "✅ SimpleReconciler::reconcile COMPLETE";
    }

    /**
     * Mount new VNode (create DOM from scratch)
     */
    private static function mount(VNode $vnode): object {
        if ($vnode->isTextNode()) {
            return VrznoContext::createTextNode($vnode->props['textContent'] ?? '');
        }

        $element = VrznoContext::createElement($vnode->type);

        // Handle event handlers (onClick, onChange, etc.)
        $eventHandlers = [];
        foreach ($vnode->props as $key => $value) {
            if (str_starts_with($key, 'on') && is_callable($value)) {
                $eventHandlers[$key] = $value;
                echo "🔸 Found event handler: {$key} on {$vnode->type}";
            }
        }

        // Bind event handlers with indirection for closure updates
        if (!empty($eventHandlers)) {
            // Generate unique element ID
            $elementId = uniqid('el_');
            $element->setAttribute('data-phpx-id', $elementId);
            echo "🔸 Binding " . count($eventHandlers) . " handlers to element ID: {$elementId}";

            // Store handlers in map
            self::$eventHandlerMap[$elementId] = [];

            foreach ($eventHandlers as $key => $handler) {
                $eventType = strtolower(substr($key, 2)); // onClick -> click

                // Store handler in map
                self::$eventHandlerMap[$elementId][$eventType] = $handler;

                // Add listener ONCE that looks up current handler
                $element->addEventListener($eventType, function($event) use ($elementId, $eventType) {
                    echo "🔥 Event fired: {$eventType} on element {$elementId}";
                    try {
                        // Look up CURRENT handler from map
                        if (isset(self::$eventHandlerMap[$elementId][$eventType])) {
                            echo "🔥 Handler found in map, executing...";
                            $currentHandler = self::$eventHandlerMap[$elementId][$eventType];
                            $currentHandler($event);
                            echo "🔥 Handler execution complete!";

                            // Trigger re-render
                            if (isset($GLOBALS['__PHPX_ROOT__'])) {
                                $GLOBALS['__PHPX_ROOT__']->render($GLOBALS['__PHPX_COMPONENT__']);
                            }
                        } else {
                            echo "❌ Handler NOT found in map for {$elementId} / {$eventType}";
                        }
                    } catch (\Exception $e) {
                        echo "Error executing handler: " . $e->getMessage();
                    }
                });
            }
        }

        // Set properties (excluding event handlers)
        $props = array_filter(
            $vnode->props,
            fn($key) => $key !== 'children' && $key !== 'key',
            ARRAY_FILTER_USE_KEY
        );
        DOMPropertyOperations::setAllProperties($element, $props);

        // Mount children
        foreach ($vnode->children as $child) {
            $childDom = self::mount($child);
            DOMChildrenOperations::appendChild($element, $childDom);
        }

        return $element;
    }

    /**
     * Diff old and new VNode, update DOM accordingly
     *
     * CRITICAL: This preserves DOM nodes when type/key match!
     */
    private static function diff(object $domNode, VNode $newVNode, VNode $oldVNode): void {
        // Check if node type changed
        if ($newVNode->type !== $oldVNode->type) {
            // Type changed - replace entire node
            $newDomNode = self::mount($newVNode);
            self::replaceNode($domNode, $newDomNode);
            return;
        }

        // Same type - update properties
        if ($newVNode->isTextNode()) {
            // Text node - update content if changed
            $newText = $newVNode->props['textContent'] ?? '';
            $oldText = $oldVNode->props['textContent'] ?? '';

            if ($newText !== $oldText) {
                $domNode->textContent = $newText;
            }
        } else {
            // Element node - update properties
            $oldProps = $oldVNode->props;
            $newProps = $newVNode->props;

            // Update event handlers in the map (listeners stay attached)
            $elementId = $domNode->getAttribute('data-phpx-id');
            if ($elementId) {
                $newHandlers = [];
                foreach ($newProps as $key => $value) {
                    if (str_starts_with($key, 'on') && is_callable($value)) {
                        $eventType = strtolower(substr($key, 2));
                        $newHandlers[$eventType] = $value;
                    }
                }

                // Update the handler map with new handlers
                if (!empty($newHandlers)) {
                    foreach ($newHandlers as $eventType => $handler) {
                        self::$eventHandlerMap[$elementId][$eventType] = $handler;
                    }
                }
            }

            DOMPropertyOperations::updateProperties($domNode, $oldProps, $newProps);

            // Diff children
            self::diffChildren($domNode, $newVNode->children, $oldVNode->children);
        }
    }

    /**
     * Diff children arrays
     */
    private static function diffChildren(object $parentDom, array $newChildren, array $oldChildren): void {
        $newCount = count($newChildren);
        $oldCount = count($oldChildren);
        $maxCount = max($newCount, $oldCount);

        // Get current DOM children
        $domChildren = self::getDOMChildren($parentDom);

        for ($i = 0; $i < $maxCount; $i++) {
            $newChild = $newChildren[$i] ?? null;
            $oldChild = $oldChildren[$i] ?? null;
            $domChild = $domChildren[$i] ?? null;

            if ($newChild && $oldChild) {
                // Both exist - diff them
                if ($domChild) {
                    self::diff($domChild, $newChild, $oldChild);
                } else {
                    // Should not happen, but handle gracefully
                    $newDomNode = self::mount($newChild);
                    DOMChildrenOperations::appendChild($parentDom, $newDomNode);
                }
            } else if ($newChild && !$oldChild) {
                // New child added
                $newDomNode = self::mount($newChild);
                DOMChildrenOperations::appendChild($parentDom, $newDomNode);
            } else if (!$newChild && $oldChild) {
                // Old child removed
                if ($domChild) {
                    DOMChildrenOperations::removeChild($parentDom, $domChild);
                }
            }
        }
    }

    /**
     * Replace DOM node
     */
    private static function replaceNode(object $oldNode, object $newNode): void {
        $parent = $oldNode->parentNode ?? null;
        if ($parent) {
            DOMChildrenOperations::replaceChild($parent, $newNode, $oldNode);
        }
    }

    /**
     * Get DOM children as array
     */
    private static function getDOMChildren(object $parentDom): array {
        $children = [];
        $childNodes = $parentDom->childNodes ?? null;

        if ($childNodes && property_exists($childNodes, 'length')) {
            for ($i = 0; $i < $childNodes->length; $i++) {
                $children[] = $childNodes->item($i);
            }
        }

        return $children;
    }

    /**
     * Get first child of DOM node
     */
    private static function getFirstChild(object $domNode): ?object {
        return $domNode->firstChild ?? null;
    }
}
