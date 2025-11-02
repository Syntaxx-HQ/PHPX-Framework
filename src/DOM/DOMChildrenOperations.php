<?php
namespace Syntaxx\PHPX\Framework\DOM;

use Syntaxx\PHPX\Framework\Core\VrznoContext;
use Syntaxx\PHPX\Framework\VirtualDOM\VNode;

/**
 * DOM Children Operations (VRZNO-native)
 *
 * Handles creation, insertion, removal of DOM elements using VRZNO
 */
class DOMChildrenOperations {
    /**
     * Create DOM element from VNode
     */
    public static function createDOMElement(VNode $vnode): object {
        if ($vnode->isTextNode()) {
            return VrznoContext::createTextNode($vnode->props['textContent'] ?? '');
        }

        $element = VrznoContext::createElement($vnode->type);

        // Set properties (excluding children)
        $props = array_filter(
            $vnode->props,
            fn($key) => $key !== 'children',
            ARRAY_FILTER_USE_KEY
        );

        DOMPropertyOperations::setAllProperties($element, $props);

        // Add children recursively
        foreach ($vnode->children as $child) {
            $childElement = self::createDOMElement($child);
            $element->appendChild($childElement);
        }

        return $element;
    }

    /**
     * Append child to parent
     */
    public static function appendChild(object $parent, object $child): void {
        $parent->appendChild($child);
    }

    /**
     * Insert child before reference
     */
    public static function insertBefore(
        object $parent,
        object $child,
        ?object $beforeChild
    ): void {
        if ($beforeChild !== null) {
            $parent->insertBefore($child, $beforeChild);
        } else {
            $parent->appendChild($child);
        }
    }

    /**
     * Remove child from parent
     */
    public static function removeChild(object $parent, object $child): void {
        $parent->removeChild($child);
    }

    /**
     * Replace child
     */
    public static function replaceChild(
        object $parent,
        object $newChild,
        object $oldChild
    ): void {
        $parent->replaceChild($newChild, $oldChild);
    }

    /**
     * Update text content
     */
    public static function updateTextContent(object $element, string $text): void {
        $element->textContent = $text;
    }

    /**
     * Clear all children
     */
    public static function removeAllChildren(object $parent): void {
        $parent->innerHTML = '';
    }
}
