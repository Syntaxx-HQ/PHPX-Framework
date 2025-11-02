<?php
namespace Syntaxx\PHPX\Framework\VirtualDOM;

use Syntaxx\PHPX\Framework\Component;

/**
 * VNode Builder - Converts Component objects to VNode tree
 *
 * This builds the Virtual DOM tree from PHPX Component output
 */
class VNodeBuilder {
    /**
     * Build VNode tree from component
     */
    public static function build(mixed $component): VNode {
        // Handle primitives (string, number, bool)
        if (is_scalar($component)) {
            return VText::create((string)$component);
        }

        // Handle null/false (empty)
        if ($component === null || $component === false) {
            return VText::create('');
        }

        // Handle Component object
        if ($component instanceof Component) {
            return self::buildFromComponent($component);
        }

        // Handle array (list of children)
        if (is_array($component)) {
            // Create fragment
            $children = array_map([self::class, 'build'], $component);
            return new VNode('FRAGMENT', [], $children);
        }

        // Unknown type - convert to string
        return VText::create((string)$component);
    }

    /**
     * Build VNode from Component object
     */
    private static function buildFromComponent(Component $component): VNode {
        $type = $component->type;
        $props = $component->props ?? [];

        // List of standard HTML elements (should not be treated as function components)
        $htmlElements = ['header', 'footer', 'main', 'nav', 'section', 'article', 'aside', 'time',
                       'button', 'input', 'form', 'div', 'span', 'a', 'p', 'h1', 'h2', 'h3',
                       'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'table', 'tr', 'td', 'th', 'img',
                       'video', 'audio', 'canvas', 'svg', 'path', 'g', 'circle', 'rect'];

        // Check if this is a FUNCTION component that needs to be called
        if (function_exists($type) && !in_array(strtolower($type), $htmlElements)) {
            echo "🔷 VNodeBuilder: Calling function component: {$type}";

            // Set current component function for useState hooks
            \Syntaxx\PHPX\Framework\Runtime::setCurrentComponentFunction($type);

            // Prepare props with children
            $propsWithChildren = $props;
            $propsWithChildren['children'] = $component->children;

            // Call the function component
            $result = $type($propsWithChildren);

            // Clear current component function
            \Syntaxx\PHPX\Framework\Runtime::setCurrentComponentFunction(null);

            echo "🔷 VNodeBuilder: Function returned: " . (is_object($result) ? get_class($result) : gettype($result));

            // Build VNode from the result
            return self::build($result);
        }

        // Regular HTML element - build VNode directly
        $children = [];

        // Get children from Component->children property
        $componentChildren = $component->children ?? [];
        if (!empty($componentChildren)) {
            $children = self::normalizeChildren($componentChildren);
        }

        // Also check props['children'] (for compatibility)
        if (isset($props['children']) && empty($children)) {
            $childrenProp = $props['children'];

            if (is_array($childrenProp)) {
                $children = self::normalizeChildren($childrenProp);
            } else {
                $children = [self::build($childrenProp)];
            }

            // Remove children from props (stored separately in VNode)
            unset($props['children']);
        }

        // Extract key
        $key = $props['key'] ?? null;
        if ($key !== null) {
            unset($props['key']); // Remove from props
        }

        return new VNode($type, $props, $children, $key);
    }

    /**
     * Normalize children (flatten arrays, filter nulls)
     */
    public static function normalizeChildren(array $children): array {
        $normalized = [];

        foreach ($children as $child) {
            if ($child === null || $child === false) {
                continue; // Skip empty
            }

            if (is_array($child)) {
                // Flatten nested arrays
                $normalized = array_merge($normalized, self::normalizeChildren($child));
            } else {
                $normalized[] = self::build($child);
            }
        }

        return $normalized;
    }

    /**
     * Build VNode from HTML string (legacy support)
     */
    public static function buildFromHTML(string $html): VNode {
        // Simple parser - just wrap in div
        // TODO: Implement proper HTML parser if needed
        return new VNode('div', ['dangerouslySetInnerHTML' => ['__html' => $html]], []);
    }
}
