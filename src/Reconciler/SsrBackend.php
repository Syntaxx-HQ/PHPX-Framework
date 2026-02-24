<?php

namespace Syntaxx\PHPX\Framework\Reconciler;

use Syntaxx\PHPX\Framework\VirtualDOM\VNode;

/**
 * Server-side {@see HostConfig}: runs the SAME reconciler natively (no \Vrzno)
 * and accumulates an HTML string. Event handlers are not serialized; instead the
 * element gets a stable data-phpx-id ("s{n}") so the browser can adopt the node
 * and attach the real handler during hydration.
 */
final class SsrBackend implements HostConfig
{
    private int $idSeq = 0;

    public function createElement(string $type)
    {
        return new SsrNode($type);
    }

    public function createTextNode(string $text)
    {
        $node = new SsrNode('#text', true);
        $node->text = $text;
        return $node;
    }

    public function setText($node, string $text): void
    {
        $node->text = $text;
    }

    public function setProp($node, string $key, $value, $prev = null): void
    {
        // Event handler: emit a server id so the client can adopt + bind.
        if (strncmp($key, 'on', 2) === 0 && ctype_upper($key[2] ?? 'x')) {
            if ($node->phpxId === null) {
                $node->phpxId = 's' . ($this->idSeq++);
            }
            return;
        }

        switch ($key) {
            case 'className':
                $node->attrs['class'] = (string) $value;
                return;
            case 'style':
                $node->attrs['style'] = $this->styleToString($value);
                return;
            case 'dangerouslySetInnerHTML':
                $node->rawHtml = is_array($value) ? ($value['__html'] ?? '') : (string) $value;
                return;
            case 'checked':
            case 'selected':
            case 'disabled':
            case 'readonly':
            case 'required':
                if ($value === true || $value === $key || $value === '') {
                    $node->attrs[$key] = $key;
                } elseif ($value === false || $value === null) {
                    unset($node->attrs[$key]);
                } else {
                    $node->attrs[$key] = (string) $value;
                }
                return;
        }

        if ($value === true) {
            $node->attrs[$key] = '';
        } elseif ($value === false || $value === null) {
            unset($node->attrs[$key]);
        } else {
            $node->attrs[$key] = (string) $value;
        }
    }

    public function removeProp($node, string $key, $prev = null): void
    {
        $attr = $key === 'className' ? 'class' : $key;
        unset($node->attrs[$attr]);
    }

    public function appendChild($parent, $child): void
    {
        $this->detach($child);
        $child->parent = $parent;
        $parent->children[] = $child;
    }

    public function insertBefore($parent, $child, $reference): void
    {
        if ($reference === null) {
            $this->appendChild($parent, $child);
            return;
        }
        $this->detach($child);
        $child->parent = $parent;
        $idx = array_search($reference, $parent->children, true);
        if ($idx === false) {
            $parent->children[] = $child;
        } else {
            array_splice($parent->children, $idx, 0, [$child]);
        }
    }

    public function removeChild($parent, $child): void
    {
        $idx = array_search($child, $parent->children, true);
        if ($idx !== false) {
            array_splice($parent->children, $idx, 1);
        }
        $child->parent = null;
    }

    public function removeNode($node): void
    {
        $this->detach($node);
    }

    // Hydration reads are never used server-side.
    public function childNodesOf($parent): array
    {
        return [];
    }

    public function nodeMatches($node, VNode $vnode): bool
    {
        return false;
    }

    public function textOf($node): string
    {
        return $node->text ?? '';
    }

    /** Serialize the children of a synthetic root container to an HTML string. */
    public function rootHtml(SsrNode $container): string
    {
        $html = '';
        foreach ($container->children as $child) {
            $html .= $child->render();
        }
        return $html;
    }

    private function detach(SsrNode $child): void
    {
        if ($child->parent !== null) {
            $this->removeChild($child->parent, $child);
        }
    }

    private function styleToString($style): string
    {
        if (is_string($style)) {
            return $style;
        }
        if (!is_array($style)) {
            return '';
        }
        $out = '';
        foreach ($style as $prop => $val) {
            $kebab = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $prop));
            $out .= $kebab . ':' . $val . ';';
        }
        return $out;
    }
}
