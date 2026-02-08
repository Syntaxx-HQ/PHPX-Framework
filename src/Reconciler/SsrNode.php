<?php

namespace Syntaxx\PHPX\Framework\Reconciler;

/**
 * A host node used only by {@see SsrBackend} to build an HTML string on the
 * server. It mirrors the shape the reconciler expects (element/text + children)
 * and serializes to HTML via render().
 */
final class SsrNode
{
    public string $tag;
    public bool $isText;
    public string $text = '';
    /** @var array<string,string> rendered attributes (class, id, value, …); no on* */
    public array $attrs = [];
    /** Server-assigned id for elements carrying event handlers ("s{n}"). */
    public ?string $phpxId = null;
    /** Raw inner HTML from dangerouslySetInnerHTML (bypasses escaping). */
    public ?string $rawHtml = null;
    /** @var SsrNode[] */
    public array $children = [];
    public ?SsrNode $parent = null;

    private const VOID = [
        'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true,
        'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true,
        'param' => true, 'source' => true, 'track' => true, 'wbr' => true,
    ];

    public function __construct(string $tag, bool $isText = false)
    {
        $this->tag = $tag;
        $this->isText = $isText;
    }

    public function render(): string
    {
        if ($this->isText) {
            return htmlspecialchars($this->text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $attrs = '';
        // Deterministic attribute order so server and client markup match.
        ksort($this->attrs);
        foreach ($this->attrs as $name => $value) {
            $attrs .= ' ' . $name . '="'
                . htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        }
        if ($this->phpxId !== null) {
            $attrs .= ' data-phpx-id="' . $this->phpxId . '"';
        }

        if (isset(self::VOID[strtolower($this->tag)])) {
            return "<{$this->tag}{$attrs}>";
        }

        if ($this->rawHtml !== null) {
            return "<{$this->tag}{$attrs}>{$this->rawHtml}</{$this->tag}>";
        }

        // No insignificant whitespace between children: 1:1 with client fibers.
        $inner = '';
        foreach ($this->children as $child) {
            $inner .= $child->render();
        }
        return "<{$this->tag}{$attrs}>{$inner}</{$this->tag}>";
    }
}
