<?php

namespace Syntaxx\PHPX\Framework;

class Runtime
{
    private $rootElement;
    private static $stateHooks = [];
    private static $hookIndex = 0;
    private static $currentRoot = null;
    private static $currentComponent = null;
    private static $componentRegistry = [];
    private static $componentStates = [];
    private static $currentComponentId = null;
    private static $currentComponentFunction = null;
    private static $handlerMappings = [];

    public static function createRoot($element): self
    {
        // Initialize VRZNO context
        \Syntaxx\PHPX\Framework\Core\VrznoContext::initialize();

        self::$currentRoot = new self($element);
        $GLOBALS['__PHPX_ROOT__'] = self::$currentRoot;
        return self::$currentRoot;
    }

    private function __construct($element)
    {
        $this->rootElement = $element;
    }

    private static $previousVNode = null;

    public function render($component)
    {
        self::$currentComponent = $component;
        $GLOBALS['__PHPX_COMPONENT__'] = $component;
        self::$hookIndex = 0; // Reset hook index for new render
        self::$currentComponentId = spl_object_hash($component);

        echo "🔵 RENDER START - Component type: " . (is_object($component) ? get_class($component) : gettype($component));

        // FULL VIRTUAL DOM RENDERING
        try {
            echo "🔵 Building VNode tree...";

            // Build VNode tree from component
            $newVNode = \Syntaxx\PHPX\Framework\VirtualDOM\VNodeBuilder::build($component);

            echo "🔵 VNode built: type=" . $newVNode->type . ", children=" . count($newVNode->children);

            echo "🔵 Starting reconciliation...";

            // Reconcile with previous VNode using Virtual DOM
            \Syntaxx\PHPX\Framework\Reconciler\SimpleReconciler::reconcile(
                $this->rootElement,
                $newVNode,
                self::$previousVNode
            );

            echo "🔵 Reconciliation complete!";

            // Store for next render
            self::$previousVNode = $newVNode;

            echo "✅ RENDER COMPLETE - Virtual DOM SUCCESS!";
        } catch (\Exception $e) {
            echo "❌ Virtual DOM ERROR: " . $e->getMessage();
            echo "❌ Stack trace: " . $e->getTraceAsString();
            throw $e; // Re-throw to see in console
        }
    }

    private function bindEventHandlers()
    {
        // Find all elements with data-handler-id
        $nodeList = Document::document()->querySelectorAll('[data-handler-id]');

        // Get the length of the NodeList
        $length = $nodeList->length;

        // Iterate through the NodeList
        for ($i = 0; $i < $length; $i++) {
            $element = $nodeList->item($i);
            $handlerId = $element->getAttribute('data-handler-id');
            $self = $this;

            // Get the handler mapping to determine event type
            if (isset(self::$handlerMappings[$handlerId])) {
                $mapping = self::$handlerMappings[$handlerId];
                $eventType = $mapping['eventType'] ?? 'click';

                // Create a new event handler that will be recreated on each render
                $element->addEventListener($eventType, function($event) use ($handlerId, $self) {
                    // Get the handler mapping
                    if (isset(self::$handlerMappings[$handlerId])) {
                        $mapping = self::$handlerMappings[$handlerId];
                        $handler = $mapping['handler'];

                        try {
                            // Execute the handler with the event object
                            $handler($event);
                            // Force a re-render
                            if (isset($GLOBALS['__PHPX_ROOT__'])) {
                                $GLOBALS['__PHPX_ROOT__']->render($GLOBALS['__PHPX_COMPONENT__']);
                            }
                        } catch (\Exception $e) {
                            var_dump("Error executing handler:", $e->getMessage());
                        }
                    }
                });
            }
        }
    }

    private function renderComponentToString($component): string
    {
        if (is_string($component)) {
            return htmlspecialchars($component);
        }

        if ($component instanceof Component) {
            // Debug: Log the component being processed
            //var_dump("Processing component:", $component->type);
            //var_dump("Component props:", $component->props);
            
            // Check if this is a custom component
            $componentName = $component->type;
            
            // First check in component registry
            if (isset(self::$componentRegistry[$componentName])) {
                // Store the current component function
                self::$currentComponentFunction = self::$componentRegistry[$componentName];
                //var_dump("Found component in registry:", $componentName);
                
                // It's a registered component, call it with props including children
                $propsWithChildren = $component->props;
                $propsWithChildren['children'] = $component->children;
                $nestedComponent = self::$componentRegistry[$componentName]($propsWithChildren);
                // Clear the current component function
                self::$currentComponentFunction = null;
                // Debug: Log the result of component function
                //var_dump("Component function result:", $nestedComponent);
                return $this->renderComponentToString($nestedComponent);
            }
            
            // Then check in App namespace
            $appComponentName = "\\Syntaxx\\PHPX\\Demo\\{$componentName}";
            if (function_exists($appComponentName)) {
                // Store the current component function
                self::$currentComponentFunction = $appComponentName;
                //var_dump("Found component in App namespace:", $appComponentName);
                
                // Make useState available in the component's namespace
                if (!function_exists("\\Syntaxx\\PHPX\\Demo\\useState")) {
                    eval('namespace Syntaxx\\PHPX\\Demo; function useState($initialValue) { return \\Syntaxx\\PHPX\\Framework\\Runtime::useState($initialValue); }');
                }
                
                // It's a function component, call it with props including children
                $propsWithChildren = $component->props;
                $propsWithChildren['children'] = $component->children;
                $nestedComponent = $appComponentName($propsWithChildren);
                // Clear the current component function
                self::$currentComponentFunction = null;
                // Debug: Log the result of component function
                //var_dump("Component function result:", $nestedComponent);
                return $this->renderComponentToString($nestedComponent);
            }
            
            // Check if function exists in global namespace (but skip HTML elements)
            $htmlElements = ['header', 'footer', 'main', 'nav', 'section', 'article', 'aside', 'time', 
                           'button', 'input', 'form', 'div', 'span', 'a', 'p', 'h1', 'h2', 'h3', 
                           'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'table', 'tr', 'td', 'th', 'img',
                           'video', 'audio', 'canvas', 'svg', 'path', 'g', 'circle', 'rect'];
            if (function_exists($componentName) && !in_array(strtolower($componentName), $htmlElements)) {
                // Store the current component function
                self::$currentComponentFunction = $componentName;
                
                // It's a function component, call it with props including children
                $propsWithChildren = $component->props;
                $propsWithChildren['children'] = $component->children;
                $nestedComponent = $componentName($propsWithChildren);
                // Clear the current component function
                self::$currentComponentFunction = null;
                return $this->renderComponentToString($nestedComponent);
            }
            
            // Before treating as HTML element, check if the component name starts with uppercase
            if (ctype_upper($componentName[0]) && !in_array(strtolower($componentName), $htmlElements)) {
                // Component not found but looks like it should be a component
            }

            // Regular HTML element
            $attributes = '';
            $eventHandlers = [];
            foreach ($component->props as $key => $value) {
                if (strpos($key, 'on') === 0) {
                    // Store event handlers for later binding
                    $eventHandlers[$key] = $value;
                    // Generate a unique ID for the element
                    $handlerId = uniqid('handler_');
                    //var_dump("Generated handler ID:", $handlerId, "for {$key} handler:", $value);
                    // Store the handler mapping with event type
                    $eventType = strtolower(substr($key, 2)); // onClick -> click, onChange -> change
                    self::$handlerMappings[$handlerId] = [
                        'handler' => $value,
                        'props' => $component->props,
                        'eventType' => $eventType
                    ];
                    $attributes .= " data-handler-id=\"{$handlerId}\" data-event-{$eventType}=\"{$handlerId}\"";
                } else {
                    // Convert className to class for HTML
                    $attrName = $key === 'className' ? 'class' : $key;
                    $attributes .= " {$attrName}=\"{$value}\"";
                }
            }

            $childrenHtml = '';
            foreach ($component->children as $child) {
                if ($child instanceof Component) {
                    // Don't propagate props to child components - each component should have its own props
                    $childrenHtml .= $this->renderComponentToString($child);
                } elseif (is_array($child)) {
                    // Handle array of children (e.g., from array_map)
                    foreach ($child as $nestedChild) {
                        if ($nestedChild instanceof Component) {
                            $childrenHtml .= $this->renderComponentToString($nestedChild);
                        } else {
                            $childrenHtml .= htmlspecialchars((string)$nestedChild);
                        }
                    }
                } else {
                    $childrenHtml .= htmlspecialchars((string)$child);
                }
            }

            return "<{$component->type}{$attributes}>{$childrenHtml}</{$component->type}>";
        }

        return '';
    }

    public static function getCurrentComponentFunction()
    {
        return self::$currentComponentFunction;
    }

    public static function setCurrentComponentFunction($function)
    {
        self::$currentComponentFunction = $function;
    }

    public static function registerEventHandler(string $handlerId, array $mapping): void
    {
        self::$handlerMappings[$handlerId] = $mapping;
    }

    public static function registerComponent(string $name, callable $component): void
    {
        self::$componentRegistry[$name] = $component;
    }

    public static function useState($initialValue)
    {
        $componentFunction = self::getCurrentComponentFunction();
        if (!$componentFunction) {
            throw new \RuntimeException("useState must be called within a component");
        }

        // Initialize component state if not exists
        if (!isset(self::$componentStates[$componentFunction])) {
            self::$componentStates[$componentFunction] = [];
        }

        $index = self::$hookIndex;
        
        // Initialize state if not exists
        if (!isset(self::$componentStates[$componentFunction][$index])) {
            self::$componentStates[$componentFunction][$index] = $initialValue;
        }

        $value = self::$componentStates[$componentFunction][$index];
        
        // Create setState function
        $setValue = function($newValue) use ($componentFunction, $index) {
            // If newValue is a function, call it with current state
            if (is_callable($newValue)) {
                $newValue = $newValue(self::$componentStates[$componentFunction][$index]);
            }

            // Update state
            self::$componentStates[$componentFunction][$index] = $newValue;
            
            // Debug: Log state update
            //var_dump("State updated for component {$componentFunction}:", $index, $newValue);
            
            // Trigger re-render
            if (isset($GLOBALS['__PHPX_ROOT__'])) {
                $GLOBALS['__PHPX_ROOT__']->render($GLOBALS['__PHPX_COMPONENT__']);
            }
        };

        self::$hookIndex++;
        return [$value, $setValue];
    }

    public static function handleStateUpdate($index, $value)
    {
        if (!isset(self::$stateHooks[$index])) {
            throw new \RuntimeException("State hook at index {$index} does not exist");
        }
        
        self::$stateHooks[$index] = $value;
        
        if (self::$currentRoot && self::$currentComponent) {
            self::$currentRoot->render(self::$currentComponent);
        }
    }
}
