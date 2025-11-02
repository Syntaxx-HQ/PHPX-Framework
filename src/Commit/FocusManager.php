<?php
namespace Syntaxx\PHPX\Framework\Commit;

use Syntaxx\PHPX\Framework\Core\VrznoContext;

/**
 * Focus Manager (VRZNO-native)
 *
 * CRITICAL: This solves the input focus loss issue!
 *
 * Saves focus state before DOM mutations and restores after,
 * ensuring users don't lose their place when typing.
 */
class FocusManager {
    private static array $focusState = [];

    /**
     * Save current focus state before DOM mutations
     *
     * MUST be called BEFORE any DOM changes!
     */
    public static function saveFocusState(): void {
        $document = VrznoContext::getDocument();
        $activeElement = $document->activeElement;

        // Only save if it's an input/textarea/select
        if (!$activeElement) {
            self::$focusState = [];
            return;
        }

        $tagName = $activeElement->tagName ?? '';
        if ($tagName !== 'INPUT' && $tagName !== 'TEXTAREA' && $tagName !== 'SELECT') {
            self::$focusState = [];
            return;
        }

        // Save comprehensive focus state
        self::$focusState = [
            'element' => $activeElement,  // VRZNO reference
            'id' => $activeElement->id ?? null,
            'testId' => self::getAttributeSafe($activeElement, 'data-testid'),
            'name' => $activeElement->name ?? null,
            'tagName' => $tagName,
            'type' => $activeElement->type ?? null,
            'value' => $activeElement->value ?? '',
            'selectionStart' => self::getSelectionStart($activeElement),
            'selectionEnd' => self::getSelectionEnd($activeElement),
            'selectionDirection' => self::getSelectionDirection($activeElement),
            'scrollTop' => $activeElement->scrollTop ?? 0,
            'scrollLeft' => $activeElement->scrollLeft ?? 0,
        ];
    }

    /**
     * Restore focus state after DOM mutations
     *
     * MUST be called AFTER all DOM changes!
     */
    public static function restoreFocusState(): void {
        if (empty(self::$focusState)) {
            return;
        }

        $state = self::$focusState;
        $document = VrznoContext::getDocument();

        // Try multiple strategies to find the element
        $element = null;

        // Strategy 1: By ID (most reliable)
        if ($state['id']) {
            $element = $document->getElementById($state['id']);
        }

        // Strategy 2: By data-testid
        if (!$element && $state['testId']) {
            $element = $document->querySelector("[data-testid='{$state['testId']}']");
        }

        // Strategy 3: By name
        if (!$element && $state['name']) {
            $elements = $document->querySelectorAll("[name='{$state['name']}']");
            if ($elements && property_exists($elements, 'length') && $elements->length > 0) {
                $element = $elements->item(0);
            }
        }

        // Verify element type matches (safety check)
        if ($element) {
            $matchesType = ($element->tagName ?? '') === $state['tagName'];
            $matchesInputType = !isset($state['type']) ||
                                ($element->type ?? null) === $state['type'];

            if ($matchesType && $matchesInputType) {
                // Restore focus
                try {
                    $element->focus();
                } catch (\Exception $e) {
                    // Element might not be focusable
                }

                // Restore selection range (if supported)
                if ($state['tagName'] === 'INPUT' || $state['tagName'] === 'TEXTAREA') {
                    try {
                        if (method_exists($element, 'setSelectionRange')) {
                            $element->setSelectionRange(
                                $state['selectionStart'],
                                $state['selectionEnd'],
                                $state['selectionDirection']
                            );
                        }
                    } catch (\Exception $e) {
                        // Some input types don't support selection (email, number, etc)
                    }
                }

                // Restore scroll position
                try {
                    $element->scrollTop = $state['scrollTop'];
                    $element->scrollLeft = $state['scrollLeft'];
                } catch (\Exception $e) {
                    // Scroll might not be supported
                }
            }
        }

        // Clear state
        self::$focusState = [];
    }

    /**
     * Check if we have saved focus state
     */
    public static function hasFocusState(): bool {
        return !empty(self::$focusState);
    }

    /**
     * Get saved focus element ID (for debugging)
     */
    public static function getFocusedElementId(): ?string {
        return self::$focusState['id'] ?? self::$focusState['testId'] ?? self::$focusState['name'] ?? null;
    }

    // === Helper Methods ===

    private static function getAttributeSafe(object $element, string $attr): ?string {
        try {
            $value = $element->getAttribute($attr);
            return $value !== null && $value !== false ? (string)$value : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function getSelectionStart(object $element): int {
        try {
            return $element->selectionStart ?? 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    private static function getSelectionEnd(object $element): int {
        try {
            return $element->selectionEnd ?? 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    private static function getSelectionDirection(object $element): string {
        try {
            return $element->selectionDirection ?? 'none';
        } catch (\Exception $e) {
            return 'none';
        }
    }
}
