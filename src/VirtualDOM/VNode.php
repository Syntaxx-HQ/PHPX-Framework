<?php
namespace Syntaxx\PHPX\Framework\VirtualDOM;

/**
 * Virtual DOM Node
 *
 * Lightweight PHP representation of a DOM element.
 * Used for efficient diffing and reconciliation.
 */
class VNode {
    public string $type;           // Tag name or component name
    public array $props;           // Properties (excluding children)
    public ?string $key;           // Unique key for reconciliation
    public array $children;        // Child VNodes

    public function __construct(
        string $type,
        array $props = [],
        array $children = [],
        ?string $key = null
    ) {
        $this->type = $type;
        $this->props = $props;
        $this->children = $children;
        $this->key = $key ?? $this->generateKey();
    }

    /**
     * Generate stable key based on type + props
     */
    private function generateKey(): string {
        return md5($this->type . json_encode($this->props));
    }

    /**
     * Check if this is a text node
     */
    public function isTextNode(): bool {
        return $this->type === 'TEXT_NODE';
    }

    /**
     * Check if this is a component (vs HTML element)
     */
    public function isComponent(): bool {
        return !$this->isHtmlElement() && !$this->isTextNode();
    }

    /**
     * Check if this is an HTML element
     */
    public function isHtmlElement(): bool {
        $htmlTags = [
            'div', 'span', 'input', 'button', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'p', 'ul', 'li', 'ol', 'table', 'tr', 'td', 'th', 'thead', 'tbody', 'tfoot',
            'select', 'option', 'textarea', 'a', 'img', 'header', 'footer', 'section',
            'nav', 'article', 'aside', 'main', 'label', 'strong', 'em', 'code', 'pre',
            'br', 'hr', 'small', 'mark', 'del', 'ins', 'sub', 'sup'
        ];
        return in_array(strtolower($this->type), $htmlTags);
    }

    /**
     * Check if this VNode is different from another
     * Used for efficient diffing
     */
    public function isDifferent(VNode $other): bool {
        // Quick type/key check
        if ($this->type !== $other->type) return true;
        if ($this->key !== $other->key) return true;

        // Compare props (skip children and event handlers)
        foreach ($this->props as $key => $value) {
            if ($key === 'children') continue;
            if (str_starts_with($key, 'on')) continue; // Event handlers

            $otherValue = $other->props[$key] ?? null;

            // Special handling for functions (can't compare directly)
            if (is_callable($value) && is_callable($otherValue)) {
                continue;
            }

            if ($value !== $otherValue) return true;
        }

        // Check for removed props
        foreach ($other->props as $key => $value) {
            if ($key === 'children') continue;
            if (str_starts_with($key, 'on')) continue;

            if (!isset($this->props[$key])) return true;
        }

        return false;
    }

    /**
     * Clone this VNode with new props
     */
    public function cloneWith(array $newProps): VNode {
        return new VNode(
            $this->type,
            array_merge($this->props, $newProps),
            $this->children,
            $this->key
        );
    }

    /**
     * Get string representation (for debugging)
     */
    public function __toString(): string {
        if ($this->isTextNode()) {
            return 'TEXT: ' . ($this->props['textContent'] ?? '');
        }

        $childCount = count($this->children);
        $propsStr = json_encode(array_slice($this->props, 0, 3));
        return "{$this->type}[{$childCount} children, {$propsStr}]";
    }
}
