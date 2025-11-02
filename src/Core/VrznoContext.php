<?php
namespace Syntaxx\PHPX\Framework\Core;

/**
 * VRZNO Context - Singleton wrapper around VRZNO
 *
 * CRITICAL: This provides direct VRZNO object access instead of vrzno_eval()!
 *
 * VRZNO provides a 1:1 mirror of the browser's window object,
 * allowing us to manipulate DOM directly from PHP without string evaluation.
 */
class VrznoContext {
    private static ?\Vrzno $window = null;
    private static ?object $document = null;

    /**
     * Initialize VRZNO context (call once at startup)
     */
    public static function initialize(): void {
        if (self::$window === null) {
            self::$window = new \Vrzno;
            self::$document = self::$window->document;
        }
    }

    /**
     * Get window object (VRZNO mirror of browser window)
     */
    public static function getWindow(): \Vrzno {
        if (self::$window === null) {
            self::initialize();
        }
        return self::$window;
    }

    /**
     * Get document object (VRZNO mirror of browser document)
     */
    public static function getDocument(): object {
        if (self::$document === null) {
            self::initialize();
        }
        return self::$document;
    }

    // === DOM Query Methods (VRZNO-native) ===

    /**
     * Get element by ID
     */
    public static function getElementById(string $id): ?object {
        return self::getDocument()->getElementById($id);
    }

    /**
     * Query selector (single element)
     */
    public static function querySelector(string $selector): ?object {
        return self::getDocument()->querySelector($selector);
    }

    /**
     * Query selector all (element list)
     */
    public static function querySelectorAll(string $selector): object {
        return self::getDocument()->querySelectorAll($selector);
    }

    // === DOM Creation Methods (VRZNO-native) ===

    /**
     * Create DOM element
     */
    public static function createElement(string $tagName): object {
        return self::getDocument()->createElement($tagName);
    }

    /**
     * Create text node
     */
    public static function createTextNode(string $text): object {
        return self::getDocument()->createTextNode($text);
    }

    /**
     * Create document fragment
     */
    public static function createDocumentFragment(): object {
        return self::getDocument()->createDocumentFragment();
    }

    // === Active Element Helpers ===

    /**
     * Get currently focused element
     */
    public static function getActiveElement(): ?object {
        return self::getDocument()->activeElement;
    }

    /**
     * Check if specific element has focus
     */
    public static function isElementFocused(object $element): bool {
        $activeElement = self::getActiveElement();
        if (!$activeElement) {
            return false;
        }

        // Compare by reference if possible, otherwise by ID
        try {
            return $activeElement === $element;
        } catch (\Exception $e) {
            // Fallback: compare by ID
            $activeId = $activeElement->id ?? null;
            $elementId = $element->id ?? null;
            return $activeId && $elementId && $activeId === $elementId;
        }
    }

    // === Window Methods ===

    /**
     * Request animation frame
     */
    public static function requestAnimationFrame(callable $callback): void {
        $window = self::getWindow();
        if (method_exists($window, 'requestAnimationFrame')) {
            $window->requestAnimationFrame($callback);
        } else {
            // Fallback to setTimeout
            $window->setTimeout($callback, 16); // ~60fps
        }
    }

    /**
     * Request idle callback
     */
    public static function requestIdleCallback(callable $callback): void {
        $window = self::getWindow();
        if (method_exists($window, 'requestIdleCallback')) {
            $window->requestIdleCallback($callback);
        } else {
            // Fallback to setTimeout
            $window->setTimeout($callback, 0);
        }
    }

    /**
     * Set timeout
     */
    public static function setTimeout(callable $callback, int $milliseconds): void {
        self::getWindow()->setTimeout($callback, $milliseconds);
    }

    /**
     * Clear timeout
     */
    public static function clearTimeout($timeoutId): void {
        self::getWindow()->clearTimeout($timeoutId);
    }

    // === Utility Methods ===

    /**
     * Check if VRZNO is available
     */
    public static function isAvailable(): bool {
        return class_exists('\\Vrzno');
    }

    /**
     * Reset context (for testing)
     */
    public static function reset(): void {
        self::$window = null;
        self::$document = null;
    }
}
