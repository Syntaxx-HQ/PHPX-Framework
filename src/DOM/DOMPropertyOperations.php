<?php
namespace Syntaxx\PHPX\Framework\DOM;

use Syntaxx\PHPX\Framework\Core\VrznoContext;

/**
 * DOM Property Operations (VRZNO-native)
 *
 * CRITICAL: NO vrzno_eval()! Only direct VRZNO object manipulation.
 *
 * This module handles all property updates on DOM elements,
 * including special handling for input values to preserve cursor position.
 */
class DOMPropertyOperations {
    /**
     * Set property on VRZNO element
     */
    public static function setProperty(object $element, string $key, mixed $value): void {
        switch ($key) {
            case 'className':
                $element->className = $value;
                break;

            case 'value':
                // CRITICAL: Special handling for inputs to preserve cursor position
                if ($element->tagName === 'INPUT' || $element->tagName === 'TEXTAREA') {
                    $isFocused = VrznoContext::isElementFocused($element);

                    if ($isFocused && method_exists($element, 'selectionStart')) {
                        // Save cursor position
                        try {
                            $start = $element->selectionStart ?? 0;
                            $end = $element->selectionEnd ?? 0;
                        } catch (\Exception $e) {
                            $start = 0;
                            $end = 0;
                        }
                    }

                    $element->value = $value;

                    // Restore cursor position if element still has focus
                    if ($isFocused && method_exists($element, 'setSelectionRange')) {
                        try {
                            $element->setSelectionRange($start ?? 0, $end ?? 0);
                        } catch (\Exception $e) {
                            // Some input types don't support selection
                        }
                    }
                } else {
                    $element->value = $value;
                }
                break;

            case 'checked':
            case 'selected':
            case 'disabled':
            case 'autoFocus':
            case 'readOnly':
            case 'required':
            case 'multiple':
                // Boolean properties
                $element->$key = (bool)$value;
                break;

            case 'style':
                // Handle style object or string
                if (is_array($value)) {
                    foreach ($value as $styleProp => $styleValue) {
                        $element->style->$styleProp = $styleValue;
                    }
                } else {
                    $element->style->cssText = (string)$value;
                }
                break;

            case 'dangerouslySetInnerHTML':
                // Direct innerHTML setting (use sparingly!)
                $element->innerHTML = $value['__html'] ?? '';
                break;

            default:
                // Handle data-* and aria-* attributes
                if (str_starts_with($key, 'data-') || str_starts_with($key, 'aria-')) {
                    $element->setAttribute($key, (string)$value);
                } else if ($key !== 'key' && $key !== 'ref') {
                    // Regular property (skip internal props)
                    try {
                        $element->$key = $value;
                    } catch (\Exception $e) {
                        // If property doesn't exist, try setAttribute
                        $element->setAttribute($key, (string)$value);
                    }
                }
                break;
        }
    }

    /**
     * Remove property from VRZNO element
     */
    public static function removeProperty(object $element, string $key): void {
        switch ($key) {
            case 'className':
                $element->className = '';
                break;

            case 'value':
                $element->value = '';
                break;

            case 'checked':
            case 'selected':
            case 'disabled':
            case 'autoFocus':
            case 'readOnly':
            case 'required':
            case 'multiple':
                $element->$key = false;
                break;

            case 'style':
                $element->style->cssText = '';
                break;

            default:
                if (str_starts_with($key, 'data-') || str_starts_with($key, 'aria-')) {
                    $element->removeAttribute($key);
                }
                break;
        }
    }

    /**
     * Update properties efficiently (diff old vs new)
     *
     * CRITICAL: This is called during reconciliation to update existing elements
     */
    public static function updateProperties(
        object $element,
        array $oldProps,
        array $newProps
    ): void {
        // Remove old props not in new
        foreach ($oldProps as $key => $value) {
            if ($key === 'children' || $key === 'key' || $key === 'ref') continue;
            if (str_starts_with($key, 'on')) continue; // Events handled separately

            if (!array_key_exists($key, $newProps)) {
                self::removeProperty($element, $key);
            }
        }

        // Add/update new props
        foreach ($newProps as $key => $value) {
            if ($key === 'children' || $key === 'key' || $key === 'ref') continue;
            if (str_starts_with($key, 'on')) continue; // Events handled separately

            $oldValue = $oldProps[$key] ?? null;

            // Only update if changed
            if ($oldValue !== $value) {
                self::setProperty($element, $key, $value);
            }
        }
    }

    /**
     * Set all properties on new element
     */
    public static function setAllProperties(object $element, array $props): void {
        foreach ($props as $key => $value) {
            if ($key === 'children' || $key === 'key' || $key === 'ref') continue;
            if (str_starts_with($key, 'on')) continue; // Events handled separately

            self::setProperty($element, $key, $value);
        }
    }
}
